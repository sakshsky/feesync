<?php

use App\Platform\ChatCloud;
use App\Platform\ChatController;
use App\Platform\ChatEngine;
use App\Platform\ChatError;
use App\Platform\ChatOcr;
use App\Platform\ChatService;
use App\Platform\ChatWebhook;
use App\Platform\Ledger;
use App\Platform\Org;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/platform-bootstrap.php';

function checkChat(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
Carbon::setTestNow(Carbon::parse('2027-01-14 04:00:00','UTC'));
$org = Org::create('Synthetic account','society');
DB::table('organizations')->where('id',$org)->update(['channels_json'=>'{"whatsapp":true}','status'=>'pilot']);
$ctx = Org::system($org);
$admin = new Org($ctx->org,'admin');
$phone = '919999999999';
$payer = $ctx->table('payers')->insertGetId(['org_id'=>$org,'name'=>'Example','phone'=>'+'.$phone]);
$ctx->consent($payer,true,'portal');
$units = $charges = [];
foreach (['A','B'] as $name) {
    $unit = $ctx->table('billable_units')->insertGetId(['org_id'=>$org,'name'=>$name,'payer_id'=>$payer,'external_ref'=>$name]);
    $units[] = $unit;
    $ctx->table('unit_payers')->insert(['org_id'=>$org,'payer_id'=>$payer,'unit_id'=>$unit]);
    $charges[] = $ctx->table('charges')->insertGetId(['org_id'=>$org,'unit_id'=>$unit,'title'=>'January','amount'=>300,'due_date'=>'2027-01-15']);
}
$other = Org::system(Org::create('Other account','gym'));
$other->table('payers')->insert(['org_id'=>$other->id,'name'=>'Someone else','phone'=>'+'.$phone,'whatsapp_opt_in'=>true,'consent_given_at'=>now()]);
$secret = str_repeat('x',32);
$channelInput = [
    'number_id'=>'991','waba_id'=>'1122','version'=>'v27.0','language'=>'en',
    'token'=>str_repeat('t',40),'secret'=>$secret,'verify'=>str_repeat('v',30),
    'weekly_limit'=>4,'send_from'=>'09:00','send_until'=>'19:00',
];
$controller = app(ChatController::class);
$controller->channel($admin, Request::create('/app/chat/channel','POST',$channelInput));
$channel = $ctx->table('chat_channels')->first();
checkChat($channel && !str_contains($channel->credentials,$secret),'Encrypted settings');
$webhook = app(ChatWebhook::class);
$challenge = Request::create('/webhooks/whatsapp/'.$org,'GET',[
    'hub_mode'=>'subscribe','hub_verify_token'=>$channelInput['verify'],'hub_challenge'=>'abc',
]);
checkChat($webhook->verify($challenge,$org)->getContent()==='abc','GET verification');
$send = function (array $data, string $key = '', string $waba = '1122') use ($secret,$org,$webhook) {
    $body = json_encode(['entry'=>[['id'=>$waba,'changes'=>[
        ['field'=>'messages','value'=>['metadata'=>['phone_number_id'=>'991']]+$data],
    ]]]]);
    $request = Request::create('/webhooks/whatsapp/'.$org,'POST',[],[],[],[
        'CONTENT_TYPE'=>'application/json','HTTP_X_HUB_SIGNATURE_256'=>'sha256='.hash_hmac('sha256',$body,$key ?: $secret),
    ],$body);
    $webhook->receive($request,$org);
};
$text = fn(string $id, string $message) => ['messages'=>[[
    'type'=>'text','id'=>$id,'from'=>$phone,'timestamp'=>now()->timestamp,'text'=>['body'=>$message],
]]];
$image = ['messages'=>[[
    'type'=>'image','id'=>'wamid.image','from'=>$phone,'timestamp'=>now()->timestamp,
    'image'=>['id'=>'5566','caption'=>'must not be stored'],
]]];
try {
    $send($image,'wrong');
    throw new RuntimeException('Unsigned payload accepted');
} catch (HttpException $error) {
    checkChat($error->getStatusCode()===403,'Signature failure');
}
$send($image,'','333');
checkChat(!$ctx->table('chat_events')->exists(),'Unrelated business account ignored');
$send($image);
$send($image);
$first = $ctx->table('chat_events')->first();
checkChat($ctx->table('chat_events')->count()===1 && !isset(decrypt($first->payload)['caption']),'Deduplication and field allowlist');

$tsv = '';
foreach (['Paid to Example','INR 300.00','UTR 123456789012','14 Jan 2027 9:31 AM'] as $index=>$line) {
    $tsv .= "5\t1\t1\t1\t$index\t1\t0\t0\t0\t0\t97\t$line\n";
}
$parsed = ChatOcr::parse($tsv);
checkChat($parsed['ref']==='123456789012' && $parsed['amount']==='300.00' && $parsed['date']==='2027-01-14'
    && $parsed['time']==='09:31' && $parsed['confidence']===0.97,'Local OCR fields and confidence');
checkChat(!isset(ChatOcr::parse($tsv."5\t1\t1\t1\t6\t1\t0\t0\t0\t0\t95\tINR 799.00\n")['amount']),'Ambiguous amount rejected');
checkChat((new ChatOcr())->read('bad')['confidence']===0,'Invalid image rejected');
app()->instance(ChatOcr::class,new class($parsed) extends ChatOcr {
    public function __construct(private array $parsed) {}
    public function read(string $bytes): array
    {
        checkChat($bytes==='image bytes','Downloaded media body');
        return $this->parsed;
    }
});

$base = 'https://graph.facebook.com/v27.0/';
$messages = [];
$uploaded = false;
$retry = false;
Http::preventStrayRequests();
Http::fake(function ($request) use ($base,&$messages,&$uploaded,&$retry) {
    if ($request->url()===$base.'5566?phone_number_id=991') {
        return Http::response(['url'=>'https://lookaside.fbsbx.com/test','mime_type'=>'image/jpeg','file_size'=>11]);
    }
    if ($request->url()===$base.'5567?phone_number_id=991') {
        return Http::response(['url'=>'https://example.invalid/unsafe','mime_type'=>'image/jpeg','file_size'=>11]);
    }
    if ($request->url()==='https://lookaside.fbsbx.com/test') {
        return Http::response('image bytes');
    }
    if ($request->url()===$base.'991/media') {
        $uploaded = str_contains($request->body(),'%PDF-');
        return Http::response(['id'=>'7788']);
    }
    if ($request->url()===$base.'991/messages') {
        if ($retry) {
            $retry = false;
            return Http::response(['error'=>['code'=>1]],429);
        }
        $messages[] = $request->data();
        return Http::response(['messages'=>[['id'=>'wamid.'.count($messages)]]]);
    }
    if ($request->url()===$base.'1122/message_templates') {
        return Http::response(['id'=>'566','status'=>'APPROVED']);
    }
    throw new RuntimeException('Unexpected URL '.$request->url());
});
try {
    (new ChatCloud($channel))->image('5567');
    throw new RuntimeException('Unsafe media URL allowed');
} catch (ChatError $error) {
    checkChat($error->getMessage()==='unsupported_image','Media allowlist');
}
$engine = app(ChatEngine::class);
$engine->run();
$draft = $ctx->table('chat_drafts')->first();
checkChat($draft && count($messages)===1 && str_contains($messages[0]['text']['body'],'PAY '.$draft->id.' '.$charges[1]),'Ambiguity prompts for an exact linked item');
checkChat($ctx->table('chat_events')->where('id',$first->id)->value('payload')===null,'Media ID erased on completion');
$send($text('wamid.selection','PAY '.$draft->id.' '.$charges[1]));
$engine->run();
$report = $ctx->table('payment_reports')->first();
checkChat($report && $report->charge_id===$charges[1] && $report->submitted_via==='whatsapp'
    && $report->reported_ref==='123456789012' && !$report->proof_image_path,'Selection creates a scoped report without an image');
checkChat(!$ctx->table('chat_drafts')->exists() && count($messages)===2,'Acknowledged once');
$ledger = app(Ledger::class);
$receipt = $ledger->confirm($admin,$report->id,'123456789012','300');
$ledger->confirm($admin,$report->id,'123456789012','300');
$engine->run();
checkChat($uploaded && count($messages)===3 && $messages[2]['document']['id']==='7788'
    && str_contains($messages[2]['document']['caption'],'verified'),'One actual PDF, approval caption and media send');
foreach (['delivered','read','sent'] as $state) {
    $send(['statuses'=>[['id'=>'wamid.3','status'=>$state]]]);
}
$receiptEvent = $ctx->table('chat_events')->where('kind','receipt')->first();
checkChat($receiptEvent->status==='read' && $receiptEvent->read_at && $receiptEvent->delivered_at,'Delivery never regresses');
$ctx->table('chat_channels')->update(['weekly_limit'=>3]);
$send($text('wamid.capped','hello'));
$engine->run();
checkChat(count($messages)===3 && $ctx->table('chat_events')->where('error_code','weekly_limit')->exists(),'Weekly cap');
$ctx->table('chat_channels')->update(['weekly_limit'=>4]);
$send($text('wamid.stop','STOP'));
$send($text('wamid.stop','STOP'));
$retry = true;
$engine->run();
checkChat($ctx->table('chat_events')->where('direction','out')->where('kind','stop')->value('attempts')===1,'Retry scheduled after throttling');
Carbon::setTestNow(now()->addMinutes(2));
$engine->run();
checkChat(count($messages)===4 && !$ctx->table('payers')->find($payer)->whatsapp_opt_in
    && $other->table('payers')->first()->whatsapp_opt_in,'STOP acknowledged once in the right organization');
try {
    $ctx->consent($payer,true,'portal');
    throw new RuntimeException('Same-cycle re-enrollment allowed');
} catch (ValidationException) {
}
$send($text('wamid.blocked','TEST'));
$engine->run();
checkChat(count($messages)===4,'STOP suppresses further contact');
$controller->save($admin,Request::create('/app/chat/template','POST',[
    'name'=>'sample_reminder','kind'=>'reminder','language'=>'en','body'=>ChatService::defaults($ctx)['reminder'],
]));
$template = $ctx->table('chat_templates')->first();
$controller->sync($admin,Request::create('/app/chat/template/'.$template->id,'POST',['operation'=>'submit']),$template->id);
checkChat($ctx->table('chat_templates')->value('status')==='APPROVED','Template status from provider');
Carbon::setTestNow(Carbon::parse('2027-02-01 03:00:00','UTC'));
$ctx->consent($payer,true,'portal');
$engine->run();
checkChat(count($messages)===4,'Nothing before 09:00 IST');
Carbon::setTestNow(now()->addHour());
$engine->run();
checkChat(count($messages)===5 && $messages[4]['template']['name']==='sample_reminder','Approved daily template');
$html = $controller->index($admin,app(ChatService::class))->with('ctx',$admin)->render();
checkChat(str_contains($html,'sample_reminder') && !str_contains($html,$secret) && !str_contains($html,$channelInput['token']),'Channel administration view hides credentials');
echo "PASS WhatsApp signed webhooks, tenant isolation, OCR parsing, ambiguity, receipt PDF, delivery events, STOP, cap, retry, template and clock checks (fake Meta transport).\n";
