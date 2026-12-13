<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendWebhook;
use App\Models\Site;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Activity;
use App\Support\Role;
use App\Webhooks\QueuedDeliveries;
use App\Webhooks\WebhookUrlGuard;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Webhooks of a site. The secret is shown only when it is created or rotated.
 * Changes go to the activity log without the URL (it can hold a token) and without the secret.
 */
class WebhookController extends Controller
{
    /**
     * Each webhook with the result of its latest attempt; meta.queued_deliveries counts the deliveries
     * that wait in the queue for too long (no queue worker running).
     */
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $webhooks = $site->webhooks()->with('latestDelivery')->latest()->get()->map(function (Webhook $webhook) {
            $delivery = $webhook->latestDelivery;

            return [...$webhook->unsetRelation('latestDelivery')->toArray(), 'last_delivery' => $delivery ? $this->deliverySummary($delivery) : null];
        });

        return response()->json(['data' => $webhooks, 'meta' => ['queued_deliveries' => QueuedDeliveries::waitingTooLong()]]);
    }

    public function store(Request $request, Site $site, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $webhook = new Webhook($this->validated($request));
        $webhook->site()->associate($site);
        $webhook->secret = Webhook::newSecret();
        $webhook->save();
        $activity->record($site, $request->user(), 'webhook.created', $webhook);

        return response()->json(['webhook' => $webhook, 'secret' => $webhook->secret], 201);
    }

    public function update(Request $request, Site $site, Webhook $webhook, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $webhook->update($this->validated($request, $webhook));
        if ($changed = $activity->changedFields($webhook)) {
            $activity->record($site, $request->user(), 'webhook.updated', $webhook, $changed);
        }

        return response()->json($webhook);
    }

    public function destroy(Request $request, Site $site, Webhook $webhook, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $webhook->delete();
        $activity->record($site, $request->user(), 'webhook.deleted', $webhook);

        return response()->json(null, 204);
    }

    public function rotateSecret(Request $request, Site $site, Webhook $webhook, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $webhook->secret = Webhook::newSecret();
        $webhook->save();
        $activity->record($site, $request->user(), 'webhook.secret_rotated', $webhook);

        return response()->json(['secret' => $webhook->secret]);
    }

    /** @return array{ok: bool, status_code: ?int, error: ?string, created_at: ?Carbon} */
    private function deliverySummary(WebhookDelivery $delivery): array
    {
        return [
            'ok' => $delivery->succeeded(),
            'status_code' => $delivery->status_code,
            'error' => $delivery->error,
            'created_at' => $delivery->created_at,
        ];
    }

    /** Sends a "ping" event now, so the receiver can be checked. */
    public function test(Request $request, Site $site, Webhook $webhook): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        SendWebhook::dispatch($webhook, 'ping', [
            'id' => (string) Str::uuid(),
            'event' => 'ping',
            'occurred_at' => now()->toIso8601String(),
            'site' => ['id' => $site->id, 'slug' => $site->slug],
            'data' => ['message' => 'Entrega de teste do CMS.'],
        ]);

        return response()->json(['message' => 'A entrega de teste está na fila.'], 202);
    }

    public function deliveries(Request $request, Site $site, Webhook $webhook): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        return response()->json($webhook->deliveries()->limit(50)->get());
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Webhook $webhook = null): array
    {
        $required = $webhook ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:100'],
            'url' => [$required, 'string', 'url:http,https', 'max:2048', function (string $attribute, mixed $value, Closure $fail) {
                if ($problem = WebhookUrlGuard::problem((string) $value)) {
                    $fail($problem);
                }
            }],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => [Rule::in([...Webhook::EVENTS, '*'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
