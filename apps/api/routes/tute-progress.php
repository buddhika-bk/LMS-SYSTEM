<?php

use App\Http\Controllers\TuteProgressController;
use Illuminate\Support\Facades\Route;

Route::get('tutes', [TuteProgressController::class, 'index']);
Route::get('tutes/{id}', [TuteProgressController::class, 'show'])->whereNumber('id');
Route::post('tutes/{id}/exercises/{number}', [TuteProgressController::class, 'submit'])
    ->whereNumber(['id', 'number'])->middleware('throttle:60,1,tute-submissions');
Route::post('tutes/{id}/exercises/{number}/answers', [TuteProgressController::class, 'answer'])
    ->whereNumber(['id', 'number'])->middleware('throttle:30,1,tute-answers');
Route::get('tutes/{id}/class-progress', [TuteProgressController::class, 'classProgress'])->whereNumber('id');
Route::get('tutes/{id}/submissions/{submission}/attachment', [TuteProgressController::class, 'attachment'])
    ->whereNumber(['id', 'submission']);
