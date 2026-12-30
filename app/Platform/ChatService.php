<?php

namespace App\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChatService
{
    public static function enabled(Org $ctx): bool
    {
        $channels = json_decode($ctx->org->channels_json ?: '{}', true);
        return !$ctx->org->is_demo && in_array($ctx->org->status, ['pilot','live'], true)
            && ($channels['whatsapp'] ?? false);
    }

    public static function optedIn(object $payer): bool
    {
        return $payer->whatsapp_opt_in && $payer->consent_given_at && !$payer->opt_out_at
            && preg_match('/^\+[1-9]\d{7,14}$/D', $payer->phone ?? '');
    }

    public static function defaults(Org $ctx): array
    {
        $charge = mb_strtolower($ctx->label('charge'));
        return [
            'reminder'=>"Your $charge for {{1}} is {{2}}, due {{3}}. Pay directly and reply with a screenshot. Reply STOP to unsubscribe.",
            'follow_up'=>"We still have a balance for {{1}} of {{2}}, due {{3}}. Please send your payment screenshot or reply STOP to unsubscribe.",
            'confirmation'=>'Your report was received for review. This is not a payment receipt.',
            'receipt'=>'Payment verified. Your PDF receipt is attached.',
            'stop'=>'WhatsApp updates have stopped. Please contact the office for assistance.',
        ];
    }

    public function receipt(Org $ctx, int $receiptId): void
    {
        if (!self::enabled($ctx) || !$ctx->table('chat_channels')->exists()) {
            return;
        }
        $receipt = $ctx->table('receipts')->find($receiptId);
        $report = $receipt ? $ctx->table('payment_reports')->find($receipt->payment_report_id) : null;
        $payer = $report ? $ctx->table('payers')->find($report->payer_id) : null;
        if ($payer && self::optedIn($payer)) {
            $this->queue($ctx, $payer, 'receipt', "receipt-$receiptId", ['receipt'=>$receiptId], $receipt->charge_id);
        }
    }

    public function queue(Org $ctx, object $payer, string $kind, string $key, array $data = [], ?int $chargeId = null): void
    {
        if ($payer->org_id != $ctx->id || ($kind !== 'stop' && !self::optedIn($payer))) {
            return;
        }
        $inserted = DB::table('chat_events')->insertOrIgnore([
            'org_id'=>$ctx->id, 'payer_id'=>$payer->id, 'direction'=>'out', 'kind'=>$kind, 'event_key'=>$key,
            'charge_id'=>$chargeId, 'available_at'=>now(), 'created_at'=>now(), 'updated_at'=>now(),
            'payload'=>encrypt(['phone'=>$payer->phone] + $data),
        ]);
        if ($inserted) {
            $ctx->audit('whatsapp.queued','chat_event',$key,null,['kind'=>$kind,'payer_id'=>$payer->id]);
        }
    }

    public function choices(Org $ctx, int $payerId)
    {
        return $ctx->table('charges')
            ->join('billable_units as u', function ($join) {
                $join->on('u.id','=','charges.unit_id')->on('u.org_id','=','charges.org_id');
            })->join('unit_payers as up', function ($join) {
                $join->on('up.unit_id','=','u.id')->on('up.org_id','=','u.org_id');
            })->where('up.payer_id',$payerId)->where('u.active',true)
            ->where('charges.kind','standard')->whereNull('charges.legacy_invoice_id')
            ->whereIn('charges.status',['pending','partial','escalated'])
            ->orderBy('charges.due_date')->orderBy('charges.id')
            ->select(['charges.*','u.name as unit_name']);
    }

    public function prepare(Org $ctx, object $channel): void
    {
        $now = now('Asia/Kolkata');
        if ($channel->prepared_on === $now->toDateString() || $now->format('H:i') < $channel->send_from) {
            return;
        }
        $ctx->table('payers')->where('whatsapp_opt_in',true)->whereNull('opt_out_at')
            ->chunkById(100, function ($payers) use ($ctx,$now) {
                foreach ($payers as $payer) {
                    if (!self::optedIn($payer) || $ctx->table('chat_drafts')->where('payer_id',$payer->id)->exists()) {
                        continue;
                    }
                    $charge = $this->choices($ctx,$payer->id)->whereIn('charges.status',['pending','partial'])
                        ->where('charges.due_date','<=',$now->copy()->addDays(3)->toDateString())
                        ->whereNotIn('charges.id',$ctx->table('payment_reports')->select('charge_id')
                            ->whereNotNull('charge_id')->whereNotIn('status',['verified','rejected']))->first();
                    if (!$charge) {
                        continue;
                    }
                    $sent = $ctx->table('chat_events')->where('payer_id',$payer->id)
                        ->whereIn('kind',['reminder','follow_up'])->where('charge_id',$charge->id)
                        ->where('direction','out')->whereNotNull('sent_at')->latest('sent_at')->first();
                    if ($sent && $sent->sent_at >= now()->subDays(2)->toDateTimeString()) {
                        continue;
                    }
                    $this->queue($ctx,$payer,$sent ? 'follow_up' : 'reminder',
                        'due-'.$payer->id.'-'.$now->toDateString(), [], $charge->id);
                }
            });
        $ctx->table('chat_channels')->where('id',$channel->id)->update(['prepared_on'=>$now->toDateString()]);
    }

