<?php

use App\Platform\BankController;
use Illuminate\Support\Facades\Route;

Route::get('bank', [BankController::class, 'index']);
Route::post('bank/razorpay', [\App\Platform\BankFeed::class, 'sync'])->middleware('throttle:4,1,bank-feed-');
Route::get('bank/daily.csv', [BankController::class, 'export']);
Route::post('bank/preview', [BankController::class, 'preview'])->middleware('throttle:20,1,bank-preview-');
Route::post('bank/import', [BankController::class, 'upload'])->middleware('throttle:8,1,bank-import-');
Route::post('bank/settings', [BankController::class, 'settings']);
Route::post('bank/run', [BankController::class, 'run'])->middleware('throttle:8,1,bank-run-');
Route::post('bank/decisions/{pair}', [BankController::class, 'decide'])->whereNumber('pair');
