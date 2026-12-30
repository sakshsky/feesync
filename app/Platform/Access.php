<?php
namespace App\Platform;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Hash,Mail};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

final class Access
{
    public static function account(array $v,string $role='platform'): int
    {
        return DB::table('users')->insertGetId(['name'=>$v['name'],'email'=>strtolower($v['email']),
            'password'=>Hash::make($v['password']),'feesync_role'=>$role,'created_at'=>now(),'updated_at'=>now()]);
    }

    public static function provision(array $v): array
    {
        return DB::transaction(function() use($v) {
            $oid=Org::create($v['organization'],$v['type']);
            $id=self::account($v);
            DB::table('memberships')->insert(['org_id'=>$oid,'user_id'=>$id,'role'=>'admin','created_at'=>now()]);
            Org::record($oid,auth()->user()?->feesync_role==='super_admin'?'super_admin':'admin',auth()->id()??$id,
                'organization.created','organization',$oid,null,['type'=>$v['type']]);
            return [$oid,$id];
        });
    }

    public static function fields(): array
    {
        return ['name'=>'required|string|max:100','email'=>'required|email|max:190|unique:users,email','password'=>'required|string|min:14|max:72',
            'organization'=>'required|string|max:130','type'=>'required|in:'.implode(',',array_keys(Org::PRESETS))];
    }

    private function start(Request $r,int $uid,int $oid,bool $demo=false)
    {
        $r->session()->invalidate(); $r->session()->regenerateToken();
        Auth::loginUsingId($uid);
        $r->session()->put('workspace',$oid);
        if ($demo) $r->session()->put('demo',$oid);
        $m=DB::table('memberships')->where(['org_id'=>$oid,'user_id'=>$uid])->firstOrFail();
        Org::record($oid,$m->role,$uid,'session.started','user',$uid);
        return redirect($m->role==='admin' && DB::table('organizations')->where('id',$oid)->value('status')==='setup'?'/app/setup':'/app');
    }

    public function signup(Request $r)
    {
        [$oid,$uid]=DB::transaction(function() use($r) {
            [$oid,$uid]=self::provision($r->validate(self::fields()));
            app(Referral::class)->attribute($r,$oid);
            return [$oid,$uid];
        });
        return $this->start($r,$uid,$oid);
    }

    public function login(Request $r)
    {
        $v=$r->validate(['email'=>'required|email','password'=>'required|string|max:1024']);
        $u=User::where('email',strtolower($v['email']))->first();
        if (!$u || !Hash::check($v['password'],$u->password)) {
            if ($u?->feesync_role==='super_admin') Org::record(null,'system',null,'owner.login_failed','user',$u->id);
            throw ValidationException::withMessages(['email'=>'Check your sign-in details.']);
        }
        if ($u->feesync_role==='super_admin') {
            abort_unless(in_array(config('mail.default'),['smtp','ses','postmark','resend','mailgun','array']) &&
                (config('mail.default')!=='array' || app()->environment('testing')),503,'A delivery mailer is required for owner access.');
            $r->session()->invalidate(); $r->session()->regenerateToken();
            $code=(string)random_int(10000000,99999999);
            Mail::raw("FeeSync sign-in code $code. It expires in five minutes.",fn($m)=>$m->to($u->email)->subject('FeeSync sign-in'));
            $r->session()->put('factor',[$u->id,Hash::make($code),time()+300]);
            Org::record(null,'super_admin',$u->id,'factor.sent','user',$u->id);
            return redirect('/verify');
        }
        $oid=DB::table('memberships')->where('user_id',$u->id)->value('org_id');
        abort_unless($oid,403);
        return $this->start($r,$u->id,$oid);
    }

    public function verify(Request $r)
    {
        [$uid,$hash,$until]=$r->session()->pull('factor',[null,null,0]);
        if (!$uid || time()>$until || !Hash::check((string)$r->input('code'),$hash)) {
            Org::record(null,'system',$uid,'factor.failed','user',$uid);
            return redirect('/access')->withErrors(['email'=>'Code invalid or expired. Sign in again.']);
        }
        $r->session()->invalidate(); $r->session()->regenerateToken();
        Auth::loginUsingId($uid);
        $r->session()->put(['verified_owner'=>$uid,'expires'=>time()+1800]);
        Org::record(null,'super_admin',$uid,'factor.verified','user',$uid);
        return redirect('/owner');
    }

    public function demo(Request $r)
    {
        abort_unless(config('platform.demo'),404);
        [$oid,$uid]=DB::transaction(function() {
            $oid=Org::create('Willow Gardens','society',true);
            DB::table('organizations')->where('id',$oid)->update(['status'=>'pilot','verification_mode'=>'BANK_MATCH']);
            $uid=self::account(['name'=>'Demo manager','email'=>Str::uuid().'@example.invalid','password'=>Str::random(48)]);
            $ctx=Org::system($oid);
            $ctx->table('memberships')->insert(['org_id'=>$oid,'user_id'=>$uid,'role'=>'admin']);
            foreach (['Ananya Rao','Kabir Das','Nia Sen','Dev Kumar'] as $i=>$name) {
                $base=['org_id'=>$oid,'created_at'=>now()];
                $pid=$ctx->table('payers')->insertGetId($base+compact('name'));
                $unit=$ctx->table('billable_units')->insertGetId($base+['payer_id'=>$pid,'external_ref'=>'B-20'.$i,'name'=>'B-20'.$i,'type'=>'flat']);
                $ctx->table('unit_payers')->insert($base+['unit_id'=>$unit,'payer_id'=>$pid]);
                $cid=$ctx->table('charges')->insertGetId($base+['unit_id'=>$unit,'amount'=>1500,'title'=>'Building maintenance','due_date'=>now()->addDays($i-2)->toDateString(),'cycle'=>'monthly']);
                if ($i===3) continue;
                $p=app(Ledger::class)->submit($ctx,$cid,$pid,['amount'=>1500,'date'=>now()->toDateString(),'ref'=>'DEMO8012000'.$i],'portal','demo'.$i);
                if ($i<2) app(Ledger::class)->confirm($ctx,$p->id,$p->reported_ref,$i?'750':'1500');
            }
            return [$oid,$uid];
        });
        return $this->start($r,$uid,$oid,true);
    }
}
