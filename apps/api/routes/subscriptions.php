<?php

use App\Http\Controllers\SubscriptionsController;
use Illuminate\Support\Facades\Route;

// Subscriptions (app/Domain/Subscriptions.php): families pay by bank transfer, teachers and administrators approve.
Route::prefix('api/v1/subscription')->middleware('auth')->group(function () {
    Route::get('/', [SubscriptionsController::class, 'show']);
    Route::post('payments', [SubscriptionsController::class, 'pay'])->middleware('throttle:10,1');
    Route::get('payments', [SubscriptionsController::class, 'index']);
    Route::get('payments/{id}/slip', [SubscriptionsController::class, 'slip'])->whereNumber('id');
    Route::post('payments/{id}/approve', [SubscriptionsController::class, 'approve'])->whereNumber('id');
    Route::post('payments/{id}/reject', [SubscriptionsController::class, 'reject'])->whereNumber('id');
});
