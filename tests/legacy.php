<?php

use App\Platform\Finance;
use App\Platform\Ledger;
use App\Platform\Legacy;
use App\Platform\Org;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

require __DIR__.'/platform-bootstrap.php';
$checks = 0;
$check = function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
};
$legacy = app(Legacy::class);
$legacy->sync();
$check(!DB::table('organizations')->exists(),'No legacy tenancy on an unrelated database');
(require database_path('standalone/2026_01_01_000001_create_fee_system_tables.php'))->up();

// These subsets mirror the MySQL-only office migrations. All test tables live in memory.
DB::statement('CREATE TABLE feesync_guardians (student_id TEXT, user_id INTEGER, PRIMARY KEY(student_id,user_id))');
DB::statement('CREATE TABLE fee_cases (id INTEGER PRIMARY KEY, invoice_id INTEGER, parent_id INTEGER,
    amount_inr DECIMAL(10,2), transaction_reference TEXT, printed_date TEXT, printed_time TEXT,
    payee TEXT, confidence TEXT, state TEXT, escalated_at TEXT, created_at TEXT)');
DB::statement('CREATE TABLE fee_receipts (invoice_id INTEGER PRIMARY KEY, case_id INTEGER UNIQUE,
    school_name TEXT, student_name TEXT, fee_period TEXT, account_code TEXT, utr TEXT,
    amount DECIMAL(10,2), paid_on TEXT, created_at TEXT, confirmed_by INTEGER, bank_txn_id INTEGER,
    UNIQUE(account_code,utr))');

$time = '2025-02-05 00:15:00';
DB::table('school_settings')->insert(['school_name'=>'Demo campus','upi_id'=>'old@sample']);
$account = fn($name,$role) => DB::table('users')->insertGetId(['name'=>$name,
    'email'=>$name.'@example.invalid','feesync_role'=>$role,'password'=>'never-used']);
$a = $account('first','parent');
$b = $account('second','parent');
$office = $account('office','admin');
$foreign = Org::create('Independent', 'society');
DB::table('memberships')->insert(['org_id'=>$foreign, 'user_id'=>$b, 'role'=>'viewer']);
DB::table('billable_units')->insert(['org_id'=>$foreign, 'external_ref'=>'A', 'name'=>'Unrelated']);

foreach (['A','B','C','D','E'] as $ref) {
    DB::table('students')->insert(['student_id'=>$ref,'full_name'=>'Example '.$ref,'class_section'=>'7A',
        'parent_name'=>'Unlinked', 'parent_phone'=>$ref==='D' ? '9800000002' : '9800000001']);
}
foreach ([['A',$a],['B',$a],['A',$b]] as [$ref,$uid]) {
    DB::table('feesync_guardians')->insert(['student_id'=>$ref,'user_id'=>$uid]);
}
foreach ([[11,'A','Paid'],[12,'B','Verification_Pending'],[13,'C','Pending'],[14,'B','Paid'],[15,'D','Disputed']] as [$invoice,$ref,$status]) {
    DB::table('fee_invoices')->insert(['invoice_id'=>$invoice,'student_id'=>$ref,'fee_period'=>'Materials',
        'amount_due'=>'500.00','status'=>$status,'due_date'=>'2025-02-04','created_at'=>$time,'updated_at'=>$time]);
}
foreach ([[23,11,'Paid'],[24,12,'Review'],[25,null,'Unattributed'],[26,12,'Duplicate']] as [$id,$invoice,$state]) {
    DB::table('fee_cases')->insert(['id'=>$id,'invoice_id'=>$invoice,'parent_id'=>$a,'transaction_reference'=>'TX-'.$id,
        'amount_inr'=>500,'printed_date'=>'2025-02-04','printed_time'=>'18:30:00','payee'=>'Example',
        'confidence'=>'{"amount":0.9}','state'=>$state,'created_at'=>$time]);
}
$receipt = fn($invoice,$case,$account,$reviewer) => DB::table('fee_receipts')->insert(['invoice_id'=>$invoice,
    'case_id'=>$case,'student_name'=>'Snapshot','school_name'=>'Original name','fee_period'=>'Materials',
    'account_code'=>$account,'utr'=>'TEST1234','amount'=>500,'paid_on'=>'2025-02-04','created_at'=>$time,
    'confirmed_by'=>$reviewer,'bank_txn_id'=>$reviewer ? null : 19]);
$receipt(11,23,'A',$office);
$receipt(14,null,'B',null);

