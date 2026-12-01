<?php

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\GeneralSetting;
use App\Models\Sensor;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
});

describe('general settings', function () {
    it('starts with empty settings and stores nothing for reading them', function () {
        actingAsTenantUser($this->owner)
            ->getJson(route('api.settings.general.show'))
            ->assertOk()
            ->assertExactJsonStructure(['data' => ['company_name', 'contact_email', 'timezone'], 'timezones'])
            ->assertJsonPath('data', ['company_name' => null, 'contact_email' => null, 'timezone' => 'Asia/Dhaka']);

        $this->assertDatabaseEmpty('general_settings');
    });

    it('saves the settings of the current tenant in one row', function () {
        $settings = ['company_name' => 'Green Pharmacy', 'contact_email' => 'help@green.test', 'timezone' => 'Europe/London'];

        actingAsTenantUser($this->owner)
            ->putJson(route('api.settings.general.update'), ['company_name' => 'First name'])
            ->assertOk();
        $this->putJson(route('api.settings.general.update'), $settings)
            ->assertOk()
            ->assertJsonPath('data', $settings);

        $this->assertDatabaseCount('general_settings', 1);
        $this->assertDatabaseHas('general_settings', [...$settings, 'tenant_id' => $this->owner->tenant_id]);
    });

    it('goes back to the default when a value is emptied', function () {
        GeneralSetting::factory()->create(['tenant_id' => $this->owner->tenant_id, 'timezone' => 'Europe/London']);

        actingAsTenantUser($this->owner)
            ->putJson(route('api.settings.general.update'), ['timezone' => ''])
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Dhaka');
    });

    it('rejects invalid settings', function (string $field, string $value) {
        actingAsTenantUser($this->owner)
            ->putJson(route('api.settings.general.update'), [$field => $value])
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('general_settings');
    })->with([
        'name too long' => ['company_name', str_repeat('a', 256)],
        'not an email' => ['contact_email', 'help'],
        'unknown timezone' => ['timezone', 'Mars/Olympus'],
    ]);

    it('keeps each tenant settings apart', function () {
        $foreign = GeneralSetting::factory()->create(['company_name' => 'Foreign']);

        actingAsTenantUser($this->owner)
            ->getJson(route('api.settings.general.show'))
            ->assertJsonPath('data.company_name', null);
        $this->putJson(route('api.settings.general.update'), ['company_name' => 'Mine'])->assertOk();

        $this->assertDatabaseHas('general_settings', ['id' => $foreign->id, 'company_name' => 'Foreign']);
        $this->assertDatabaseCount('general_settings', 2);
    });
});

describe('pages', function () {
    it('shows the settings page to owners only', function () {
        $this->actingAs($this->owner)->get(route('settings'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('settings/index'));

        $this->actingAs(User::factory()->create(['tenant_id' => $this->owner->tenant_id]))
            ->get(route('settings'))
            ->assertForbidden();
    });

    it('shows the company under its tenant name and the default time zone until changed', function () {
        $this->actingAs($this->owner)->get(route('sensors'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('company', ['name' => $this->owner->tenant->name, 'timezone' => 'Asia/Dhaka']));

        GeneralSetting::factory()->create([
            'tenant_id' => $this->owner->tenant_id, 'company_name' => 'Green Pharmacy', 'timezone' => 'Europe/London',
        ]);
        GeneralSetting::factory()->create(['company_name' => 'Foreign']);

        $this->get(route('sensors'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('company', ['name' => 'Green Pharmacy', 'timezone' => 'Europe/London']));
    });
});

describe('timezone in the alert history', function () {
    it('reads filter dates as days of the company timezone', function (?string $timezone, int $found) {
        GeneralSetting::factory()->create(['tenant_id' => $this->owner->tenant_id, 'timezone' => $timezone]);
        $sensor = Sensor::factory()->create(['tenant_id' => $this->owner->tenant_id]);
        $rule = AlertRule::factory()->create(['sensor_id' => $sensor->id]);
        // 02:00 on the 27th in Dhaka, still the 26th in UTC.
        Alert::factory()->create(['alert_rule_id' => $rule->id, 'started_at' => '2026-11-26T20:00:00Z']);

        actingAsTenantUser($this->owner)
            ->getJson(route('api.alerts.index', ['from' => '2026-11-27', 'to' => '2026-11-27']))
            ->assertOk()
            ->assertJsonCount($found, 'data');
    })->with([
        'not set, so Dhaka' => [null, 1],
        'UTC chosen' => ['UTC', 0],
    ]);
});
