<?php
use App\Platform\{Access,Org,OwnerGate,Owner,Portal,Setup,Site,Team,Workspace};
use Illuminate\Support\Facades\Route;

Route::get('/',[Site::class,'home']);
Route::get('/{page}',[Site::class,'page'])->whereIn('page',['privacy','terms','status']);
Route::post('/pilot',[Site::class,'pilot'])->middleware('throttle:5,10,fs-platform-1:');
Route::post('/interest',[Site::class,'interest'])->middleware('throttle:12,1,fs-platform-2:');
foreach(['access','signup','verify'] as $page) Route::view('/'.$page,'platform.access',compact('page'));
Route::post('/access',[Access::class,'login'])->middleware('throttle:6,1,fs-platform-3:');
Route::post('/verify',[Access::class,'verify'])->middleware('throttle:5,1,fs-platform-4:');
Route::post('/signup',[Access::class,'signup'])->middleware('throttle:3,10,fs-platform-5:');
Route::post('/demo',[Access::class,'demo'])->middleware('throttle:5,10,fs-platform-6:');

require __DIR__.'/chat-public.php';
if (is_file(__DIR__.'/referral.php')) require __DIR__.'/referral.php';

Route::prefix('app')->middleware([Workspace::class,'throttle:120,1,fs-platform-7:'])->group(function() {
    Route::get('/',[Portal::class,'home']);
    Route::get('/office',[\App\Platform\Office::class,'index']);
    Route::post('/office',[\App\Platform\Office::class,'create']);
    Route::post('/office/{id}/report',[\App\Platform\Office::class,'offline'])->whereNumber('id');
    Route::post('/office/{id}/state',[\App\Platform\Office::class,'state'])->whereNumber('id');
    Route::get('/report/{id}',[Portal::class,'report'])->whereNumber('id');
    Route::post('/reports',[Portal::class,'submit'])->middleware('throttle:15,1,fs-platform-8:');
    Route::post('/reports/{id}',[Portal::class,'decide'])->whereNumber('id');
    Route::get('/receipt/{id}',[Portal::class,'receipt'])->whereNumber('id');
    Route::get('/setup',[Setup::class,'index']);
    Route::post('/setup/{step}',[Setup::class,'save'])->whereNumber('step');
    Route::post('/import',[Setup::class,'preview']);
    Route::post('/import/save',[Setup::class,'commit']);
    Route::get('/team',[Team::class,'index']);
    Route::get('/quality',[\App\Platform\Quality::class,'index']);
    Route::post('/quality/{id}',[\App\Platform\Quality::class,'review'])->whereNumber('id');
    Route::post('/team',[Team::class,'add']);
    Route::post('/team/{id}',[Team::class,'change'])->whereNumber('id');
    Route::get('/cases',[Team::class,'cases']);
    Route::post('/cases',[Team::class,'open']);
    Route::post('/cases/{id}',[Team::class,'update'])->whereNumber('id');
    Route::post('/consent',[Team::class,'consent']);
    Route::post('/privacy',[Team::class,'policy']);
    Route::get('/privacy/{id}',[Team::class,'export'])->whereNumber('id');
    require __DIR__.'/bank.php';
    require __DIR__.'/chat.php';
    require __DIR__.'/finance.php';
    require __DIR__.'/accounting.php';
});
Route::prefix('owner')->middleware([OwnerGate::class,'throttle:80,1,fs-platform-9:'])->group(function() {
    Route::get('/',[Owner::class,'index']);
    Route::get('/audit',[Owner::class,'audit']);
    Route::get('/audit.csv',[Owner::class,'audit']);
    Route::post('/create',[Owner::class,'create']);
    Route::post('/exit',[Owner::class,'exit']);
    Route::post('/lead/{id}',[Owner::class,'lead'])->whereNumber('id');
    Route::get('/org/{id}',[Owner::class,'show'])->whereNumber('id');
    Route::post('/org/{id}',[Owner::class,'update'])->whereNumber('id');
    Route::post('/support/{id}',[Owner::class,'support'])->whereNumber('id');
    require __DIR__.'/finance-owner.php';
});
