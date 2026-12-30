<?php
// All outbound requests are intercepted by Laravel's fake HTTP transport.
use App\Platform\{BankController,BankFeed,BankReconciler,Ledger,Org};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/platform-bootstrap.php';
set_exception_handler(static function (Throwable $e) { fwrite(STDERR, $e."\n"); exit(1); });
$checks = 0;
function feedCheck(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}
function feedError(Closure $fn): void {
    try { $fn(); }
    catch (ValidationException | HttpException $e) { feedCheck(true,'Expected failure'); return; }
    throw new RuntimeException('Expected a refusal');
}
$key = 'rzp_live_SYNTHETICKEY';
$secret = 'synthetic-only-secret';
$day = '2020-04-13';
$from = strtotime($day.' 00:00:00 Asia/Kolkata');
$requests = [];
$responses = [];
Http::preventStrayRequests();
Http::fake(function ($request, $options) use (&$requests, &$responses, $from, $key, $secret) {
    feedCheck($request->method() === 'GET' && str_starts_with($request->url(),'https://api.razorpay.com/v1/payments?'), 'Fixed read-only URL');
    parse_str(parse_url($request->url(),PHP_URL_QUERY),$params);
    feedCheck((int)$params['from'] === $from && (int)$params['to'] === $from + 86399 && $params['count'] === '100', 'IST bounds and page size');
    feedCheck(!str_contains($request->url(),$key) && !str_contains($request->url(),$secret), 'No credentials in URL');
    feedCheck(($options['auth'] ?? null) === [$key,$secret] && ($options['allow_redirects'] ?? null) === false, 'Basic auth and redirects disabled');
    $requests[] = (int)$params['skip'];
    if (!$responses) throw new RuntimeException('Unexpected request');
    $payload = array_shift($responses);
    if (is_int($payload)) return Http::response(['error'=>'redact-me'], $payload);
    return Http::response(['entity'=>'collection','count'=>count($payload),'items'=>$payload]);
});
$bank = app(BankReconciler::class);
$feed = app(BankFeed::class);
$oid = Org::create('Synthetic PSP client','gym');
DB::table('organizations')->where('id',$oid)->update([
    'channels_json'=>json_encode(['api'=>true]),'status'=>'pilot','verification_mode'=>'BANK_MATCH',
]);
$org = new Org(Org::system($oid)->org,'admin',1);
$input = ['current_password'=>$key, 'password'=>$secret, 'day'=>$day];
$sync = fn ($ctx,$data=[]) => $feed->sync($ctx,Request::create('/app/bank/razorpay','POST', $data + $input),$bank);
foreach ([new Org($org->org,'accountant',2), new Org($org->org,'admin',1,null,8)] as $blocked) feedError(fn () => $sync($blocked));
foreach (['is_demo'=>true,'verification_mode'=>'ADMIN','channels_json'=>'{}','status'=>'suspended'] as $field=>$value) {
    $disabled = clone $org->org;
    $disabled->$field = $value;
    feedError(fn () => $sync(new Org($disabled,'admin',1)));
}
feedError(fn () => $sync($org,['current_password'=>'rzp_test_SYNTHETICKEY']));
feedCheck(!$requests, 'Guard before transport');
$pid = $org->table('payers')->insertGetId(['org_id'=>$oid,'name'=>'Sam Costa']);
$unit = $org->table('billable_units')->insertGetId(['org_id'=>$oid,'name'=>'A1','external_ref'=>'A1','payer_id'=>$pid]);
$org->table('unit_payers')->insert(['org_id'=>$oid,'unit_id'=>$unit,'payer_id'=>$pid]);
$cid = $org->table('charges')->insertGetId(['org_id'=>$oid,'unit_id'=>$unit,'amount'=>100,'title'=>'Balance','due_date'=>$day]);
$report = app(Ledger::class)->submit($org,$cid,$pid,['amount'=>'100','ref'=>'000123456789','date'=>$day],'portal','test-feed');
$payment = [
    'id'=>'pay_synthetic123','entity'=>'payment','currency'=>'INR','amount'=>10000,'created_at'=>$from+65,
    'status'=>'captured','captured'=>true,'method'=>'upi','amount_refunded'=>0,'refund_status'=>null,
    'acquirer_data'=>['rrn'=>'000123456789'],'contact'=>'private-contact','email'=>'private@example.test',
];
$csv = fn ($ref) => $bank->import($org,['credits'=>[['date'=>$day,'reference'=>$ref,'amount'=>'100.00','row'=>2,'payer_name'=>'Sam Costa']],'debits'=>0]);
$skip = [];
for ($i=0; $i<100; ++$i) $skip[] = ['id'=>'pay_ignore'.$i, 'status'=>'authorized','captured'=>false] + $payment;
$responses = [$skip, 401];
feedError(fn () => $sync($org));
feedCheck(!$org->table('bank_uploads')->exists(), 'Failed page stores nothing');
$csv('001234567891');
$uncertain = ['id'=>'pay_uncertain','acquirer_data'=>['rrn'=>'wrong']] + $payment;
$existing = ['id'=>'pay_external','acquirer_data'=>['rrn'=>'001234567891']] + $payment;
$refunded = ['id'=>'pay_refunded', 'refund_status'=>'partial','amount_refunded'=>100,'acquirer_data'=>['rrn'=>'001234567892']] + $payment;
$batch = [$payment,$uncertain,$existing,$refunded,['id'=>'pay_nonupi','method'=>'card']+$payment,['id'=>'pay_failed','status'=>'failed']+$payment];
$responses = [503,$skip,$batch];
$sync($org);
feedCheck(array_slice($requests,-3) === [0,0,100], 'Retry transient errors and paginate');
feedCheck($org->table('bank_statement_lines')->count() === 4, 'CSV first, unsupported payments excluded');
feedCheck($org->table('bank_statement_lines')->where('provider_state','review')->whereNull('matched_report_id')->count() === 1,'Bad RRN held');
feedCheck($org->table('bank_statement_lines')->where('provider_state','refunded')->whereNull('matched_report_id')->count() === 1,'Partial refund held');
feedCheck($org->table('receipts')->count() === 1 && $org->table('receipts')->value('amount') == 100, 'Paise converted and standard matcher issued receipt');
$responses = [$batch];
$sync($org);
$csv('000123456789');
feedCheck($org->table('bank_statement_lines')->count() === 4 && $org->table('receipts')->count() === 1, 'Replay and CSV after feed');
$responses = [[['status'=>'refunded','refund_status'=>'full','amount_refunded'=>10000] + $payment]];
$sync($org);
feedCheck($org->table('bank_statement_lines')->where('provider_payment_id',$payment['id'])->value('provider_state') === 'refunded', 'Subsequent refund flagged');
feedCheck($org->table('receipts')->count() === 1 && $org->table('alerts')->where('event','conflict')->exists(),'No silent receipt reversal');
$view = app(BankController::class)->index($org,Request::create('/app/bank'))->with('ctx',$org)->render();
feedCheck(str_contains($view,'Sync Razorpay UPI') && str_contains($view,'refunded'), 'Provider holds visible to administrator');
foreach (['bank_statement_lines','bank_uploads','audit_logs','alerts'] as $table) {
    $saved = json_encode($org->table($table)->get());
    foreach ([$key,$secret,'private-contact','private@example.test','redact-me'] as $private) {
        feedCheck(!str_contains($saved,$private),'No raw API data in '.$table);
    }
}
echo "Razorpay feed passed $checks fake-transport and ledger checks.\n";
