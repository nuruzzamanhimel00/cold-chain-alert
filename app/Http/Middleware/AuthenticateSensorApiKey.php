<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\SensorApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateSensorApiKey
{
    private const FAILED_ATTEMPTS_PER_MINUTE = 20;

    public function __construct(private SensorApiKeyService $apiKeys) {}

    /**
     * Resolve the tenant from the X-API-Key header. Sensors are not users.
     *
     * Failed attempts are limited per IP address. A valid key is never blocked
     * by them, so working sensors behind the same address are not affected.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('X-API-Key');
        $tenantId = $key === '' ? null : $this->apiKeys->tenantIdFor($key);

        if ($tenantId === null) {
            $this->rejectInvalidKey($request);
        }

        return Tenant::runAs($tenantId, fn () => $next($request));
    }

    private function rejectInvalidKey(Request $request): never
    {
        $limiterKey = 'invalid-sensor-key:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::FAILED_ATTEMPTS_PER_MINUTE)) {
            abort(429, 'Too many requests with an invalid sensor API key.', [
                'Retry-After' => RateLimiter::availableIn($limiterKey),
            ]);
        }

        RateLimiter::hit($limiterKey);

        abort(401, 'A valid sensor API key is required.');
    }
}
