<?php

use App\Enums\DeliveryStatus;
use App\Jobs\SendWebhook;
use App\Models\Tenant;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\WebhookDeliveryService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->freezeSecond();
    Queue::fake();
    Http::preventStrayRequests();
    fakeDns();

    $this->endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://example.com/hook',
        'secret' => 'the-signing-secret-value',
    ]);
    $this->delivery = WebhookDelivery::factory()->for($this->endpoint, 'endpoint')->create();
});

/** Run the scheduled dispatcher, then the jobs it queued, like a worker would. */
function sendDueWebhooks(): void
{
    Queue::fake();
    test()->artisan('webhooks:dispatch')->assertSuccessful();

    foreach (Queue::pushed(SendWebhook::class) as $job) {
        runWebhookJob($job);
    }
}

/** Run one job as the tenant that queued it. */
function runWebhookJob(SendWebhook $job): void
{
    $delivery = WebhookDelivery::withoutGlobalScopes()->findOrFail($job->deliveryId);

    Tenant::runAs($delivery->tenant_id, fn () => app()->call([$job, 'handle']));
}

it('sends the payload signed with the endpoint secret', function () {
    Http::fake(['*' => Http::response('ok')]);

    sendDueWebhooks();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://example.com/hook'
        && $request->method() === 'POST'
        && $request->body() === $this->delivery->payload
        && $request->hasHeader('Content-Type', 'application/json')
        && $request->hasHeader('X-Signature', hash_hmac('sha256', $request->body(), 'the-signing-secret-value'))
        && $request->hasHeader('X-Event-Id', $this->delivery->event_id)
        && $request->hasHeader('X-Timestamp', (string) now()->getTimestamp()));
    Http::assertSentCount(1);

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($this->delivery->delivered_at->equalTo(now()))->toBeTrue()
        ->and($this->delivery->lock_token)->toBeNull();
    $this->assertDatabaseHas('webhook_delivery_attempts', [
        'tenant_id' => $this->endpoint->tenant_id,
        'webhook_delivery_id' => $this->delivery->id,
        'attempt' => 1,
        'status' => 'delivered',
        'response_code' => 200,
        'error' => null,
        'next_retry_at' => null,
    ]);
});

it('logs a failed attempt and schedules a retry', function (Closure $answer, ?int $code, string $error) {
    Http::fake(['*' => $answer()]);

    sendDueWebhooks();

    $attempt = $this->delivery->attempts()->withoutGlobalScopes()->sole();

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Pending)
        ->and($this->delivery->attempt_count)->toBe(1)
        ->and($this->delivery->next_retry_at->equalTo(now()->addSeconds(30)))->toBeTrue()
        ->and($attempt->status)->toBe(DeliveryStatus::Failed)
        ->and($attempt->response_code)->toBe($code)
        ->and($attempt->error)->toBe($error)
        ->and($attempt->next_retry_at->equalTo(now()->addSeconds(30)))->toBeTrue();
})->with([
    'a server error' => [fn () => Http::response('secret details', 500), 500, 'The endpoint answered with status 500.'],
    'a client error' => [fn () => Http::response('', 404), 404, 'The endpoint answered with status 404.'],
    'a redirect, which is not followed' => [
        fn () => Http::response('', 302, ['Location' => 'http://127.0.0.1/']),
        302,
        'The endpoint answered with status 302.',
    ],
    'no response in time' => [
        fn () => fn () => throw new ConnectionException('Operation timed out for https://example.com/hook'),
        null,
        'No response: the connection failed or timed out.',
    ],
]);

it('retries 5 times with growing delays and the same event ID, then gives up', function () {
    Http::fake(['*' => Http::response('', 500)]);
    $waits = [];

    foreach (range(1, 6) as $attempt) {
        sendDueWebhooks();
        $this->delivery->refresh();

        expect($this->delivery->attempt_count)->toBe($attempt);

        if ($this->delivery->next_retry_at !== null) {
            $wait = (int) now()->diffInSeconds($this->delivery->next_retry_at);
            $waits[] = $wait;

            // Nothing is sent before the retry is due.
            $this->travel($wait - 1)->seconds();
            sendDueWebhooks();
            $this->travel(1)->seconds();
        }
    }

    expect($waits)->toBe([30, 60, 120, 240, 480])
        ->and($this->delivery->status)->toBe(DeliveryStatus::Failed)
        ->and($this->delivery->next_retry_at)->toBeNull();

    Http::assertSentCount(6);
    $eventIds = Http::recorded()->map(fn (array $pair) => $pair[0]->header('X-Event-Id')[0]);
    expect($eventIds->unique()->all())->toBe([$this->delivery->event_id]);
    $this->assertDatabaseCount('webhook_delivery_attempts', 6);

    $this->travel(1)->day();
    sendDueWebhooks();
    Http::assertSentCount(6);
});

