<?php
use App\Http\Controllers\FeeOffice;
use App\Http\Controllers\WhatsAppWebhook;
use App\Services\FeeReceipt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth','can:manage-school-notices'])->prefix('school/register')->group(function () {
    Route::get('/',[FeeOffice::class,'index']);
    Route::post('/save/{kind}',[FeeOffice::class,'save'])->whereIn('kind',['students','families','fees']);
    Route::post('/import/{kind}',[FeeOffice::class,'upload'])->whereIn('kind',['students','families','fees']);
    Route::get('/export/{kind}',[FeeOffice::class,'download'])->whereIn('kind',['students','families','fees','bank']);
    Route::post('/invitation',[FeeOffice::class,'invitation'])->middleware('throttle:30,1');
    Route::delete('/families/{parent}/{student}',[FeeOffice::class,'unlink'])->whereNumber('parent');
});
Route::get('/parent/setup/{token}',function(string $token) {
    abort_unless(DB::table('fee_parent_invitations')->where('digest',hash('sha256',$token))->where('expires_at','>',now())->exists(),410);
    return response()->view('office.setup')->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
})->where('token','[A-Za-z0-9]{64}');
Route::post('/parent/setup/{token}',[FeeOffice::class,'activate'])->where('token','[A-Za-z0-9]{64}')->middleware('throttle:10,1');
Route::get('/receipts/{invoice}',function(Request $r,int $invoice,FeeReceipt $receipts) {
    $user=$r->user();
    $owned=$user->feesync_role==='parent' && DB::table('feesync_guardians as g')->join('fee_invoices as i','i.student_id','=','g.student_id')
        ->where('g.user_id',$user->id)->where('i.invoice_id',$invoice)->exists();
    abort_unless($owned || $user->feesync_role==='admin',404);
    return response($receipts->pdf($invoice),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="REC-'.$invoice.'.pdf"',
        'Cache-Control'=>'private, no-store']);
})->whereNumber('invoice')->middleware('auth');
Route::get('/webhooks/whatsapp',[WhatsAppWebhook::class,'verify']);
Route::post('/webhooks/whatsapp',[WhatsAppWebhook::class,'receive']);
Route::post('/family/whatsapp',[WhatsAppWebhook::class,'enroll'])->middleware(['auth','throttle:5,1']);
Route::delete('/family/whatsapp',[WhatsAppWebhook::class,'disconnect'])->middleware('auth');
