<?php

use App\Jobs\ProcessReading;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

function readingPayload(array $overrides = []): array
{
    return [
        'sensor_id' => 'fridge-01',
        'value' => 9.2,
        'timestamp' => now()->subMinute()->toIso8601ZuluString(),
        ...$overrides,
    ];
}

function sendReading(array $overrides = [], ?string $key = 'sk_test')
{
    return test()->postJson(
        route('api.readings.store'),
        readingPayload($overrides),
        $key === null ? [] : ['X-API-Key' => $key],
    );
}

function sendReadingWithoutTimestamp()
{
    return test()->postJson(
        route('api.readings.store'),
        Arr::except(readingPayload(), 'timestamp'),
        ['X-API-Key' => 'sk_test'],
    );
}

beforeEach(function () {
    $this->freezeSecond();
    Queue::fake();
});

describe('accepting', function () {
    it('returns 202 and leaves the work to the readings queue', function () {
        $sensor = sensorWithApiKey();

        sendReading(['timestamp' => now()->toIso8601ZuluString()])
            ->assertAccepted()
            ->assertExactJson(['message' => 'Reading accepted.']);

        Queue::assertPushedOn('readings', ProcessReading::class, fn (ProcessReading $job) => $job->sensorId === $sensor->id
            && $job->value === 9.2
            && $job->recordedAt->equalTo(now()));
        $this->assertDatabaseEmpty('sensor_readings');
    });

    it('converts the timestamp to UTC and drops fractions of a second', function (string $timestamp) {
        $this->travelTo('2026-11-26T20:00:00Z');
        sensorWithApiKey();

        sendReading(['timestamp' => $timestamp])->assertAccepted();

        Queue::assertPushed(ProcessReading::class, fn (ProcessReading $job) => $job->recordedAt->format('Y-m-d H:i:s.u P') === '2026-11-26 19:05:00.000000 +00:00');
    })->with([
        'Z' => '2026-11-26T19:05:00Z',
        'milliseconds' => '2026-11-26T19:05:00.987Z',
        'positive offset' => '2026-11-27T01:05:00+06:00',
        'negative offset' => '2026-11-26T14:05:00-05:00',
    ]);

    it('dates a reading without a timestamp when the request arrives', function () {
        $this->travelTo('2026-11-26T19:05:00.987Z');
        sensorWithApiKey();

        sendReadingWithoutTimestamp()->assertAccepted();
        // Time spent waiting in the queue must not move the reading.
        $this->travel(10)->minutes();

        Queue::assertPushed(ProcessReading::class, fn (ProcessReading $job) => $job->recordedAt->format('Y-m-d H:i:s.u P') === '2026-11-26 19:05:00.000000 +00:00');
    });
});

describe('sensor API key', function () {
    it('returns 401 without a valid key', function (?string $key) {
        // As in production, where error details are not exposed.
        config()->set('app.debug', false);
        sensorWithApiKey();

        sendReading(key: $key)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'A valid sensor API key is required.']);

        Queue::assertNothingPushed();
    })->with([
        'missing' => [null],
        'empty' => [''],
        'wrong' => ['sk_wrong'],
    ]);

    it('does not accept the stored hash as the key', function () {
        $sensor = sensorWithApiKey();

        sendReading(key: $sensor->tenant->sensor_api_key_hash)->assertUnauthorized();
    });

    it('does not accept a signed in user instead of a key', function () {
        $sensor = sensorWithApiKey();
        Sanctum::actingAs(User::factory()->owner()->for($sensor->tenant)->create());

        sendReading(key: null)->assertUnauthorized();
    });

    it('stops accepting a key once it is replaced', function () {
        $sensor = sensorWithApiKey();
        $owner = User::factory()->owner()->for($sensor->tenant)->create();

        $newKey = actingAsTenantUser($owner)
            ->postJson(route('api.sensor-api-key.store'))
            ->json('data.api_key');

        sendReading(key: 'sk_test')->assertUnauthorized();
        sendReading(key: $newKey)->assertAccepted();
    });

    it('limits invalid keys per address without blocking a valid one', function () {
        sensorWithApiKey();

        foreach (range(1, 20) as $attempt) {
            sendReading(key: 'sk_wrong')->assertUnauthorized();
        }

        sendReading(key: 'sk_wrong')->assertTooManyRequests()->assertHeader('Retry-After');
        sendReading()->assertAccepted();
    });
});

