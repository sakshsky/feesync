<?php

namespace App\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ChatEngine
{
    public function __construct(private ChatService $chat, private ChatOcr $ocr) {}

    public function run(): void
    {
        $ok = true;
        foreach (DB::table('chat_channels')->orderBy('id')->cursor() as $channel) {
            try {
                Cache::lock('chat-org-'.$channel->org_id,900)->get(function () use ($channel) {
                    $ctx = Org::system($channel->org_id);
                    $this->maintain($ctx);
                    if (!ChatService::enabled($ctx)) {
                        return;
                    }
                    $cloud = new ChatCloud($channel);
                    $this->drain($ctx,$channel,$cloud,'in');
                    $time = now('Asia/Kolkata')->format('H:i');
                    if ($time >= $channel->send_from && $time < $channel->send_until) {
                        $this->chat->prepare($ctx,$channel);
                        $this->drain($ctx,$channel,$cloud,'out');
                    }
                });
            } catch (Throwable $e) {
                $ok = false;
                Log::warning('WhatsApp worker needs attention.', ['org'=>$channel->org_id,'type'=>$e::class]);
            }
        }
        app(Operations::class)->record('chat',$ok);
    }

    private function maintain(Org $ctx): void
    {
        foreach ($ctx->table('chat_events')->where('status','processing')->where('updated_at','<',now()->subMinutes(20))->get() as $event) {
            $this->fail($ctx,$event,new ChatError('interrupted'));
        }
        // Only field suggestions are retained while waiting for an answer.
        $days = min(30,max(1,(int)($ctx->options('compliance')['retention_days'] ?? 30)));
        foreach ($ctx->table('chat_drafts')->where('created_at','<',now()->subDays($days))->get() as $draft) {
            $ctx->table('chat_drafts')->where('id',$draft->id)->delete();
            $ctx->audit('whatsapp.expired','chat_draft',$draft->id);
            $ctx->notify('whatsapp',"Case #{$draft->id} expired without a selection. Follow up manually.");
        }
        foreach ($ctx->table('chat_events')->where('status','pending')->where('created_at','<',now()->subDays(8))->get() as $event) {
            $this->finish($ctx,$event,'review','expired');
        }
    }

    private function drain(Org $ctx, object $channel, ChatCloud $cloud, string $direction): void
    {
        $events = $ctx->table('chat_events')->where('direction',$direction)->where('status','pending')
            ->where('available_at','<=',now());
        if ($direction === 'out') {
            $events->orderByRaw("case kind when 'stop' then 0 when 'receipt' then 1 when 'question' then 2 when 'confirmation' then 3 else 4 end");
        }
        foreach ($events->orderBy('id')->limit(10)->get() as $event) {
            if ($direction === 'out' && now('Asia/Kolkata')->format('H:i') >= $channel->send_until) {
                break;
            }
            if (!$ctx->table('chat_events')->where('id',$event->id)->where('status','pending')
                ->update(['status'=>'processing','updated_at'=>now()])) {
                continue;
            }
            try {
                $data = decrypt($event->payload);
                $payer = $ctx->table('payers')->find($event->payer_id);
                if (!$this->eligible($ctx,$payer,$event,$data)) {
                    $this->finish($ctx,$event,'skipped','consent_or_number_changed');
                    continue;
                }
                if ($direction === 'in') {
                    $this->incoming($ctx,$cloud,$event,$data);
                } else {
                    $this->outgoing($ctx,$channel,$cloud,$payer,$event,$data);
                }
            } catch (Throwable $e) {
                $this->fail($ctx,$event,$e);
            }
        }
    }

    private function eligible(Org $ctx, ?object $payer, object $event, array $data): bool
    {
        if (!$payer || $payer->phone !== $data['phone']) {
            return false;
        }
        if ($event->kind === 'stop') {
            return !$payer->whatsapp_opt_in && $payer->opt_out_at;
        }
        return ChatService::optedIn($payer) && $payer->consent_given_at <= $event->created_at
            && $ctx->table('payers')->where('phone',$payer->phone)->count() === 1;
    }

