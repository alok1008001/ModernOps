<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProductController;

Route::get('/users', [UserController::class, 'index']);

Route::get('/users/{id}', [UserController::class, 'show']);

Route::post('/users', [UserController::class, 'store']);

Route::get('/products', [ProductController::class, 'index']);

Route::get('/products/{id}', [ProductController::class, 'show']);

Route::delete('/users/{id}', [UserController::class, 'destroy']);

Route::get('/internal', [UserController::class, 'internal']);

Route::get('/missing', 'MissingController@index');

Route::get('/ambiguous', 'ProductController@index');

Route::get('/health', function () {
    return ['status' => 'ok'];
});
