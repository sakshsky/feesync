<?php

use App\Platform\Ledger;
use App\Platform\Operations;
use App\Platform\Org;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/platform-bootstrap.php';

function operationsCheck(bool $pass,string $message): void
{
    if (!$pass) {
        throw new RuntimeException($message);
    }
}
Carbon::setTestNow(Carbon::parse('2027-01-20 12:00','UTC'));
config(['app.url'=>'https://example.invalid','platform.owner_email'=>'ops@example.invalid']);
Http::preventStrayRequests();
Http::fake(['https://example.invalid/up'=>Http::sequence()->push('',200)->push('',503)]);
$ops = app(Operations::class);
operationsCheck($ops->check('uptime') && !$ops->check('uptime'),'Healthy and failed probes recorded');
operationsCheck(DB::table('platform_runs')->where('task','uptime')->count()===2,'Probe samples');
operationsCheck(Mail::getSymfonyTransport()->messages()->count()===1,'Owner received outage notice on array transport');

$org = Org::create('Retention test','custom');
DB::table('organizations')->where('id',$org)->update(['channels_json'=>'{"email":true}', 'status'=>'pilot',
    'compliance_json'=>'{"retention_days":30,"deletion_policy":"retain"}']);
$ctx = Org::system($org);
$other = Org::system(Org::create('Unrelated','custom'));
$otherPayer = $other->table('payers')->insertGetId(['org_id'=>$other->id,'name'=>'Cross org']);
$demo = Org::system(Org::create('Demo','custom',true));
$demo->table('alerts')->insert(['org_id'=>$demo->id,'mail_state'=>'pending','message'=>'Never mail this','event'=>'demo']);
$base = ['org_id'=>$org,'created_at'=>now()];
$accounts = [];
foreach (['admin','accountant','payer'] as $role) {
    $user = DB::table('users')->insertGetId(['name'=>$role,'email'=>$role.'@example.invalid','password'=>'unused','feesync_role'=>'platform']);
    $accounts[$role] = $user;
    $ctx->table('memberships')->insert($base+['role'=>$role,'user_id'=>$user]);
}
$payer = $ctx->table('payers')->insertGetId($base+['name'=>'Private','user_id'=>$accounts['payer'],'email'=>'payer@example.invalid','phone'=>'+12025550123']);
$second = $ctx->table('payers')->insertGetId($base+['name'=>'Private co-payer','email'=>'unrelated@example.invalid']);
$unit = $ctx->table('billable_units')->insertGetId($base+['name'=>'Shared account','external_ref'=>'SHARED','payer_id'=>$payer]);
$charge = $ctx->table('charges')->insertGetId($base+['unit_id'=>$unit,'title'=>'January','amount'=>200,'due_date'=>now()->toDateString()]);
foreach ([$payer,$second] as $pid) {
    $ctx->table('unit_payers')->insert($base+['unit_id'=>$unit,'payer_id'=>$pid]);
}
$ctx->table('service_cases')->insert($base+['kind'=>'complaint','details'=>'Follow up','due_at'=>now()->subHour(),'payer_id'=>$payer]);
$ctx->table('service_cases')->insert($base+['kind'=>'dispute','details'=>'secret-other','due_at'=>now()->addDay(),'payer_id'=>$second]);
$ledger = app(Ledger::class);
$report = $ledger->submit($ctx,$charge,$payer,['amount'=>100,'ref'=>'AA12345','ocr'=>['payee'=>'Sample account']],'portal','one');
$receipt = $ledger->confirm($ctx,$report->id,'AA12345','100');
$ledger->submit($ctx,$charge,$second,['amount'=>30,'ref'=>'BB678901'],'portal','two');
$mine = new Org($ctx->org,'payer',$accounts['payer'],$payer);
$content = $ops->export($mine,$payer)->getContent();
operationsCheck(str_contains($content,'AA12345') && !str_contains($content,'secret-other') && !str_contains($content,'BB678901'),'No unrelated records for shared units');
foreach ([[$mine,$second,403],[new Org($ctx->org,'staff'),$payer,403],[new Org($ctx->org,'admin'),$otherPayer,404]] as [$as,$target,$status]) {
    try {
        $ops->export($as,$target);
        throw new RuntimeException('Unauthorized export');
    } catch (HttpException $e) {
        operationsCheck($status===$e->getStatusCode(),'Export access denied');
    } catch (Illuminate\Database\RecordNotFoundException $e) {
        operationsCheck($status===404,'Cross tenant not found');
    }
}
operationsCheck($ops->check('operations') && $ops->check('operations'),'Operations heartbeat');
operationsCheck($ctx->table('alerts')->where('event','sla')->count()===1,'SLA triggers only once');
operationsCheck($ctx->table('alerts')->where('event','sla')->value('mail_state')==='sent','Admin alert delivered');
operationsCheck($ctx->table('alerts')->where('event','verified')->value('mail_state')==='sent','Receipt notification delivered');
operationsCheck($demo->table('alerts')->value('mail_state')==='off','Demo messages suppressed');

