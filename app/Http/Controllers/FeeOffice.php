<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FeeRegister;
use App\Services\RegisterCsv;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class FeeOffice
{
    public function index(Request $r)
    {
        $q=trim((string)$r->query('q',''));
        $students=DB::table('students')->when($q!=='',fn ($s)=>$s->where(fn($f)=>$f->where('student_id','like',"%$q%")->orWhere('full_name','like',"%$q%")
            ->orWhere('class_section','like',"%$q%")->orWhere('parent_phone','like',"%$q%")));
        $students=$students->orderBy('student_id')->paginate(20,['*'],'students')->withQueryString();
        $families=DB::table('feesync_guardians as g')->join('users as u','u.id','=','g.user_id')
            ->whereIn('student_id',$students->pluck('student_id'))->select('g.student_id','u.email','u.id')->get()->groupBy('student_id');
        $invoices=DB::table('fee_invoices as i')->join('students as s','s.student_id','=','i.student_id')
            ->when($q!=='',fn($b)=>$b->where(fn($f)=>$f->where('s.student_id','like',"%$q%")->orWhere('s.full_name','like',"%$q%")
                ->orWhere('i.invoice_id','=',$q)->orWhere('s.class_section','like',"%$q%")))
            ->orderByDesc('invoice_id')->paginate(20,['i.*','s.full_name'],'invoices')->withQueryString();
        $totals=DB::table('fee_invoices')->selectRaw("COALESCE(SUM(CASE WHEN status='Paid' THEN amount_due ELSE 0 END),0) AS collected, COALESCE(SUM(CASE WHEN status<>'Paid' THEN amount_due ELSE 0 END),0) AS outstanding")->first();
        return view('office.register',compact('students','families','invoices','q','totals'));
    }

    public function save(Request $r,string $kind,FeeRegister $service)
    {
        $row=[];
        foreach (FeeRegister::HEADERS[$kind] as $key) {$row[$key]=(string)$r->string($key)->trim();}
        try {
            DB::transaction(fn()=>match($kind){'students'=>$service->student($row),'families'=>$service->family($row),'fees'=>$service->fee($row)},3);
        } catch (DomainException $e) {return redirect('/school/register')->withErrors([$e->getMessage()])->withInput();}
        return redirect('/school/register')->with('status','Saved to the school register.');
    }

    public function upload(Request $r,string $kind,RegisterCsv $csv)
    {
        $r->validate(['csv'=>'required|file|max:4096']);
        try {$summary=$csv->import($kind,$r->file('csv')->getRealPath());}
        catch (DomainException $e) {return redirect('/school/register')->withErrors([$e->getMessage().' Import rolled back.']);}
        $report="Processed {$summary['processed']} rows.";
        return redirect('/school/register')->with('status',$report);
    }

    public function download(Request $r,string $kind,RegisterCsv $csv)
    {
        $template=$r->boolean('template');
        return response()->streamDownload(function () use ($csv,$kind,$template) {
            $stream=fopen('php://output','wb'); $csv->write($kind,$stream,$template); fclose($stream);
        },'feesync-'.$kind.($template?'-template':'').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }

    public function invitation(Request $r)
    {
        $email=$r->validate(['email'=>'required|email|max:254'])['email'];
        $user=User::where('email',$email)->where('feesync_role','parent')->firstOrFail();
        abort_unless(DB::table('feesync_guardians')->where('user_id',$user->id)->exists(),404);
        $token=Str::random(64);
        DB::table('fee_parent_invitations')->upsert([['user_id'=>$user->id,'digest'=>hash('sha256',$token),'expires_at'=>now()->addHours(24)]],['user_id'],['digest','expires_at']);
        return redirect('/school/register')->with('invitation',rtrim(config('app.url'),'/').'/parent/setup/'.$token);
    }

    public function activate(Request $r,string $token)
    {
        $r->validate(['password'=>'required|string|min:14|max:72|confirmed']);
        DB::transaction(function () use ($r,$token) {
            $inv=DB::table('fee_parent_invitations')->where('digest',hash('sha256',$token))->where('expires_at','>',now())->lockForUpdate()->first();
            abort_unless($inv,410);
            $n=DB::table('users')->where('id',$inv->user_id)->where('feesync_role','parent')->update(['password'=>Hash::make($r->password),'updated_at'=>now()]);
            abort_unless($n,410);
            DB::table('fee_parent_invitations')->where('user_id',$inv->user_id)->delete();
        });
        return redirect('/login')->with('status','Password saved. Sign in with your school-linked email.');
    }

    public function unlink(int $parent,string $student)
    {
        DB::table('feesync_guardians')->where('user_id',$parent)->where('student_id',$student)->delete();
        return redirect('/school/register')->with('status','Parent access to this student was removed.');
    }
}
