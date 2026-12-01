<?php

use App\Http\Controllers\Auth\SessionController;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/sensors')->name('home');
    Route::inertia('sensors', 'sensors/index')->name('sensors');
    Route::inertia('alerts', 'alerts/index')->name('alerts');
    Route::inertia('deliveries', 'deliveries/index')->name('deliveries');
    Route::inertia('webhooks', 'webhooks/index')->can('viewAny', WebhookEndpoint::class)->name('webhooks');
    Route::inertia('users', 'users/index')->can('viewAny', User::class)->name('users');
    Route::inertia('settings', 'settings/index')->can('manageSettings', Tenant::class)->name('settings');
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
});
