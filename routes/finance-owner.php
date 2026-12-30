<?php

use App\Platform\FinanceOwner;
use Illuminate\Support\Facades\Route;

Route::prefix('finance')->controller(FinanceOwner::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/update.pdf', 'updatePdf');
    Route::get('/{org}', 'show')->whereNumber('org');
    Route::post('/{org}/terms', 'terms')->whereNumber('org');
    Route::post('/{org}/issue', 'issue')->whereNumber('org');
    Route::post('/{org}/paid/{event}', 'paid')->whereNumber(['org', 'event']);
    Route::get('/{org}/invoice.pdf', 'download')->whereNumber('org');
});