it('makes at least 5 retries whatever is configured', function () {
    config()->set('coldchain.webhooks.backoff_seconds', [10, 20]);

    expect(app(WebhookDeliveryService::class)->maxAttempts())->toBe(6);
});

it('succeeds on a retry', function () {
    Http::fake(['*' => Http::sequence()->push('', 503)->push('', 204)]);

    sendDueWebhooks();
    $this->travel(30)->seconds();
    sendDueWebhooks();

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($this->delivery->attempt_count)->toBe(2);
});

it('checks the address again before sending', function () {
    // The name resolved to a public address when saved and now points inside.
    fakeDns(['10.0.0.5']);
    Http::fake();

    sendDueWebhooks();

    Http::assertNothingSent();
    $this->assertDatabaseHas('webhook_delivery_attempts', [
        'error' => 'The URL must not point to a local or private address.',
        'response_code' => null,
    ]);
});

describe('one delivery at a time per endpoint', function () {
    it('queues one job per endpoint, so a backlog cannot delay other endpoints', function () {
        WebhookDelivery::factory()->count(3)->for($this->endpoint, 'endpoint')->create();
        $other = WebhookDelivery::factory()->create();

        $this->artisan('webhooks:dispatch')->assertSuccessful();
        $this->artisan('webhooks:dispatch')->assertSuccessful();

        Queue::assertPushed(SendWebhook::class, 2);
        Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->deliveryId === $this->delivery->id);
        Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->deliveryId === $other->id);
    });

    it('queues the next delivery when one finishes', function () {
        $next = WebhookDelivery::factory()->for($this->endpoint, 'endpoint')->create();
        Http::fake(['*' => Http::response()]);

        $this->artisan('webhooks:dispatch');
        $first = Queue::pushed(SendWebhook::class)->sole();
        Queue::fake();
        runWebhookJob($first);

        Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->deliveryId === $next->id);
    });

    it('lets another delivery go while a failed one waits for its retry', function () {
        $next = WebhookDelivery::factory()->for($this->endpoint, 'endpoint')->create();
        Http::fake(['*' => Http::response('', 500)]);

        $this->artisan('webhooks:dispatch');
        $first = Queue::pushed(SendWebhook::class)->sole();
        Queue::fake();
        runWebhookJob($first);

        Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->deliveryId === $next->id);
    });
});

describe('jobs that are repeated or lost', function () {
    it('sends once when the same job runs twice', function () {
        Http::fake(['*' => Http::response()]);
        $this->artisan('webhooks:dispatch');
        $job = Queue::pushed(SendWebhook::class)->sole();

        runWebhookJob($job);
        runWebhookJob($job);

        Http::assertSentCount(1);
    });

    it('queues a delivery again when its job is lost, and ignores the old job', function () {
        Http::fake(['*' => Http::response('', 500)]);
        $this->artisan('webhooks:dispatch');
        $lost = Queue::pushed(SendWebhook::class)->sole();

        $this->travel(301)->seconds();
        Queue::fake();
        $this->artisan('webhooks:dispatch');
        $replacement = Queue::pushed(SendWebhook::class)->sole();

        runWebhookJob($lost);
        Http::assertNothingSent();

        runWebhookJob($replacement);
        Http::assertSentCount(1);
    });

    it('gives up when every attempt stopped before recording a result', function () {
        $this->delivery->update(['attempt_count' => 6]);
        Http::fake();

        sendDueWebhooks();

        Http::assertNothingSent();
        expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Failed);
    });
});

describe('switched off endpoints', function () {
    it('keeps deliveries pending and sends them once the endpoint is active again', function () {
        $this->endpoint->update(['is_active' => false]);
        Http::fake(['*' => Http::response()]);

        sendDueWebhooks();
        Http::assertNothingSent();
        expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Pending);

        $this->endpoint->update(['is_active' => true]);
        sendDueWebhooks();
        Http::assertSentCount(1);
    });

    it('does not send a job that was queued before the endpoint was switched off', function () {
        Http::fake();
        $this->artisan('webhooks:dispatch');
        $job = Queue::pushed(SendWebhook::class)->sole();
        $this->endpoint->update(['is_active' => false]);

        runWebhookJob($job);

        Http::assertNothingSent();
        expect($this->delivery->refresh()->attempt_count)->toBe(0)
            ->and($this->delivery->lock_token)->toBeNull();
    });
});

it('cannot send a delivery from the context of another tenant', function () {
    Http::fake();
    $this->artisan('webhooks:dispatch');
    $job = Queue::pushed(SendWebhook::class)->sole();

    Tenant::runAs(Tenant::factory()->create()->id, fn () => app()->call([$job, 'handle']));

    Http::assertNothingSent();
});
