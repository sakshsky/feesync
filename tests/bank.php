<?php
// php tests/bank.php — synthetic credits, SQLite in memory, no provider calls.
use App\Platform\BankController;
use App\Platform\BankCsv;
use App\Platform\BankMatcher;
use App\Platform\BankReconciler;
use App\Platform\Ledger;
use App\Platform\Org;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/platform-bootstrap.php';
set_exception_handler(static function (Throwable $e) {
    fwrite(STDERR, $e."\n");
    exit(1);
});
$checks = 0;
function checkBank(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
}
function expectBankFailure(string $class, Closure $fn): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            throw $e;
        }
        checkBank(true, $class);
        return;
    }
    throw new RuntimeException('Expected exception '.$class);
}

$mapping = ['date'=>'Date','amount'=>'INR','reference'=>'UTR','payer_name'=>'Sender','direction'=>'Dr/Cr'];
$parse = function (string $data, ?array $map = null, bool $split = false) use ($mapping): array {
    $f = tmpfile();
    try {
        fwrite($f, "\xEF\xBB\xBFDate,INR,UTR,Sender,Dr/Cr,Extra\n".$data);
        fflush($f);
        return (new BankCsv)->parse(stream_get_meta_data($f)['uri'], $map ?? $mapping, 'd/m/Y', '2026-12-30', $split);
    } finally {
        fclose($f);
    }
};
$valid = "20/12/2026,\"₹1,23,456.75\",00-aBc/123,Sam Costa,Cr,private\n";
$sample = $parse($valid."20/12/2026,100,123,Sam,Dr,skip\n");
checkBank($sample['debits'] === 1 && count($sample['credits']) === 1, 'Ignore debits');
checkBank($sample['credits'][0]['reference'] === '00ABC123' && $sample['credits'][0]['amount'] === '123456.75', 'Normalize credit');
checkBank(!str_contains(json_encode($sample), 'private'), 'Unmapped columns discarded');
foreach (['31/02/2026,10,ABC,,,', '31/12/2026,10,ABC,Sam,C,', '20/12/2026,-2,ABC,Sam,C,', '20/12/2026,5.345,ABC,Sam,C,',
          '20/12/2026,"1,2",AB,Sam,C,', '20/12/2026,5,2.12E+10,Sam,C,', '20/12/2026,5,X,Sam,UNKNOWN,', 'bad,row'] as $bad) {
    expectBankFailure(DomainException::class, fn () => $parse($valid.$bad));
}
expectBankFailure(DomainException::class, fn () => $parse($valid, ['amount'=>'Date'] + $mapping));
$split = $parse("20/12/2026,123.25,CR001,Sam,0.00,\n20/12/2026,,DR001,Sam,40,\n20/12/2026,0,DR002,Sam,2.10,\n20/12/2026,5,CR002,Sam,-,\n", null, true);
checkBank($split['debits'] === 2 && array_column($split['credits'], 'amount') === ['123.25', '5.00'], 'Split amounts identify only positive credits');
foreach (['20/12/2026,10,ABC,Sam,10,', '20/12/2026,0,ABC,Sam,0,', '20/12/2026,10,ABC,Sam,CR,', '20/12/2026,,ABC,Sam,-5,'] as $bad) {
    expectBankFailure(DomainException::class, fn () => $parse("20/12/2026,10,ABC,Sam,,\n".$bad, null, true));
}
checkBank(BankMatcher::similarity('Sam Costa', 'COSTA, SAM') === 1.0, 'Reordered names');
checkBank(BankMatcher::similarity('Sam Costa', 'Samuel Costa') > 0.6, 'Fuzzy sender');
$bank = app(BankReconciler::class);
$controller = app(BankController::class);
$ledger = app(Ledger::class);
$newOrg = function ($mode) {
    $id = Org::create('Test '.$mode, 'society');
    DB::table('organizations')->where('id', $id)->update(['status'=>'pilot', 'verification_mode'=>$mode]);
    return new Org(Org::system($id)->org, 'admin', 1);
};
$org = $newOrg('BANK_MATCH');
$other = $newOrg('BANK_MATCH');
$manual = $newOrg('ADMIN');
$make = function (Org $ctx, string $ref, string $amount = '100.00', array $ocr = []) use ($ledger) {
    static $seq = 0;
    $payer = $ctx->table('payers')->insertGetId(['org_id'=>$ctx->id, 'name'=>'Sam Costa']);
    $unit = $ctx->table('billable_units')->insertGetId(['org_id'=>$ctx->id, 'payer_id'=>$payer, 'name'=>'Unit '.++$seq, 'external_ref'=>(string)$seq]);
    $ctx->table('unit_payers')->insert(['org_id'=>$ctx->id,'unit_id'=>$unit,'payer_id'=>$payer]);
    $charge = $ctx->table('charges')->insertGetId(['org_id'=>$ctx->id, 'unit_id'=>$unit, 'title'=>'Test', 'amount'=>'100.00', 'due_date'=>'2026-12-20']);
    return $ledger->submit($ctx, $charge, $payer, ['ref'=>$ref,'amount'=>$amount,'date'=>'2026-12-20','ocr'=>$ocr], 'portal', 'case-'.$seq);
};
$line = fn ($ref, $amount='100.00', $date='20/12/2026', $name='Sam Costa') => "$date,$amount,$ref,$name,Cr,\n";
$make($manual, 'CR000001');
checkBank($bank->reconcile($manual)['reviewed'] === 0, 'Mode A unchanged');
expectBankFailure(HttpException::class, fn () => $bank->import($manual, $sample));

