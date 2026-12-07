<?php
namespace App\Http\Controllers;

use App\Services\CaseLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class PaymentCases
{
    private const FIELDS=['amount_inr','transaction_reference','printed_date','printed_time','payee_if_visible'];

    private function payload(Request $r): array
    {
        abort_unless($r->isJson() && strlen($r->getContent())<=4096,415);
        $data=$r->json()->all();
        abort_if(isset($data['child_id']) && empty($data['fee_id']),422);
        abort_if(array_diff(array_keys($data),array_merge(self::FIELDS,['report_id','fee_id','child_id','field_confidences'])),422);
        return Validator::make($data,[
            'report_id'=>'required|uuid','fee_id'=>'nullable|integer|min:1','child_id'=>'nullable|string|max:30',
            'amount_inr'=>['nullable','string','regex:/\A(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/','numeric','gt:0'],
            'transaction_reference'=>['nullable','string','regex:/\A[0-9]{12}\z/'],
            'printed_date'=>'nullable|date_format:Y-m-d','printed_time'=>'nullable|date_format:H:i',
            'payee_if_visible'=>['nullable','string','max:120','regex:/\A[^\x00-\x1f<>]+\z/u'],
            'field_confidences'=>'nullable|array:'.implode(',',self::FIELDS),
            'field_confidences.*'=>'required|numeric|min:0|max:1',
        ])->validate();
    }

    public static function visible(int $user)
    {
        return DB::table('fee_cases as c')->where('c.parent_id',$user)->where(fn($q)=>$q->whereNull('c.invoice_id')
            ->orWhereIn('c.invoice_id',CaseLedger::feesFor($user)->select('i.invoice_id')));
    }

    public function report(Request $r, ?int $fee=null)
    {
        $parent=$r->user()->id;
        $retry=$r->query('case') ? self::visible($parent)->where('c.id',$r->integer('case'))->firstOrFail() : null;
        if ($retry) {abort_if(in_array($retry->state,['Paid','Duplicate']),409); $fee=$retry->invoice_id;}
        $invoice=$fee ? CaseLedger::feesFor($parent)->where('i.invoice_id',$fee)->firstOrFail(['i.*','s.full_name']) : null;
        if ($invoice?->status==='Paid') {return redirect('/')->with('status','This fee is paid. Your receipt is in the fee book.');}
        abort_if($invoice && !in_array($invoice->status,['Pending','Verification_Pending']),409);
        $school=DB::table('school_settings')->orderBy('id')->first();
        return response()->view('cases.report',compact('invoice','school','retry'))->header('Cache-Control','private, no-store')
            ->header('Referrer-Policy','no-referrer')->header('Content-Security-Policy',"default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline'; worker-src 'self'; connect-src 'self'; img-src 'self' blob: data:; form-action 'self'; object-src 'none'; frame-ancestors 'none'");
    }

    public function submit(Request $r, CaseLedger $ledger)
    {
        $case=$ledger->submit($r->user()->id,$this->payload($r));
        return response()->json(['portal_url'=>'/family/cases/'.$case->id])->header('Cache-Control','no-store');
    }

    public function reread(Request $r,int $case)
    {
        $data=$this->payload($r); $parent=$r->user()->id;
        app(CaseLedger::class)->replaceReport($case,$parent,$data);
        return response()->json(['portal_url'=>'/family/cases/'.$case]);
    }

    public function show(Request $r,int $case)
    {
        $item=self::visible($r->user()->id)->where('c.id',$case)->firstOrFail();
        $fees=CaseLedger::feesFor($r->user()->id)->whereIn('i.status',['Pending','Verification_Pending'])
            ->orderBy('s.full_name')->orderBy('i.due_date')->get(['i.*','s.full_name','s.class_section']);
        $selected=$item->invoice_id?CaseLedger::feesFor($r->user()->id)->where('i.invoice_id',$item->invoice_id)->first(['i.*','s.full_name']):null;
        return view('cases.show',compact('item','fees','selected'));
    }

    public function choose(Request $r,int $case,CaseLedger $ledger)
    {
        $values=$r->validate(['fee_id'=>'required|integer|min:1']);
        $ledger->choose($case,$r->user()->id,$values['fee_id']);
        return redirect('/family/cases/'.$case);
    }

    public function reply(Request $r,int $case)
    {
        $values=$r->validate(['answer'=>'required|string|max:500']);
        DB::transaction(function () use ($r,$case,$values) {
            $item=self::visible($r->user()->id)->where('c.id',$case)->lockForUpdate()->firstOrFail();
            if ($item->state!=='Query') {return;}
            $state=!$item->invoice_id ? 'Unattributed' : ($item->transaction_reference ? 'Review' : 'Missing reference');
            DB::table('fee_cases')->where('id',$case)->update(['state'=>$state,'flag'=>'Family replied','question'=>null,
                'follow_up_at'=>$state==='Review'?null:now()->addDay(),'escalated_at'=>null,'updated_at'=>now()]);
            CaseLedger::event($case,$r->user()->id,'Family reply',$values);
        });
        return back()->with('status','Your reply is with the office.');
    }

    public function office(Request $r)
    {
        $query=DB::table('fee_cases as c')->leftJoin('fee_invoices as i','c.invoice_id','=','i.invoice_id')
            ->leftJoin('students as s','s.student_id','=','i.student_id');
        if ($q=trim((string)$r->query('q'))) {$query->where(fn($b)=>$b->where('c.transaction_reference',$q)->orWhere('s.full_name','like',"%$q%")->orWhere('c.id',ctype_digit($q)?$q:0));}
        $state=$r->query('state','Open');
        if ($state==='Open') {$query->whereNotIn('c.state',['Paid','Duplicate']);}
        elseif ($state==='Follow up') {$query->whereNotNull('c.escalated_at')->whereNotIn('c.state',['Paid','Duplicate']);}
        elseif ($state!=='All') {$query->where('c.state',$state);}
        $cases=$query->orderByRaw('c.escalated_at IS NULL')->orderBy('c.created_at')->orderBy('c.id')
            ->paginate(20,['c.*','i.fee_period','i.amount_due','s.full_name'],'page')->withQueryString();
        $history=DB::table('fee_case_events')->whereIn('case_id',$cases->pluck('id'))->orderBy('id')->get()->groupBy('case_id');
        $choices=[];
        foreach($cases as $item) {
            if (!$item->invoice_id && $item->parent_id) {
                $choices[$item->id]=CaseLedger::feesFor($item->parent_id)->whereIn('i.status',['Pending','Verification_Pending'])->get(['i.invoice_id','i.fee_period','i.amount_due','s.full_name']);
            }
        }
        foreach($cases as $item){
            if(!$item->follow_up_at)continue;
            $day=\Illuminate\Support\Carbon::parse($item->follow_up_at,'UTC')->timezone('Asia/Kolkata')->addDay();
            while($day->isSunday() || in_array($day->toDateString(),config('fees.holidays'),true)){$day->addDay();}
            $item->office_due=$day->toDateString();
        }
        $summary=app(SchoolNotices::class)->paymentAlerts()->getData();
        return view('cases.office',compact('cases','history','choices','state','summary'));
    }

    public function action(Request $r,int $case,string $action,CaseLedger $ledger)
    {
        $staff=$r->user()->id;
        if ($action==='approve') {
            $v=$r->validate(['reference'=>['required','string','regex:/\A[0-9]{12}\z/'],'amount'=>['required','numeric','gt:0','decimal:0,2','max:99999999.99'],
                'bank_date'=>'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Kolkata')->toDateString(),'checked'=>'accepted','reason'=>'nullable|string|max:500']);
            $ledger->approve($case,$staff,$v);
        } elseif ($action==='duplicate') {
            $v=$r->validate(['target'=>'required|integer|min:1','reason'=>'required|string|max:500']);$ledger->duplicate($case,$v['target'],$staff,$v['reason']);
        } elseif ($action==='choose') {
            $v=$r->validate(['fee_id'=>'required|integer|min:1']);$parent=DB::table('fee_cases')->where('id',$case)->value('parent_id');
            abort_unless($parent,404);$ledger->choose($case,$parent,$v['fee_id'],$staff);
        } else {
            $v=$r->validate(['question'=>'required|string|max:500']);
            DB::transaction(function () use ($case,$staff,$v) {
                $item=DB::table('fee_cases')->where('id',$case)->lockForUpdate()->firstOrFail();
                abort_if(in_array($item->state,['Paid','Duplicate']) || !$item->parent_id,409);
                if ($item->state==='Query') {return;}
                DB::table('fee_cases')->where('id',$case)->update(['state'=>'Query','question'=>$v['question'],'follow_up_at'=>now()->addDay(),'escalated_at'=>null,'updated_at'=>now()]);
                CaseLedger::event($case,$staff,'Office question',$v);
            });
        }
        return redirect('/school/cases')->with('status','Case #'.$case.' updated.');
    }
}
