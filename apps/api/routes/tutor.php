<?php

use App\Http\Controllers\MathTutorController;
use Illuminate\Support\Facades\Route;

Route::get('tutor/status', [MathTutorController::class, 'status']);
Route::get('tutor/conversations', [MathTutorController::class, 'conversations']);
Route::get('tutor/conversations/{id}', [MathTutorController::class, 'show'])->whereNumber('id');
Route::delete('tutor/conversations/{id}', [MathTutorController::class, 'destroy'])->whereNumber('id');
Route::post('tutor/ask', [MathTutorController::class, 'ask'])->middleware('throttle:20,1,math-tutor');
Route::post('tutor/messages/{id}/translate', [MathTutorController::class, 'translate'])->whereNumber('id')->middleware('throttle:30,1,math-tutor-translate');
