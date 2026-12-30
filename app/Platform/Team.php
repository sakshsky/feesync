<?php
namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Team
{
    private function team(Org $ctx)
    {
        return $ctx->table('memberships')->join('users as u','u.id','=','memberships.user_id')
            ->where('memberships.role','!=','payer')->select('memberships.*','u.name','u.email');
    }

    public function index(Org $ctx)
    {
        $ctx->allow('admin','staff');
        $team=$this->team($ctx)->get();
        $payers=$ctx->table('payers')->orderBy('name')->simplePaginate(50);
        $history=$ctx->table('consent_records')->latest('id')->limit(20)->get();
        return view('platform.team',compact('team','payers','history'));
    }

    public function add(Request $r,Org $ctx)
    {
        $ctx->allow('admin');
        abort_if($ctx->supportId,403);
        $v=$r->validate(['role'=>'required|in:staff,accountant,viewer,payer','payer_id'=>'nullable|integer|required_if:role,payer',
            'email'=>'required|email|max:190|unique:users,email','name'=>'required|string|max:100','password'=>'required|string|min:14|max:72']);
        DB::transaction(function() use($v,$ctx) {
            $uid=Access::account($v);
            if ($v['role']==='payer') {
                $p=$ctx->table('payers')->where('id',$v['payer_id'])->whereNull('user_id')->lockForUpdate()->firstOrFail();
                if ($p->email && strcasecmp($v['email'],$p->email)!==0) throw ValidationException::withMessages(['email'=>'Use the verified address on record.']);
                $ctx->table('payers')->where('id',$p->id)->update(['user_id'=>$uid,'email'=>$v['email'],'updated_at'=>now()]);
            }
            $ctx->table('memberships')->insert(['org_id'=>$ctx->id,'user_id'=>$uid,'role'=>$v['role'],'created_at'=>now()]);
            $ctx->audit('member.added','user',$uid,null,$v['role']);
        });
        return back()->with('status','Access granted. Share credentials privately.');
    }

    public function change(Request $r,Org $ctx,int $id)
    {
        $ctx->allow('admin'); abort_if($ctx->supportId,403);
        $v=$r->validate(['role'=>'required|in:staff,accountant,viewer,disabled']);
        $m=$ctx->table('memberships')->where('id',$id)->whereNotIn('role',['admin','payer'])->firstOrFail();
        $ctx->table('memberships')->where('id',$id)->update($v+['updated_at'=>now()]);
        $ctx->audit('member.changed','user',$m->user_id,$m->role,$v['role']);
        return back()->with('status','Access updated.');
    }

    public function cases(Org $ctx)
    {
        $cases=$ctx->table('service_cases')->when($ctx->role==='payer',fn($q)=>$q->where('payer_id',$ctx->payerId))->latest('id')->simplePaginate(25);
        $owners=$ctx->role==='payer'?collect():$this->team($ctx)->whereIn('role',['admin','accountant','staff'])->get();
        return view('platform.cases',compact('cases','owners'));
    }

    public function open(Request $r,Org $ctx)
    {
        $ctx->allow('admin','accountant','staff','payer');
        $v=$r->validate(['kind'=>'required|in:complaint,dispute,escalation,export,deletion,false_confirmation','details'=>'required|string|max:800',
            'payer_id'=>'nullable|integer']);
        $pid=$ctx->payerId??($v['payer_id']??null);
        if ($pid) $ctx->table('payers')->where('id',$pid)->firstOrFail();
        $owner=$ctx->table('memberships')->where('role','admin')->value('user_id');
        $id=$ctx->table('service_cases')->insertGetId(['org_id'=>$ctx->id,'owner_id'=>$owner,'payer_id'=>$pid,'kind'=>$v['kind'],
            'details'=>$v['details'],'due_at'=>now()->addHours(24),'created_at'=>now()]);
        $ctx->audit('case.opened','case',$id,null,['kind'=>$v['kind'],'owner'=>$owner]);
        $ctx->notify($v['kind'],"Case #$id needs attention within 24 hours.");
        return back()->with('status',"Case #$id opened.");
    }

    public function update(Request $r,Org $ctx,int $id)
    {
        $ctx->allow('admin','staff','accountant');
        $v=$r->validate(['owner_id'=>'required|integer','status'=>'required|in:assigned,resolved','resolution'=>'nullable|string|max:800|required_if:status,resolved']);
        $this->team($ctx)->where('memberships.user_id',$v['owner_id'])->whereIn('role',['admin','staff','accountant'])->firstOrFail();
        $c=$ctx->table('service_cases')->where('id',$id)->firstOrFail();
        if ($c->kind==='deletion' && ($v['resolution']??'')==='ERASE') {
            abort_unless($ctx->role==='admin' && !$ctx->supportId && $c->payer_id,403);
            $r->validate(['erase'=>'accepted','status'=>'required|in:resolved']);
        }
        if ($ctx->table('service_cases')->where('id',$id)->where('status','!=','resolved')->update($v+['updated_at'=>now()])) {
            $ctx->audit('case.updated','case',$id,[$c->owner_id,$c->status],[$v['owner_id'],$v['status']]);
            if ($c->payer_id) $ctx->notify('case',"Case #$id is ".$v['status'].'.',$c->payer_id);
        }
        return back()->with('status','Case saved.');
    }

    public function policy(Request $r,Org $ctx)
    {
        $ctx->allow('admin');
        abort_if($ctx->supportId,403);
        $v=$r->validate(['retention_days'=>'required|integer|min:1|max:3650','consent_text'=>'required|string|max:500','deletion_policy'=>'required|in:retain,delete_on_exit']);
        $prev=$ctx->options('compliance');
        $v['version']=($prev['version']??1)+(int)(($prev['consent_text']??'')!==$v['consent_text']);
        DB::table('organizations')->where('id',$ctx->id)->update(['compliance_json'=>json_encode($v),'updated_at'=>now()]);
        $ctx->audit('policy.changed','organization',$ctx->id,$prev,$v);
        return back()->with('status','Privacy settings saved.');
    }

    public function consent(Request $r,Org $ctx)
    {
        $ctx->allow('payer','admin');
        $r->validate(['opt_in'=>'required|boolean','payer_id'=>$ctx->payerId?'nullable|integer':'required|integer']);
        if ($ctx->role==='admin' && $r->boolean('opt_in')) $r->validate(['evidence'=>'accepted']);
        $ctx->consent($ctx->payerId??$r->integer('payer_id'),$r->boolean('opt_in'),$ctx->role==='payer'?'portal':'office');
        return back()->with('status','Consent recorded.');
    }

    public function export(Org $ctx,int $id)
    {
        $ctx->allow('payer','admin');
        abort_if($ctx->supportId || ($ctx->payerId && $id!==$ctx->payerId),403);
        return app(Operations::class)->export($ctx,$id);
    }
}
