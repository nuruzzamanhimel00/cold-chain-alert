<?php

use App\Enums\DeliveryStatus;
use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\DB;

function endpointPayload(array $overrides = []): array
{
    return [
        'url' => 'https://example.com/hook',
        'events' => ['alert.triggered', 'alert.resolved'],
        ...$overrides,
    ];
}

/** A new owner and an endpoint of the owner's tenant. */
function ownedEndpoint(array $attributes = []): array
{
    $owner = User::factory()->owner()->create();

    return [$owner, WebhookEndpoint::factory()->for($owner->tenant)->create($attributes)];
}

beforeEach(fn () => fakeDns());

describe('access', function () {
    it('returns 401 without authentication', function () {
        $this->getJson(route('api.webhook-endpoints.index'))->assertUnauthorized();
    });

    it('returns 403 to staff', function (string $method, string $route, bool $targetsEndpoint) {
        $staff = User::factory()->create();
        $endpoint = WebhookEndpoint::factory()->for($staff->tenant)->create(['url' => 'https://example.com/old']);

        actingAsTenantUser($staff)
            ->{$method}(route($route, $targetsEndpoint ? $endpoint : []), endpointPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('webhook_endpoints', 1);
        $this->assertDatabaseHas('webhook_endpoints', ['url' => 'https://example.com/old', 'deleted_at' => null]);
    })->with([
        'list' => ['getJson', 'api.webhook-endpoints.index', false],
        'show' => ['getJson', 'api.webhook-endpoints.show', true],
        'create' => ['postJson', 'api.webhook-endpoints.store', false],
        'update' => ['putJson', 'api.webhook-endpoints.update', true],
        'delete' => ['deleteJson', 'api.webhook-endpoints.destroy', true],
    ]);

    it('returns 404 for an endpoint of another tenant', function (UserRole $role, string $method, string $route) {
        $actor = User::factory()->create(['role' => $role]);
        $foreign = WebhookEndpoint::factory()->create(['url' => 'https://example.com/foreign']);

        actingAsTenantUser($actor)
            ->{$method}(route($route, $foreign), endpointPayload())
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');

        $this->assertDatabaseHas('webhook_endpoints', ['url' => 'https://example.com/foreign', 'deleted_at' => null]);
    })->with([
        'owner' => UserRole::Owner,
        'staff' => UserRole::Staff,
    ])->with([
        'show' => ['getJson', 'api.webhook-endpoints.show'],
        'update' => ['putJson', 'api.webhook-endpoints.update'],
        'delete' => ['deleteJson', 'api.webhook-endpoints.destroy'],
    ]);
});

describe('creating', function () {
    it('returns the generated secret once and stores it encrypted', function () {
        $owner = User::factory()->owner()->create();

        $response = actingAsTenantUser($owner)
            ->postJson(route('api.webhook-endpoints.store'), endpointPayload([
                'tenant_id' => Tenant::factory()->create()->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.url', 'https://example.com/hook')
            ->assertJsonPath('data.is_active', true);

        $secret = $response->json('data.secret');
        $stored = DB::table('webhook_endpoints')->first();

        expect($secret)->toStartWith('whsec_')->toHaveLength(46)
            ->and($stored->tenant_id)->toBe($owner->tenant_id)
            ->and($stored->secret)->not->toContain($secret)
            ->and(WebhookEndpoint::withoutGlobalScopes()->first()->secret)->toBe($secret);

        $this->getJson(route('api.webhook-endpoints.show', $stored->id))
            ->assertJsonMissingPath('data.secret')
            ->assertDontSee($secret);
        $this->getJson(route('api.webhook-endpoints.index'))->assertDontSee($secret);
        $this->putJson(route('api.webhook-endpoints.update', $stored->id), endpointPayload())
            ->assertDontSee($secret);
    });

    it('accepts a secret chosen by the owner', function () {
        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.webhook-endpoints.store'), endpointPayload(['secret' => 'my-own-secret-value']))
            ->assertCreated()
            ->assertJsonPath('data.secret', 'my-own-secret-value');
    });

    it('rejects invalid input', function (array $input, string $field) {
        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.webhook-endpoints.store'), endpointPayload($input))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('webhook_endpoints');
    })->with([
        'missing URL' => [['url' => null], 'url'],
        'not a URL' => [['url' => 'hello'], 'url'],
        'URL too long' => [['url' => 'https://example.com/'.str_repeat('a', 2048)], 'url'],
        'private URL' => [['url' => 'http://192.168.1.10/hook'], 'url'],
        'no events' => [['events' => []], 'events'],
        'unknown event' => [['events' => ['alert.deleted']], 'events.0'],
        'repeated event' => [['events' => ['alert.resolved', 'alert.resolved']], 'events.0'],
        'short secret' => [['secret' => 'too-short'], 'secret'],
        'status that is not a boolean' => [['is_active' => 'maybe'], 'is_active'],
    ]);

    it('explains why a URL is refused', function () {
        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.webhook-endpoints.store'), endpointPayload(['url' => 'http://127.0.0.1/hook']))
            ->assertJsonPath('errors.url.0', 'The URL must not point to a local or private address.');
    });
});

describe('listing and updating', function () {
    it('lists only the endpoints of the current tenant', function () {
        [$owner, $endpoint] = ownedEndpoint();
        WebhookEndpoint::factory()->create();

        actingAsTenantUser($owner)
            ->getJson(route('api.webhook-endpoints.index'))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $endpoint->id);
    });

    it('updates an endpoint and keeps the secret when none is given', function () {
        [$owner, $endpoint] = ownedEndpoint(['secret' => 'original-secret-value']);

        actingAsTenantUser($owner)
            ->putJson(route('api.webhook-endpoints.update', $endpoint), endpointPayload([
                'events' => ['sensor.offline'],
                'is_active' => false,
                'secret' => '',
            ]))
            ->assertOk()
            ->assertJsonPath('data.events', ['sensor.offline'])
            ->assertJsonPath('data.is_active', false);

        expect($endpoint->refresh()->secret)->toBe('original-secret-value');
    });

    it('replaces the secret when a new one is given', function () {
        [$owner, $endpoint] = ownedEndpoint();

        actingAsTenantUser($owner)
            ->putJson(route('api.webhook-endpoints.update', $endpoint), endpointPayload(['secret' => 'rotated-secret-value']))
            ->assertOk()
            ->assertJsonMissingPath('data.secret');

        expect($endpoint->refresh()->secret)->toBe('rotated-secret-value');
    });

    it('checks a changed URL', function () {
        [$owner, $endpoint] = ownedEndpoint();

        actingAsTenantUser($owner)
            ->putJson(route('api.webhook-endpoints.update', $endpoint), endpointPayload(['url' => 'http://10.0.0.1/hook']))
            ->assertJsonValidationErrors('url');
    });

    it('can switch off an endpoint whose host no longer resolves', function () {
        [$owner, $endpoint] = ownedEndpoint(['url' => 'https://gone.example/hook']);
        fakeDns([]);

        actingAsTenantUser($owner)
            ->putJson(route('api.webhook-endpoints.update', $endpoint), endpointPayload([
                'url' => 'https://gone.example/hook',
                'is_active' => false,
            ]))
            ->assertOk();
    });
});

it('soft deletes an endpoint, gives up unsent deliveries and keeps the log', function () {
    [$owner, $endpoint] = ownedEndpoint();
    $pending = WebhookDelivery::factory()->for($endpoint, 'endpoint')->create();
    $delivered = WebhookDelivery::factory()->for($endpoint, 'endpoint')->delivered()->create();

    actingAsTenantUser($owner)
        ->deleteJson(route('api.webhook-endpoints.destroy', $endpoint))
        ->assertNoContent();

    $this->assertSoftDeleted($endpoint);
    expect($pending->refresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($pending->next_retry_at)->toBeNull()
        ->and($delivered->refresh()->status)->toBe(DeliveryStatus::Delivered);

    $this->getJson(route('api.webhook-deliveries.index'))
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.endpoint.is_deleted', true);
});
