<?php

namespace App\Providers;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\NodePackageManager;
use Illuminate\Support\NodePackageManagers\Npm;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureDevCommands();
    }

    /**
     * Configure the application's rate limiters.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $key = Str::transliterate(Str::lower($request->string('email')->toString()).'|'.$request->ip());

            return Limit::perMinute(5)->by($key)->response(function (Request $request, array $headers) {
                $message = __('auth.throttle', ['seconds' => $headers['Retry-After']]);

                return $request->is('api/*')
                    ? response()->json(['message' => $message], 429, $headers)
                    : back()->withErrors(['email' => $message]);
            });
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by((string) ($request->user()?->id ?: $request->ip())));

        RateLimiter::for('test-mail', fn (Request $request) => Limit::perMinute(3)
            ->by((string) $request->user()?->id));

        // Runs after the sensor API key has identified the tenant.
        RateLimiter::for('readings', fn () => Limit::perMinute(config()->integer('coldchain.readings_per_minute'))
            ->by('tenant:'.Tenant::currentId()));
    }

    /**
     * Make `php artisan dev` process the queues and run the scheduler. Webhooks
     * have their own workers, so slow endpoints never delay readings, and there
     * are two, so one slow endpoint does not hold up the others.
     */
    protected function configureDevCommands(): void
    {
        // Use npm, as `composer setup` does. A bun.lock file would otherwise
        // require Bun, which fails on Windows when the path contains a space.
        $this->app->bind(NodePackageManager::class, fn () => new NodePackageManager(new Npm));
        DevCommands::register('npm run dev', 'vite');

        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=readings,default', 'queue');
        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=webhooks', 'webhooks-1');
        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=webhooks', 'webhooks-2');
        // Alerts that open or end come before reminders; jobs set their own tries.
        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=mail,mail-reminders', 'mail-1');
        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=mail,mail-reminders', 'mail-2');
        DevCommands::artisan('schedule:work', 'scheduler');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
