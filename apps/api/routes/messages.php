<?php

use App\Http\Controllers\DirectMessagesController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/messages')->middleware('auth')->group(function () {
    Route::get('contacts', [DirectMessagesController::class, 'contacts']);
    Route::get('contacts/{contact}/thread', [DirectMessagesController::class, 'thread'])->whereNumber('contact');
    Route::post('contacts/{contact}/thread', [DirectMessagesController::class, 'send'])
        ->whereNumber('contact')->middleware('throttle:30,1,direct-messages');
    Route::patch('contacts/{contact}/read', [DirectMessagesController::class, 'read'])->whereNumber('contact');
    Route::get('{message}/attachment', [DirectMessagesController::class, 'attachment'])->whereNumber('message');
});
