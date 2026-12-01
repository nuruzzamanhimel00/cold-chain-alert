<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AlertEmailSettingController;
use App\Http\Controllers\Api\AlertRuleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GeneralSettingController;
use App\Http\Controllers\Api\MailSettingController;
use App\Http\Controllers\Api\ReadingController;
use App\Http\Controllers\Api\SensorApiKeyController;
use App\Http\Controllers\Api\SensorController;
use App\Http\Controllers\Api\SensorReadingController;
use App\Http\Controllers\Api\TestMailController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WebhookDeliveryController;
use App\Http\Controllers\Api\WebhookEndpointController;
use App\Http\Controllers\Api\WebhookResendController;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    // Sensor ingestion: authenticated by the tenant's sensor API key, not by a user.
    Route::post('readings', [ReadingController::class, 'store'])
        ->middleware(['sensor.key', 'throttle:readings'])
        ->name('readings.store');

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

            Route::controller(SensorController::class)
                ->prefix('sensors')
                ->name('sensors.')
                ->whereNumber('sensor')
                ->group(function () {
                    Route::get('/', 'index')->can('viewAny', Sensor::class)->name('index');
                    Route::post('/', 'store')->can('create', Sensor::class)->name('store');
                    Route::get('{sensor}', 'show')->can('view', 'sensor')->name('show');
                    Route::put('{sensor}', 'update')->can('update', 'sensor')->name('update');
                    Route::delete('{sensor}', 'destroy')->can('delete', 'sensor')->name('destroy');
                });

            Route::get('sensors/{sensor}/readings', [SensorReadingController::class, 'index'])
                ->can('view', 'sensor')
                ->whereNumber('sensor')
                ->name('sensors.readings.index');

            Route::controller(AlertRuleController::class)
                ->name('rules.')
                ->whereNumber(['sensor', 'rule'])
                ->group(function () {
                    Route::get('sensors/{sensor}/rules', 'index')->can('viewAny', AlertRule::class)->name('index');
                    Route::post('sensors/{sensor}/rules', 'store')->can('create', AlertRule::class)->name('store');
                    Route::put('rules/{rule}', 'update')->can('update', 'rule')->name('update');
                    Route::delete('rules/{rule}', 'destroy')->can('delete', 'rule')->name('destroy');
                });

            Route::get('alerts', [AlertController::class, 'index'])
                ->can('viewAny', Alert::class)
                ->name('alerts.index');

            Route::controller(WebhookEndpointController::class)
                ->prefix('webhook-endpoints')
                ->name('webhook-endpoints.')
                ->whereNumber('endpoint')
                ->group(function () {
                    Route::get('/', 'index')->can('viewAny', WebhookEndpoint::class)->name('index');
                    Route::post('/', 'store')->can('create', WebhookEndpoint::class)->name('store');
                    Route::get('{endpoint}', 'show')->can('view', 'endpoint')->name('show');
                    Route::put('{endpoint}', 'update')->can('update', 'endpoint')->name('update');
                    Route::delete('{endpoint}', 'destroy')->can('delete', 'endpoint')->name('destroy');
                });

            Route::get('webhook-deliveries', [WebhookDeliveryController::class, 'index'])
                ->can('viewAny', WebhookDelivery::class)
                ->name('webhook-deliveries.index');

            Route::post('webhook-deliveries/{delivery}/resend', [WebhookResendController::class, 'store'])
                ->can('resend', 'delivery')
                ->whereNumber('delivery')
                ->name('webhook-deliveries.resend');

            Route::post('tenant/sensor-api-key', [SensorApiKeyController::class, 'store'])
                ->can('generateSensorApiKey', Tenant::class)
                ->name('sensor-api-key.store');

            Route::prefix('settings')->name('settings.')->group(function () {
                Route::get('general', [GeneralSettingController::class, 'show'])
                    ->can('manageSettings', Tenant::class)
                    ->name('general.show');
                Route::put('general', [GeneralSettingController::class, 'update'])
                    ->can('manageSettings', Tenant::class)
                    ->name('general.update');
                Route::get('mail', [MailSettingController::class, 'show'])
                    ->can('manageSettings', Tenant::class)
                    ->name('mail.show');
                Route::put('mail', [MailSettingController::class, 'update'])
                    ->can('manageSettings', Tenant::class)
                    ->name('mail.update');
                Route::post('mail/test', [TestMailController::class, 'store'])
                    ->middleware('throttle:test-mail')
                    ->can('manageSettings', Tenant::class)
                    ->name('mail.test');
                Route::get('alert-emails', [AlertEmailSettingController::class, 'show'])
                    ->can('manageSettings', Tenant::class)
                    ->name('alert-emails.show');
                Route::put('alert-emails', [AlertEmailSettingController::class, 'update'])
                    ->can('manageSettings', Tenant::class)
                    ->name('alert-emails.update');
            });
        });
    });
});
