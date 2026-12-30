<?php

namespace App\Platform;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Ledger
{
    private function guard(bool $ok,string $error): void
    {
        if (!$ok) throw ValidationException::withMessages(['payment'=>$error]);
    }

    private function lock(Org $ctx): void
    {
        $org=DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->firstOrFail();
        $this->guard(in_array($org->status,['setup','pilot','live'],true),'This workspace is paused.');
    }

    private function ref(?string $s): string
    {
        $s=preg_replace('/[^A-Z0-9]/','',strtoupper($s??''));
        $this->guard(strlen($s)<=100,'Reference is too long.');
        return $s;
    }

    private function money(string $amount): int
    {
        $this->guard((bool)preg_match('/^\d{1,12}(\.\d{1,2})?$/D',$amount),'Enter a positive amount with at most two decimals.');
        [$whole,$frac]=array_pad(explode('.',$amount),2,'');
        $v=100*(int)$whole+(int)str_pad($frac,2,'0');
        $this->guard($v>0,'Amount must be positive.');
        return $v;
    }

    public function submit(Org $ctx,int $chargeId,int $payerId,array $data,string $via,string $requestKey): object
    {
        $ctx->allow('payer','system','admin','accountant','staff');
        abort_if($ctx->role==='payer' && $ctx->payerId!==$payerId,403);
        return DB::transaction(function() use($ctx,$chargeId,$payerId,$data,$via,$requestKey) {
            $this->lock($ctx);
            $charge=$ctx->table('charges')->where('id',$chargeId)->where('kind','standard')->whereNull('legacy_invoice_id')->firstOrFail();
            abort_unless($ctx->table('unit_payers')->where(['unit_id'=>$charge->unit_id,'payer_id'=>$payerId])->exists(),404);
            $key=hash('sha256',"$via/$payerId/$requestKey");
            if ($prior=$ctx->table('payment_reports')->where('request_key',$key)->first()) {
                $this->guard($prior->charge_id===$chargeId,'This request was already linked to another account.');
                return $prior;
            }
            $ref=$this->ref($data['ref']??null);
            if ($ref && ($prior=$ctx->table('payment_reports')->where(['reported_ref'=>$ref,'payer_id'=>$payerId,'charge_id'=>$chargeId])
                    ->where('status','!=','rejected')->first())) return $prior;
            $this->guard(!in_array($charge->status,['waived','paid']),'This balance is closed.');
            if (isset($data['amount'])) $this->money((string)$data['amount']);
            $others=$ctx->table('payment_reports')->where('reported_ref',$ref)->where('charge_id','!=',$chargeId)->where('status','!=','rejected');
            $conflict=$ref && ((clone $others)->exists() || $ctx->table('receipts')->where('reference',$ref)->exists());
            if ($conflict) {
                foreach ($others->where('status','!=','verified')->get() as $other) {
                    $ctx->table('payment_reports')->where('id',$other->id)->update(['status'=>'conflict','updated_at'=>now()]);
                    $ctx->audit('payment.conflict','payment_report',$other->id,$other->status,'conflict');
                }
                $ctx->notify('conflict','A reference has competing claims. Hold all open claims until reviewed.');
            }
            $status=$conflict?'conflict':'submitted';
            $id=$ctx->table('payment_reports')->insertGetId(['org_id'=>$ctx->id,'charge_id'=>$chargeId,'unit_id'=>$charge->unit_id,
                'payer_id'=>$payerId,'request_key'=>$key,'reported_amount'=>$data['amount']??null,'reported_ref'=>$ref?:null,
                'reported_date'=>$data['date']??null,'ocr_json'=>json_encode($data['ocr']??[],JSON_THROW_ON_ERROR),
                'status'=>$status,'submitted_via'=>$via,'created_at'=>now(),'updated_at'=>now()]);
            $ctx->audit('payment.submitted','payment_report',$id,null,compact('status','via','chargeId'));
            $ctx->notify('submitted',"Report #$id received for review.",$payerId);
            return $ctx->table('payment_reports')->find($id);
        },3);
    }

