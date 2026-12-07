<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CaseLedger
{
    public static function feesFor(int $parent)
    {
        return DB::table('fee_invoices as i')->join('students as s','s.student_id','=','i.student_id')
            ->join('feesync_guardians as g','g.student_id','=','s.student_id')->where('g.user_id',$parent);
    }

    public static function event(int $case, ?int $actor, string $action, array $data=[]): void
    {
        DB::table('fee_case_events')->insert(['case_id'=>$case,'actor_id'=>$actor,'action'=>$action,
            'detail'=>json_encode($data,JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['payment'=>$message]);
    }

    private function lockAccount(string $code): void
    {
        DB::table('fee_account_locks')->insertOrIgnore(['account_code'=>$code]);
        DB::table('fee_account_locks')->where('account_code',$code)->lockForUpdate()->firstOrFail();
    }

    public function submit(int $parent, array $data): object
    {
        return DB::transaction(function () use ($parent,$data) {
            $invoice = empty($data['fee_id']) ? null : self::feesFor($parent)->where('i.invoice_id',$data['fee_id'])
                ->firstOrFail(['i.*']);
            $account = $invoice?->collection_id ? DB::table('fee_collections')->where('id',$invoice->collection_id)->value('account_code') : config('fees.account');
            $this->lockAccount($account);
            $old = DB::table('fee_cases')->where('report_id',$data['report_id'])->lockForUpdate()->first();
            if ($old) {
                abort_unless((int)$old->parent_id===$parent,404);
                if ($invoice && (int)$old->invoice_id!==(int)$invoice->invoice_id) { self::fail('This report was already submitted for another fee.'); }
                return $old;
            }
            if ($invoice && isset($data['child_id']) && $data['child_id']!==$invoice->student_id) { self::fail('Choose the fee for the correct child.'); }
            if (!$invoice && !self::feesFor($parent)->whereIn('i.status',['Pending','Verification_Pending'])->exists()) {self::fail('There are no open family fees.');}
            $fields=['amount_inr','transaction_reference','printed_date','printed_time','payee_if_visible'];
            $confidence=$data['field_confidences'] ?? [];
            $values=[]; $review=false;
            foreach ($fields as $field) {
                $score=$confidence[$field]??null;
                $value=$data[$field]??null;
                $values[$field]=$score===null || $score<config('fees.low') ? null : $value;
                if ($value!==null && ($score===null || $score<config('fees.high'))) {$review=true;}
            }
            $id=DB::table('fee_cases')->insertGetId([
                'report_id'=>$data['report_id'],'parent_id'=>$parent,'invoice_id'=>$invoice?->invoice_id,'account_code'=>$account,
                'amount_inr'=>$values['amount_inr'],'transaction_reference'=>$values['transaction_reference'],
                'printed_date'=>$values['printed_date'],'printed_time'=>$values['printed_time'],'payee'=>$values['payee_if_visible'],
                'confidence'=>json_encode($confidence,JSON_THROW_ON_ERROR),'state'=>'Unattributed','flag'=>$review?'Check suggested fields':null,
                'follow_up_at'=>now()->addDay(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            self::event($id,$parent,'Report received',['fields'=>$values,'fee_id'=>$invoice?->invoice_id]);
            if ($invoice) {$this->classify($id,$invoice,$parent);}
            return DB::table('fee_cases')->find($id);
        },3);
    }

    public function replaceReport(int $id,int $parent,array $data): void
    {
        DB::transaction(function()use($id,$parent,$data){
            $account=DB::table('fee_cases')->where('id',$id)->where('parent_id',$parent)->value('account_code');
            abort_unless($account,404);$this->lockAccount($account);
            $case=DB::table('fee_cases')->where('id',$id)->where('parent_id',$parent)->lockForUpdate()->firstOrFail();
            $invoice=$case->invoice_id ? self::feesFor($parent)->where('i.invoice_id',$case->invoice_id)->firstOrFail(['i.*']) : null;
            if (DB::table('fee_case_events')->where('case_id',$id)->where('action','Replacement read')
                ->where('detail->report_id',$data['report_id'])->lockForUpdate()->first()) {return;}
            abort_if(in_array($case->state,['Paid','Duplicate']),409);
            if (!empty($data['fee_id']) && (int)$data['fee_id']!==(int)$case->invoice_id) {self::fail('Use the fee associated with this case.');}
            $scores=$data['field_confidences']??[];
            $updates=[];
            foreach(['amount_inr','transaction_reference','printed_date','printed_time','payee_if_visible'] as $field) {
                $updates[$field==='payee_if_visible'?'payee':$field]=($scores[$field]??-1)>=config('fees.low') ? ($data[$field]??null) : null;
            }
            DB::table('fee_cases')->where('id',$id)->update($updates+['confidence'=>json_encode($scores,JSON_THROW_ON_ERROR),'state'=>'Unattributed',
                'flag'=>'Replacement details need review','question'=>null,'escalated_at'=>null,'follow_up_at'=>now()->addDay(),'updated_at'=>now()]);
            self::event($id,$parent,'Replacement read',['report_id'=>$data['report_id'],'reason'=>'Family supplied a replacement','extracted'=>$updates]);
            if ($invoice) {$this->classify($id,$invoice,$parent);}
        },3);
    }

    public function choose(int $id, int $parent, int $invoiceId, ?int $actor=null): void
    {
        DB::transaction(function () use ($id,$parent,$invoiceId,$actor) {
            $account=DB::table('fee_cases')->where('id',$id)->where('parent_id',$parent)->value('account_code');
            abort_unless($account,404); $this->lockAccount($account);
            $case=DB::table('fee_cases')->where('id',$id)->lockForUpdate()->firstOrFail();
            $invoice=self::feesFor($parent)->where('i.invoice_id',$invoiceId)->firstOrFail(['i.*']);
            if ($case->invoice_id) {
                if ((int)$case->invoice_id!==$invoiceId) {self::fail('This case already has a fee.');}
                return;
            }
            $target=$invoice->collection_id ? DB::table('fee_collections')->where('id',$invoice->collection_id)->value('account_code') : config('fees.account');
            if ($target!==$account) {$this->lockAccount($target);}
            DB::table('fee_cases')->where('id',$id)->update(['invoice_id'=>$invoiceId,'account_code'=>$target]);
            self::event($id,$actor ?? $parent,'Fee selected',['child_id'=>$invoice->student_id,'fee_id'=>$invoiceId]);
            $this->classify($id,$invoice,$parent);
        },3);
    }

    private function classify(int $id, object $selection, int $parent): void
    {
        $invoice=DB::table('fee_invoices')->where('invoice_id',$selection->invoice_id)->lockForUpdate()->firstOrFail();
        $case=DB::table('fee_cases')->find($id);
        $state='Review'; $flag=$case->flag; $link=null;
        if ($case->transaction_reference) {
            $others=DB::table('fee_cases')->where('account_code',$case->account_code)->where('transaction_reference',$case->transaction_reference)
                ->where('id','<>',$id)->where('state','<>','Duplicate')->orderBy('id');
            $repeat=(clone $others)->where('parent_id',$parent)->where('invoice_id',$invoice->invoice_id)->where('amount_inr',$case->amount_inr)->lockForUpdate()->first();
            if ($repeat && $case->amount_inr!==null) {
                $state='Duplicate'; $link=$repeat->id; $flag='Repeat of existing report';
            } elseif ((clone $others)->lockForUpdate()->first() || DB::table('fee_receipts')->where('account_code',$case->account_code)->where('utr',$case->transaction_reference)->exists()) {
                $state='Conflict'; $flag='Reference appears on another report';
                (clone $others)->whereIn('state',['Review','Query','Missing reference'])->update(['state'=>'Conflict','flag'=>$flag,'updated_at'=>now()]);
            }
        } else {
            $state='Missing reference'; $flag='Office to identify bank credit';
            if ($case->printed_date && $case->amount_inr && DB::table('fee_cases')->where('id','<>',$id)->where('invoice_id',$invoice->invoice_id)
                ->where('printed_date',$case->printed_date)->where('amount_inr',$case->amount_inr)->exists()) {$flag='Possible repeat; verify bank credit';}
        }
        if ($state!=='Duplicate' && $invoice->status==='Paid') {$state='Conflict';$flag='Fee already paid';}
        if ($state==='Review' && $case->amount_inr!==$invoice->amount_due) {$flag='Check transfer amount';}
        $expected=config('fees.payee');
        if ($state==='Review' && $expected && $case->payee && strcasecmp(trim($expected),trim($case->payee))!==0) {$flag='Check receiving payee';}
        DB::table('fee_cases')->where('id',$id)->update(['state'=>$state,'flag'=>$flag,'linked_case_id'=>$link,
            'follow_up_at'=>$state==='Missing reference'?now()->addDay():null,'updated_at'=>now()]);
        if ($state!=='Duplicate' && $invoice->status==='Pending') {
            DB::table('fee_invoices')->where('invoice_id',$invoice->invoice_id)->update(['status'=>'Verification_Pending','updated_at'=>now()]);
        }
        self::event($id,$parent,'Routed',['state'=>$state,'linked_case_id'=>$link]);
    }

    public function approve(int $id, int $staff, array $verified): void
    {
        DB::transaction(function () use ($id,$staff,$verified) {
            $account=DB::table('fee_cases')->where('id',$id)->value('account_code'); abort_unless($account,404);
            $this->lockAccount($account);
            $case=DB::table('fee_cases')->where('id',$id)->lockForUpdate()->firstOrFail();
            if ($case->state==='Paid') {return;}
            if (!$case->invoice_id || $case->state==='Duplicate') {self::fail('Choose a family fee before settling an open case.');}
            $inv=DB::table('fee_invoices')->where('invoice_id',$case->invoice_id)->lockForUpdate()->firstOrFail();
            $utr=$verified['reference']; $amount=number_format((float)$verified['amount'],2,'.','');
            if ($inv->status!=='Verification_Pending' || $amount!==$inv->amount_due) {self::fail('The verified bank amount must equal the open fee.');}
            if (DB::table('fee_receipts')->where('account_code',$account)->where('utr',$utr)->lockForUpdate()->first()) {self::fail('This bank credit already has a receipt. Resolve this report as a duplicate.');}
            $other=DB::table('fee_cases')->where('id','<>',$id)->where('account_code',$account)->where('transaction_reference',$utr)->whereNotIn('state',['Duplicate','Paid'])->lockForUpdate()->first();
            if (($other || $case->state==='Conflict' || $case->transaction_reference!==$utr || $case->amount_inr!==$amount || $case->flag==='Check receiving payee') && empty($verified['reason'])) {
                self::fail('Record how the bank entry identifies this fee and explains the difference.');
            }
            $student=DB::table('students')->where('student_id',$inv->student_id)->firstOrFail();
            $school=DB::table('school_settings')->orderBy('id')->value('school_name')??'School';
            DB::table('fee_receipts')->insert(['invoice_id'=>$inv->invoice_id,'case_id'=>$id,'account_code'=>$account,'bank_txn_id'=>null,
                'confirmed_by'=>$staff,'amount'=>$amount,'student_name'=>$student->full_name,'student_code'=>$student->student_id,
                'school_name'=>$school,'fee_period'=>$inv->fee_period,'utr'=>$utr,'paid_on'=>$verified['bank_date'],'created_at'=>now()]);
            DB::table('fee_invoices')->where('invoice_id',$inv->invoice_id)->update(['status'=>'Paid','receipt_url'=>'/receipts/'.$inv->invoice_id,'updated_at'=>now()]);
            DB::table('fee_cases')->where('id',$id)->update(['state'=>'Paid','follow_up_at'=>null,'updated_at'=>now()]);
            self::event($id,$staff,'Bank credit confirmed',$verified);
            DB::statement("INSERT INTO feesync_messages (user_id,event_key,subject,body,mail_status,available_at,created_at,updated_at)
                SELECT g.user_id, ?, 'School confirmed your fee payment', ?, ?, NOW(), NOW(), NOW() FROM feesync_guardians g JOIN users u ON u.id=g.user_id
                WHERE g.student_id=? AND u.feesync_role='parent' ON DUPLICATE KEY UPDATE id=feesync_messages.id",
                ['receipt-'.$inv->invoice_id,$student->full_name.' · '.$inv->fee_period.' · INR '.$amount.'. Your receipt is ready in the fee book.',
                app(FamilyMessages::class)->emailEnabled()?'queued':'portal',$inv->student_id]);
        },3);
    }

    public function duplicate(int $id, int $target, int $staff, string $reason): void
    {
        DB::transaction(function () use ($id,$target,$staff,$reason) {
            $account=DB::table('fee_cases')->where('id',$id)->value('account_code'); abort_unless($account,404); $this->lockAccount($account);
            $c=DB::table('fee_cases')->where('id',$id)->lockForUpdate()->firstOrFail();
            if ($c->state==='Duplicate' && (int)$c->linked_case_id===$target) {return;}
            $receipt=DB::table('fee_receipts')->where('case_id',$target)->where('account_code',$account)->first();
            if (!$receipt || in_array($c->state,['Paid','Duplicate']) || $id===$target || ($c->transaction_reference && $c->transaction_reference!==$receipt->utr)) {
                self::fail('Link an open duplicate to the settled case for the same bank credit.');
            }
            DB::table('fee_cases')->where('id',$id)->update(['state'=>'Duplicate','linked_case_id'=>$target,'follow_up_at'=>null,'updated_at'=>now()]);
            self::event($id,$staff,'Duplicate resolved',['linked_case_id'=>$target,'reason'=>$reason]);
            if ($c->invoice_id && !DB::table('fee_cases')->where('invoice_id',$c->invoice_id)->whereNotIn('state',['Paid','Duplicate'])->exists()) {
                DB::table('fee_invoices')->where('invoice_id',$c->invoice_id)->where('status','Verification_Pending')->update(['status'=>'Pending','updated_at'=>now()]);
            }
        },3);
    }
}
