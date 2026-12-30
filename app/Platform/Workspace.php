<?php
namespace App\Platform;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

final class Workspace
{
    public function handle(Request $r,Closure $next)
    {
        if (!$r->user()) return redirect('/access');
        $oid=(int)$r->session()->get('workspace');
        $uid=$r->user()->id;
        $support=null;
        if ($r->session()->has('support')) {
            OwnerGate::check($r);
            $support=$uid; $uid=(int)$r->session()->get('support');
        }
        $m=DB::table('memberships')->where(['org_id'=>$oid,'user_id'=>$uid])->first();
        $org=DB::table('organizations')->where('id',$oid)->whereIn('status',['pilot','live','setup'])->first();
        abort_unless($m && $org && $m->role!=='disabled',403);
        $pid=null;
        if ($m->role==='payer') {
            $pid=DB::table('payers')->where(['org_id'=>$oid,'user_id'=>$uid])->value('id');
            abort_unless($pid && (json_decode($org->channels_json??'{}',true)['portal']??false),403);
        }
        if ($org->is_demo) abort_unless(config('platform.demo') && $r->session()->get('demo')===$oid,403);
        $ctx=new Org($org,$m->role,$uid,$pid,$support);
        $rateKey='platform-org:'.$oid;
        $limit=(int)($ctx->options('settings')['requests_per_minute']??600);
        abort_if(\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($rateKey,$limit),429);
        \Illuminate\Support\Facades\RateLimiter::hit($rateKey,60);
        if ($org->slug==='legacy-school') abort_unless(Legacy::currentAccess($ctx),403);
        app()->instance(Org::class,$ctx);
        View::share('ctx',$ctx);
        if ($org->slug==='legacy-school' && !$r->isMethodSafe()) abort(403,'Use the existing portal to edit these records.');
        if (config('platform.preview') && $r->is('app/chat*','app/bank/razorpay','app/accounting/zoho')) abort(403);
        if ($org->is_demo && ($r->is('app/chat*','app/team*','app/setup*','app/import*','app/privacy*'))) abort(403);
        if ($m->role==='viewer' && !$r->isMethodSafe()) abort(403);
        if ($support && !$r->isMethodSafe() && $r->is('app/setup*','app/import*','app/team*','app/consent','app/privacy*')) abort(403);
        if ($support) $ctx->audit('support.access','route',null,null,['path'=>$r->path(),'method'=>$r->method()]);
        $response=$next($r); $response->headers->set('Cache-Control','private, no-store'); return $response;
    }
}
