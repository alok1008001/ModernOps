<?php

use Illuminate\Support\Facades\Route;
use Sample\Controllers\UserController;

Route::prefix('api')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::get('/users', [UserController::class, 'index']);

        Route::post('/users', [UserController::class, 'store']);
    });

Route::apiResource('members', UserController::class);

Route::get('/health', function () {
    return ['status' => 'ok'];
});

Route::get('/missing', [UserController::class, 'missing']);

Route::get('/duplicate', [UserController::class, 'index']);

Route::get('/duplicate', [UserController::class, 'show']);