$source = function () {
    $data = [];
    foreach (['users','school_settings','students','feesync_guardians','fee_invoices','fee_cases','fee_receipts'] as $table) {
        $data[$table] = DB::table($table)->orderBy('rowid')->get()->toJson();
    }
    return $data;
};
$original = $source();
$legacy->sync();
$ctx = Org::system(DB::table('organizations')->where('slug','legacy-school')->value('id'));
$admin = new Org($ctx->org,'admin',$office);
$check($ctx->org->name==='Demo campus' && $ctx->options('payment_details')['upi']==='old@sample','Campus settings projected');
$unit = fn($ref) => $ctx->table('billable_units')->where('external_ref',$ref)->firstOrFail();
$charge = fn($id) => $ctx->table('charges')->where('legacy_invoice_id',$id)->firstOrFail();
$report = fn($id) => $ctx->table('payment_reports')->where('request_key','legacy:'.$id)->firstOrFail();
$payer = $ctx->table('payers')->where('user_id',$a)->firstOrFail();
$check($ctx->table('memberships')->count()===3,'Only original parents and admins');
$check($ctx->table('unit_payers')->where('unit_id',$unit('A')->id)->count()===2,'Two authorized payers');
$check($ctx->table('unit_payers')->where('payer_id',$payer->id)->count()===2,'Shared phone grants no access');
$check($unit('C')->payer_id===null,'No inferred signed-in link');
$check($ctx->table('payers')->where('id',$unit('D')->payer_id)->whereNull('user_id')->exists(),'Anonymous contact remains anonymous');
$check($ctx->table('receipts')->count()===2 && $ctx->table('verifications')->count()===2,'Both historical receipts mapped');
$check($ctx->table('receipts')->where('receipt_number',11)->value('payment_report_id')===$report(23)->id,'Case receipt matches original report');
$check($report('invoice-14')->status==='verified' && $report('invoice-14')->payer_id===null,'Older receipt without a case');
$check($report(24)->status==='under_review' && $report(26)->status==='rejected','Review and duplicate mapping');
$check($report(25)->charge_id===null && $report(25)->unit_id===null,'Unattributed report remains open');
$check(json_decode($report(24)->ocr_json,true)['time']==='18:30:00','OCR metadata projection');
$check($charge(15)->status==='escalated' && $charge(11)->paid_amount==500,'Disputed and paid states');
$check($ctx->table('alerts')->count()===0,'No duplicate notices during migration');
$ids = function () use ($ctx) {
    $tables = ['memberships','payers','billable_units','unit_payers','charges','payment_reports','verifications','receipts'];
    return array_map(fn($table) => $ctx->table($table)->orderBy('id')->pluck('id')->all(), $tables);
};
$initial = $ids();
$legacy->sync();
$check($initial===$ids(),'Second run preserves all mapped IDs');
$check($source()===$original,'Source tables unchanged by projection');
$check(app(Finance::class)->metrics($ctx,'2025-02')['recovered_amount']==='1000.00','No double-counted receipts');

$family = new Org($ctx->org,'payer',$a,$payer->id);
$check(Legacy::currentAccess($family) && Legacy::currentAccess($admin),'Current family and staff authorized');
$check(!Legacy::currentAccess(new Org($ctx->org,'payer',$b,$payer->id)),'Payer identity must match the effective user');
$ledger = app(Ledger::class);
foreach ([
    fn() => $ledger->submit($admin,$charge(12)->id,$payer->id,['amount'=>'500'],'portal','try'),
    fn() => $ledger->confirm($admin,$report(24)->id,'FRESH123','500.00'),
    fn() => $ledger->reject($admin,$report(24)->id,'test'),
] as $action) {
    try {
        $action();
        $check(false,'Projected case could be settled or changed');
    } catch (RecordNotFoundException) {
        $check(true,'Legacy write blocked');
    }
}

DB::table('school_settings')->update(['upi_id'=>'revised@sample']);
DB::table('users')->where('id',$office)->update(['feesync_role'=>'none']);
DB::table('feesync_guardians')->where('student_id','A')->delete();
DB::table('students')->where('student_id','E')->delete();
DB::table('fee_invoices')->where('invoice_id',12)->update(['status'=>'Paid']);
DB::table('fee_cases')->where('id',24)->update(['state'=>'Paid']);
$receipt(12,24,'C',$office);
$check(!Legacy::currentAccess($family), 'Loss of one child blocks a stale family projection before sync');
$check(!Legacy::currentAccess($admin), 'Staff role revocation effective before sync');
$updated = $source();
$legacy->sync();
$legacy->sync();
$check(Org::system($ctx->id)->options('payment_details')['upi']==='revised@sample','Settings refresh');
$check($ctx->table('memberships')->count()===1 && $ctx->table('memberships')->value('user_id')===$a,'Role and guardian revocation');
$check(!$ctx->table('unit_payers')->where('unit_id',$unit('A')->id)->exists() && $report(23)->payer_id===null,'Removed guardian loses unit and receipt access');
$check(!$unit('E')->active,'Departed record retired');
$check($charge(12)->paid_amount==500 && $report(24)->status==='verified','Later source approval reflected');
$check($ctx->table('receipts')->count()===3 && $ctx->table('verifications')->count()===3,'Later receipt issued once');
$check(DB::table('memberships')->where('org_id',$foreign)->value('role')==='viewer'
    && DB::table('billable_units')->where('org_id',$foreign)->value('name')==='Unrelated','Other tenant unchanged');
$check($source()===$updated,'Later source tables preserved');
$check(Legacy::currentAccess($family), 'Remaining family access restored after resync');
echo "PASS $checks legacy projection checks on isolated SQLite fixtures.\n";