$otherReport = $make($other, 'CR000001');
$input = '';
for ($i=1; $i<=10; ++$i) {
    $ref = sprintf('CR%06d', $i);
    $make($org, $ref);
    $input .= $line($ref, '100.00', $i===10 ? '21/12/2026' : '20/12/2026');
}
$data = $parse($input);
$upload = $bank->import($org, $data);
checkBank($upload->id === $bank->import($org, $data)->id, 'Idempotent import');
checkBank($org->table('bank_statement_lines')->count() === 10, 'Unique credits');
checkBank($bank->reconcile($org)['confirmed'] === 10, 'Ten strong matches despite identical transaction amounts');
checkBank($org->table('receipts')->count() === 10 && $other->table('receipts')->count() === 0, 'Organization isolation');
checkBank($org->table('verifications')->whereNull('decided_by')->where('decision','confirmed')->count() === 10, 'System decisions recorded');
checkBank($bank->reconcile($org)['confirmed'] === 0 && $org->table('receipts')->count() === 10, 'No replay settlement');
$bank->import($other, $parse($line('CR000001')));
checkBank($bank->reconcile($other)['confirmed'] === 1, 'Same reference valid in another organization');

$a = $make($org, 'SH-10001');
$b = $make($org, 'SH10001');
$bank->import($org, $parse($line('SH10001')));
checkBank($org->table('payment_reports')->where('status','conflict')->count() === 2, 'Both claims held');
checkBank($bank->reconcile($org)['confirmed'] === 0, 'No automatic override');
$pair = $org->table('bank_candidates')->where('report_id',$a->id)->firstOrFail();
checkBank($pair->status === 'ambiguous', 'Competing claims are ambiguous');
expectBankFailure(RecordNotFoundException::class, fn () => $bank->decide($other, $pair->id, 'confirm', 'Other org'));
expectBankFailure(HttpException::class, fn () => $bank->decide(new Org($org->org, 'viewer', 3), $pair->id, 'confirm', 'Viewer'));
expectBankFailure(ValidationException::class, fn () => $bank->decide($org, $pair->id, 'confirm', ''));
$accountant = new Org($org->org, 'accountant', 2);
$bank->decide($accountant, $pair->id, 'confirm', 'Sender clarified which unit');
$bank->decide($accountant, $pair->id, 'confirm', 'Sender clarified which unit');
checkBank($org->table('receipts')->where('reference','SH10001')->count() === 1, 'Exactly one conflict settlement');
checkBank($org->table('audit_logs')->where('action','bank.override.confirmed')->where('actor_id',2)->count() === 1, 'Override audit');

