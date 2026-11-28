<?php

use App\Http\Controllers\Game\GameController;
use App\Http\Controllers\Game\GameManagementController;
use App\Http\Middleware\EnsureGameEnabled;
use Illuminate\Support\Facades\Route;

// Required inside the authenticated api/v1 group in web.php.
Route::middleware([EnsureGameEnabled::class, 'throttle:120,1,game'])->group(function () {
    Route::get('game/dashboard', [GameController::class, 'dashboard']);
    Route::get('game/worlds', [GameController::class, 'worlds']);
    Route::get('game/worlds/{worldId}/map', [GameController::class, 'map'])->whereNumber('worldId');
    Route::get('game/levels/{levelId}', [GameController::class, 'level'])->whereNumber('levelId');

    Route::get('teacher/game/worlds/{id}', [GameManagementController::class, 'world'])->whereNumber('id');
    Route::patch('teacher/game/levels/{id}', [GameManagementController::class, 'updateLevel'])->whereNumber('id');
    Route::post('admin/game/worlds', [GameManagementController::class, 'createWorld']);
    Route::patch('admin/game/worlds/{id}', [GameManagementController::class, 'updateWorld'])->whereNumber('id');
});
