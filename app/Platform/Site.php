<?php
namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Mail};
use App\Http\Controllers\FamilyPortal;

final class Site
{
    public function home(Request $r)
    {
        if ($r->user()) {
            if ($r->session()->has('workspace')) return redirect('/app');
            if ($r->user()->feesync_role==='super_admin') return redirect('/owner');
            return app()->call([app(FamilyPortal::class),'home']);
        }
        DB::table('site_events')->insert(['event'=>'visit','created_at'=>now()]);
        return view('platform.site');
    }

    public function page(string $page)
    {
        $probe=$page==='status'?DB::table('platform_runs')->where('task','uptime')->latest('id')->first():null;
        return view('platform.info',compact('page','probe'));
    }

    public function interest()
    {
        DB::table('site_events')->insert(['event'=>'cta','created_at'=>now()]);
        return response()->noContent();
    }

    public function pilot(Request $r)
    {
        $v=$r->validate(['name'=>'required|string|max:100','organization'=>'required|string|max:130','size'=>'required|integer|min:1|max:10000000',
            'type'=>'required|in:'.implode(',',array_keys(Org::PRESETS)),'phone'=>['required','regex:/^\+?[0-9 ()-]{8,24}$/D'],'website'=>'prohibited']);
        unset($v['website']);
        $id=DB::table('pilot_leads')->insertGetId($v+['created_at'=>now()]);
        Org::record(null,'system',null,'pilot.requested','lead',$id);
        DB::table('site_events')->insert(['event'=>'pilot','created_at'=>now()]);
        if ($email=config('platform.owner_email')) {
            try { Mail::raw("New pilot enquiry #$id. Sign in at ".url('/owner'),fn($m)=>$m->to($email)->subject('FeeSync pilot enquiry')); }
            catch (\Throwable $e) { report($e); Org::record(null,'system',null,'lead.mail_failed','lead',$id); }
        }
        return redirect('/#pilot')->with('status','Thank you. Your pilot request is saved.');
    }
}
