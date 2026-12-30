<?php

use App\Platform\FinanceController;
use Illuminate\Support\Facades\Route;

Route::prefix('finance')->controller(FinanceController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/statement', 'statement');
    Route::post('/generate', 'generate');
    Route::post('/stop/{seed}', 'stop')->whereNumber('seed');
    Route::get('/{report}.pdf', 'download')->whereIn('report', ['pilot', 'case-study', 'invoice']);
});
