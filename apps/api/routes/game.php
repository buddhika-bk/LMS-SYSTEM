<?php

use App\Http\Controllers\Game\CharacterController;
use App\Http\Controllers\Game\ClientErrorController;
use App\Http\Controllers\Game\CurriculumController;
use App\Http\Controllers\Game\QuestionAuthoringController;
use App\Http\Controllers\Game\QuestionContentController;
use App\Http\Controllers\Game\GameController;
use App\Http\Controllers\Game\GameManagementController;
use App\Http\Controllers\Game\MiniGameController;
use App\Http\Controllers\Game\QuestionMappingController;
use App\Http\Controllers\Game\QuizController;
use App\Http\Controllers\Game\ReportsController;
use App\Http\Controllers\Game\RewardsController;
use App\Http\Middleware\EnsureGameEnabled;
use Illuminate\Support\Facades\Route;

// Required inside the authenticated api/v1 group in web.php.
Route::middleware([EnsureGameEnabled::class, 'throttle:120,1,game'])->group(function () {
    Route::get('game/dashboard', [GameController::class, 'dashboard']);
    Route::post('game/client-errors', [ClientErrorController::class, 'store'])->middleware('throttle:10,1,game-client-errors');
    Route::get('game/worlds', [GameController::class, 'worlds']);
    Route::get('game/worlds/{worldId}/map', [GameController::class, 'map'])->whereNumber('worldId');
    Route::get('game/levels/{levelId}', [GameController::class, 'level'])->whereNumber('levelId');

    // Mandatory quiz. No skip route exists by design (report §4).
    Route::post('game/levels/{levelId}/quiz-attempts', [QuizController::class, 'start'])->whereNumber('levelId')
        ->middleware('throttle:20,1,game-quiz-start');
    Route::get('game/quiz-attempts/{id}', [QuizController::class, 'show'])->whereNumber('id');
    Route::put('game/quiz-attempts/{id}/answers/{questionId}', [QuizController::class, 'saveAnswer'])
        ->whereNumber(['id', 'questionId'])->middleware('throttle:240,1,game-quiz-answer');
    Route::post('game/quiz-attempts/{id}/submit', [QuizController::class, 'submit'])->whereNumber('id')
        ->middleware('throttle:20,1,game-quiz-submit');

    // Optional bonus game: skippable at any time, never affects quiz results or unlocking.
    Route::post('game/levels/{levelId}/mini-game-attempts', [MiniGameController::class, 'start'])->whereNumber('levelId')
        ->middleware('throttle:20,1,game-mini-start');
    Route::post('game/mini-game-attempts/{id}/skip', [MiniGameController::class, 'skip'])->whereNumber('id')
        ->middleware('throttle:30,1,game-mini-skip');
    Route::post('game/mini-game-attempts/{id}/moves', [MiniGameController::class, 'move'])->whereNumber('id')
        ->middleware('throttle:240,1,game-mini-move');
    Route::post('game/mini-game-attempts/{id}/complete', [MiniGameController::class, 'complete'])->whereNumber('id')
        ->middleware('throttle:20,1,game-mini-complete');

    Route::get('game/character', [CharacterController::class, 'show']);
    Route::put('game/character', [CharacterController::class, 'update'])->middleware('throttle:30,1,game-character');
    Route::get('game/avatar-items', [CharacterController::class, 'items']);
    Route::post('game/avatar-items/{itemId}/purchase', [CharacterController::class, 'purchase'])->whereNumber('itemId')
        ->middleware('throttle:20,1,game-purchase');
    Route::get('game/achievements', [RewardsController::class, 'index']);
    Route::get('teacher/game/reports', [ReportsController::class, 'show']);
    Route::put('game/avatar-equipment/{category}', [CharacterController::class, 'equip'])
        ->where('category', '[a-z]+')->middleware('throttle:60,1,game-equip');

    Route::get('teacher/game/worlds/{id}', [GameManagementController::class, 'world'])->whereNumber('id');
    Route::patch('teacher/game/levels/{id}', [GameManagementController::class, 'updateLevel'])->whereNumber('id');
    Route::get('teacher/game/levels/{id}/curriculum', [CurriculumController::class, 'show'])->whereNumber('id');
    Route::put('teacher/game/levels/{id}/curriculum', [CurriculumController::class, 'update'])->whereNumber('id');
    Route::post('teacher/game/levels/{id}/curriculum/submit', [CurriculumController::class, 'submit'])->whereNumber('id');
    Route::post('teacher/game/levels/{id}/curriculum/review', [CurriculumController::class, 'review'])->whereNumber('id');
    Route::patch('teacher/game/questions/{id}/metadata', [QuestionContentController::class, 'metadata'])->whereNumber('id');
    Route::post('teacher/game/question-imports', [QuestionContentController::class, 'import'])->middleware('throttle:20,1,game-import');
    Route::post('teacher/game/question-imports/approve', [QuestionContentController::class, 'approve'])->middleware('throttle:20,1,game-import');
    Route::put('teacher/game/levels/{id}/mini-game', [GameManagementController::class, 'updateMiniGame'])->whereNumber('id');
    Route::get('teacher/game/levels/{id}/questions', [QuestionMappingController::class, 'index'])->whereNumber('id');
    Route::post('teacher/game/levels/{id}/questions', [QuestionMappingController::class, 'store'])->whereNumber('id');
    Route::patch('teacher/game/levels/{id}/questions/{questionId}', [QuestionMappingController::class, 'update'])->whereNumber(['id', 'questionId']);
    Route::get('teacher/game/authoring', [QuestionAuthoringController::class, 'index']);
    Route::get('teacher/game/authoring/worlds/{id}', [QuestionAuthoringController::class, 'lessons'])->whereNumber('id');
    Route::get('teacher/game/authoring/levels/{id}/questions', [QuestionAuthoringController::class, 'questions'])->whereNumber('id');
    Route::post('teacher/game/authoring/levels/{id}/questions', [QuestionAuthoringController::class, 'store'])->whereNumber('id')->middleware('throttle:60,1,game-authoring');
    Route::put('teacher/game/authoring/levels/{id}/questions/{questionId}', [QuestionAuthoringController::class, 'update'])->whereNumber(['id', 'questionId'])->middleware('throttle:60,1,game-authoring');
    Route::post('admin/game/worlds', [GameManagementController::class, 'createWorld']);
    Route::patch('admin/game/worlds/{id}', [GameManagementController::class, 'updateWorld'])->whereNumber('id');
});
