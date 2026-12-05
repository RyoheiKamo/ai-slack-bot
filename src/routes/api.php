<?php

use App\Http\Controllers\SlackEventController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ConversationController;
use App\Http\Controllers\Admin\FailedJobController;
use App\Http\Controllers\Admin\SlackChannelController;
use App\Http\Controllers\Admin\SlackUserController;
use Illuminate\Support\Facades\Route;

Route::post('/slack/events', [SlackEventController::class, 'handle']);

Route::prefix('admin')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:admin-login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
        Route::get('/slack-channels', [SlackChannelController::class, 'index']);
        Route::get('/slack-users', [SlackUserController::class, 'index']);

        Route::get('/failed-jobs', [FailedJobController::class, 'index']);
        Route::get('/failed-jobs/{uuid}', [FailedJobController::class, 'show'])->whereUuid('uuid');
        Route::post('/failed-jobs/{uuid}/retry', [FailedJobController::class, 'retry'])->whereUuid('uuid');
        Route::delete('/failed-jobs/{uuid}', [FailedJobController::class, 'destroy'])->whereUuid('uuid');
    });
});
