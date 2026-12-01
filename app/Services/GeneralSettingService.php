<?php

namespace App\Services;

use App\Models\GeneralSetting;
use App\Models\Tenant;
use App\Models\User;

/**
 * Setting queries are limited to the current tenant by the model's global scope.
 */
class GeneralSettingService
{
    /**
     * The current tenant's settings; unsaved while none were stored.
     */
    public function current(): GeneralSetting
    {
        return GeneralSetting::query()->first() ?? new GeneralSetting;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data): GeneralSetting
    {
        return GeneralSetting::query()->updateOrCreate([], $data);
    }

    /**
     * How the user's company is shown on every page. Web pages have no tenant
     * header, so the tenant comes from the signed in user.
     *
     * @return array{name: string, timezone: string}
     */
    public function company(User $user): array
    {
        $setting = Tenant::runAs($user->tenant_id, fn () => $this->current());

        return [
            'name' => $setting->company_name ?? $user->tenant->name,
            'timezone' => $setting->timezoneOrDefault(),
        ];
    }

    /**
     * How the current tenant presents itself in its emails.
     *
     * @return array{name: string, contact_email: string|null, timezone: string}
     */
    public function forMail(): array
    {
        $setting = $this->current();

        return [
            'name' => $setting->company_name ?? Tenant::findOrFail(Tenant::currentId())->name,
            'contact_email' => $setting->contact_email,
            'timezone' => $setting->timezoneOrDefault(),
        ];
    }
}
