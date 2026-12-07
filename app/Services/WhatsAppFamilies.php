<?php
namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class WhatsAppFamilies
{
    public function __construct(private WhatsAppCloud $cloud) {}

    private function linkedChildren(object $account)
    {
        $children=DB::table('feesync_guardians as g')->join('students as s','s.student_id','=','g.student_id')
            ->join('users as u','u.id','=','g.user_id')->where('u.feesync_role','parent')->where('g.user_id',$account->user_id)
            ->orderBy('s.full_name')->get(['s.student_id','s.full_name','s.class_section','s.parent_phone']);
        // Both an explicit school guardian link and the registered current number are required.
        return $children->filter(fn ($s)=>FeeRegister::phone($s->parent_phone)===$account->phone);
    }

    private function fees($children)
    {
        return DB::table('fee_invoices as i')->join('students as s','s.student_id','=','i.student_id')
            ->whereIn('i.student_id',$children->pluck('student_id'))->orderBy('i.due_date')->orderBy('i.invoice_id');
    }

    private function menu($children): string
    {
        $rows=$this->fees($children)->whereIn('i.status',['Pending','Verification_Pending','Disputed'])->limit(12)
            ->get(['s.full_name','s.class_section','i.fee_period','i.invoice_id','i.amount_due','i.status']);
        $lines=$rows->map(fn($i)=>"#{$i->invoice_id} · {$i->full_name} ({$i->class_section}), {$i->fee_period}: INR {$i->amount_due} — ".str_replace('_',' ',$i->status));
        return ($lines->isEmpty()?'No open invoices.':$lines->implode("\n"))."\nFull list and receipts: ".rtrim(config('app.url'),'/').'/login';
    }

    public function run(): void
    {
        if (!config('whatsapp.enabled')) {return;}
        Cache::lock('fee-wa-consumer',900)->get(function () {
            DB::table('fee_wa_events')->where('state','processing')->where('updated_at','<',now()->subMinutes(20))->update(['state'=>'review','payload'=>null]);
            DB::table('fee_wa_events')->where('created_at','<',now()->subDays(30))->delete();
            $events=DB::table('fee_wa_events')->where('state','queued')->orderBy('id')->limit(15)->get();
            foreach ($events as $event) {
                $row=DB::table('fee_wa_events')->where('id',$event->id);
                if (!(clone $row)->where('state','queued')->update(['state'=>'processing','updated_at'=>now()])) {continue;}
                try {
                    $this->inbound($event->phone,decrypt($event->payload));
                    $row->update(['state'=>'done','payload'=>null,'updated_at'=>now()]);
                } catch (Throwable $e) {
                    $row->update(['state'=>'review','payload'=>null,'updated_at'=>now()]);
                    Log::warning('WhatsApp inbound needs review.',['event'=>$event->id,'type'=>get_class($e)]);
                }
            }
            $this->outbound();
        });
    }

    public function inbound(string $phone,array $msg): void
    {
        $q=DB::table('fee_wa_accounts')->where('phone',$phone);
        $account=(clone $q)->first();
        if (!$account || time()-$msg['timestamp']>=23*3600) {return;}
        $text=trim($msg['text']);
        if (strtoupper($text)==='STOP') {$q->delete();return;}
        $children=$this->linkedChildren($account);
        if ($children->isEmpty()) {return;}
        if (!$account->verified_at) {
            if (preg_match('/\ALINK\s+([A-Z0-9]{12})\z/i',$text,$m) && $account->challenge && hash_equals($account->challenge,hash('sha256',strtoupper($m[1])))) {
                $changed=$q->where('challenge',$account->challenge)->where('expires_at','>',now())->update(['verified_at'=>now(),'challenge'=>null,'expires_at'=>null]);
                if ($changed) {$this->cloud->text($phone,"Your parent account is connected. Send FEES or MESSAGES.\n".$this->menu($children));}
            }
            return;
        }
        if ($msg['timestamp']<\Illuminate\Support\Carbon::parse($account->verified_at)->timestamp) {return;}
        try {
            if (($msg['type']??'text') !== 'text') {
                $this->cloud->text($phone,'Choose the screenshot in the signed-in school portal: '.rtrim(config('app.url'),'/').'/family/report');return;
            }
            if (strtoupper($text)==='MESSAGES') {
                $schoolNotices=DB::table('feesync_messages')->where('user_id',$account->user_id)->whereNull('read_at')->where('event_key','like','notice-%')
                    ->orderByDesc('id')->limit(5)->get();
                $lines=$schoolNotices->map(fn($n)=>$n->subject.': '.mb_substr($n->body,0,350))->implode("\n");
                $this->cloud->text($phone,($lines ?: 'No unread school announcements.')."\n".$this->menu($children));return;
            }
            $this->cloud->text($phone,$this->menu($children)."\nReport a payment: ".rtrim(config('app.url'),'/').'/family/report');
        } catch (DomainException $e) {$this->cloud->text($phone,$e->getMessage());}
    }

    private function outbound(): void
    {
        $rows=DB::table('feesync_messages as m')->join('fee_wa_accounts as w','w.user_id','=','m.user_id')
            ->whereNotNull('w.verified_at')->whereColumn('m.created_at','>=','w.verified_at')->where('m.wa_state','pending')
            ->orderBy('m.id')->limit(30)->get(['m.*','w.phone']);
        foreach ($rows as $row) {
            $account=DB::table('fee_wa_accounts')->where('user_id',$row->user_id)->where('phone',$row->phone)->whereNotNull('verified_at')->first();
            $children=$account?$this->linkedChildren($account):collect();
            $query=DB::table('feesync_messages')->where('id',$row->id);
            if ($children->isEmpty()) {$query->update(['wa_state'=>'skipped']);continue;}
            $components=[]; $template=config('whatsapp.notice');
            if ($row->invoice_id) {
                $invoice=$this->fees($children)->where('invoice_id',$row->invoice_id)->where('status','Pending')->first();
                if (!$invoice || ($invoice->collection_id && DB::table('fee_collections')->where('id',$invoice->collection_id)->value('state')==='Closed') || (!str_starts_with($row->event_key,'issued-') && !str_ends_with($row->event_key,now('Asia/Kolkata')->toDateString()))) {$query->update(['wa_state'=>'skipped']);continue;}
                $values=[rtrim(config('app.url'),'/').'/family/report/'.$invoice->invoice_id];
                if (config('whatsapp.fee_link_template')) {
                    $template=config('whatsapp.fee_link_template');$values=[$invoice->full_name,$invoice->fee_period,$invoice->amount_due,$invoice->due_date,$values[0]];
                }
            } else {
                if (str_starts_with($row->event_key,'receipt-') && !$this->fees($children)->where('invoice_id',substr($row->event_key,8))->exists()) {
                    $query->update(['wa_state'=>'skipped']);continue;
                }
                // The notice template points to authenticated content. It carries no arbitrary broadcast text.
                $values=[rtrim(config('app.url'),'/').'/login'];
            }
            if (!$template) {$query->update(['wa_state'=>'setup']);continue;}
            $components[]=['type'=>'body','parameters'=>array_map(fn($v)=>['type'=>'text','text'=>preg_replace('/\s+/u',' ',trim($v))],$values)];
            if (!(clone $query)->where('wa_state','pending')->update(['wa_state'=>'sending'])) {continue;}
            try {
                $this->cloud->send($row->phone,['type'=>'template','template'=>['name'=>$template,'language'=>['code'=>config('whatsapp.locale')],'components'=>$components]]);
                $query->update(['wa_state'=>'accepted']);
            } catch (Throwable $e) {
                $query->update(['wa_state'=>'review']);
                Log::warning('WhatsApp template acceptance unconfirmed.',['message'=>$row->id]);
            }
        }
    }
}
