<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::patch('me', [ProfileController::class, 'update'])->middleware('throttle:40,1,profile-update');
Route::get('me/photo', [ProfileController::class, 'showPhoto']);
Route::post('me/photo', [ProfileController::class, 'uploadPhoto'])->middleware('throttle:8,1,profile-photo');
Route::delete('me/photo', [ProfileController::class, 'removePhoto'])->middleware('throttle:8,1,profile-photo');
