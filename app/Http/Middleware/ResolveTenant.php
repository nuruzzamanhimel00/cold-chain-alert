<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    /**
     * Resolve the tenant from the X-Tenant-ID header and verify that the
     * authenticated user belongs to it.
     *
     * Another tenant's ID returns 404 so its existence is never confirmed.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->user()->tenant_id;
        $requestedTenantId = $request->header('X-Tenant-ID');

        abort_if(blank($requestedTenantId), 400, 'The X-Tenant-ID header is required.');
        abort_unless($requestedTenantId === (string) $tenantId, 404);

        return Tenant::runAs($tenantId, fn () => $next($request));
    }
}
