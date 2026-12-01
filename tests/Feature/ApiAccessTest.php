<?php

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\SensorReading;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Routing\Route as ApiRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/**
 * Who may call each dashboard route, and which record its URL points to, in one
 * place. A new route fails the first test until it is listed here.
 *
 * @return array<string, array{string, string, bool, string|null}> route, method, open to staff, record
 */
function dashboardRoutes(): array
{
    return collect([
        ['api.me', 'get', true, null],
        ['api.users.index', 'get', false, null],
        ['api.users.store', 'post', false, null],
        ['api.users.show', 'get', false, 'staff'],
        ['api.users.update', 'put', false, 'staff'],
        ['api.users.destroy', 'delete', false, 'staff'],
        ['api.sensors.index', 'get', true, null],
        ['api.sensors.store', 'post', false, null],
        ['api.sensors.show', 'get', true, 'sensor'],
        ['api.sensors.update', 'put', false, 'sensor'],
        ['api.sensors.destroy', 'delete', false, 'sensor'],
        ['api.sensors.readings.index', 'get', true, 'sensor'],
        ['api.rules.index', 'get', false, 'sensor'],
        ['api.rules.store', 'post', false, 'sensor'],
        ['api.rules.update', 'put', false, 'rule'],
        ['api.rules.destroy', 'delete', false, 'rule'],
        ['api.alerts.index', 'get', true, null],
        ['api.webhook-endpoints.index', 'get', false, null],
        ['api.webhook-endpoints.store', 'post', false, null],
        ['api.webhook-endpoints.show', 'get', false, 'endpoint'],
        ['api.webhook-endpoints.update', 'put', false, 'endpoint'],
        ['api.webhook-endpoints.destroy', 'delete', false, 'endpoint'],
        ['api.webhook-deliveries.index', 'get', true, null],
        ['api.webhook-deliveries.resend', 'post', false, 'delivery'],
        ['api.sensor-api-key.store', 'post', false, null],
        ['api.settings.general.show', 'get', false, null],
        ['api.settings.general.update', 'put', false, null],
        ['api.settings.mail.show', 'get', false, null],
        ['api.settings.mail.update', 'put', false, null],
        ['api.settings.mail.test', 'post', false, null],
        ['api.settings.alert-emails.show', 'get', false, null],
        ['api.settings.alert-emails.update', 'put', false, null],
    ])->keyBy(0)->all();
}

/**
 * A tenant with one of every record.
 *
 * @return array{tenant: Tenant, owner: User, staff: User, sensor: Sensor, reading: SensorReading, rule: AlertRule, alert: Alert, endpoint: WebhookEndpoint, delivery: WebhookDelivery}
 */
function tenantRecords(): array
{
    $tenant = Tenant::factory()->create();
    $sensor = Sensor::factory()->for($tenant)->create();
    $rule = AlertRule::factory()->create(['sensor_id' => $sensor->id]);
    $endpoint = WebhookEndpoint::factory()->for($tenant)->create();

    return [
        'tenant' => $tenant,
        'owner' => User::factory()->owner()->for($tenant)->create(),
        'staff' => User::factory()->for($tenant)->create(),
        'sensor' => $sensor,
        'reading' => SensorReading::factory()->create(['sensor_id' => $sensor->id]),
        'rule' => $rule,
        'alert' => Alert::factory()->create(['alert_rule_id' => $rule->id]),
        'endpoint' => $endpoint,
        'delivery' => WebhookDelivery::factory()->failed()->create(['webhook_endpoint_id' => $endpoint->id]),
    ];
}

beforeEach(function () {
    Queue::fake();
});

it('requires the tenant header on every authenticated route', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (ApiRoute $route) => str_starts_with($route->uri(), 'api/'));
    [$guarded, $open] = $routes->partition(fn (ApiRoute $route) => in_array('tenant', $route->gatherMiddleware(), true));

    expect($guarded->map->getName()->values()->all())->toEqualCanonicalizing(array_keys(dashboardRoutes()));
    expect($open->map->getName()->values()->all())->toEqualCanonicalizing(['api.login', 'api.logout', 'api.readings.store']);
});

it('returns 401 to a guest', function (string $route, string $method, bool $openToStaff, ?string $record) {
    $own = tenantRecords();

    $this->withHeader('X-Tenant-ID', (string) $own['tenant']->id)
        ->json($method, route($route, $record ? $own[$record] : []))
        ->assertUnauthorized();
})->with(dashboardRoutes());

it('returns 404 when the header names another tenant', function (string $route, string $method, bool $openToStaff, ?string $record) {
    $own = tenantRecords();
    Sanctum::actingAs($own['owner']);

    $this->withHeader('X-Tenant-ID', (string) Tenant::factory()->create()->id)
        ->json($method, route($route, $record ? $own[$record] : []))
        ->assertNotFound();
})->with(dashboardRoutes());

it('returns 404 for a record of another tenant, to either role', function (string $route, string $method, bool $openToStaff, string $record) {
    $own = tenantRecords();
    $foreign = tenantRecords()[$record];
    $row = fn () => (array) DB::table($foreign->getTable())->find($foreign->id);
    $before = $row();

    foreach (['owner', 'staff'] as $role) {
        actingAsTenantUser($own[$role])
            ->json($method, route($route, $foreign))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    }

    expect($row())->toBe($before);
    Queue::assertNothingPushed();
})->with(array_filter(dashboardRoutes(), fn (array $route) => $route[3] !== null));

it('lets staff call only the view routes', function (string $route, string $method, bool $openToStaff, ?string $record) {
    $own = tenantRecords();

    $response = actingAsTenantUser($own['staff'])->json($method, route($route, $record ? $own[$record] : []));

    $openToStaff ? $response->assertSuccessful() : $response->assertForbidden();
})->with(dashboardRoutes());

it('lets an owner call every route', function (string $route, string $method, bool $openToStaff, ?string $record) {
    $own = tenantRecords();

    $status = actingAsTenantUser($own['owner'])
        ->json($method, route($route, $record ? $own[$record] : []))
        ->status();

    // Requests without a body may fail validation, but are never refused.
    expect($status)->toBeIn([200, 201, 202, 204, 422]);
})->with(dashboardRoutes());

it('lists only the rows of the signed in tenant', function (string $route, ?string $parent, array $expected) {
    $own = tenantRecords();
    tenantRecords();

    $ids = actingAsTenantUser($own['owner'])
        ->getJson(route($route, $parent ? $own[$parent] : []))
        ->assertOk()
        ->json('data.*.id');

    expect($ids)->toEqualCanonicalizing(array_map(fn (string $record) => $own[$record]->id, $expected));
})->with([
    'users' => ['api.users.index', null, ['owner', 'staff']],
    'sensors' => ['api.sensors.index', null, ['sensor']],
    'readings' => ['api.sensors.readings.index', 'sensor', ['reading']],
    'alert rules' => ['api.rules.index', 'sensor', ['rule']],
    'alerts' => ['api.alerts.index', null, ['alert']],
    'webhook endpoints' => ['api.webhook-endpoints.index', null, ['endpoint']],
    'webhook deliveries' => ['api.webhook-deliveries.index', null, ['delivery']],
]);
