<?php

use App\Platform\Accounting;
use Illuminate\Support\Facades\Route;

Route::get('/accounting',[Accounting::class,'index']);
Route::post('/accounting/tally',[Accounting::class,'tally'])->middleware('throttle:12,1,fs-accounting-tally:');
Route::post('/accounting/quickbooks',[Accounting::class,'quickbooks'])->middleware('throttle:12,1,fs-accounting-quickbooks:');
Route::post('/accounting/zoho',[Accounting::class,'zoho'])->middleware('throttle:5,1,fs-accounting-zoho:');
