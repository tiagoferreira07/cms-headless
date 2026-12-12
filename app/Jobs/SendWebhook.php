<?php

namespace App\Jobs;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Webhooks\WebhookUrlGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * POSTs one event to one webhook, signed with the webhook's secret:
 *
 *   X-CMS-Signature: sha256=hex(HMAC_SHA256(secret, "{timestamp}.{body}"))
 *
 * Failed deliveries (network error or non-2xx) are retried with growing delays.
 */
class SendWebhook implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $tries = 4;

    public int $timeout = 20;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    /** @param  array<string, mixed>  $payload */
    public function __construct(public Webhook $webhook, public string $event, public array $payload) {}

    public function handle(): void
    {
        $webhook = $this->webhook->fresh();
        if (! $webhook || ! $webhook->is_active) {
            return;
        }

        if ($problem = WebhookUrlGuard::problem($webhook->url)) {
            $this->record($webhook, null, null, $problem, 0);
            $this->fail(new RuntimeException($problem)); // retrying would not help

            return;
        }

        $body = json_encode($this->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->timestamp;
        $started = hrtime(true);

        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->withoutRedirecting()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'CMS-Webhooks/1.0',
                    'X-CMS-Event' => $this->event,
                    'X-CMS-Delivery' => $this->payload['id'],
                    'X-CMS-Timestamp' => $timestamp,
                    'X-CMS-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $webhook->secret),
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url);
        } catch (ConnectionException $e) {
            $this->record($webhook, null, null, mb_substr($e->getMessage(), 0, 250), $this->elapsed($started));

            throw $e;
        }

        $this->record($webhook, $response->status(), mb_substr($response->body(), 0, 2000), null, $this->elapsed($started));

        if (! $response->successful()) {
            throw new RuntimeException("Webhook answered {$response->status()}.");
        }
    }

    private function record(Webhook $webhook, ?int $status, ?string $body, ?string $error, int $ms): void
    {
        $webhook->deliveries()->create([
            'delivery_id' => $this->payload['id'],
            'event' => $this->event,
            'payload' => $this->payload,
            'attempt' => $this->attempts(),
            'status_code' => $status,
            'response_body' => $body,
            'error' => $error,
            'duration_ms' => $ms,
        ]);

        $webhook->forceFill(['last_delivery_at' => now(), 'last_status' => $status ?? 0])->saveQuietly();

        $keep = $webhook->deliveries()->limit(WebhookDelivery::KEEP)->pluck('id');
        $webhook->deliveries()->whereNotIn('id', $keep)->delete();
    }

    private function elapsed(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
