<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetLink;
use App\Jobs\SendWebhook;
use App\Models\Site;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Role;
use App\Webhooks\WebhookUrlGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    /** A public IP literal: passes the URL guard without a DNS lookup. */
    private const URL = 'https://93.184.216.34/rebuild';

    /** Delivery ids are UUIDs (a uuid column in PostgreSQL). */
    private const DELIVERY = '5f1c0e7a-2b8d-4c3e-9a41-0d6b7e2f9c10';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['93.184.216.34/*' => Http::response('ok')]);
    }

    protected function tearDown(): void
    {
        WebhookUrlGuard::resolveUsing(null);
        parent::tearDown();
    }

    private function webhook(Site $site, array $events = ['*']): Webhook
    {
        $webhook = new Webhook(['name' => 'Rebuild', 'url' => self::URL, 'events' => $events]);
        $webhook->site()->associate($site);
        $webhook->secret = 'whsec_test';
        $webhook->save();

        return $webhook;
    }

    /** @return list<string> */
    private function sentEvents(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0]->header('X-CMS-Event')[0])->all();
    }

    public function test_publishing_an_entry_sends_a_signed_delivery(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $collection = $this->makeCollection($site);
        $this->webhook($site, ['entry.published']);
        Sanctum::actingAs($owner);

        $this->postJson("/api/admin/sites/{$site->id}/collections/{$collection->id}/entries", ['status' => 'draft', 'data' => ['title' => 'Hello']])->assertCreated();
        $this->assertSame([], $this->sentEvents(), 'A draft is not announced.');

        $entry = $this->makeEntry($collection, ['title' => 'Live now']);

        Http::assertSent(function (HttpRequest $request) use ($entry) {
            $timestamp = $request->header('X-CMS-Timestamp')[0];
            $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), 'whsec_test');

            return $request->header('X-CMS-Event')[0] === 'entry.published'
                && hash_equals($expected, $request->header('X-CMS-Signature')[0])
                && $request['data']['entry']['id'] === $entry->id
                && $request['data']['entry']['collection'] === 'projects'
                && ! isset($request['data']['entry']['data']); // content is never sent
        });
        $this->assertDatabaseHas('webhook_deliveries', ['event' => 'entry.published', 'status_code' => 200, 'attempt' => 1]);
    }

    public function test_unpublishing_and_deleting_are_announced(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $collection = $this->makeCollection($site);
        $entry = $this->makeEntry($collection, ['title' => 'Live']);
        $this->webhook($site, ['entry.unpublished', 'entry.deleted']);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/collections/{$collection->id}/entries/{$entry->id}";

        $this->patchJson($url, ['status' => 'draft'])->assertOk();
        $this->deleteJson($url)->assertNoContent();

        $this->assertSame(['entry.unpublished', 'entry.deleted'], $this->sentEvents());
    }

    public function test_scheduled_entries_are_announced_once_when_their_date_arrives(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $this->webhook($site, ['entry.published']);

        $this->makeEntry($collection, ['title' => 'Tomorrow'], 'published', ['published_at' => now()->addDay()->toIso8601String()]);
        $this->artisan('cms:publish-scheduled')->assertSuccessful();
        $this->assertSame([], $this->sentEvents());

        $this->travel(2)->days();
        $this->artisan('cms:publish-scheduled')->assertSuccessful();
        $this->artisan('cms:publish-scheduled')->assertSuccessful();

        $this->assertSame(['entry.published'], $this->sentEvents());
    }

    public function test_only_subscribed_events_of_the_same_site_are_sent(): void
    {
        $site = $this->makeSite('a');
        $other = $this->makeSite('b');
        $this->webhook($site, ['media.uploaded']);
        $this->webhook($other);

        $this->makeEntry($this->makeCollection($site), ['title' => 'X']);

        $this->assertSame([], $this->sentEvents());
    }

    public function test_private_addresses_and_plain_http_are_refused(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/webhooks";

        foreach (['http://93.184.216.34/x', 'https://127.0.0.1/x', 'https://10.0.0.5/x', 'https://169.254.169.254/latest', 'https://localhost/x'] as $target) {
            $this->postJson($url, ['name' => 'Bad', 'url' => $target])->assertJsonValidationErrors('url');
        }

        config(['cms.webhooks.allow_private' => true]);
        $this->postJson($url, ['name' => 'Local dev', 'url' => 'http://localhost:3000/api/revalidate'])->assertCreated();
    }

    public function test_the_secret_is_shown_once_and_can_be_rotated(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/webhooks";

        $created = $this->postJson($url, ['name' => 'Vercel', 'url' => self::URL, 'events' => ['entry.published']])->assertCreated();
        $secret = $created->json('secret');
        $this->assertStringStartsWith('whsec_', $secret);
        $this->assertNotSame($secret, Webhook::first()->getRawOriginal('secret'), 'The secret is encrypted at rest.');

        $this->getJson($url)->assertJsonMissingPath('0.secret')->assertDontSee($secret);

        $rotated = $this->postJson("$url/{$created->json('webhook.id')}/rotate-secret")->assertOk()->json('secret');
        $this->assertNotSame($secret, $rotated);
    }

    public function test_test_delivery_and_delivery_log(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $webhook = $this->webhook($site, ['entry.published']);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/webhooks/{$webhook->id}";

        $this->postJson("$url/test")->assertAccepted();

        $this->assertSame(['ping'], $this->sentEvents());
        $this->getJson("$url/deliveries")->assertJsonPath('0.event', 'ping')->assertJsonPath('0.status_code', 200);
    }

    public function test_a_failed_delivery_is_recorded_and_retried(): void
    {
        Http::fake(['93.184.216.35/*' => Http::response('boom', 500)]);
        $webhook = $this->webhook($this->makeSite());
        $webhook->update(['url' => 'https://93.184.216.35/broken']);

        $this->expectException(RuntimeException::class);

        try {
            (new SendWebhook($webhook, 'ping', ['id' => self::DELIVERY, 'event' => 'ping']))->handle();
        } finally {
            $this->assertDatabaseHas('webhook_deliveries', ['delivery_id' => self::DELIVERY, 'status_code' => 500]);
        }
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: string}> */
    public static function pinnedAddresses(): array
    {
        return [
            'one IPv4 address, default port' => ['https://hooks.exemplo.pt/rebuild', ['93.184.216.34'], 'hooks.exemplo.pt:443:93.184.216.34'],
            'IPv4 and IPv6, own port' => ['https://hooks.exemplo.pt:8443/rebuild', ['93.184.216.34', '2606:2800:220:1::1'], 'hooks.exemplo.pt:8443:93.184.216.34,[2606:2800:220:1::1]'],
        ];
    }

    /** @param  list<string>  $ips */
    #[DataProvider('pinnedAddresses')]
    public function test_a_delivery_connects_only_to_the_addresses_the_guard_checked(string $url, array $ips, string $pin): void
    {
        WebhookUrlGuard::resolveUsing(fn (string $host) => $host === 'hooks.exemplo.pt' ? $ips : []);
        $options = null;
        Http::fake(['hooks.exemplo.pt*' => function (HttpRequest $request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response('ok');
        }]);
        $webhook = $this->webhook($this->makeSite());
        $webhook->update(['url' => $url]);

        (new SendWebhook($webhook, 'ping', ['id' => self::DELIVERY, 'event' => 'ping']))->handle();

        $this->assertSame([$pin], $options['curl'][CURLOPT_RESOLVE] ?? null);
        $this->assertDatabaseHas('webhook_deliveries', ['delivery_id' => self::DELIVERY, 'status_code' => 200]);
    }

    public function test_a_delivery_is_not_pinned_when_private_addresses_are_allowed(): void
    {
        config(['cms.webhooks.allow_private' => true]);
        $options = null;
        Http::fake(['localhost:3000/*' => function (HttpRequest $request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response('ok');
        }]);
        $webhook = $this->webhook($this->makeSite());
        $webhook->update(['url' => 'http://localhost:3000/api/revalidate']);

        (new SendWebhook($webhook, 'ping', ['id' => self::DELIVERY, 'event' => 'ping']))->handle();

        $this->assertIsArray($options);
        $this->assertArrayNotHasKey('curl', $options);
    }

    public function test_a_domain_without_an_address_is_refused(): void
    {
        WebhookUrlGuard::resolveUsing(fn (string $host) => []);
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->postJson("/api/admin/sites/{$site->id}/webhooks", ['name' => 'Typo', 'url' => 'https://hooks.exemplo-que-nao-existe.pt/x'])
            ->assertJsonValidationErrors(['url' => 'Não foi possível encontrar o endereço IP deste domínio.']);
        $this->assertDatabaseCount('webhooks', 0);
    }

    public function test_a_delivery_to_a_domain_that_stopped_resolving_is_retried_without_calling_anyone(): void
    {
        WebhookUrlGuard::resolveUsing(fn (string $host) => []);
        $webhook = $this->webhook($this->makeSite());
        $webhook->update(['url' => 'https://hooks.exemplo.pt/rebuild']);
        $job = (new SendWebhook($webhook, 'ping', ['id' => self::DELIVERY, 'event' => 'ping']))->withFakeQueueInteractions();

        try {
            $job->handle();
            $this->fail('A delivery whose domain has no address must throw, so the queue retries it.');
        } catch (RuntimeException $e) {
            $this->assertSame('Não foi possível encontrar o endereço IP deste domínio.', $e->getMessage());
        }

        $job->assertNotFailed();
        Http::assertNothingSent();
        $this->assertDatabaseHas('webhook_deliveries', ['delivery_id' => self::DELIVERY, 'status_code' => null, 'error' => 'Não foi possível encontrar o endereço IP deste domínio.']);
    }

    public function test_a_delivery_to_an_address_that_became_private_fails_without_retrying(): void
    {
        WebhookUrlGuard::resolveUsing(fn (string $host) => ['10.0.0.5']);
        $webhook = $this->webhook($this->makeSite());
        $webhook->update(['url' => 'https://hooks.exemplo.pt/rebuild']);
        $job = (new SendWebhook($webhook, 'ping', ['id' => self::DELIVERY, 'event' => 'ping']))->withFakeQueueInteractions();

        $job->handle();

        $job->assertFailed();
        Http::assertNothingSent();
        $this->assertDatabaseHas('webhook_deliveries', ['delivery_id' => self::DELIVERY, 'error' => 'Os webhooks não podem chamar endereços privados ou locais.']);
    }

    public function test_the_list_shows_the_latest_attempt_of_each_webhook(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $quiet = $this->webhook($site);
        $this->travel(-1)->hours();
        $busy = $this->webhook($site);
        $busy->deliveries()->create(['delivery_id' => self::DELIVERY, 'event' => 'ping', 'payload' => [], 'attempt' => 1, 'status_code' => 200]);
        $this->travelBack();
        $busy->deliveries()->create(['delivery_id' => self::DELIVERY, 'event' => 'ping', 'payload' => [], 'attempt' => 1, 'error' => 'Não foi possível encontrar o endereço IP deste domínio.']);
        Sanctum::actingAs($owner);

        $this->getJson("/api/admin/sites/{$site->id}/webhooks")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$quiet->id, $busy->id])
            ->assertJsonPath('data.0.last_delivery', null)
            ->assertJsonPath('data.1.last_delivery.ok', false)
            ->assertJsonPath('data.1.last_delivery.status_code', null)
            ->assertJsonPath('data.1.last_delivery.error', 'Não foi possível encontrar o endereço IP deste domínio.')
            ->assertJsonMissingPath('data.1.secret')
            ->assertJsonMissingPath('data.1.latest_delivery')
            ->assertJsonPath('meta.queued_deliveries', 0);
    }

    public function test_deliveries_waiting_in_the_database_queue_for_minutes_are_counted(): void
    {
        config(['queue.default' => 'database']);
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $webhook = $this->webhook($site);
        $ping = ['id' => self::DELIVERY, 'event' => 'ping'];

        $this->travel(-5)->minutes();
        SendWebhook::dispatch($webhook, 'ping', $ping);
        SendWebhook::dispatch($webhook, 'ping', $ping);
        SendPasswordResetLink::dispatch('ana@example.test');
        SendWebhook::dispatch($webhook, 'ping', $ping)->delay(now()->addMinutes(10)); // a retry waiting for its delay
        $this->travelBack();
        SendWebhook::dispatch($webhook, 'ping', $ping); // just queued
        Sanctum::actingAs($owner);

        $this->assertDatabaseCount('jobs', 5);
        $this->getJson("/api/admin/sites/{$site->id}/webhooks")->assertJsonPath('meta.queued_deliveries', 2);
    }

    public function test_only_owners_manage_webhooks(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::EDITOR));

        $this->getJson("/api/admin/sites/{$site->id}/webhooks")->assertForbidden();
    }
}
