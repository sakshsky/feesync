<?php
namespace App\Http\Controllers;

use App\Services\CaseLedger;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FeeReports
{
    private function dates(Request $r, $query): void
    {
        $r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d']);
        if ($r->filled('from') && $r->filled('to') && $r->input('from')>$r->input('to')) {CaseLedger::fail('Start date must precede the end date.');}
        if ($r->filled('from')) {$query->where('i.due_date','>=',$r->input('from'));}
        if ($r->filled('to')) {$query->where('i.due_date','<=',$r->input('to'));}
    }

    public function csv(Request $r)
    {
        $v=$r->validate(['collection'=>'nullable|integer|min:1','status'=>'nullable|in:All,Paid,Awaiting confirmation,Unpaid,Overdue']);
        $status=$v['status']??'All';
        // The paid case takes precedence. Otherwise use one latest active report per fee.
        $latest=DB::table('fee_cases')->whereNotIn('state',['Duplicate','Paid'])->selectRaw('invoice_id, MAX(id) AS last_id')->groupBy('invoice_id');
        $q=DB::table('fee_invoices as i')->join('students as s','s.student_id','=','i.student_id')
            ->leftJoin('fee_collections as k','k.id','=','i.collection_id')
            ->leftJoin('fee_receipts as p','p.invoice_id','=','i.invoice_id')->leftJoin('users as u','u.id','=','p.confirmed_by')
            ->leftJoinSub($latest,'l','l.invoice_id','=','i.invoice_id')
            ->leftJoin('fee_cases as c',fn($join)=>$join->on('c.id','=',DB::raw('COALESCE(p.case_id,l.last_id)')));
        $this->dates($r,$q);
        if(!empty($v['collection'])) {$q->where('i.collection_id',$v['collection']);}
        if($status==='Paid') {$q->where('i.status','Paid');}
        if($status==='Awaiting confirmation') {$q->where('i.status','Verification_Pending');}
        if(in_array($status,['Unpaid','Overdue'])) {$q->where('i.status','Pending');}
        if($status==='Overdue') {$q->where('i.due_date','<',now('Asia/Kolkata')->toDateString());}
        $q->select(['i.invoice_id','s.student_id','s.full_name','s.class_section','i.fee_period','i.due_date','i.status','i.amount_due',
            'c.amount_inr','p.amount as confirmed','c.transaction_reference','p.utr','c.printed_date','c.printed_time','c.created_at as reported',
            'c.payee','p.paid_on','u.email','p.created_at as approved','p.invoice_id as receipt','k.id as collection_id'])->orderBy('i.invoice_id');
        return response()->streamDownload(function () use ($q) {
            $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");
            $header=['Invoice','Student ID','Student','Class','Purpose','Fee due date','Status','Assessed INR','Reported INR','Confirmed INR','Reported reference','Verified reference','Printed date','Printed time','Report received (UTC)','Printed payee','Bank date','Approved by','Approved at (UTC)','Receipt','Collection ID','Exported at (UTC)'];
            fputcsv($out,$header,',','"','');$stamp=now('UTC')->toIso8601String();
            foreach($q->cursor() as $row) {
                if ($row->receipt) {$row->receipt='REC-'.$row->receipt;}
                $line=array_values((array)$row);$line[]=$stamp;
                $line=array_map(fn($v)=>preg_match('/^\s*[=+@\-]/u',(string)$v)?"'".$v:$v,$line);
                fputcsv($out,$line,',','"','');
            }
            fclose($out);
        },'feesync-student-fees.csv',['Content-Type'=>'text/csv; charset=utf-8','Cache-Control'=>'private, no-store']);
    }

    public function deposits(Request $r)
    {
        $q=DB::table('fee_cases as c')->leftJoin('fee_invoices as i','i.invoice_id','=','c.invoice_id')
            ->leftJoin('students as s','s.student_id','=','i.student_id')->leftJoin('fee_receipts as p','p.case_id','=','c.id')
            ->leftJoin('users as u','u.id','=','p.confirmed_by')->orderBy('c.id')
            ->select(['c.id','c.state','s.full_name','s.student_id','i.invoice_id','i.collection_id','i.fee_period','c.account_code',
                'c.amount_inr','c.transaction_reference','c.printed_date','c.printed_time','c.payee','c.created_at','c.flag',
                'c.linked_case_id','p.amount','p.utr','p.paid_on','u.email','p.created_at as confirmed_at']);
        return response()->streamDownload(function()use($q){
            $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,['Case','State','Child','Student ID','Fee ID','Collection','Purpose','Receiving account','Reported INR','Reported reference','Printed date','Printed time','Printed payee','Submitted UTC','Review flag','Linked case','Confirmed INR','Verified reference','Bank date','Reviewer','Confirmed UTC'],',','"','');
            foreach($q->cursor() as $row){
                $values=array_map(fn($v)=>preg_match('/^\s*[=+@\-]/u',(string)$v)?"'".$v:$v,array_values((array)$row));
                fputcsv($out,$values,',','"','');
            }fclose($out);
        },'feesync-deposit-register.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }

    public function statement(Request $r)
    {
        $v=$r->validate(['child'=>'nullable|string|max:30']);$q=CaseLedger::feesFor($r->user()->id);
        if(!empty($v['child'])){
            abort_unless(DB::table('feesync_guardians')->where('user_id',$r->user()->id)->where('student_id',$v['child'])->exists(),404);
            $q->where('i.student_id',$v['child']);
        }
        $this->dates($r,$q);
        $rows=$q->orderBy('s.full_name')->orderBy('i.due_date')->get(['i.*','s.full_name','s.class_section']);
        $charged=$rows->sum(fn($i)=>(int)round($i->amount_due*100));
        $paid=$rows->where('status','Paid')->sum(fn($i)=>(int)round($i->amount_due*100));
        $review=$rows->where('status','Verification_Pending')->sum(fn($i)=>(int)round($i->amount_due*100));
        $pdf=new Dompdf(new Options(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'defaultFont'=>'DejaVu Sans']));
        $pdf->loadHtml(view('collections.statement',compact('rows','charged','paid','review'))->render(),'UTF-8');$pdf->render();
        return response($pdf->output(),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="FeeSync-fee-statement.pdf"','Cache-Control'=>'private, no-store']);
    }
}
