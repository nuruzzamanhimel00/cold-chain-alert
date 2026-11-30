<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Str;

class SensorApiKeyService
{
    /**
     * Replace the current tenant's sensor API key.
     *
     * Only the hash is stored, so this is the one time the key can be read.
     * A fast hash is enough because the key is long and random.
     */
    public function generate(): string
    {
        $key = 'sk_'.Str::random(48);

        $tenant = Tenant::findOrFail(Tenant::currentId());
        $tenant->sensor_api_key_hash = $this->hash($key);
        $tenant->save();

        return $key;
    }

    /**
     * The ID of the tenant that owns the key, or null when no tenant does.
     */
    public function tenantIdFor(string $key): ?int
    {
        return Tenant::query()->where('sensor_api_key_hash', $this->hash($key))->first(['id'])?->id;
    }

    private function hash(string $key): string
    {
        return hash('sha256', $key);
    }
}
