<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout']);

Route::middleware('auth')->group(function () {
    Route::get('/', [ChatController::class, 'index']);
    Route::post('/chat', [ChatController::class, 'send'])->middleware('throttle:30,1');
    Route::get('/campaigns', [CampaignController::class, 'index']);
    Route::post('/campaigns/{id}/approve', [CampaignController::class, 'approve'])->whereNumber('id');
});
