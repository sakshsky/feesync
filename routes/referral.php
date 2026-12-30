<?php

use App\Platform\OwnerGate;
use App\Platform\Referral;
use Illuminate\Support\Facades\Route;

Route::middleware([OwnerGate::class, 'throttle:80,1,referral-owner-'])->prefix('owner/referrals')->group(function () {
    Route::get('/', [Referral::class, 'owner']);
    Route::post('/partners', [Referral::class, 'create'])->middleware('throttle:20,1,partner-manage-');
    Route::post('/partners/{partner}', [Referral::class, 'manage'])->whereNumber('partner')->middleware('throttle:20,1,partner-manage-');
    Route::post('/awards/{referral}', [Referral::class, 'decide'])->whereNumber('referral');
});

Route::get('/partners', [Referral::class, 'portal']);
Route::get('/partners/refer/{code}', [Referral::class, 'refer'])->where('code', '[a-z0-9]{24}')->middleware('throttle:30,1,partner-link-');
Route::post('/partners/login', [Referral::class, 'login'])->middleware('throttle:6,1,partner-login-');
Route::post('/partners/activate', [Referral::class, 'activate'])->middleware('throttle:6,1,partner-setup-');
Route::post('/partners/logout', [Referral::class, 'logout']);
