<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\CategoryController;

Route::apiResource('users', UserController::class)
    ->middleware('auth:sanctum');

Route::resource('products', ProductController::class);

Route::apiResource('orders', OrderController::class)
    ->only(['index', 'show', 'store']);

Route::resource('categories', CategoryController::class)
    ->except(['create', 'edit'])
    ->parameters(['categories' => 'category_id']);
