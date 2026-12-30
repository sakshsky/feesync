<?php

use App\Platform\ChatWebhook;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/webhooks/whatsapp/{organization}',[ChatWebhook::class,'verify'])
    ->whereNumber('organization')->middleware('throttle:30,1,fs-chat-public-1:');
Route::post('/webhooks/whatsapp/{organization}',[ChatWebhook::class,'receive'])
    ->whereNumber('organization')->withoutMiddleware([ValidateCsrfToken::class]);
