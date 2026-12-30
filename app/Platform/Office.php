<?php
namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Office
{
    public function index(Org $ctx)
    {
        $ctx->allow('admin','accountant','staff');
        $units=$ctx->table('billable_units')->where('active',true)->orderBy('name')->get();
        $items=$ctx->table('charges')->where('kind','standard')->whereNull('legacy_invoice_id')
            ->whereNotIn('status',['waived','paid'])->orderBy('due_date')->simplePaginate(30);
        $contacts=$ctx->table('unit_payers')->whereIn('unit_id',$items->pluck('unit_id'))
            ->join('payers as p',fn($j)=>$j->on('p.id','=','unit_payers.payer_id')->where('p.org_id',$ctx->id))
            ->get(['unit_id','payer_id','p.name'])->groupBy('unit_id');
        return view('platform.office',['items'=>$items,'units'=>$units->keyBy('id'),'contacts'=>$contacts]);
    }

    public function create(Request $r,Org $ctx)
    {
        $ctx->allow('admin','staff');
        $v=$r->validate(['unit_id'=>'required|integer','title'=>'required|string|max:140','amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999.99',
            'due_date'=>'required|date_format:Y-m-d','cycle'=>'required|in:one_time,monthly,quarterly,custom','request_id'=>'required|uuid']);
        DB::transaction(function() use($ctx,$v) {
            DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->firstOrFail();
            $ctx->table('billable_units')->where('active',true)->where('id',$v['unit_id'])->firstOrFail();
            $key='manual-'.$v['request_id'];
            if ($ctx->table('charges')->where('series_key',$key)->exists()) return;
            unset($v['request_id']);
            $id=$ctx->table('charges')->insertGetId($v+['series_key'=>$key,'org_id'=>$ctx->id,'created_at'=>now(),'updated_at'=>now()]);
            $ctx->audit('charge.created','charge',$id,null,$v);
        });
        return back()->with('status','Ledger entry created.');
    }

    public function offline(Org $ctx,Request $r,Ledger $ledger,int $id)
    {
        $ctx->allow('admin','accountant','staff');
        $v=$r->validate(['request_id'=>'required|uuid','payer_id'=>'required|integer','ref'=>'nullable|string|max:100',
            'amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999.99','date'=>'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Kolkata')->toDateString()]);
        $report=$ledger->submit($ctx,$id,$v['payer_id'],$v,'office',$v['request_id']);
        return redirect('/app')->with('status',"Report #$report->id recorded for verification.");
    }

    public function state(Org $ctx,Request $r,int $id)
    {
        $ctx->allow('admin','accountant');
        $v=$r->validate(['decision'=>'required|in:waive,escalate,reopen','reason'=>'required|string|max:500']);
        DB::transaction(function() use($ctx,$id,$v) {
            DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->firstOrFail();
            $charge=$ctx->table('charges')->where('kind','standard')->whereNull('legacy_invoice_id')->where('id',$id)->lockForUpdate()->firstOrFail();
            $status=match($v['decision']){'waive'=>'waived','escalate'=>'escalated','reopen'=>$charge->paid_amount>0?'partial':'pending'};
            if ($status===$charge->status) return;
            if (in_array($charge->status,['waived','paid']) || ($v['decision']==='reopen' && $charge->status!=='escalated')
                || ($status==='waived' && ($charge->paid_amount>0 || $ctx->table('payment_reports')->where('charge_id',$id)->where('status','!=','rejected')->exists()))) {
                throw ValidationException::withMessages(['decision'=>'Check the balance and resolve open reports first. Settled money cannot be waived.']);
            }
            $ctx->table('charges')->where('id',$id)->update(compact('status')+['updated_at'=>now()]);
            $ctx->audit('charge.'.$v['decision'],'charge',$id,$charge->status,[$status,$v['reason']]);
            if ($status==='escalated') {
                $cid=$ctx->table('service_cases')->insertGetId(['org_id'=>$ctx->id,'kind'=>'escalation','owner_id'=>$ctx->userId,
                    'details'=>"Entry #$id — ".$v['reason'],'due_at'=>now()->addDay(),'created_at'=>now()]);
                $ctx->notify('escalation',"Case #$cid opened for entry #$id. Routine reminders are paused.");
                $ctx->audit('case.opened','case',$cid,null,['charge_id'=>$id]);
            }
        });
        return back()->with('status','Entry updated.');
    }
}
