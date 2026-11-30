<?php

namespace App\Services;

use App\Exceptions\UnsafeWebhookUrl;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Makes one signed webhook request. The response body is never kept.
 */
class WebhookSender
{
    public function __construct(private WebhookUrlGuard $urlGuard) {}

    /**
     * The receiver verifies X-Signature, the HMAC-SHA256 of the raw body, and
     * uses X-Event-Id to ignore events it has already handled.
     *
     * @return array{response_code: int|null, error: string|null} no error means success
     */
    public function send(WebhookEndpoint $endpoint, WebhookDelivery $delivery): array
    {
        $timeout = config()->integer('coldchain.webhooks.timeout_seconds');

        try {
            $pinned = $this->urlGuard->check($endpoint->url);

            $response = Http::withHeaders([
                'User-Agent' => 'ColdChain-Webhooks',
                'X-Event-Id' => $delivery->event_id,
                'X-Timestamp' => (string) now()->getTimestamp(),
                'X-Signature' => hash_hmac('sha256', $delivery->payload, $endpoint->secret),
            ])
                ->withBody($delivery->payload, 'application/json')
                ->connectTimeout($timeout)
                ->timeout($timeout)
                // A redirect or a proxy could reach an address that was not checked.
                ->withoutRedirecting()
                ->withOptions([
                    'proxy' => '',
                    'curl' => $pinned === [] ? [] : [CURLOPT_RESOLVE => $pinned],
                ])
                ->post($endpoint->url);
        } catch (UnsafeWebhookUrl $exception) {
            return ['response_code' => null, 'error' => $exception->getMessage()];
        } catch (ConnectionException) {
            return ['response_code' => null, 'error' => 'No response: the connection failed or timed out.'];
        } catch (Throwable $exception) {
            report($exception);

            return ['response_code' => null, 'error' => 'The request could not be sent.'];
        }

        return [
            'response_code' => $response->status(),
            'error' => $response->successful() ? null : "The endpoint answered with status {$response->status()}.",
        ];
    }
}
