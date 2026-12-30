<?php
namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Owner
{
    public function index()
    {
        $orgs=DB::table('organizations')->where('is_demo',false)->latest('id')->simplePaginate(30);
        $ids=DB::table('organizations')->where('is_demo',false)->pluck('id');
        $totals=['Organizations'=>$ids->count()];
        $totals+=Quality::stats();
        foreach(['payers'=>'Payers','charges'=>'Entries','receipts'=>'Receipts','chat_events'=>'Messages'] as $k=>$label)
            $totals[$label]=DB::table($k)->whereIn('org_id',$ids)->when($k==='charges',fn($q)=>$q->where('kind','standard'))
                ->when($k==='chat_events',fn($q)=>$q->whereNotNull('sent_at'))->count();
        $totals['Recovered INR']=number_format(DB::table('receipts')->whereIn('org_id',$ids)->sum('amount'),2);
        $totals['Paid invoices INR']=number_format(DB::table('billing_events')->whereIn('org_id',$ids)->where('status','paid')->sum('fee_amount'),2);
        $leads=DB::table('pilot_leads')->latest('id')->simplePaginate(20,['*'],'leads');
        $events=DB::table('site_events')->selectRaw('event,count(*) as n')->groupBy('event')->pluck('n','event');
        $runs=DB::table('platform_runs')->whereIn('id',DB::table('platform_runs')->selectRaw('max(id)')->groupBy('task'))->get();
        $probes=DB::table('platform_runs')->where('task','uptime')->where('created_at','>',now()->subDay());
        $uptime=$probes->count()?round(100*(clone $probes)->where('result','ok')->count()/$probes->count(),2).'%':'No samples';
        return view('platform.owner',compact('orgs','totals','leads','events','runs','uptime'));
    }

    public function show(int $id)
    {
        $o=Org::owner($id); abort_if($o->org->is_demo,404);
        $members=$o->table('memberships')->join('users as u','u.id','=','memberships.user_id')->whereIn('role',['admin','accountant'])->get(['u.name','u.id','role']);
        $templates=$o->table('chat_templates')->get();
        $deliveryErrors=$o->table('chat_events')->whereIn('status',['failed','review'])->latest('id')->limit(10)->get(['kind','error_code','status','created_at']);
        $automatic=$o->table('verifications')->where(['mode'=>'BANK_MATCH','decision'=>'confirmed'])->whereNull('decided_by')->count();
        $disputes=$o->table('service_cases')->whereIn('kind',['false_confirmation','deletion','export','escalation'])->latest('id')->limit(30)->get();
        $sent=$o->table('chat_events')->whereNotNull('sent_at')->count();
        $delivered=$o->table('chat_events')->whereIn('status',['delivered','read'])->count();
        $all=$o->table('payment_reports')->count(); $verified=$o->table('payment_reports')->where('status','verified')->count();
        $open=$o->table('service_cases')->where('status','!=','resolved')->count();
        $score=round(100*(($sent?$delivered/$sent:1)+($all?$verified/$all:1)+1-min(1,$open/max(1,$all)))/3);
        $stats=['Health / 100'=>$score,'Active units'=>$o->table('billable_units')->where('active',true)->count(),'Payers'=>$o->table('payers')->count(),
            'Entries'=>$o->table('charges')->where('kind','standard')->count(),'Verified reports'=>$verified,'Automatic matches'=>$automatic,
            'Active payers'=>$o->table('unit_payers')->whereIn('unit_id',$o->table('billable_units')->where('active',true)->select('id'))->distinct()->count('payer_id'),
            'Open conflicts'=>$o->table('payment_reports')->where('status','conflict')->count(),'Open cases'=>$open,
            'WhatsApp consents'=>$o->table('payers')->where('whatsapp_opt_in',true)->count(),'Sent'=>$sent,'Delivered or read'=>$delivered,
            'False confirmation reports'=>$o->table('service_cases')->where('kind','false_confirmation')->count(),
            'API cost per send INR'=>$o->options('billing')['api_cost']??0];
        $size=0;
        foreach(['charges','payers','payment_reports','receipts','audit_logs','chat_events'] as $table)
            foreach($o->table($table)->cursor() as $row) $size+=strlen(json_encode($row));
        $stats['Core records · est. KiB']=round($size/1024,1);
        $registry=$o->table('consent_records')->latest('id')->limit(20)->get();
        $stats+=Quality::stats($id);
        return view('platform.organization',compact('o','members','templates','deliveryErrors','stats','disputes','registry'));
    }

    public function create(Request $r)
    {
        [$id]=Access::provision($r->validate(Access::fields()));
        return redirect('/owner/org/'.$id)->with('status','Organization created.');
    }

    public function update(Request $r,int $id)
    {
        $o=Org::owner($id); abort_if($o->org->is_demo || $o->org->status==='deleted',403);
        $v=$r->validate(['status'=>'required|in:setup,pilot,live,suspended,churned,deleted',
            'verification_mode'=>'required|in:ADMIN,BANK_MATCH','billing_model'=>'required|in:PER_STUDENT,RETAINER,SUCCESS_FEE,HYBRID']);
        if ($v['status']==='deleted') {
            $r->validate(['confirm_delete'=>'required|accepted']);
            $v['deleted_at']=now();
        }
        if ($v['status']==='live') $v['live_at']=$o->org->live_at??now();
        $flags=[];
        foreach(['portal','whatsapp','email','api','voice','chat'] as $field) $flags[$field]=$r->boolean($field);
        $v['channels_json']=json_encode($flags);
        $r->validate(['requests_per_minute'=>'sometimes|integer|between:60,10000']);
        $v['settings_json']=json_encode(['lock_channels'=>$r->boolean('lock_channels'),
            'requests_per_minute'=>$r->integer('requests_per_minute',600)]+$o->options('settings'));
        DB::transaction(function() use($id,$o,$v) {
            DB::table('organizations')->where('id',$id)->update($v+['updated_at'=>now()]);
            $o->audit('organization.updated','organization',$id,array_intersect_key((array)$o->org,$v),$v);
        });
        return back()->with('status','Organization updated.');
    }

    public function support(Request $r,int $id)
    {
        $o=Org::owner($id);
        abort_unless(!$o->org->is_demo && in_array($o->org->status,['setup','pilot','live']),403);
        $u=$o->table('memberships')->whereIn('role',['admin','accountant'])->where('user_id',$r->integer('user'))->firstOrFail();
        $r->session()->regenerate();
        $r->session()->put(['workspace'=>$id,'support'=>$u->user_id]);
        $o->audit('support.start','user',$u->user_id,null,$u->role);
        return redirect('/app');
    }

    public function exit(Request $r)
    {
        $o=Org::owner($r->session()->get('workspace'));
        $o->audit('support.end','user',$r->session()->pull('support'));
        $r->session()->forget('workspace'); $r->session()->regenerate();
        return redirect('/owner/org/'.$o->id);
    }

    public function lead(Request $r,int $id)
    {
        $v=$r->validate(['status'=>'required|in:new,contacted,pilot,closed']);
        $old=DB::table('pilot_leads')->where('id',$id)->firstOrFail();
        DB::table('pilot_leads')->where('id',$id)->update($v+['updated_at'=>now()]);
        Org::record(null,'super_admin',auth()->id(),'lead.changed','lead',$id,$old->status,$v['status']);
        return back()->with('status','Lead updated.');
    }

    public function audit(Request $r)
    {
        $filters=$r->validate(['org_id'=>'nullable|integer','actor_type'=>'nullable|string|max:30','actor_id'=>'nullable|integer',
            'action'=>'nullable|string|max:120','date'=>'nullable|date_format:Y-m-d']);
        $q=DB::table('audit_logs')->orderByDesc('id');
        foreach ($filters as $key=>$value) if ($value!==null) {
            if ($key==='date') $q->whereDate('created_at',$value);
            else $q->where($key,$value);
        }
        if ($r->is('owner/audit.csv')) return response()->streamDownload(function() use($q) {
            $out=fopen('php://output','wb'); $heading=true;
            foreach ($q->cursor() as $log) {
                if ($heading) { fputcsv($out,array_keys((array)$log),',','"',''); $heading=false; }
                fputcsv($out,array_map(fn($v)=>preg_match('/^\s*[=+@-]/',(string)$v)?"'".$v:$v,(array)$log),',','"','');
            }
            fclose($out);
        },'feesync-audit.csv',['Content-Type'=>'text/csv']);
        $logs=$q->simplePaginate(40)->withQueryString();
        return view('platform.audit',compact('logs','filters'));
    }
}
