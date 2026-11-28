<?php

use App\Http\Controllers\LessonFilesController;
use App\Http\Controllers\TextbooksController;
use Illuminate\Support\Facades\Route;

Route::get('topics/{id}/files', [LessonFilesController::class, 'lesson'])->whereNumber('id');
Route::get('lesson-worksheets', [LessonFilesController::class, 'worksheets']);
Route::post('lesson-worksheets', [LessonFilesController::class, 'uploadWorksheet'])->middleware('throttle:10,1,lesson-worksheets');
Route::get('lesson-worksheets/{id}/file', [LessonFilesController::class, 'worksheetFile'])->whereNumber('id');
Route::patch('textbooks/{id}/review', [TextbooksController::class, 'revise'])->whereNumber('id');