config(['mail.default'=>'log']);
$ctx->notify('escalation','Synthetic failure');
$failed = $ctx->table('alerts')->latest('id')->value('id');
foreach ([0,1,2,4] as $minutes) {
    Carbon::setTestNow(now()->addMinutes($minutes));
    $ops->check('operations');
}
$dead = $ctx->table('alerts')->find($failed);
operationsCheck($dead->attempts===4 && $dead->mail_state==='failed' && $ctx->table('alerts')->where('event','mail_failed')->exists(),'Retries terminate and office is alerted');
config(['mail.default'=>'array']);

$ctx->table('payment_reports')->where('id',$report->id)->update(['created_at'=>now()->subDays(31)]);
$ctx->table('service_cases')->insert($base+['kind'=>'deletion','details'=>'Denied','resolution'=>'request denied',
    'status'=>'resolved','payer_id'=>$payer,'due_at'=>now()]);
DB::table('organizations')->where('id',$demo->id)->update(['created_at'=>now()->subDays(2)]);
operationsCheck($ops->check('purge'),'Purge ran');
operationsCheck(!DB::table('organizations')->where('id',$demo->id)->exists(),'Expired demo removed');
operationsCheck($ctx->table('payment_reports')->find($report->id)->ocr_json===null && $ctx->table('payers')->find($payer)->phone,'Expired OCR cleared, denied deletion leaves profile intact');
$ctx->table('service_cases')->insert($base+['kind'=>'deletion','details'=>'Approved','resolution'=>'ERASE',
    'status'=>'resolved','payer_id'=>$payer,'due_at'=>now()]);
operationsCheck($ops->check('purge') && $ops->check('purge'),'Purge safe on repeat');
operationsCheck(!$ctx->table('payers')->find($payer)->phone && !$ctx->table('memberships')->where('role','payer')->exists(),'Payer profile and login unlinked');
operationsCheck($ctx->table('billable_units')->find($unit)->payer_id===$second && $ctx->table('billable_units')->find($unit)->active,'Co-payer access retained');
operationsCheck($ctx->table('receipts')->find($receipt->id)->reference==='AA12345' && $ctx->table('audit_logs')->where('action','privacy.minimized')->count()===1,'Financial and audit records retained');
DB::table('organizations')->where('id',$org)->update(['status'=>'churned','compliance_json'=>'{"deletion_policy":"delete_on_exit"}']);
operationsCheck($ops->check('purge') && !$ctx->table('payers')->find($second)->email && !$ctx->table('billable_units')->find($unit)->active,'Delete on exit');
operationsCheck($other->table('payers')->find($otherPayer)->name==='Cross org','Unrelated tenant unaffected');
echo "PASS scoped JSON export, SLA, email retries and suppression, uptime, retention, demo cleanup, approved erasure and shared-unit protections.\n";
