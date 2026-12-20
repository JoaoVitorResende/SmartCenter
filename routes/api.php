<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\OperatorTicketController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => response()->json(['status' => 'ok']));
Route::post('/login', [AuthController::class, 'login']);
Route::post('/users', [UserController::class, 'store']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/users', [UserController::class, 'index']);
    Route::get('/users/{id}', [UserController::class, 'show'])->whereNumber('id');
    Route::put('/users/{id}', [UserController::class, 'update'])->whereNumber('id');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');

    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations', [ConversationController::class, 'store']);
    Route::get('/conversations/{id}', [ConversationController::class, 'show'])->whereNumber('id');
    Route::get('/conversations/{id}/messages', [MessageController::class, 'index'])->whereNumber('id');
    Route::post('/conversations/{id}/messages', [MessageController::class, 'store'])->whereNumber('id');

    Route::prefix('operator')->group(function () {
        Route::get('/tickets', [OperatorTicketController::class, 'index']);
        Route::get('/tickets/{id}', [OperatorTicketController::class, 'show'])->whereNumber('id');
        Route::post('/tickets/{id}/assign', [OperatorTicketController::class, 'assign'])->whereNumber('id');
        Route::patch('/tickets/{id}/status', [OperatorTicketController::class, 'updateStatus'])->whereNumber('id');
    });

    Route::get('/me', [AuthController::class, 'me']);
});
