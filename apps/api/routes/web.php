<?php

use App\Http\Controllers\AssessmentsController;
use App\Http\Controllers\AttemptsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\TextbooksController;
use App\Http\Controllers\TopicsController;
use App\Http\Controllers\TutorController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function () {
    Route::get('auth/csrf', [AuthController::class, 'csrf'])->middleware('throttle:60,1');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:8,1');
    Route::post('auth/register', [\App\Http\Controllers\RegistrationController::class, 'register'])->middleware('throttle:5,1');
    Route::post('auth/forgot-password', [AuthController::class, 'forgot'])->middleware('throttle:4,1');
    Route::post('auth/reset-password', [AuthController::class, 'reset'])->middleware('throttle:8,1');

    Route::middleware('auth')->group(function () {
        require __DIR__.'/profile.php';
        require __DIR__.'/lesson-files.php';
        require __DIR__.'/tute-progress.php';
        require __DIR__.'/lesson-hub.php';
        require __DIR__.'/lesson-media.php';
        require __DIR__.'/tutor.php';
        require __DIR__.'/game.php';
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::get('workspace', WorkspaceController::class);
        Route::post('topics', [TopicsController::class, 'store']);
        Route::post('ai/tutor', TutorController::class)->middleware('throttle:15,1');

        Route::post('classes', [PeopleController::class, 'createClass']);
        Route::post('classes/{id}/students', [PeopleController::class, 'addStudent'])->whereNumber('id');
        Route::post('classes/{id}/teachers', [PeopleController::class, 'addTeacher'])->whereNumber('id');
        Route::post('users', [PeopleController::class, 'createUser']);
        Route::post('guardian-links', [PeopleController::class, 'linkGuardian']);
        Route::delete('guardian-links/{guardian}/{student}', [PeopleController::class, 'revokeGuardian'])->whereNumber(['guardian', 'student']);
        Route::patch('preferences', [PeopleController::class, 'preferences']);
        Route::patch('notifications/{id}/read', [PeopleController::class, 'readNotification'])->whereNumber('id');
        Route::get('parent/children/{id}/weekly-report', [PeopleController::class, 'report'])->whereNumber('id');

        Route::post('questions', [AssessmentsController::class, 'createQuestion']);
        Route::post('questions/draft', [AssessmentsController::class, 'draftQuestions'])->middleware('throttle:10,1');
        Route::post('questions/{id}/approve', [AssessmentsController::class, 'approveQuestion'])->whereNumber('id');
        Route::post('assessments', [AssessmentsController::class, 'createAssignment']);
        Route::post('assessments/{id}/publish', [AssessmentsController::class, 'publish'])->whereNumber('id');

        Route::post('textbooks', [TextbooksController::class, 'upload'])->middleware('throttle:10,1');
        Route::get('textbooks/{id}', [TextbooksController::class, 'detail'])->whereNumber('id');
        Route::post('textbooks/{id}/ingestion', [TextbooksController::class, 'ingest'])->whereNumber('id')->middleware('throttle:10,1');
        Route::post('textbooks/{id}/approve', [TextbooksController::class, 'approve'])->whereNumber('id');
        Route::get('textbooks/{id}/file', [TextbooksController::class, 'file'])->whereNumber('id');

        Route::post('assignments/{id}/attempts', [AttemptsController::class, 'start'])->whereNumber('id');
        Route::get('attempts/{id}', [AttemptsController::class, 'detail'])->whereNumber('id');
        Route::post('attempts/{id}/submit', [AttemptsController::class, 'submit'])->whereNumber('id');
        Route::post('attempts/{id}/request-review', [AttemptsController::class, 'requestReview'])->whereNumber('id');
        Route::post('attempts/{id}/review', [AttemptsController::class, 'review'])->whereNumber('id');
        Route::post('attempts/{id}/photo', [AttemptsController::class, 'photo'])->whereNumber('id')->middleware('throttle:20,1');
        Route::get('attempts/{id}/photo/{question}', [AttemptsController::class, 'attachment'])->whereNumber(['id', 'question']);
    });
});

require __DIR__.'/messages.php';
require __DIR__.'/subscriptions.php';
