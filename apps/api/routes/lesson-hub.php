<?php

use App\Http\Controllers\LessonHubController;
use Illuminate\Support\Facades\Route;

// Question bank (teacher): grade → lesson → MCQ or short question.
Route::get('question-bank', [LessonHubController::class, 'questions']);
Route::post('question-bank', [LessonHubController::class, 'storeQuestion']);
Route::put('question-bank/{id}', [LessonHubController::class, 'updateQuestion'])->whereNumber('id');
Route::delete('question-bank/{id}', [LessonHubController::class, 'deleteQuestion'])->whereNumber('id');

// Lesson practice (student).
Route::get('practice/lessons/{id}', [LessonHubController::class, 'practiceLesson'])->whereNumber('id');
Route::post('practice/questions/{id}/answer', [LessonHubController::class, 'practiceAnswer'])->whereNumber('id')
    ->middleware('throttle:120,1,practice-answers');

// Lesson assignments with a guide PDF and student submissions.
Route::get('lesson-assignments', [LessonHubController::class, 'assignments']);
Route::post('lesson-assignments', [LessonHubController::class, 'storeAssignment'])->middleware('throttle:20,1,lesson-assignments');
Route::post('lesson-assignments/{id}', [LessonHubController::class, 'updateAssignment'])->whereNumber('id')->middleware('throttle:20,1,lesson-assignments');
Route::delete('lesson-assignments/{id}', [LessonHubController::class, 'deleteAssignment'])->whereNumber('id');
Route::get('lesson-assignments/{id}/guide', [LessonHubController::class, 'guide'])->whereNumber('id');
Route::get('lesson-assignments/{id}/submissions', [LessonHubController::class, 'submissions'])->whereNumber('id');
Route::post('lesson-assignments/{id}/submission', [LessonHubController::class, 'submit'])->whereNumber('id')->middleware('throttle:20,1,assignment-submissions');
Route::get('lesson-assignment-submissions/{id}/file', [LessonHubController::class, 'submissionFile'])->whereNumber('id');
Route::post('lesson-assignment-submissions/{id}/review', [LessonHubController::class, 'reviewSubmission'])->whereNumber('id');
Route::get('lesson-assignment-submissions', [LessonHubController::class, 'reviewQueue']);
Route::get('student/materials', [LessonHubController::class, 'materials']);

// Student lessons and progress.
Route::get('student/lessons', [LessonHubController::class, 'studentLessons']);
Route::get('student/lessons/{id}', [LessonHubController::class, 'studentLesson'])->whereNumber('id');
Route::get('student/progress', [LessonHubController::class, 'studentProgress']);
