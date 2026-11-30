<?php

use App\Models\AlertRule;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

it('goes from a reading to a delivered webhook through the queues, keeping the tenant', function () {
    config()->set('queue.default', 'database');
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response()]);
    fakeDns();
    $sensor = sensorWithApiKey();
    AlertRule::factory()->for($sensor)->create(['duration_minutes' => 0]);
    WebhookEndpoint::factory()->create(['tenant_id' => $sensor->tenant_id]);

    $this->postJson(route('api.readings.store'), [
        'sensor_id' => 'fridge-01',
        'value' => 9.2,
        'timestamp' => now()->toIso8601ZuluString(),
    ], ['X-API-Key' => 'sk_test'])->assertAccepted();

    // Nothing is sent inside the request.
    Http::assertNothingSent();
    expect(Context::hasHidden('tenant_id'))->toBeFalse();

    Artisan::call('queue:work', ['--once' => true, '--queue' => 'readings']);
    Http::assertNothingSent();
    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['webhooks']);

    Artisan::call('queue:work', ['--once' => true, '--queue' => 'webhooks']);

    Http::assertSentCount(1);
    $this->assertDatabaseHas('webhook_deliveries', ['tenant_id' => $sensor->tenant_id, 'status' => 'delivered']);
    $this->assertDatabaseEmpty('failed_jobs');
});
