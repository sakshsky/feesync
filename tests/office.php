<?php
use App\Platform\{Access,Org,Setup,Office,Quality,Ledger};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,View};
use Illuminate\Validation\ValidationException;
require __DIR__.'/platform-bootstrap.php';

$count=0;
function officeCheck(bool $ok,string $name):void{
    global $count;
    if (!$ok) throw new RuntimeException($name);
    ++$count;
}
[$id,$uid]=Access::provision(['name'=>'QA','organization'=>'Venue','type'=>'society','email'=>'office@example.invalid','password'=>'demo-only-testing']);
DB::table('organizations')->where('id',$id)->update(['verification_mode'=>'BANK_MATCH','status'=>'pilot']);
$ctx=new Org(Org::system($id)->org,'admin',$uid);
View::share('ctx',$ctx);
app(Setup::class)->import($ctx,[['external_ref'=>'01','unit'=>'Garden','payer'=>'Example','phone'=>'+919000000001','email'=>'','title'=>'Rent','amount'=>'400','due_date'=>'2027-01-01','cycle'=>'one_time']]);
$entry=$ctx->table('charges')->first();
$office=app(Office::class);
$post=fn($data)=>Request::create('/app/office','POST',$data);
$new=$post(['unit_id'=>$entry->unit_id,'request_id'=>(string)Illuminate\Support\Str::uuid(),'title'=>'Shared services','amount'=>'125.50','due_date'=>'2027-01-15','cycle'=>'monthly']);
$office->create($new,$ctx);$office->create($new,$ctx);
officeCheck($ctx->table('charges')->count()===2,'Entry replay');
officeCheck(str_contains($office->index($ctx)->render(),'Shared services'),'Register renders');
$waive=$post(['decision'=>'waive','reason'=>'One-time adjustment']);
$second=$ctx->table('charges')->max('id');
$office->state($ctx,$waive,$second);
officeCheck($ctx->table('charges')->find($second)->status==='waived','Waiver');
$escalate=$post(['decision'=>'escalate','reason'=>'Requested callback']);
$office->state($ctx,$escalate,$entry->id);$office->state($ctx,$escalate,$entry->id);
officeCheck($ctx->table('service_cases')->count()===1,'Single SLA case');
$office->state($ctx,$post(['decision'=>'reopen','reason'=>'Reached payer']),$entry->id);
officeCheck($ctx->table('charges')->find($entry->id)->status==='pending','Reopen');
$report=$post(['payer_id'=>$ctx->table('payers')->value('id'),'request_id'=>(string)Illuminate\Support\Str::uuid(),
    'ref'=>'OFF-202701','date'=>'2025-01-01','amount'=>400]);
$office->offline($ctx,$report,app(Ledger::class),$entry->id);
try { $office->state($ctx,$waive,$entry->id); throw new RuntimeException('Pending claim waived'); }
catch (ValidationException $e) { officeCheck(true,'Pending claim protected'); }
$rid=$ctx->table('payment_reports')->value('id');
app(Ledger::class)->confirm(Org::system($id),$rid,'OFF202701','400','BANK_MATCH',1,1.0);
$vid=$ctx->table('verifications')->value('id');
$q=app(Quality::class);
officeCheck(str_contains($q->index($ctx)->render(),'OFF202701'),'Quality review renders');
$failed=$post(['correct'=>0,'reason'=>'Incorrect attribution']);
$q->review($ctx,$failed,$vid);$q->review($ctx,$failed,$vid);
officeCheck($ctx->table('match_reviews')->count()===1,'Review retry');
officeCheck($ctx->table('service_cases')->where('kind','false_confirmation')->count()===1,'Error review opens one case');
officeCheck($ctx->table('receipts')->count()===1 && (int)$ctx->table('receipts')->sum('amount')===400,'History preserved');
officeCheck(Quality::stats($id)['Confirmed errors']===1 && Quality::stats($id)['Reviewed accuracy']==='0%','Accuracy denominator');
officeCheck(Quality::stats(Org::create('Other','custom'))['Matches checked']===0,'Sample isolation');
echo "PASS $count office register, escalation, offline and accuracy checks.\n";
