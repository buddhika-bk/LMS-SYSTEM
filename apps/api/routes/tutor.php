<?php

use App\Http\Controllers\MathTutorController;
use Illuminate\Support\Facades\Route;

Route::get('tutor/status', [MathTutorController::class, 'status']);
Route::get('tutor/conversations', [MathTutorController::class, 'conversations']);
Route::get('tutor/conversations/{id}', [MathTutorController::class, 'show'])->whereNumber('id');
Route::delete('tutor/conversations/{id}', [MathTutorController::class, 'destroy'])->whereNumber('id');
Route::post('tutor/ask', [MathTutorController::class, 'ask'])->middleware('throttle:20,1,math-tutor');
// Same as tutor/ask, but the explanation streams in (server-sent events) while it is written.
Route::post('tutor/ask/stream', [MathTutorController::class, 'askStream'])->middleware('throttle:20,1,math-tutor');
Route::get('tutor/messages/{id}/attachments/{index}', [MathTutorController::class, 'attachment'])->whereNumber('id')->whereNumber('index');
Route::post('tutor/messages/{id}/translate', [MathTutorController::class, 'translate'])->whereNumber('id')->middleware('throttle:30,1,math-tutor-translate');
