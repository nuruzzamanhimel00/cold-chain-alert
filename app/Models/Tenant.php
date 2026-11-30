<?php

namespace App\Models;

use Closure;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use LogicException;

/**
 * @property int $id
 * @property string $name
 * @property string|null $sensor_api_key_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name'])]
#[Hidden(['sensor_api_key_hash'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * Run the callback with the given tenant as the current tenant.
     *
     * The ID is kept in Laravel's hidden context, so jobs dispatched inside
     * the callback carry it to the queue worker automatically.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function runAs(int $tenantId, Closure $callback): mixed
    {
        return Context::scope($callback, hidden: ['tenant_id' => $tenantId]);
    }

    /**
     * Get the current tenant ID, failing loudly when there is none.
     */
    public static function currentId(): int
    {
        return Context::getHidden('tenant_id')
            ?? throw new LogicException('No tenant context is set.');
    }
}
