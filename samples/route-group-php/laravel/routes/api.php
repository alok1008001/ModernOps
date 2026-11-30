<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ReportController;

Route::prefix('api')
    ->middleware('auth:sanctum')
    ->name('api.')
    ->group(function () {

        Route::get('/users', [UserController::class, 'index'])
            ->name('users.index');

        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:create')
            ->name('users.store');

        Route::prefix('admin')
            ->middleware('admin')
            ->name('admin.')
            ->group(function () {

                Route::get('/reports', [ReportController::class, 'index'])
                    ->name('reports.index');

                Route::delete('/users/{id}', [UserController::class, 'destroy'])
                    ->middleware('permission:delete')
                    ->name('users.destroy');
            });
    });

Route::group([
    'prefix' => 'public',
    'middleware' => ['throttle:60,1'],
    'as' => 'public.',
], function () {

    Route::get('/status', function () {
        return ['status' => 'ok'];
    })->name('status');
});

Route::get('/health', function () {
    return ['status' => 'ok'];
})->name('health');