    public function intake(Org $ctx, object $event, object $payer, array $input, array $ocr): void
    {
        if ($event->kind === 'image') {
            $choices = $this->choices($ctx,$payer->id)->limit(12)->get();
            if ($choices->count() === 1) {
                $this->submit($ctx,$payer,$event->id,$choices->first()->id,$ocr);
                return;
            }
            $id = DB::table('chat_drafts')->insertGetId([
                'org_id'=>$ctx->id, 'payer_id'=>$payer->id, 'event_id'=>$event->id,
                'extraction'=>encrypt($ocr), 'created_at'=>now(), 'updated_at'=>now(),
            ]);
            $ctx->audit('whatsapp.needs_choice','chat_draft',$id,null,['payer_id'=>$payer->id]);
            $ctx->notify('whatsapp','An incoming payment needs a selection. Open WhatsApp case #'.$id.'.');
            $this->question($ctx,$event->id,$payer,$id,$choices);
            return;
        }
        if (isset($input['draft'],$input['charge'])) {
            $draft = $ctx->table('chat_drafts')->where('payer_id',$payer->id)->where('id',$input['draft'])->lockForUpdate()->first();
            if ($draft) {
                if ($this->choices($ctx,$payer->id)->where('charges.id',$input['charge'])->exists()) {
                    $this->assign($ctx,$draft,$payer,$input['charge']);
                } else {
                    $this->question($ctx,$event->id,$payer,$draft->id,$this->choices($ctx,$payer->id)->limit(12)->get());
                }
                return;
            }
        }
        $this->queue($ctx,$payer,'question','reply-'.$event->id,[
            'body'=>'Send a payment screenshot for review. To select an item, reply with the full PAY code from the list. Reply STOP to unsubscribe.',
        ]);
    }

    public function assign(Org $ctx, object $draft, object $payer, int $chargeId): void
    {
        if ($draft->org_id != $ctx->id || $draft->payer_id != $payer->id ||
            !$this->choices($ctx,$payer->id)->where('charges.id',$chargeId)->exists()) {
            throw ValidationException::withMessages(['charge'=>'Choose an open item belonging to this account.']);
        }
        $this->submit($ctx,$payer,$draft->event_id,$chargeId,decrypt($draft->extraction));
        $ctx->table('chat_drafts')->where('id',$draft->id)->delete();
        $ctx->audit('whatsapp.assigned','chat_draft',$draft->id,null,['charge_id'=>$chargeId]);
    }

    private function question(Org $ctx, int $eventId, object $payer, int $draftId, $choices): void
    {
        $lines = $choices->map(fn($row) => 'PAY '.$draftId.' '.$row->id.' — '.mb_substr($row->unit_name,0,48)
            .' · '.mb_substr($row->title,0,48).' ('.$row->currency.' '.number_format($row->amount-$row->paid_amount,2).')');
        $body = 'Screenshot received for review. ';
        if ($lines->isNotEmpty()) {
            $body .= 'Which '.mb_strtolower($ctx->label('unit')).' and '.mb_strtolower($ctx->label('charge'))
                ."? Reply with the PAY code.\n".$lines->implode("\n")."\n";
        }
        $this->queue($ctx,$payer,'question','reply-'.$eventId, [
            'body'=>$body."If your item is missing, contact the office with case #$draftId.",'draft'=>$draftId,
        ]);
    }

    private function submit(Org $ctx, object $payer, int $eventId, int $chargeId, array $ocr): void
    {
        $report = app(Ledger::class)->submit($ctx,$chargeId,$payer->id,[
            'amount'=>$ocr['amount'] ?? null, 'ref'=>$ocr['ref'] ?? null,
            'date'=>$ocr['date'] ?? null, 'ocr'=>$ocr,
        ],'whatsapp','wa-'.$eventId);
        if ($report->status !== 'verified') {
            $this->queue($ctx,$payer,'confirmation','report-'.$report->id,['report'=>$report->id],$chargeId);
        }
    }
}
