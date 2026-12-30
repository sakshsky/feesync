<?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\FamilyPortal;
use App\Http\Controllers\SchoolNotices;

require __DIR__.'/fees.php';

Route::get('/test', function () {
    return response()->json(['app' => 'FeeSync', 'status' => 'ok'])
        ->header('Cache-Control', 'no-store');
})->name('feesync.test');

require __DIR__.'/platform.php';
Route::get('/login', [FamilyPortal::class, 'home'])->name('login');
Route::post('/login', function (Request $request) {
    $credentials = $request->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:1024']);
    $credentials['feesync_role'] = 'parent';
    if (!Auth::attempt($credentials)) {
        throw ValidationException::withMessages(['email' => 'Unable to sign in with this school account.']);
    }
    $request->session()->regenerate();
    return redirect()->intended('/');
})->middleware('throttle:6,1');
Route::post('/logout', function (Request $request) {
    if ($request->session()->has('support')) {
        \App\Platform\Org::owner($request->session()->get('workspace'))->audit('support.end','user',$request->session()->get('support'));
    }
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect('/');
})->middleware('auth');

require __DIR__.'/release.php';
Route::post('/messages/{message}/read', [FamilyPortal::class, 'read'])->whereNumber('message')->middleware('auth');
Route::get('/school/payment-qr/{name}', [SchoolNotices::class, 'qr'])
    ->where('name', '[a-f0-9]{64}\.(png|jpg)')->name('family.qr');

Route::view('/school/login', 'account', ['staff' => true])->name('school.login');
Route::post('/school/login', function (Request $request) {
    $credentials = $request->validate(['email'=>'required|email|max:254', 'password'=>'required|string|max:1024']);
    if (!Auth::attempt($credentials + ['feesync_role'=>'admin'])) {
        throw ValidationException::withMessages(['email'=>'Unable to sign in with this school account.']);
    }
    $request->session()->regenerate();
    return redirect()->route('school');
})->middleware('throttle:6,1');
Route::middleware(['auth','can:manage-school-notices'])->group(function () {
    Route::get('/school', [SchoolNotices::class, 'home'])->name('school');
    Route::get('/school/payment-alerts', [SchoolNotices::class, 'paymentAlerts']);
    Route::post('/school/instructions', [SchoolNotices::class, 'save']);
    Route::post('/school/notices', [SchoolNotices::class, 'announce'])->middleware('throttle:12,1');
});
