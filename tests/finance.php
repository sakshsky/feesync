<?php

use App\Platform\Finance;
use App\Platform\FinanceController;
use App\Platform\FinanceOwner;
use App\Platform\FinanceTerms;
use App\Platform\Ledger;
use App\Platform\Org;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/platform-bootstrap.php';

$checks = 0;
function financeCheck(bool $pass, string $message): void {
    global $checks;
    if (!$pass) throw new RuntimeException($message);
    $checks++;
}

$terms = ['per_unit'=>'9.25', 'retainer'=>'25.50', 'retainer_count'=>2, 'success_pct'=>'2.50',
    'setup_fee'=>'6.75', 'minutes_saved'=>6, 'api_cost'=>'0.40', 'hosting_cost'=>'1.00',
    'acquisition_cost'=>'10.00', 'baseline_pct'=>'10.00'];
foreach (['PER_STUDENT'=>'18.50','RETAINER'=>'51.00','SUCCESS_FEE'=>'2.50','HYBRID'=>'53.50'] as $model => $expected) {
    financeCheck(FinanceTerms::calculate($model, $terms, 2, 10000, false)['fee_amount'] === $expected, $model);
}
financeCheck(FinanceTerms::calculate('SUCCESS_FEE',$terms,1,20,false)['fee_amount']==='0.01','round half up once');
financeCheck(FinanceTerms::decimal(FinanceTerms::paise('9876543212345.67'))==='9876543212345.67','decimal roundtrip');

Carbon::setTestNow(Carbon::parse('2025-01-03 18:30:00','UTC'));
$id = Org::create('Marina Cooperative', 'society');
$other = Org::create('Other site', 'gym');
DB::table('organizations')->where('id',$id)->update(['status'=>'pilot','billing_json'=>json_encode($terms),'billing_model'=>'HYBRID']);
$admin = new Org(Org::system($id)->org, 'admin');
$owner = Org::owner($id);
$user = DB::table('users')->insertGetId(['email'=>'payer@example.invalid','name'=>'Example','password'=>'unused']);
$payer = DB::table('payers')->insertGetId(['org_id'=>$id,'user_id'=>$user,'name'=>'Example']);
$family = new Org($admin->org, 'payer', $user, $payer);
foreach (['one','two','inactive'] as $name) {
    $units[$name] = DB::table('billable_units')->insertGetId(['org_id'=>$id, 'name'=>$name, 'external_ref'=>$name, 'active'=>$name!=='inactive']);
    DB::table('unit_payers')->insert(['org_id'=>$id,'unit_id'=>$units[$name],'payer_id'=>$payer]);
}
$seed = fn(string $key, string $frequency) => DB::table('charges')->insertGetId([
    'org_id'=>$id,'unit_id'=>$units[$key],'title'=>'Maintenance','amount'=>'100.00','due_date'=>'2025-01-31','cycle'=>$frequency,
]);
$monthly = $seed('one', 'monthly');
$quarterly = $seed('two', 'quarterly');
$seed('inactive', 'monthly');
$foreign = DB::table('billable_units')->insertGetId(['org_id'=>$other,'name'=>'Hidden','external_ref'=>'one']);
DB::table('charges')->insert(['org_id'=>$other,'unit_id'=>$foreign,'title'=>'Hidden','amount'=>'99999.00','due_date'=>'2025-01-31','cycle'=>'monthly']);

$service = app(Finance::class);
$ledger = app(Ledger::class);
foreach ([[$monthly,'40.25','AA102'],[$quarterly,'100.00','AB103']] as [$charge,$amount,$reference]) {
    $report = $ledger->submit($family,$charge,$payer,['amount'=>$amount,'ref'=>$reference],'portal',$reference);
    $receipt = $ledger->confirm($admin,$report->id,$reference,$amount);
    $ledger->confirm($admin,$report->id,$reference,$amount);
}
DB::table('chat_events')->insert(['org_id'=>$id, 'payer_id'=>$payer, 'kind'=>'reminder','direction'=>'out',
    'status'=>'delivered','event_key'=>'one','sent_at'=>now()]);