    private function incoming(Org $ctx, ChatCloud $cloud, object $event, array $data): void
    {
        $ocr = [];
        if ($event->kind === 'image') {
            try {
                $ocr = $this->ocr->read($cloud->image($data['media']));
            } catch (Throwable $error) {
                if ($event->attempts < 3 && (!$error instanceof ChatError || $error->retryable)) {
                    throw $error;
                }
                $ocr = ['confidence'=>0,'review'=>'media_unavailable'];
                $ctx->notify('whatsapp','A screenshot needs manual review. Message #'.$event->id.'.');
            }
        }
        DB::transaction(function () use ($ctx,$event,$data,$ocr) {
            DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->first();
            $payer = $ctx->table('payers')->where('id',$event->payer_id)->lockForUpdate()->first();
            if (!$this->eligible($ctx,$payer,$event,$data)) {
                $this->finish($ctx,$event,'skipped','consent_or_number_changed');
                return;
            }
            $this->chat->intake($ctx,$event,$payer,$data,$ocr);
            $this->finish($ctx,$event,'done');
        },3);
    }

    private function outgoing(Org $ctx, object $channel, ChatCloud $cloud, object $payer, object $event, array $data): void
    {
        $history = $ctx->table('chat_events')->where('payer_id',$payer->id);
        $recent = (clone $history)->where('direction','out')->where('sent_at','>',now()->subWeek())->orderBy('sent_at')->pluck('sent_at');
        $reminder = in_array($event->kind,['reminder','follow_up'],true);
        if ($recent->count() >= $channel->weekly_limit) {
            if ($reminder || $event->kind === 'confirmation') {
                $this->finish($ctx,$event,'skipped','weekly_limit');
            } else {
                $resume = \Illuminate\Support\Carbon::parse($recent->first())->addWeek()->addMinute();
                $ctx->table('chat_events')->where('id',$event->id)->where('status','processing')
                    ->update(['status'=>'pending','available_at'=>$resume,'error_code'=>'weekly_limit','updated_at'=>now()]);
                $ctx->audit('whatsapp.deferred','chat_event',$event->id,null,['until'=>$resume]);
            }
            return;
        }
        $open = (clone $history)->where('direction','in')->where('received_at','>',now()->subHours(23))
            ->where('received_at','>=',$payer->consent_given_at)->exists();
        $body = ChatService::defaults($ctx)[$event->kind] ?? '';
        $document = null;
        $params = [];
        $template = $ctx->table('chat_templates')->where('kind',$event->kind)
            ->where('language',$channel->language)->where('status','APPROVED')->first();
        if ($reminder) {
            $charge = $this->chat->choices($ctx,$payer->id)->where('charges.id',$event->charge_id)->first();
            if (!$charge || $charge->status === 'escalated'
                || $event->event_key !== 'due-'.$payer->id.'-'.now('Asia/Kolkata')->toDateString()
                || $ctx->table('chat_drafts')->where('payer_id',$payer->id)->exists()
                || $ctx->table('payment_reports')->where('charge_id',$event->charge_id)->whereNotIn('status',['verified','rejected'])->exists()) {
                $this->finish($ctx,$event,'skipped','no_longer_due');
                return;
            }
            $params = [preg_replace('/\s+/u',' ',$charge->unit_name.' · '.$charge->title),
                $charge->currency.' '.number_format($charge->amount-$charge->paid_amount,2,'.',''),$charge->due_date];
        } elseif ($event->kind === 'question') {
            if (!$open) {
                throw new ChatError('reply_window_closed');
            }
            if (isset($data['draft']) && !$ctx->table('chat_drafts')->where('id',$data['draft'])->where('payer_id',$payer->id)->exists()) {
                $this->finish($ctx,$event,'skipped','already_selected');
                return;
            }
            $body = $data['body'];
        } elseif ($event->kind === 'confirmation') {
            if (!$ctx->table('payment_reports')->where('id',$data['report'])->where('payer_id',$payer->id)
                ->whereNotIn('status',['verified','rejected'])->exists()) {
                $this->finish($ctx,$event,'skipped','already_decided');
                return;
            }
        } elseif ($event->kind === 'receipt') {
            $receipt = $ctx->table('receipts')->find($data['receipt']);
            if (!$receipt || !$ctx->table('payment_reports')->where('id',$receipt->payment_report_id)
                ->where('payer_id',$payer->id)->where('status','verified')->exists()) {
                throw new ChatError('receipt_changed');
            }
            if (!$template && !$open) {
                throw new ChatError('approved_receipt_needed');
            }
            $filename = 'receipt-'.$receipt->receipt_number.'.pdf';
            $bytes = app(Ledger::class)->pdf($ctx,$receipt->id);
            $document = ['id'=>$cloud->upload($bytes,$filename),'filename'=>$filename];
        }
        if ($reminder || !$open) {
            if (!$template) {
                throw new ChatError('approved_template_needed');
            }
            $parts = [];
            if ($document) {
                $parts[] = ['type'=>'header','parameters'=>[['type'=>'document','document'=>$document]]];
            }
            if ($params) {
                $parts[] = ['type'=>'body','parameters'=>array_map(fn($v)=>['type'=>'text','text'=>$v],$params)];
            }
            $message = ['type'=>'template','template'=>[
                'name'=>$template->name,'language'=>['code'=>$template->language],
            ] + ($parts ? ['components'=>$parts] : [])];
        } else {
            $text = $template?->body ?? $body;
            $message = $document ? ['type'=>'document','document'=>$document + ['caption'=>$text]]
                : ['type'=>'text','text'=>['body'=>$text,'preview_url'=>false]];
        }
        // Re-check after a potentially slow PDF upload.
        if (!ChatService::enabled(Org::system($ctx->id))
            || !$this->eligible($ctx,$ctx->table('payers')->find($payer->id),$event,$data)
            || now('Asia/Kolkata')->format('H:i') >= $channel->send_until) {
            $this->finish($ctx,$event,'skipped','setting_changed');
            return;
        }
        $providerId = $cloud->send($payer->phone,$message,'fs-'.$event->id);
        $changed = $ctx->table('chat_events')->where('id',$event->id)->where('status','processing')
            ->update(['status'=>'sent','provider_id'=>$providerId,'sent_at'=>now(),'updated_at'=>now(),
                'error_code'=>null,'payload'=>null]);
        if ($changed) {
            $ctx->audit('whatsapp.accepted','chat_event',$event->id,null,['kind'=>$event->kind]);
        }
    }

