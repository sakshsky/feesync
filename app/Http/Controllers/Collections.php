<?php
namespace App\Http\Controllers;

use App\Services\CaseLedger;
use App\Services\FamilyMessages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Collections
{
    public function index()
    {
        return view('collections.index',['collections'=>DB::table('fee_collections')->where('state','<>','Draft')->orderByDesc('id')->paginate(25)]);
    }

    public function parse(Request $r)
    {
        $instruction=$r->validate(['instruction'=>'required|string|max:500'])['instruction'];
        preg_match('/(?:collect\s+(?:rs\.?|inr|₹)?\s*|(?:₹|inr|rs\.?)\s*)([\d,]+(?:\.\d{1,2})?)/iu',$instruction,$amount);
        preg_match('/\bclass\s+(\d{1,2}(?:\s*[-\/]\s*[a-z])?)(?!\d)/i',$instruction,$cohort);
        preg_match('/\bfor\s+(?:(?:a|an|the)\s+)?(.+?)(?=\s+(?:from|by|before|due|on|per|in class)\b|$)/iu',$instruction,$purpose);
        preg_match('/\b(?:before|by|due(?:\s+on)?|on)\s+(\d{4}-\d{2}-\d{2}|\d{1,2}\s+[a-z]{3,9}\s+\d{4})\b/i',$instruction,$date);
        $due=null;
        if(isset($date[1])){
            foreach(['!Y-m-d','!j F Y','!j M Y'] as $format){
                $dt=\DateTimeImmutable::createFromFormat($format,$date[1]);$errors=\DateTimeImmutable::getLastErrors();
                if($dt && (!$errors || (!$errors['warning_count'] && !$errors['error_count']))){$due=$dt->format('Y-m-d');break;}
            }
        }
        $fields=['amount'=>str_replace(',','',$amount[1]??''),'cohort'=>strtoupper(preg_replace('/\s+/','',$cohort[1]??'')),
            'purpose'=>trim($purpose[1]??''," .\t"),'due'=>$due];
        $needs=[];
        if(preg_match_all('/\bclass\s+\d+/i',$instruction)>1 || preg_match('/\bclass\s+\d+\s*(?:and|&)\s*\d+/i',$instruction)) {$fields['cohort']='';}
        if(preg_match_all('/(?:₹|INR|Rs\.?)\s*[\d,]+/iu',$instruction)>1) {$fields['amount']='';}
        // These are routing heuristics for the supported instruction grammar, not a model probability.
        if (preg_match('/\bbefore\b/i',$instruction)) { $fields['due']=null; }
        $scores=[];
        foreach($fields as $key=>$value){
            $score=($value===null || $value==='') ? 0.0 : ($key==='purpose'?0.75:0.95);
            $scores[$key]=$score;
            if ($score<config('fees.high')) {$needs[]=$key;}
            if ($score<config('fees.low')) {$fields[$key]='';}
        }
        if($due && $due<now('Asia/Kolkata')->toDateString()){$needs[]='due';}
        return view('collections.edit',['fields'=>$fields,'instruction'=>$instruction,'needs'=>array_unique($needs),'scores'=>$scores]);
    }

    public function preview(Request $r)
    {
        $v=$r->validate(['purpose'=>'required|string|max:50','cohort'=>['required','string','regex:/\A[A-Za-z0-9]+(?:[- ][A-Za-z0-9]+)*\z/','max:20'],
            'amount'=>'required|numeric|decimal:0,2|gt:0|max:99999999.99','due'=>'required|date_format:Y-m-d|after_or_equal:'.now('Asia/Kolkata')->toDateString()]);
        $roster=DB::table('students')->where(fn($q)=>$q->where('class_section',$v['cohort'])->orWhere('class_section','like',$v['cohort'].'-%')
            ->orWhere('class_section','like',$v['cohort'].' %'))->orderBy('student_id')->get(['student_id','full_name','class_section']);
        if ($roster->isEmpty()) {CaseLedger::fail('No students match this class. Check the class/section in the register.');}
        $collection=DB::table('fee_collections')->insertGetId(['draft_key'=>(string)Str::uuid(),'staff_id'=>$r->user()->id,
            'purpose'=>trim($v['purpose']),'cohort'=>$v['cohort'],'due_date'=>$v['due'],'amount_inr'=>$v['amount'],'state'=>'Draft',
            'account_code'=>config('fees.account'),'roster'=>$roster->toJson(),'created_at'=>now(),'updated_at'=>now()]);
        return redirect('/school/collections/'.$collection);
    }

    public function show(Request $r,int $collection)
    {
        $c=DB::table('fee_collections')->find($collection);abort_unless($c,404);
        $roster=json_decode($c->roster,true,flags:JSON_THROW_ON_ERROR);
        $ids=array_column($roster,'student_id');
        $unlinked=DB::table('students')->whereIn('student_id',$ids)->whereNotIn('student_id',DB::table('feesync_guardians')->select('student_id'))->count();
        $overlap=DB::table('fee_invoices')->where('fee_period',$c->purpose)->where('due_date',$c->due_date)->whereIn('student_id',$ids)
            ->when($c->state!=='Draft',fn($q)=>$q->where(fn($b)=>$b->whereNull('collection_id')->orWhere('collection_id','<>',$c->id)))->count();
        $totals=DB::table('fee_invoices')->where('collection_id',$collection)->selectRaw('status, COUNT(*) AS students, SUM(amount_due) AS amount')->groupBy('status')->get();
        return view('collections.show',compact('c','roster','unlinked','overlap','totals'));
    }

    public function start(Request $r,int $collection)
    {
        DB::transaction(function () use($collection,$r){
            $c=DB::table('fee_collections')->where('id',$collection)->lockForUpdate()->firstOrFail();
            if ($c->state!=='Draft') return;
            if ($c->due_date<now('Asia/Kolkata')->toDateString()) {CaseLedger::fail('This deadline has passed. Prepare a new preview.');}
            $ids=array_column(json_decode($c->roster,true),'student_id');sort($ids);
            $students=DB::table('students')->where(fn($q)=>$q->where('class_section',$c->cohort)
                ->orWhere('class_section','like',$c->cohort.'-%')->orWhere('class_section','like',$c->cohort.' %'))->orderBy('student_id')->lockForUpdate()->pluck('student_id');
            if(count($ids)!==$students->count() || array_diff($ids,$students->all())){CaseLedger::fail('The roster changed. Prepare a fresh preview.');}
            if(DB::table('fee_invoices')->whereIn('student_id',$ids)->where('fee_period',$c->purpose)->where('due_date',$c->due_date)->lockForUpdate()->first()){
                CaseLedger::fail('An overlapping fee already exists for this purpose and date. Check the register.');
            }
            $mail=app(FamilyMessages::class)->emailEnabled()?'queued':'portal';
            foreach($ids as $child){
                $invoice=DB::table('fee_invoices')->insertGetId(['student_id'=>$child,'fee_period'=>$c->purpose,'amount_due'=>$c->amount_inr,
                    'due_date'=>$c->due_date,'collection_id'=>$c->id,'status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
                DB::statement("INSERT INTO feesync_messages (user_id,invoice_id,event_key,subject,mail_status,available_at,created_at,updated_at)
                    SELECT g.user_id,?,?,'New school fee',?,NOW(),NOW(),NOW() FROM feesync_guardians g JOIN users u ON u.id=g.user_id
                    WHERE g.student_id=? AND u.feesync_role='parent'",[$invoice,'issued-'.$invoice,$mail,$child]);
            }
            DB::table('fee_collections')->where('id',$collection)->update(['state'=>'Active','updated_at'=>now()]);
        },3);
        return redirect('/school/collections/'.$collection)->with('status','Collection issued to the previewed roster.');
    }

    public function close(int $collection)
    {
        $count=DB::table('fee_collections')->where('id',$collection)->where('state','Active')->update(['state'=>'Closed','updated_at'=>now()]);
        abort_unless($count || DB::table('fee_collections')->where('id',$collection)->where('state','Closed')->exists(),409);
        return back()->with('status','Collection closed. Records and downloads remain available.');
    }
}
