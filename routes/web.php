<?php

use App\Http\Controllers\Auth\SessionController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::inertia('/', 'home')->name('home');
    Route::inertia('users', 'users/index')->can('viewAny', User::class)->name('users');
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
});