describe('tenant isolation', function () {
    it('treats another tenant sensor ID exactly like an unknown one', function () {
        sensorWithApiKey();
        sensorWithApiKey('sk_other', 'freezer-99');

        $foreign = sendReading(['sensor_id' => 'freezer-99'])->assertUnprocessable();
        $unknown = sendReading(['sensor_id' => 'no-such-sensor'])->assertUnprocessable();

        expect($foreign->json())->toBe($unknown->json())
            ->and($foreign->json('errors.sensor_id.0'))->toBe('This sensor ID is not registered.');
        Queue::assertNothingPushed();
    });

    it('uses the sensor of the key tenant when two tenants share a sensor ID', function () {
        sensorWithApiKey('sk_first');
        $second = sensorWithApiKey('sk_second');

        sendReading(key: 'sk_second')->assertAccepted();

        Queue::assertPushed(ProcessReading::class, fn (ProcessReading $job) => $job->sensorId === $second->id);
    });

    it('rejects a deleted sensor', function () {
        $sensor = sensorWithApiKey();
        Tenant::runAs($sensor->tenant_id, fn () => Sensor::findOrFail($sensor->id)->delete());

        sendReading()->assertJsonValidationErrors('sensor_id');
    });
});

describe('validation', function () {
    it('requires only a sensor ID and value', function () {
        sensorWithApiKey();

        $this->postJson(route('api.readings.store'), [], ['X-API-Key' => 'sk_test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sensor_id', 'value'])
            ->assertJsonMissingValidationErrors('timestamp');
    });

    it('rejects invalid input', function (string $field, mixed $value) {
        sensorWithApiKey();

        sendReading([$field => $value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        Queue::assertNothingPushed();
    })->with([
        'sensor ID that is not text' => ['sensor_id', ['fridge-01']],
        'value that is not a number' => ['value', 'warm'],
        'value that is a boolean' => ['value', true],
        'value too large for storage' => ['value', 10000000],
        'value too small for storage' => ['value', -10000000],
        // Sent but empty is a faulty device, not a request for the server time.
        'null timestamp' => ['timestamp', null],
        'empty timestamp' => ['timestamp', ''],
        'timestamp without a time zone' => ['timestamp', '2026-11-26T19:05:00'],
        'timestamp without a time' => ['timestamp', '2026-11-26'],
        'relative timestamp' => ['timestamp', 'yesterday'],
        'unix timestamp' => ['timestamp', 1795719900],
        'impossible date' => ['timestamp', '2026-02-30T10:00:00Z'],
        'impossible time' => ['timestamp', '2026-11-26T27:05:00Z'],
        'timestamp before 2000' => ['timestamp', '1999-12-31T23:59:59Z'],
    ]);

    it('accepts a timestamp up to 5 minutes in the future', function () {
        sensorWithApiKey();

        sendReading(['timestamp' => now()->addMinutes(5)->toIso8601ZuluString()])->assertAccepted();
    });

    it('rejects a timestamp more than 5 minutes in the future', function (string $offset) {
        sensorWithApiKey();

        // The same instant written in different time zones.
        $timestamp = now()->addMinutes(5)->addSecond()->setTimezone($offset)->toIso8601String();

        sendReading(['timestamp' => $timestamp])
            ->assertUnprocessable()
            ->assertJsonPath('errors.timestamp.0', 'The timestamp must not be more than 5 minutes in the future.');
    })->with(['+00:00', '+06:00', '-05:00']);
});

describe('rate limiting', function () {
    it('limits each tenant separately', function () {
        config()->set('coldchain.readings_per_minute', 2);
        sensorWithApiKey('sk_first');
        sensorWithApiKey('sk_second');

        sendReading(key: 'sk_first')->assertAccepted();
        sendReading(key: 'sk_first')->assertAccepted();
        sendReading(key: 'sk_first')->assertTooManyRequests()->assertHeader('Retry-After');

        sendReading(key: 'sk_second')->assertAccepted();
    });
});