$low = $make($org, 'OCR10100', '100', ['field_confidences'=>['ref'=>0.40]]);
$bank->import($org, $parse($line('OCR10100')));
checkBank($bank->reconcile($org)['confirmed'] === 0, 'Weak OCR never automatic');
$weak = $org->table('bank_candidates')->where('report_id',$low->id)->firstOrFail();
$bank->decide($accountant, $weak->id, 'reject', 'Incorrect sender');
$bank->reconcile($org);
checkBank($org->table('bank_candidates')->find($weak->id)->status === 'rejected', 'Rejected suggestion stays rejected');
checkBank($org->table('payment_reports')->find($low->id)->status === 'submitted', 'Rejecting pair does not reject report');
$partial = $make($org, 'PARTIAL1', '50.25');
$bank->import($org, $parse($line('PARTIAL1', '50.25')));
checkBank($bank->reconcile($org)['confirmed'] === 1 && $org->table('charges')->find($partial->charge_id)->status === 'partial', 'Partial receipts');
$bank->import($org, $parse($line('WAITING1','40')));
$late = $make($org, 'WAITING1', '40');
checkBank($bank->reconcile($org)['confirmed'] === 1, 'Report arrived after statement');
$duplicate = $make($org, 'REPEAT01', '20');
$bank->import($org, $parse(str_repeat($line('REPEAT01','20'),2)));
checkBank($bank->reconcile($org)['confirmed'] === 0, 'Repeated rows require review');
$over = $make($org, 'LARGE101', '120');
$bank->import($org, $parse($line('LARGE101','120')));
checkBank($bank->reconcile($org)['confirmed'] === 0 && $org->table('bank_candidates')->where('report_id',$over->id)->value('status') === 'suggested', 'Overpayment cannot settle');
$legacy = $make($org, 'LEGACY11', '80');
$org->table('charges')->where('id',$legacy->charge_id)->update(['legacy_invoice_id'=>1]);
$bank->import($org, $parse($line('LEGACY11','80')));
$bank->reconcile($org);
checkBank(!$org->table('bank_candidates')->where('report_id',$legacy->id)->exists(), 'Legacy projection excluded');
$inactive = $make($org, 'DORMANT1', '81');
$org->table('billable_units')->where('id',$inactive->unit_id)->update(['active'=>false]);
$bank->import($org, $parse($line('DORMANT1','81')));
checkBank($bank->reconcile($org)['confirmed'] === 0, 'Inactive account held for review');
$retained = $make($org, 'REMOVED1', '82');
$bank->import($org, $parse($line('REMOVED1','82')));
$org->table('bank_statement_lines')->where('reference','REMOVED1')->update(['raw_json'=>null,'payer_name'=>null]);
checkBank($bank->reconcile($org)['confirmed'] === 0, 'Expired statement details held for review');

$controller->settings($org, Request::create('/app/bank/settings','POST',['threshold'=>'0.95','day_window'=>3,'tolerance'=>'1.50']));
checkBank(!$bank->settings($org)->enabled_auto, 'Admin can suspend automatic decisions');
$manualOnly = $make($org, 'MANUAL01', '65');
$bank->import($org, $parse($line('MANUAL01','65')));
checkBank($bank->reconcile($org)['confirmed'] === 0, 'Manual-only matching');
$tolerated = $make($org, '', '73.50');
$bank->import($org, $parse($line('SENDER01','74.75','23/12/2026','Costa Sam')));
$bank->reconcile($org);
checkBank($org->table('bank_candidates')->where('report_id',$tolerated->id)->where('status','suggested')->exists(), 'Date and amount tolerance works without reference');
$bank->import($org, $parse($line('UNCLAIMED01','9700')));
$bank->reconcile($org);
$view = $controller->index($org, Request::create('/app/bank'));
$html = $view->with('ctx', $org)->render();
checkBank(str_contains($html, 'Daily reconciliation') && str_contains($html, 'Map columns') && str_contains($html, 'Suggested matches'), 'Bank dashboard rendered');
$counts = $view->getData()['counts'];
checkBank($counts['matched'] === 13 && $counts['unmatched'] >= 1 && $counts['ambiguous'] >= 1, 'Reconciliation by import day');
checkBank($counts->sum() === $org->table('bank_statement_lines')->count(), 'No double counting in report');
$csv = $controller->export($org, Request::create('/app/bank/daily.csv'));
ob_start();
$csv->sendContent();
$content = ob_get_clean();
checkBank(str_contains($content, 'CR000001') && str_contains($content, 'matched'), 'Reconciliation export');

$f = tmpfile();
fwrite($f, "Date,INR,UTR,Sender,Dr/Cr,Extra\n".$line('PREVIEW1','23','20/12/2020'));
fflush($f);
$file = new UploadedFile(stream_get_meta_data($f)['uri'], 'bank.csv', null, null, true);
$request = Request::create('/app/bank/preview', 'POST', ['format'=>'d/m/Y','map'=>$mapping], [], ['file'=>$file]);
$preview = $controller->preview($org, $request)->getData();
checkBank($preview->credits === 1 && $preview->sample[0]->reference === 'PREVIEW1', 'Mapped preview');
expectBankFailure(ValidationException::class, fn () => $controller->upload($org, $request));
$request->merge(['preview'=>$preview->token]);
expectBankFailure(ValidationException::class, fn () => $controller->upload($other, $request));
$controller->upload($org, $request);
checkBank($org->table('bank_statement_lines')->where('reference','PREVIEW1')->count() === 1, 'Only validated preview imported');
fclose($f);
echo "Bank matching passed $checks checks, including 10/10 strong synthetic credits confirmed.\n";
