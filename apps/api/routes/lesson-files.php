<?php

use App\Http\Controllers\LessonFilesController;
use App\Http\Controllers\TextbooksController;
use Illuminate\Support\Facades\Route;

Route::get('topics/{id}/files', [LessonFilesController::class, 'lesson'])->whereNumber('id');
Route::get('lesson-worksheets', [LessonFilesController::class, 'worksheets']);
Route::post('lesson-worksheets', [LessonFilesController::class, 'uploadWorksheet'])->middleware('throttle:10,1,lesson-worksheets');
Route::get('lesson-worksheets/{id}/file', [LessonFilesController::class, 'worksheetFile'])->whereNumber('id');
Route::patch('lesson-worksheets/{id}', [LessonFilesController::class, 'updateWorksheet'])->whereNumber('id');
Route::post('lesson-worksheets/{id}/file', [LessonFilesController::class, 'replaceWorksheetFile'])->whereNumber('id')->middleware('throttle:10,1,lesson-worksheets');
Route::delete('lesson-worksheets/{id}', [LessonFilesController::class, 'deleteWorksheet'])->whereNumber('id');
Route::patch('textbooks/{id}/review', [TextbooksController::class, 'revise'])->whereNumber('id');