$m = $service->metrics($admin,'2025-01');
financeCheck($m['active_units']===2 && $m['paid']===1 && $m['partial']===1 && $m['pending']===1, 'scoped cohorts');
financeCheck($m['recovered_amount']==='140.25' && $m['days_to_payment']===3.0, 'verified totals and IST');
financeCheck($m['cost']==='1.40' && $m['hours_saved']===0.1 && $m['contacted']===1, 'sent reminders and economics');
try {
    $service->invoice($owner,'2025-01');
    financeCheck(false, 'Open cycle cannot be final');
} catch (ValidationException) { financeCheck(true, 'open cycle blocked'); }
Carbon::setTestNow(Carbon::parse('2025-02-01 00:00:00', 'Asia/Kolkata'));
financeCheck($service->generate($admin,'2025-02')===['standard'=>1,'arrears'=>1], 'inactive units and non-quarter month');
financeCheck($service->generate($admin,'2025-02')===['standard'=>0,'arrears'=>0], 'cycle idempotency');
financeCheck($admin->table('charges')->where('kind','arrears')->value('amount')==59.75, 'opening balance');
financeCheck($service->metrics($admin,'2025-02')['assessed']==='100.00','arrears excluded from assessment');
financeCheck($admin->table('charges')->where('kind','standard')->where('parent_charge_id',$monthly)->value('due_date')==='2025-02-28','month-end clipping');
$report = $ledger->submit($family,$monthly,$payer,['amount'=>'59.75','ref'=>'BA910'],'portal','BA910');
$ledger->confirm($admin,$report->id,'BA910','59.75');
financeCheck($service->metrics($admin,'2025-02')['recovered_amount']==='59.75','late receipt in exact IST cycle');
$bill = $service->invoice($owner,'2025-01');
financeCheck($bill->fee_amount==61.26 && $bill->recovered_amount==140.25, 'hybrid invoice and setup');
financeCheck($service->invoice($owner,'2025-01')->id===$bill->id, 'idempotent invoice');
$service->markPaid($owner,$bill->id);
$service->markPaid($owner,$bill->id);
financeCheck($admin->table('audit_logs')->where('action','billing.paid')->count()===1, 'single paid event');
try {
    $service->markPaid(Org::owner($other),$bill->id);
    financeCheck(false, 'cross-org settlement accepted');
} catch (\Illuminate\Database\RecordNotFoundException) { financeCheck(true,'cross-org settlement blocked'); }
try {
    $service->invoice($admin,'2025-01');
    financeCheck(false,'org issued invoice');
} catch (HttpException $e) { financeCheck($e->getStatusCode()===403, 'owner only'); }
Carbon::setTestNow(Carbon::parse('2025-04-01 00:00:00', 'Asia/Kolkata'));
financeCheck($service->invoice($owner,'2025-02')->fee_amount==52.49, 'setup billed only once');
$service->generate($admin,'2025-03');
financeCheck($admin->table('charges')->where('due_date','2025-03-31')->count()===1, 'anchor survives February');
financeCheck($service->generate($admin,'2025-04')===['standard'=>2,'arrears'=>2], 'quarterly and monthly generation');
financeCheck(DB::table('charges')->where('org_id',$other)->count()===1,'foreign charges unchanged');
$controller = app(FinanceController::class);
$portfolio = app(FinanceOwner::class);
$request = Request::create('/app/finance', 'GET', ['cycle'=>'2025-01']);
foreach (['pilot','case-study','invoice'] as $kind) {
    financeCheck(str_starts_with($controller->download($admin,$request,$kind)->getContent(),'%PDF-'), $kind);
}
financeCheck(str_starts_with($controller->statement($family)->getContent(), '%PDF-'), 'family statement PDF');
financeCheck(str_starts_with($portfolio->updatePdf($request)->getContent(), '%PDF-'), 'investor report PDF');
View::share('ctx',$admin);
financeCheck(str_contains($controller->index($admin,$request)->render(),'Recovery by due date'), 'dashboard');
View::share('ctx',null);
financeCheck(str_contains($portfolio->index($request)->render(),'Portfolio economics'), 'portfolio');
financeCheck(str_contains($portfolio->show($request,$id)->render(),'Issued invoices'), 'invoice admin');
$viewer = new Org($admin->org,'viewer');
foreach ([
    fn() => $controller->index($family,$request),
    fn() => $controller->download($viewer,$request,'invoice'),
    fn() => FinanceController::invoicePdf($admin, '2025-01', true),
    fn() => $controller->generate($viewer),
] as $restricted) {
    try {
        $restricted();
        financeCheck(false, 'Role restriction missing');
    } catch (HttpException $e) {
        financeCheck($e->getStatusCode()===403, 'Role restriction enforced');
    }
}
try {
    $controller->statement(new Org(Org::system($other)->org,'payer',$user,$payer));
    financeCheck(false,'Payer obtained cross-organization statement');
} catch (\Illuminate\Database\RecordNotFoundException) {
    financeCheck(true,'Cross-organization statement blocked');
}
echo "PASS $checks finance checks, including two recurrence cycles, scoped approvals, invoices and five PDF exports.\n";
