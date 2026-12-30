<?php

namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ChatWebhook
{
    public function __construct(private ChatService $chat) {}

    public function verify(Request $request, int $organization)
    {
        $channel = DB::table('chat_channels')->where('org_id',$organization)->first();
        abort_unless($channel && $request->query('hub_mode') === 'subscribe'
            && hash_equals(decrypt($channel->credentials)['verify'], (string)$request->query('hub_verify_token')),403);
        return response((string)$request->query('hub_challenge'),200,['Content-Type'=>'text/plain']);
    }

    public function receive(Request $request, int $organization)
    {
        $channel = DB::table('chat_channels')->where('org_id',$organization)->first();
        abort_unless($channel,404);
        $signature = 'sha256='.hash_hmac('sha256',$request->getContent(),decrypt($channel->credentials)['secret']);
        abort_unless(hash_equals($signature,(string)$request->header('X-Hub-Signature-256')),403);
        $ctx = Org::system($organization);
        if ($ctx->org->is_demo || in_array($ctx->org->status,['deleted','churned'],true)) {
            return response('OK');
        }

        foreach ($request->json('entry',[]) as $entry) {
            if ((string)($entry['id'] ?? '') !== $channel->waba_id) {
                continue;
            }
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                if (($change['field'] ?? '') === 'message_template_status_update') {
                    $this->template($ctx,$value);
                    continue;
                }
                if (($change['field'] ?? '') !== 'messages'
                    || (string)($value['metadata']['phone_number_id'] ?? '') !== $channel->number_id) {
                    continue;
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    $this->status($ctx,$status);
                }
                foreach ($value['messages'] ?? [] as $message) {
                    $this->inbound($ctx,$message);
                }
            }
        }
        return response('OK');
    }

    private function inbound(Org $ctx, array $message): void
    {
        $phone = (string)($message['from'] ?? '');
        $kind = $message['type'] ?? '';
        $id = $message['id'] ?? '';
        $time = (int)($message['timestamp'] ?? 0);
        if (!preg_match('/\A[1-9]\d{7,14}\z/', $phone) || !in_array($kind,['image','text'],true)
            || !$id || !$time || $time > now()->addMinutes(5)->timestamp) {
            return;
        }
        $text = strtoupper(trim((string)($message['text']['body'] ?? '')));
        $stop = $kind === 'text' && $text === 'STOP';
        if (!$stop && (!ChatService::enabled($ctx) || $time < now()->subDay()->timestamp)) {
            return;
        }
        $input = ['timestamp'=>$time,'phone'=>'+'.$phone];
        if ($kind === 'image') {
            $media = (string)($message['image']['id'] ?? '');
            if (!preg_match('/^\d{1,32}$/D',$media)) {
                return;
            }
            $input['media'] = $media;
        } elseif (preg_match('/^PAY\s+(\d{1,18})\s+(\d{1,18})$/D',$text,$matches)) {
            $input['draft'] = (int)$matches[1];
            $input['charge'] = (int)$matches[2];
        }

        DB::transaction(function () use ($ctx,$input,$stop,$kind,$id,$time) {
            DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->first();
            $payers = $ctx->table('payers')->where('phone',$input['phone'])->lockForUpdate()->get();
            // A shared number can opt out everywhere within this organization.
            // Never expose an account list to an ambiguous phone number.
            if (!$stop && $payers->count() !== 1) {
                return;
            }
            foreach ($payers as $payer) {
                if (!ChatService::optedIn($payer) || strtotime($payer->consent_given_at) > $time) {
                    continue;
                }
                $key = 'in-'.hash('sha256',$id.'-'.$payer->id);
                $inserted = DB::table('chat_events')->insertOrIgnore([
                    'org_id'=>$ctx->id,'payer_id'=>$payer->id,'direction'=>'in',
                    'event_key'=>$key,'kind'=>$stop ? 'stop' : $kind,
                    'payload'=>$stop ? null : encrypt($input), 'status'=>$stop ? 'done' : 'pending',
                    'received_at'=>now()->setTimestamp($time),
                    'available_at'=>now(), 'created_at'=>now(), 'updated_at'=>now(),
                ]);
                if (!$inserted) {
                    continue;
                }
                $ctx->audit('whatsapp.received','chat_event',$key,null,['kind'=>$stop ? 'stop' : $kind,'payer_id'=>$payer->id]);
                if ($stop) {
                    $ctx->consent($payer->id,false,'whatsapp');
                    $ctx->table('chat_events')->where('status','pending')->where('payer_id',$payer->id)
                        ->update(['status'=>'skipped','payload'=>null,'error_code'=>'opted_out','updated_at'=>now()]);
                    if ($payer->id === $payers->first()->id && ChatService::enabled($ctx)) {
                        $this->chat->queue($ctx,$payer,'stop','ack-'.$key,['timestamp'=>$time]);
                    }
                }
            }
        },3);
    }

    private function status(Org $ctx, array $status): void
    {
        $new = $status['status'] ?? '';
        $priority = ['processing'=>0, 'review'=>1, 'sent'=>2, 'failed'=>3, 'delivered'=>4, 'read'=>5];
        if (!in_array($new,['sent','failed','delivered','read'],true) || empty($status['id'])) {
            return;
        }
        DB::transaction(function () use ($ctx,$status,$priority,$new) {
            $q = $ctx->table('chat_events')->where('direction','out');
            $row = (clone $q)->where('provider_id',$status['id'])->lockForUpdate()->first();
            $callback = $status['biz_opaque_callback_data'] ?? '';
            if (!$row && preg_match('/^fs-(\d+)$/D',$callback,$m)) {
                $row = (clone $q)->where('id',$m[1])->whereNull('provider_id')
                    ->whereIn('status',['processing','review'])->lockForUpdate()->first();
                if ($row && $ctx->table('payers')->where('id',$row->payer_id)->value('phone') !== '+'.($status['recipient_id'] ?? '')) {
                    return;
                }
            }
            if (!$row || ($priority[$row->status] ?? 99) >= $priority[$new]) {
                return;
            }
            $updates = ['status'=>$new,'updated_at'=>now(),'payload'=>null,'provider_id'=>$status['id'],
                'sent_at'=>$row->sent_at ?: now(),'error_code'=>null];
            if ($new === 'delivered' || $new === 'read') {
                $updates['delivered_at'] = $row->delivered_at ?: now();
            }
            if ($new === 'read') {
                $updates['read_at'] = now();
            }
            if ($new === 'failed') {
                $updates['error_code'] = 'meta_'.(int)($status['errors'][0]['code'] ?? 0);
                $ctx->notify('whatsapp','WhatsApp delivery failed for message #'.$row->id.'. Check the manual list.');
            }
            $q->where('id',$row->id)->update($updates);
            $ctx->audit('whatsapp.delivery','chat_event',$row->id,$row->status,$new);
        });
    }

    private function template(Org $ctx, array $value): void
    {
        $state = $value['event'] ?? '';
        $id = (string)($value['message_template_id'] ?? '');
        if (!ctype_digit($id) || !preg_match('/^[A-Z_]{1,32}$/D',$state)) {
            return;
        }
        $q = $ctx->table('chat_templates')->where('meta_id',$id);
        $row = $q->first();
        if ($row && $row->status !== $state) {
            $q->update(['status'=>$state,'updated_at'=>now()]);
            $ctx->audit('whatsapp.template_status','chat_template',$row->id,$row->status,$state);
        }
    }
}
