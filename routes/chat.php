<?php

use App\Platform\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('chat',[ChatController::class,'index']);
Route::post('chat/channel',[ChatController::class,'channel']);
Route::post('chat/template',[ChatController::class,'save']);
Route::post('chat/template/{template}',[ChatController::class,'sync'])->whereNumber('template');
Route::post('chat/assign/{draft}',[ChatController::class,'assign'])->whereNumber('draft');
