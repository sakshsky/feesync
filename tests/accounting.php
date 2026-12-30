<?php
use App\Platform\{Accounting,Ledger,Org};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http,View};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Validation\ValidationException;

require __DIR__.'/platform-bootstrap.php';

$count = 0;
$check = function(bool $ok, string $message) use (&$count) {
    if (!$ok) throw new RuntimeException($message);
    ++$count;
};
$org = Org::create('Accounting example','gym');
$foreign = Org::create('Foreign','society');
DB::table('organizations')->where('id',$org)->update(['status'=>'pilot','channels_json'=>'{"api":true}']);
$ctx = new Org(Org::system($org)->org,'accountant');
$base = ['org_id'=>$org];
$payer = $ctx->table('payers')->insertGetId($base+['name'=>'Private name']);
$unit = $ctx->table('billable_units')->insertGetId($base+['name'=>'Sample member','external_ref'=>'A']);
$ctx->table('unit_payers')->insert($base+['unit_id'=>$unit,'payer_id'=>$payer]);
$fields = ['unit_id'=>$unit,'amount'=>'200.25','title'=>'Private title','due_date'=>'2025-02-02'];
$id = $ctx->table('charges')->insertGetId($base+$fields);
foreach ([['kind'=>'arrears'],['status'=>'waived'],['currency'=>'USD']] as $extra) {
    $ctx->table('charges')->insert($base+$extra+$fields);
}
DB::table('charges')->insert(['org_id'=>$foreign]+$fields);
$ledger = app(Ledger::class);
$report = $ledger->submit(Org::system($org),$id,$payer,['amount'=>'50.10','ref'=>'MYPRIVATEUTR'],'portal','one');
$receipt = $ledger->confirm($ctx,$report->id,'MYPRIVATEUTR','50.10');
$ctx->table('receipts')->where('id',$receipt->id)->update(['issued_at'=>'2025-01-31 18:30:00']);
$ctx->table('bank_statement_lines')->insert($base+['upload_id'=>1,'date'=>'2025-02-01','amount'=>'50.10','matched_report_id'=>$report->id]);
$controller = app(Accounting::class);
View::share('ctx',$ctx);
$get = fn($month) => Request::create('/app/accounting','GET',['cycle'=>$month]);
$post = fn($data) => Request::create('/app/accounting','POST',$data);
$page = $controller->index($ctx,$get('2025-02'));
$check(str_contains($page->render(),'TallyPrime'), 'Accounting UI');
$preview = $page->getData();
$check($preview['summary']===['assessed'=>20025,'verified'=>5010,'charges'=>1,'receipts'=>1,'matched'=>1],'Scope and adjustment exclusion');
$inputs = ['cycle'=>'2025-02','revision'=>$preview['revision'],'reviewed'=>'1'];
$mapping = ['receivable'=>'Accounts & <Test>', 'income'=>'Income', 'bank'=>'Bank'];
$xml = $controller->tally($ctx,$post($inputs+$mapping))->getContent();
$dom = new DOMDocument();
$check($dom->loadXML($xml,LIBXML_NONET),'Valid escaped XML');
$xpath = new DOMXPath($dom);
$check($xpath->query('//VOUCHER')->length===2 && str_contains($xml,'Bank line 1'),'One voucher per accounting event');
foreach ($xpath->query('//VOUCHER') as $v) $check($xpath->evaluate('sum(.//AMOUNT)',$v)==0,'Balanced lines');
$check(!str_contains($xml,'Private') && !str_contains($xml,'MYPRIVATEUTR'),'No raw personal data');
foreach (['staff','viewer','payer','support','demo','legacy'] as $kind) {
    $blocked = new Org(clone $ctx->org,in_array($kind,['staff','payer','viewer']) ? $kind : 'admin');
    if ($kind==='support') $blocked->supportId = 9;
    if ($kind==='demo') $blocked->org->is_demo = true;
    if ($kind==='legacy') $blocked->org->slug='legacy-school';
    try {
        $controller->index($blocked,$get('2025-02'));
        $check(false,'Restricted account admitted');
    } catch (HttpException $e) {
        $check($e->getStatusCode()===403, 'Restricted session');
    }
}
$csv = $controller->quickbooks($ctx,$post($inputs+$mapping))->getContent();
$lines = array_map(fn($line)=>str_getcsv($line,',','"',''),explode("\r\n",trim($csv)));
$check(count($lines)===5 && $lines[0]===['Journal No.','Journal Date','Account Name','Journal/Description','Debits','Credits'],'Intuit format');
$check($lines[1][0]===$lines[2][0] && $lines[1][4]==='200.25' && $lines[2][5]==='200.25','Balanced charge');
$check($lines[3][1]==='02/01/2025' && $lines[3][4]==='50.10' && $lines[4][5]==='50.10','Balanced receipt date in IST');
try { $controller->quickbooks($ctx,$post(['bank'=>'=123']+$inputs+$mapping)); $check(false,'Spreadsheet formula accepted'); }
catch (ValidationException) { $check(true,'Spreadsheet formulas blocked'); }
$zoho = ['region'=>'in','company'=>'111','bank'=>'1234','receivable'=>'1235','income'=>'1236','password'=>'unused-synthetic-token'];
Http::preventStrayRequests();
$sent = 0;
Http::fake(function ($request) use (&$sent,$check,$org) {
    $check(str_starts_with($request->url(),'https://www.zohoapis.in/books/v3/journals?organization_id=111'),'Fixed Zoho origin');
    if ($request->method()==='GET') return Http::response(['code'=>0,'journals'=>[]]);
    $sent++;
    $check($request['status']==='draft' && count($request['line_items'])===4, 'Four summary lines in draft');
    $check(!str_contains($request->body(),'Private') && !str_contains($request->body(),'MYPRIVATEUTR'), 'Provider data minimized');
    if ($sent > 1) return Http::response(['message'=>'unavailable'],503);
    return Http::response(['code'=>0,'journal'=>['status'=>'draft','journal_id'=>'999','reference_number'=>'FS-'.$org.'-2025-02']],201);
});
$r = $post($inputs+$zoho);
$controller->zoho($ctx,$r);
$controller->zoho($ctx,$post($inputs+$zoho));
$check(!$r->has('password') && !str_contains($ctx->table('audit_logs')->get()->toJson(),'unused-synthetic-token'),'Token removed');
$check($sent===1 && $ctx->table('accounting_batches')->value('state')==='draft','Duplicate POST suppressed');
$off = new Org(clone $ctx->org,'admin');
$off->org->channels_json='{}';
try { $controller->zoho($off,$post($inputs+$zoho)); $check(false,'Disabled API used'); }
catch (HttpException $e) { $check($e->getStatusCode()===403,'API flag'); }
$ctx->table('charges')->insert($base+['due_date'=>'2025-03-02']+$fields);
$m = $controller->index($ctx,$get('2025-03'))->getData();
$march = ['cycle'=>'2025-03','revision'=>$m['revision']]+$inputs+$zoho;
$controller->zoho($ctx,$post($march));
try { $controller->zoho($ctx,$post($march)); $check(false,'Ambiguous delivery resent'); }
catch (ValidationException) { $check($sent===2 && $ctx->table('accounting_batches')->where('cycle','2025-03')->value('state')==='review','Ambiguous delivery held'); }
$check(!DB::table('accounting_batches')->where('org_id',$foreign)->exists(),'Foreign tenant unchanged');
echo "PASS $count accounting checks using Tally XML, QuickBooks CSV and fake Zoho HTTP.\n";
