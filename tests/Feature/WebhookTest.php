<?php

namespace Tests\Feature;

use App\Jobs\SendWebhook;
use App\Models\Site;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    /** A public IP literal: passes the URL guard without a DNS lookup. */
    private const URL = 'https://93.184.216.34/rebuild';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['93.184.216.34/*' => Http::response('ok')]);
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
            (new SendWebhook($webhook, 'ping', ['id' => 'd-1', 'event' => 'ping']))->handle();
        } finally {
            $this->assertDatabaseHas('webhook_deliveries', ['delivery_id' => 'd-1', 'status_code' => 500]);
        }
    }

    public function test_only_owners_manage_webhooks(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::EDITOR));

        $this->getJson("/api/admin/sites/{$site->id}/webhooks")->assertForbidden();
    }
}
