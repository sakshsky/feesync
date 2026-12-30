<?php
namespace App\Platform;

use Closure;
use Illuminate\Http\Request;

final class OwnerGate
{
    public static function check(Request $r): void
    {
        abort_unless($r->user()?->feesync_role==='super_admin' &&
            $r->session()->get('verified_owner')===$r->user()->id &&
            $r->session()->get('expires',0)>time(),403,'Sign in again with both factors.');
    }

    public function handle(Request $r,Closure $next)
    {
        self::check($r);
        abort_if($r->session()->has('support') && !$r->is('owner/exit'),403);
        Org::record(null,'super_admin',$r->user()->id,'owner.access','route',null,null,
            ['path'=>$r->path(),'method'=>$r->method()]);
        \Illuminate\Support\Facades\View::share('ctx',null);
        $response=$next($r); $response->headers->set('Cache-Control','private, no-store'); return $response;
    }
}
