<?php

// Exercise web routing, middleware and session boundaries in process. No HTTP
// listener, credentials, persistent database or third-party services required.
use App\Platform\Ledger;
use App\Platform\Org;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$app = require __DIR__.'/platform-bootstrap.php';
set_exception_handler(static function (Throwable $e) {
    fwrite(STDERR, $e."\n");
    exit(1);
});
config(['hashing.bcrypt.rounds'=>4, 'app.debug'=>true]);
$kernel = $app->make(Kernel::class);
$cookies = [];
$count = 0;
function requireFlow(bool $ok, string $message): void
{
    global $count;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$count;
}
$call = function ($method, $path, $status, array $data = [], array $files = [], bool $json = false) use (&$cookies, $kernel) {
    Auth::forgetGuards();
    $request = Request::create($path, $method, $data, $cookies, $files, $json ? ['HTTP_ACCEPT'=>'application/json'] : []);
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    $kernel->terminate($request, $response);
    requireFlow($response->getStatusCode() === $status, "$method $path returned ".$response->getStatusCode()." instead of $status. ".substr(strip_tags((string)$response->getContent()), 0, 300));
    return $response;
};
$code = 'abcde12345fghij67890abcd';
$partner = DB::table('referral_partners')->insertGetId([
    'email'=>'test-partner@example.test','name'=>'Referral tests','code'=>$code,
    'password'=>Hash::make('test-partner-secret'), 'award'=>'5.25',
]);
$call('GET', '/owner/referrals', 403);
$call('GET', '/app/bank', 302);
$call('GET', '/partners/refer/'.$code, 302);
$call('GET', '/signup', 200);
$call('POST', '/signup', 302, [
    'name'=>'Test administrator','email'=>'admin@example.test','password'=>'test-account-secret',
    'organization'=>'Synthetic organization','type'=>'society',
]);
$oid = DB::table('organizations')->where('name','Synthetic organization')->value('id');
requireFlow($oid && DB::table('referrals')->where(['org_id'=>$oid,'partner_id'=>$partner])->count() === 1, 'Attribution missing from signup');
$call('GET', '/owner/referrals', 403);
requireFlow(str_contains($call('GET','/app/bank',200)->getContent(), 'Manual verification is active'), 'Mode A page');
$call('POST', '/app/bank/run', 403);
DB::table('organizations')->where('id', $oid)->update(['verification_mode'=>'BANK_MATCH', 'status'=>'pilot']);
$ctx = Org::system($oid);
$pid = $ctx->table('payers')->insertGetId(['org_id'=>$oid,'name'=>'Sam Costa']);
$unit = $ctx->table('billable_units')->insertGetId(['org_id'=>$oid,'name'=>'A1','external_ref'=>'A1','payer_id'=>$pid]);
$ctx->table('unit_payers')->insert(['org_id'=>$oid,'unit_id'=>$unit,'payer_id'=>$pid]);
$charge = $ctx->table('charges')->insertGetId(['org_id'=>$oid,'unit_id'=>$unit,'amount'=>100,'title'=>'Water','due_date'=>'2020-12-31']);
$report = app(Ledger::class)->submit($ctx, $charge, $pid, ['amount'=>'100','ref'=>'INR-50010','date'=>'2020-12-28'], 'portal', 'case1');
requireFlow(str_contains($call('GET','/app/bank',200)->getContent(), 'Preview credits'), 'Mode B import');
$call('POST', '/app/bank/settings', 302, ['threshold'=>'0.95','tolerance'=>0,'day_window'=>2]);
$f = tmpfile();
fwrite($f, "Date,Amount,Ref,Name,Type\n2020-12-28,100,INR50010,Sam Costa,CR\n");
fflush($f);
$files = ['file'=>new UploadedFile(stream_get_meta_data($f)['uri'], 'statement.csv', null, null, true)];
$data = ['format'=>'Y-m-d','map'=>['date'=>'Date','amount'=>'Amount','reference'=>'Ref','payer_name'=>'Name','direction'=>'Type']];
$preview = $call('POST','/app/bank/preview',200,$data,$files,true)->getData();
requireFlow($preview->credits === 1 && $preview->sample[0]->amount === '100.00', 'Expected mapped credit');
$call('POST','/app/bank/import',422,$data,$files,true);
$call('POST','/app/bank/import',302,$data+['preview'=>$preview->token],$files);
$pair = $ctx->table('bank_candidates')->where('report_id',$report->id)->firstOrFail();
requireFlow($pair->status === 'suggested', 'Auto flag disabled');
requireFlow(str_contains($call('GET','/app/bank',200)->getContent(), 'Confirm INR 100.00'), 'Review action missing');
foreach ([1,2] as $_) {
    $call('POST','/app/bank/decisions/'.$pair->id,302,['action'=>'confirm','notes'=>'Compared with the original statement']);
}
requireFlow($ctx->table('receipts')->where('reference','INR50010')->count() === 1, 'Exactly one credit on retry');
$export = $call('GET','/app/bank/daily.csv',200);
ob_start();
$export->sendContent();
requireFlow(str_contains(ob_get_clean(),'INR50010'), 'Daily CSV export');
fclose($f);
$f = tmpfile();
fwrite($f, "Date,Debit,Credit,Sender,UTR\n2020-12-29,0.00,45.25,Sam Costa,CR0012\n2020-12-29,250,,Other,DR0012\n");
fflush($f);
$files = ['file'=>new UploadedFile(stream_get_meta_data($f)['uri'], 'split.csv', null, null, true)];
$data = ['format'=>'Y-m-d','layout'=>'split','map'=>['date'=>'Date','amount'=>'Credit','reference'=>'UTR','payer_name'=>'Sender','direction'=>'Debit']];
$preview = $call('POST','/app/bank/preview',200,$data,$files,true)->getData();
requireFlow($preview->credits === 1 && $preview->debits === 1 && $preview->sample[0]->amount === '45.25', 'Split export preview');
$call('POST','/app/bank/import',302,$data+['preview'=>$preview->token],$files);
requireFlow($ctx->table('bank_statement_lines')->where('reference','CR0012')->exists() &&
    !$ctx->table('bank_statement_lines')->where('reference','DR0012')->exists(), 'Split export imports only credits');
fclose($f);
$call('POST', '/logout', 302);
$call('GET','/partners',200);
$call('POST','/partners/login',302,['email'=>'test-partner@example.test','password'=>'test-partner-secret']);
$partnerPage = $call('GET','/partners',200)->getContent();
requireFlow(str_contains($partnerPage, $code) && !str_contains($partnerPage,'Synthetic organization'), 'Partner sees only their referral ledger');
$call('GET','/app/bank',302);
$call('GET','/owner/referrals',403);
$call('POST','/partners/logout',302);
echo "Referral signup and bank routes passed $count checks.\n";