    public function confirm(Org $ctx,int $reportId,string $reference,string $amount,string $mode='ADMIN',?int $lineId=null,?float $score=null,?string $notes=null): object
    {
        $ctx->allow('admin','accountant','system');
        return DB::transaction(function() use($ctx,$reportId,$reference,$amount,$mode,$lineId,$score,$notes) {
            $this->lock($ctx);
            $ref=$this->ref($reference); $value=$this->money($amount);
            $this->guard($ref!=='','Enter the verified bank reference.');
            $report=$ctx->table('payment_reports')->where('id',$reportId)->lockForUpdate()->firstOrFail();
            if ($prior=$ctx->table('receipts')->where('payment_report_id',$reportId)->first()) {
                $this->guard($prior->reference===$ref && $value===$this->money((string)$prior->amount),'Receipt already issued with different details.');
                return $prior;
            }
            $this->guard($mode==='ADMIN' || ($mode==='BANK_MATCH' && $lineId && $ctx->org->verification_mode==='BANK_MATCH'),'Bank matching is disabled.');
            $this->guard(in_array($report->status,['submitted','under_review','escalated']) ||
                ($report->status==='conflict' && $ctx->role!=='system' && str_starts_with((string)$notes,'Accountant override: ')),
                'Resolve conflicting claims first. Closed reports cannot be approved.');
            $charge=$ctx->table('charges')->where('id',$report->charge_id)->whereNull('legacy_invoice_id')
                ->where('kind','standard')->lockForUpdate()->firstOrFail();
            $paid=(int)round($charge->paid_amount*100)+$value;
            $total=$this->money((string)$charge->amount);
            $this->guard(!in_array($charge->status,['paid','waived']) && $paid<=$total,'Payment exceeds the remaining balance.');
            $this->guard(!$ctx->table('receipts')->where('reference',$ref)->exists(),'Reference already settled.');
            $status=$paid===$total?'paid':'partial';
            $ctx->table('charges')->where('id',$charge->id)->update(['paid_amount'=>$paid/100,'status'=>$status,'updated_at'=>now()]);
            $ctx->table('payment_reports')->where('id',$reportId)->update(['status'=>'verified','reviewed_by'=>$ctx->userId,'reviewed_at'=>now(),'updated_at'=>now()]);
            $ctx->table('verifications')->insert(['org_id'=>$ctx->id,'payment_report_id'=>$reportId,'mode'=>$mode,
                'matched_statement_line_id'=>$lineId,'confidence_score'=>$score,'decision'=>'confirmed','decided_by'=>$ctx->userId,
                'decided_at'=>now(),'notes'=>$notes,'created_at'=>now()]);
            $number=1+(int)$ctx->table('receipts')->max('receipt_number');
            $snapshot=['org'=>$ctx->org->name,'title'=>$charge->title,'unit'=>$ctx->table('billable_units')->where('id',$charge->unit_id)->value('name'),
                'balance'=>($total-$paid)/100,'unit_label'=>$ctx->label('unit'),'charge_label'=>$ctx->label('charge')];
            $id=$ctx->table('receipts')->insertGetId(['org_id'=>$ctx->id,'charge_id'=>$charge->id,'payment_report_id'=>$reportId,
                'receipt_number'=>$number,'amount'=>$value/100,'reference'=>$ref,'issued_at'=>now(),'created_at'=>now(),'snapshot_json'=>json_encode($snapshot)]);
            $ctx->audit('payment.confirmed','payment_report',$reportId,$report->status,['receipt_id'=>$id,'mode'=>$mode,'amount'=>$amount,'line'=>$lineId]);
            $ctx->audit('charge.payment','charge',$charge->id,[$charge->status,$charge->paid_amount],[$status,$paid/100]);
            $ctx->notify('verified',"Payment verified. Receipt #$number is ready.",$report->payer_id);
            if (($ctx->options('channels')['whatsapp']??false) && !$ctx->org->is_demo) app(ChatService::class)->receipt($ctx,$id);
            return $ctx->table('receipts')->find($id);
        },3);
    }

    public function reject(Org $ctx,int $reportId,string $reason,?int $lineId=null,?float $score=null): void
    {
        $ctx->allow('accountant','admin');
        DB::transaction(function() use($ctx,$reportId,$reason,$lineId,$score) {
            $this->lock($ctx);
            $r=$ctx->table('payment_reports')->where('id',$reportId)->lockForUpdate()->firstOrFail();
            if ($r->status==='rejected') return;
            $this->guard($r->status!=='verified' && trim($reason)!=='','A verified payment cannot be rejected. Other rejections require a reason.');
            $ctx->table('charges')->where('id',$r->charge_id)->whereNull('legacy_invoice_id')->firstOrFail();
            $ctx->table('payment_reports')->where('id',$reportId)->update(['status'=>'rejected','reviewed_by'=>$ctx->userId,'reviewed_at'=>now(),'rejection_reason'=>$reason,'updated_at'=>now()]);
            $ctx->table('verifications')->insert(['org_id'=>$ctx->id,'payment_report_id'=>$reportId,'mode'=>$lineId?'BANK_MATCH':'ADMIN',
                'matched_statement_line_id'=>$lineId,'confidence_score'=>$score,'decision'=>'rejected','decided_by'=>$ctx->userId,'decided_at'=>now(),'notes'=>$reason,'created_at'=>now()]);
            $ctx->audit('payment.rejected','payment_report',$reportId,$r->status,'rejected');
            $ctx->notify('rejected',"Report #$reportId declined. ".$reason,$r->payer_id);
        });
    }

    public function pdf(Org $ctx,int $receiptId): string
    {
        $r=$ctx->table('receipts')->where('id',$receiptId)->firstOrFail();
        if ($ctx->role==='payer') abort_unless($ctx->table('payment_reports')->where(['id'=>$r->payment_report_id,'payer_id'=>$ctx->payerId])->exists(),404);
        $s=json_decode($r->snapshot_json,true);
        $pdf=new Dompdf(new Options(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'defaultFont'=>'DejaVu Sans']));
        $pdf->loadHtml(view('platform.receipt',compact('r','s'))->render(),'UTF-8');
        $pdf->setPaper('A5'); $pdf->render();
        return $pdf->output();
    }
}
