<?php

namespace App\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Webhook deliveries still waiting in the queue. A delivery reaches webhook_deliveries only once it is tried,
 * so deliveries that could have run minutes ago and still wait mean that no queue worker is running
 * (composer run dev, or the server's worker). Retries that wait for their delay are not counted.
 *
 * Only the "database" queue (table jobs) can be read; other queues answer 0.
 * One site per installation, so every delivery in the queue is of this site.
 */
final class QueuedDeliveries
{
    /** How long a delivery may wait before the panel warns about the worker. */
    public const WAITING_SECONDS = 120;

    public static function waitingTooLong(): int
    {
        $queue = config('queue.connections.'.config('queue.default'));
        if (($queue['driver'] ?? null) !== 'database') {
            return 0;
        }

        return DB::connection($queue['connection'] ?? null)
            ->table($queue['table'] ?? 'jobs')
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->subSeconds(self::WAITING_SECONDS)->getTimestamp())
            // The payload is JSON, with the class as "App\\Jobs\\SendWebhook": % stands for the escaped backslashes.
            ->where('payload', 'like', '%"displayName":"App%Jobs%SendWebhook"%')
            ->count();
    }
}