    private function finish(Org $ctx, object $event, string $state, ?string $code = null): void
    {
        $changed = $ctx->table('chat_events')->where('id',$event->id)->whereIn('status',['pending','processing'])
            ->update(['status'=>$state,'error_code'=>$code,'payload'=>null,'updated_at'=>now()]);
        if ($changed) {
            $ctx->audit('whatsapp.'.$state,'chat_event',$event->id,null,['code'=>$code]);
            if (in_array($state,['failed','review'],true)) {
                $ctx->notify('whatsapp',"Message #{$event->id} needs manual follow-up ($code).");
            }
        }
    }

    private function fail(Org $ctx, object $event, Throwable $error): void
    {
        $code = $error instanceof ChatError ? $error->getMessage() : 'worker_error';
        $retry = $error instanceof ChatError ? $error->retryable : $event->direction === 'in';
        if ($retry && $event->attempts < 3) {
            $changed = $ctx->table('chat_events')->where('id',$event->id)->where('status','processing')
                ->update(['status'=>'pending','error_code'=>$code,'attempts'=>$event->attempts+1,
                    'available_at'=>now()->addMinutes(2 ** $event->attempts),'updated_at'=>now()]);
            if ($changed) {
                $ctx->audit('whatsapp.retry','chat_event',$event->id,null,['code'=>$code]);
            }
            return;
        }
        $this->finish($ctx,$event,$retry ? 'failed' : 'review',$code);
    }
}
