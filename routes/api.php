<?php

use App\Http\Controllers\Api\AuthController;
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
        });
    });
});
