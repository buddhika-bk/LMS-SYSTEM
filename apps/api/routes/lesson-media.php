<?php

use App\Http\Controllers\LessonMediaController;
use App\Http\Controllers\SubmissionsController;
use Illuminate\Support\Facades\Route;

// Lesson videos and online class links.
Route::get('lesson-videos', [LessonMediaController::class, 'videos']);
Route::post('lesson-videos', [LessonMediaController::class, 'storeVideo'])->middleware('throttle:20,1,lesson-videos');
Route::delete('lesson-videos/{id}', [LessonMediaController::class, 'deleteVideo'])->whereNumber('id');
Route::get('lesson-videos/{id}/file', [LessonMediaController::class, 'videoFile'])->whereNumber('id');
Route::get('online-classes', [LessonMediaController::class, 'onlineClasses']);
Route::post('online-classes', [LessonMediaController::class, 'storeOnlineClass'])->middleware('throttle:30,1,online-classes');
Route::delete('online-classes/{id}', [LessonMediaController::class, 'deleteOnlineClass'])->whereNumber('id');

// Students' files by class (teacher); a child's work and game report (parent); own game report (student).
Route::get('classes/{id}/student-files', [SubmissionsController::class, 'classFiles'])->whereNumber('id');
Route::get('parent/children/{id}/work', [SubmissionsController::class, 'childWork'])->whereNumber('id');
Route::get('parent/children/{id}/game-report', [SubmissionsController::class, 'childGames'])->whereNumber('id');
Route::get('student/game-report', [SubmissionsController::class, 'ownGames']);
