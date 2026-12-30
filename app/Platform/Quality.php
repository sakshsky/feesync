<?php
namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Quality
{
    public static function stats(?int $orgId=null): array
    {
        $query=DB::table('match_reviews')->when($orgId,fn($q)=>$q->where('org_id',$orgId))
            ->whereIn('org_id',DB::table('organizations')->where('is_demo',false)->select('id'));
        $total=(clone $query)->count();
        $correct=(clone $query)->where('correct',true)->count();
        return ['Matches checked'=>$total,'Confirmed errors'=>$total-$correct,
            'Reviewed accuracy'=>$total?round(100*$correct/$total,1).'%':'No sample'];
    }

    public function index(Org $ctx)
    {
        $ctx->allow('admin','accountant');
        $items=$ctx->table('verifications')->where('mode','BANK_MATCH')->where('decision','confirmed')->whereNull('decided_by')
            ->join('receipts as r',fn($j)=>$j->on('r.payment_report_id','=','verifications.payment_report_id')->where('r.org_id',$ctx->id))
            ->leftJoin('match_reviews as m',fn($j)=>$j->on('m.verification_id','=','verifications.id')->where('m.org_id',$ctx->id))
            ->orderByDesc('verifications.id')->simplePaginate(30,['verifications.*','r.receipt_number','r.amount','r.reference','m.correct','m.reason']);
        return view('platform.quality',['items'=>$items,'stats'=>self::stats($ctx->id)]);
    }

    public function review(Org $ctx,Request $r,int $id)
    {
        $ctx->allow('admin','accountant'); abort_if($ctx->supportId || $ctx->org->is_demo,403);
        $v=$r->validate(['correct'=>'required|boolean','reason'=>'required|string|max:500']);
        DB::transaction(function() use($ctx,$v,$id) {
            $item=$ctx->table('verifications')->where('id',$id)->where('mode','BANK_MATCH')->where('decision','confirmed')
                ->whereNull('decided_by')->lockForUpdate()->firstOrFail();
            if ($ctx->table('match_reviews')->where('verification_id',$id)->exists()) return;
            $ctx->table('match_reviews')->insert($v+['org_id'=>$ctx->id,'verification_id'=>$id,'reviewer_id'=>$ctx->userId,'created_at'=>now()]);
            $ctx->audit('match.reviewed','verification',$id,null,['correct'=>(bool)$v['correct']]);
            if (!$v['correct']) {
                $report=$ctx->table('payment_reports')->find($item->payment_report_id);
                $case=$ctx->table('service_cases')->insertGetId(['org_id'=>$ctx->id,'kind'=>'false_confirmation','details'=>$v['reason'],
                    'payer_id'=>$report->payer_id,'payment_report_id'=>$report->id,'owner_id'=>$ctx->userId,'due_at'=>now()->addDay(),'created_at'=>now()]);
                $ctx->audit('case.opened','case',$case,null,['verification'=>$id]);
                $ctx->notify('conflict',"Review #$id identified an error. Case #$case needs a financial correction.");
            }
        });
        return back()->with('status','Review recorded. Existing receipts remain unchanged.');
    }
}
