<?php
// Run against the isolated, migrated three-child demo. All writes roll back.
use App\Http\Controllers\WhatsAppWebhook;
use App\Mcp\Tools\PrepareMyPayment;
use App\Models\User;
use App\Services\WhatsAppFamilies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!str_starts_with(DB::connection()->getDatabaseName(),'fs_office_')) throw new RuntimeException('Use a disposable fs_office_ schema.');
function check(bool $result,string $message): void {if(!$result)throw new RuntimeException($message);}
DB::beginTransaction();
try {
    $parent=User::where('email','family.rao@example.invalid')->firstOrFail();
    Auth::guard()->setUser($parent);
    $tool=new PrepareMyPayment();
    $preview=json_decode((string)$tool->handle(new Laravel\Mcp\Request(['invoice_id'=>1]))->content(),true,flags:JSON_THROW_ON_ERROR);
    check($preview['choices'][0]['invoice_id']==1 && str_contains($preview['portal_url'],'/family/report'),'Expected a portal link');
    $phone='12025550148';
    DB::table('students')->where('student_id','DEMO-202')->update(['parent_phone'=>$phone]);
    DB::table('fee_wa_accounts')->updateOrInsert(['user_id'=>$parent->id],['phone'=>$phone,'verified_at'=>now()->subDay()]);
    config(['whatsapp.enabled'=>true,'whatsapp.secret'=>'synthetic','whatsapp.number'=>'111111','whatsapp.version'=>'v22.0','whatsapp.token'=>'synthetic']);
    $endpoint='https://graph.facebook.com/v22.0/111111/messages';
    Http::preventStrayRequests();
    Http::fake([$endpoint=>Http::response(['messages'=>[['id'=>'synthetic-reply']]])]);
    $messageId='synthetic'.bin2hex(random_bytes(8));
    $data=['entry'=>[['changes'=>[['field'=>'messages','value'=>['metadata'=>['phone_number_id'=>'111111'],'messages'=>[
        ['type'=>'image','from'=>$phone,'id'=>$messageId,'timestamp'=>time(),'image'=>['id'=>'MEDIA_MUST_BE_IGNORED','caption'=>'CAPTION_MUST_BE_IGNORED']]]]]]]]];
    $body=json_encode($data,JSON_THROW_ON_ERROR);
    $r=Request::create('/webhooks/whatsapp','POST',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_HUB_SIGNATURE_256'=>'sha256='.hash_hmac('sha256',$body,'synthetic')],$body);
    check(app(WhatsAppWebhook::class)->receive($r)->getStatusCode()===200,'Webhook receipt');
    $payload=decrypt(DB::table('fee_wa_events')->where('event_key',hash('sha256',$messageId))->value('payload'));
    check(array_keys($payload)===['type','text','timestamp'] && $payload['text']==='','Media identifiers or captions reached the event');
    app(WhatsAppFamilies::class)->inbound($phone,$payload);
    $calls=Http::recorded();
    check($calls->count()===1,'Expected one reply');
    [$sent]=$calls->first();
    check($sent->method()==='POST' && $sent->url()===$endpoint && $sent['type']==='text' && str_contains($sent['text']['body'],'/family/report'),'Expected a link-only text message');
    echo "PASS customer MCP returned a portal link. Inbound WhatsApp image generated only a link reply with a fake transport.\n";
} finally {DB::rollBack();}
