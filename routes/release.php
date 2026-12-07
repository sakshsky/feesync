<?php
use App\Http\Controllers\Collections;
use App\Http\Controllers\FeeReports;
use App\Http\Controllers\PaymentCases;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth','can:use-family-fees'])->group(function(){
    Route::get('/family/report/{fee?}',[PaymentCases::class,'report'])->whereNumber('fee');
    Route::get('/family/statement.pdf',[FeeReports::class,'statement']);
    Route::post('/family/cases',[PaymentCases::class,'submit'])->middleware('throttle:30,1');
    Route::get('/family/cases/{case}',[PaymentCases::class,'show'])->whereNumber('case');
    foreach(['choose','reply','reread'] as $action) {
        Route::post('/family/cases/{case}/'.$action,[PaymentCases::class,$action])->whereNumber('case')->middleware('throttle:30,1');
    }
});
Route::middleware(['auth','can:manage-school-notices'])->prefix('school')->group(function(){
    Route::get('/collections',[Collections::class,'index']);
    Route::post('/collections/parse',[Collections::class,'parse']);
    Route::post('/collections/preview',[Collections::class,'preview']);
    Route::get('/collections/{collection}',[Collections::class,'show'])->whereNumber('collection');
    Route::post('/collections/{collection}/start',[Collections::class,'start'])->whereNumber('collection');
    Route::post('/collections/{collection}/close',[Collections::class,'close'])->whereNumber('collection');
    Route::get('/cases',[PaymentCases::class,'office']);
    Route::post('/cases/{case}/{action}',[PaymentCases::class,'action'])->whereNumber('case')->whereIn('action',['approve','ask','duplicate','choose']);
    Route::get('/ledger.csv',[FeeReports::class,'csv']);
    Route::get('/deposits.csv',[FeeReports::class,'deposits']);
});
