<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolates a model's rows by the current tenant.
 *
 * Queries are limited to the current tenant and new rows are assigned to it.
 * Without a tenant context every query throws instead of returning all rows.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            $query->where($query->getModel()->qualifyColumn('tenant_id'), Tenant::currentId());
        });

        static::creating(function (Model $model): void {
            $model->setAttribute('tenant_id', $model->getAttribute('tenant_id') ?? Tenant::currentId());
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
