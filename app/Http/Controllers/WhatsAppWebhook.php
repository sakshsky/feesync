<?php
namespace App\Http\Controllers;

use App\Services\FeeRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WhatsAppWebhook
{
    public function verify(Request $r)
    {
        abort_unless(config('whatsapp.enabled') && config('whatsapp.verify') && $r->query('hub_mode')==='subscribe'
            && hash_equals(config('whatsapp.verify'),(string)$r->query('hub_verify_token')),403);
        return response((string)$r->query('hub_challenge'),200,['Content-Type'=>'text/plain']);
    }

    public function receive(Request $r)
    {
        abort_unless(config('whatsapp.enabled') && config('whatsapp.secret'),404);
        abort_unless(hash_equals('sha256='.hash_hmac('sha256',$r->getContent(),config('whatsapp.secret')),(string)$r->header('X-Hub-Signature-256')),403);
        foreach ($r->input('entry',[]) as $entry) {
            foreach ($entry['changes']??[] as $change) {
                $v=$change['value']??[];
                if (($change['field']??null)!=='messages' || (string)($v['metadata']['phone_number_id']??'')!==(string)config('whatsapp.number')) {continue;}
                foreach ($v['messages']??[] as $msg) {
                    $phone=$msg['from']??''; $id=$msg['id']??''; $type=$msg['type']??'';
                    if (!preg_match('/\A[1-9]\d{7,14}\z/',$phone) || !is_string($id) || $id==='' || !in_array($type,['text','image','document'],true)) {continue;}
                    // Unregistered senders produce neither a lookup response nor a stored event.
                    if (!DB::table('fee_wa_accounts')->where('phone',$phone)->exists()) {continue;}
                    $payload=['type'=>$type,'text'=>$type==='text'?mb_substr((string)($msg['text']['body']??''),0,1000):'', 'timestamp'=>(int)($msg['timestamp']??time())];
                    DB::table('fee_wa_events')->insertOrIgnore(['event_key'=>hash('sha256',$id),'phone'=>$phone,
                        'payload'=>encrypt($payload),'created_at'=>now(),'updated_at'=>now()]);
                }
            }
        }
        return response('OK');
    }

    public function enroll(Request $r)
    {
        abort_unless(config('whatsapp.enabled') && $r->user()->feesync_role==='parent',403);
        $r->validate(['phone'=>'required|string|max:20','consent'=>'accepted']);
        $phone=FeeRegister::phone($r->phone);
        $links=DB::table('feesync_guardians as g')->join('students as s','s.student_id','=','g.student_id')
            ->where('g.user_id',$r->user()->id)->pluck('s.parent_phone')->map(FeeRegister::phone(...));
        abort_unless(preg_match('/\A[1-9]\d{7,14}\z/',$phone) && $links->containsStrict($phone),422);
        $token=strtoupper(Str::random(12));
        try {
            DB::transaction(function () use ($r,$phone,$token) {
                $q=DB::table('fee_wa_accounts')->where('user_id',$r->user()->id);
                $values=['phone'=>$phone,'challenge'=>hash('sha256',$token),'expires_at'=>now()->addMinutes(15),'verified_at'=>null,
                    'media_id'=>null,'media_at'=>null,'draft_utr'=>null,'draft_amount'=>null];
                if ((clone $q)->lockForUpdate()->first()) {$q->update($values);}
                else {DB::table('fee_wa_accounts')->insert($values+['user_id'=>$r->user()->id]);}
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {return back()->withErrors(['phone'=>'This number is already linked. Contact the school.']);}
        return back()->with('wa_code','LINK '.$token);
    }

    public function disconnect(Request $r)
    {
        abort_unless($r->user()->feesync_role==='parent',403);
        DB::table('fee_wa_accounts')->where('user_id',$r->user()->id)->delete();
        return back()->with('status','WhatsApp disconnected.');
    }
}
