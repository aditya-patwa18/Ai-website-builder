<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ProjectController;
use App\Http\Middleware\JwtAuthMiddleware;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok', 'app' => 'AI Builds My Website']));

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me'])->middleware(JwtAuthMiddleware::class);
});

Route::prefix('projects')->group(function () {
    Route::get('/public/{id}', [ProjectController::class, 'publicShow']);

    Route::middleware(JwtAuthMiddleware::class)->group(function () {
        Route::post('/', [ProjectController::class, 'create']);
        Route::get('/', [ProjectController::class, 'index']);
        Route::get('/{id}', [ProjectController::class, 'show']);
        Route::delete('/{id}', [ProjectController::class, 'destroy']);
        Route::put('/{id}/files', [ProjectController::class, 'updateFiles']);
        Route::post('/{id}/publish', [ProjectController::class, 'publish']);
        Route::post('/{id}/chat', [ChatController::class, 'chat']);
        Route::post('/{id}/resolve', [ProjectController::class, 'resolve']);
        Route::post('/{id}/regenerate-section', [ProjectController::class, 'regenerateSection']);
    });
});
