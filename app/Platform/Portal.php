<?php
namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Portal
{
    public function home(Org $ctx)
    {
        $mine=$ctx->role==='payer';
        $units=$ctx->table('billable_units')->when($mine,fn($q)=>$q->whereIn('id',$ctx->table('unit_payers')->where('payer_id',$ctx->payerId)->select('unit_id')))->get()->keyBy('id');
        $q=$ctx->table('charges')->where('kind','standard')->whereIn('unit_id',$units->keys());
        $total=(clone $q)->where('status','!=','waived')->sum('amount');
        $received=(clone $q)->sum('paid_amount');
        $charges=$q->orderByDesc('id')->simplePaginate(30,['*'],'entries')->withQueryString();
        $reports=$ctx->table('payment_reports')->when($mine,fn($q)=>$q->where('payer_id',$ctx->payerId))->where('submitted_via','!=','legacy')
            ->orderByRaw("case when status in ('rejected','verified') then 1 else 0 end")->orderByDesc('id')->simplePaginate(20,['*'],'reports')->withQueryString();
        $receipts=$ctx->table('receipts')->whereIn('payment_report_id',$reports->pluck('id'))->get()->keyBy('payment_report_id');
        $alerts=$ctx->table('alerts')->where('payer_id',$ctx->payerId)->latest('id')->limit(6)->get();
        $overdue=$ctx->table('service_cases')->when($mine,fn($q)=>$q->where('payer_id',$ctx->payerId))->where('status','!=','resolved')->where('due_at','<',now())->count();
        return view('platform.home',compact('mine','units','total','received','charges','reports','receipts','alerts','overdue'));
    }

    public function report(Org $ctx,int $id)
    {
        $ctx->allow('payer');
        $c=$ctx->table('charges')->where('id',$id)->where('kind','standard')->whereNull('legacy_invoice_id')->firstOrFail();
        abort_unless($ctx->table('unit_payers')->where(['unit_id'=>$c->unit_id,'payer_id'=>$ctx->payerId])->exists(),404);
        $unit=$ctx->table('billable_units')->where('id',$c->unit_id)->firstOrFail();
        return view('platform.report',compact('c','unit'));
    }

    public function submit(Request $r,Org $ctx,Ledger $ledger)
    {
        $ctx->allow('payer');
        abort_unless($r->isJson(),415);
        $d=$r->validate(['fee_id'=>'required|integer','report_id'=>'required|uuid','amount_inr'=>'nullable|decimal:0,2|max:999999999.99|numeric',
            'transaction_reference'=>'nullable|string|max:100','printed_date'=>'nullable|date_format:Y-m-d','printed_time'=>'nullable|date_format:H:i',
            'payee_if_visible'=>'nullable|string|max:120','field_confidences'=>'nullable|array:amount_inr,transaction_reference,printed_date,printed_time,payee_if_visible',
            'field_confidences.*'=>'numeric|between:0,1']);
        $ledger->submit($ctx,$d['fee_id'],$ctx->payerId,['amount'=>$d['amount_inr']??null,'ref'=>$d['transaction_reference']??null,
            'date'=>$d['printed_date']??null,'ocr'=>['time'=>$d['printed_time']??null,'payee'=>$d['payee_if_visible']??null,'confidence'=>$d['field_confidences']??[]]],'portal',$d['report_id']);
        return response()->json(['portal_url'=>'/app']);
    }

    public function decide(Request $r,Org $ctx,Ledger $ledger,int $id)
    {
        $ctx->allow('admin','accountant');
        $report=$ctx->table('payment_reports')->where('id',$id)->firstOrFail();
        $v=$r->validate(['action'=>'required|in:approve,reject','reason'=>'nullable|string|max:450|required_if:action,reject']);
        if ($v['action']==='reject') $ledger->reject($ctx,$id,$v['reason']);
        else {
            $p=$r->validate(['reference'=>'required|string|max:100','amount'=>'required|numeric|decimal:0,2|min:0.01','checked'=>'accepted']);
            $note=$v['reason']??null;
            if ($report->status==='conflict') {
                if (!$note) throw ValidationException::withMessages(['reason'=>'Document how the conflicting claims were investigated.']);
                $note='Accountant override: '.$note;
            }
            $ledger->confirm($ctx,$id,$p['reference'],$p['amount'],'ADMIN',null,null,$note);
        }
        return redirect('/app')->with('status','Decision recorded.');
    }

    public function receipt(Org $ctx,Ledger $ledger,int $id)
    {
        $pdf=$ledger->pdf($ctx,$id);
        $ctx->audit('receipt.download','receipt',$id);
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="receipt-'.$id.'.pdf"']);
    }
}
