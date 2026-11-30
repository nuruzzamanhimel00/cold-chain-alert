<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');


    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');

        // Dashboard API: every route in this group requires the X-Tenant-ID header.
        Route::middleware('tenant')->group(function () {
            Route::get('me', [AuthController::class, 'me'])->name('me');

            Route::controller(UserController::class)
                ->prefix('users')
                ->name('users.')
                ->whereNumber('user')
                ->group(function () {
                    Route::get('/', 'index')->can('viewAny', User::class)->name('index');
                    Route::post('/', 'store')->can('create', User::class)->name('store');
                    Route::get('{user}', 'show')->can('view', 'user')->name('show');
                    Route::put('{user}', 'update')->can('update', 'user')->name('update');
                    Route::delete('{user}', 'destroy')->can('delete', 'user')->name('destroy');
                });
        });
    });
});
