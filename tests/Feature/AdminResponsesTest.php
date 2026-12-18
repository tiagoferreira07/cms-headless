<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Site;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * The admin API answers with API Resources (app/Http/Resources): each model goes out with a fixed list of
 * fields, never whole. These tests pin that list for every response the panel reads, so a column added to
 * a table later never reaches the API unless someone puts it in its Resource (S5 in docs/AUDITORIA.md).
 */
class AdminResponsesTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    /** The flat paginator the panel reads (current_page, last_page, total…), without "data". */
    private const PAGINATOR = ['current_page', 'first_page_url', 'from', 'last_page', 'last_page_url', 'links', 'next_page_url', 'path', 'per_page', 'prev_page_url', 'to', 'total'];

    private const SITE = ['id', 'name', 'slug', 'domains', 'created_at', 'updated_at', 'deleted_at'];

    private const USER = ['id', 'name', 'email', 'email_verified_at', 'is_super_admin', 'two_factor', 'created_at', 'updated_at'];

    /** The signed-in user (AccountResource): login, GET /me, A minha conta and two-step verification. */
    private const ACCOUNT = ['id', 'name', 'email', 'is_super_admin', 'two_factor', 'recovery_codes_left', 'sites' => ['*' => ['id', 'name', 'role']]];

    private const API_KEY = ['id', 'site_id', 'name', 'prefix', 'abilities', 'last_used_at', 'expires_at', 'revoked_at', 'created_at', 'updated_at'];

    private const FIELD = ['id', 'collection_id', 'handle', 'label', 'type', 'options', 'is_required', 'is_unique', 'sort_order', 'created_at', 'updated_at'];

    private const COLLECTION = ['id', 'site_id', 'name', 'handle', 'kind', 'settings', 'created_at', 'updated_at', 'fields' => ['*' => self::FIELD]];

    private const ENTRY = ['id', 'site_id', 'collection_id', 'status', 'slug', 'data', 'published_at', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    private const ENTRY_REVISION = ['id', 'entry_id', 'status', 'data', 'user_id', 'created_at', 'user' => ['id', 'name']];

    private const PAGE_FIELDS = ['id', 'parent_id', 'title', 'slug', 'path', 'template', 'status', 'sort_order', 'published_at', 'updated_at'];

    private const PAGE_SUMMARY = [...self::PAGE_FIELDS, 'has_draft'];

    private const PAGE = [...self::PAGE_FIELDS, 'site_id', 'blocks', 'seo', 'draft', 'edit_version', 'created_by', 'updated_by', 'created_at', 'deleted_at', 'preview_url', 'url'];

    private const PAGE_REVISION = ['id', 'page_id', 'status', 'title', 'blocks', 'seo', 'user_id', 'created_at', 'user' => ['id', 'name']];

    private const MENU = ['id', 'site_id', 'handle', 'name', 'created_at', 'updated_at', 'items' => ['*' => [
        'id', 'menu_id', 'parent_id', 'label', 'type', 'page_id', 'entry_id', 'url', 'open_in_new_tab', 'sort_order', 'created_at', 'updated_at',
    ]]];

    private const WEBHOOK = ['id', 'site_id', 'name', 'url', 'events', 'is_active', 'last_delivery_at', 'last_status', 'created_at', 'updated_at'];

    private const ACTIVITY = ['id', 'site_id', 'user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'created_at', 'user' => ['id', 'name']];

    private const TRASH_PAGE = ['type', 'id', 'label', 'deleted_at', 'path', 'status', 'parent' => ['id', 'title', 'in_trash']];

    private const TRASH_ENTRY = ['type', 'id', 'label', 'deleted_at', 'slug', 'status', 'collection' => ['id', 'name']];

    private const TRASH_MEDIA = ['type', 'id', 'label', 'deleted_at', 'url', 'mime_type', 'size', 'purge_at'];

    /** A public IP literal: passes the webhook URL guard without a DNS lookup. */
    private const WEBHOOK_URL = 'https://93.184.216.34/rebuild';

    /**
     * @param  array<int|string, mixed>  $item
     * @return array<int|string, mixed>
     */
    private function paginated(array $item): array
    {
        return [...self::PAGINATOR, 'data' => ['*' => $item]];
    }

    /**
     * Signs in the owner of a new site (a member, not a super admin).
     *
     * @return array{0: Site, 1: string} The site and the base URL of its admin routes.
     */
    private function signedInOwner(): array
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('acme', $owner);
        Sanctum::actingAs($owner);

        return [$site, "/api/admin/sites/{$site->id}"];
    }

    /** The owner is a member, not a super admin: the list of sites used to carry the membership row ("pivot"). */
    public function test_site_responses_have_a_fixed_list_of_fields_with_dates_in_iso_8601(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13T12:00:00Z'));
        [, $url] = $this->signedInOwner();

        $this->getJson('/api/admin/sites')->assertOk()->assertExactJsonStructure(['*' => self::SITE]);
        $this->getJson($url)->assertOk()
            ->assertExactJsonStructure([...self::SITE, 'collections_count', 'entries_count', 'media_count'])
            ->assertJsonPath('created_at', '2026-12-13T12:00:00.000000Z')
            ->assertJsonPath('deleted_at', null);
        $this->patchJson($url, ['name' => 'Acme Lda'])->assertOk()->assertExactJsonStructure(self::SITE);
    }

    public function test_user_responses_have_a_fixed_list_of_fields(): void
    {
        $user = User::factory()->create(['remember_token' => 'token-de-sessao']);
        Sanctum::actingAs($this->superAdmin());

        $this->getJson('/api/admin/users')->assertOk()
            ->assertExactJsonStructure($this->paginated(self::USER))
            ->assertDontSee('token-de-sessao');
        $this->postJson('/api/admin/users', ['name' => 'Rita', 'email' => 'rita@example.test', 'password' => 'abcdefgh1234'])
            ->assertCreated()
            ->assertExactJsonStructure(self::USER);
        $this->patchJson("/api/admin/users/{$user->id}", ['name' => 'Rita Lopes'])->assertOk()
            ->assertExactJsonStructure(self::USER)
            ->assertDontSee('token-de-sessao');
    }

    public function test_the_signed_in_user_has_a_fixed_list_of_fields(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test', 'remember_token' => 'token-de-sessao']);
        $this->makeSite('acme', $user);

        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertOk()
            ->assertExactJsonStructure(['token', 'expires_at', 'user' => self::ACCOUNT]);
        Sanctum::actingAs($user);
        $this->getJson('/api/admin/me')->assertOk()->assertExactJsonStructure(['user' => self::ACCOUNT])->assertDontSee('token-de-sessao');
        $this->patchJson('/api/admin/me', ['name' => 'Ana'])->assertOk()->assertExactJsonStructure(['user' => self::ACCOUNT]);

        $secret = $this->postJson('/api/admin/me/two-factor', ['current_password' => 'password'])->assertOk()
            ->assertExactJsonStructure(['secret', 'otpauth_url', 'qr_svg'])
            ->json('secret');
        $this->postJson('/api/admin/me/two-factor/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertOk()
            ->assertExactJsonStructure(['recovery_codes', 'user' => self::ACCOUNT]);
        $this->getJson('/api/admin/me')->assertOk()->assertDontSee($secret);
    }

    public function test_api_key_responses_have_a_fixed_list_of_fields(): void
    {
        [, $url] = $this->signedInOwner();

        $this->postJson("$url/api-keys", ['name' => 'Site'])->assertCreated()
            ->assertExactJsonStructure(['api_key' => self::API_KEY, 'key', 'message']);
        $this->getJson("$url/api-keys")->assertOk()->assertExactJsonStructure(['*' => self::API_KEY]);
    }

    public function test_collection_responses_have_a_fixed_list_of_fields(): void
    {
        [$site, $url] = $this->signedInOwner();
        $projects = $this->makeCollection($site);

        $this->getJson("$url/collections")->assertOk()->assertExactJsonStructure(['*' => [...self::COLLECTION, 'entries_count']]);
        $this->getJson("$url/collections/{$projects->id}")->assertOk()->assertExactJsonStructure(self::COLLECTION);

        $created = $this->postJson("$url/collections", [
            'name' => 'Notícias', 'handle' => 'news', 'fields' => [['handle' => 'title', 'label' => 'Título', 'type' => 'text']],
        ])->assertCreated()->assertExactJsonStructure(self::COLLECTION);
        $this->patchJson("$url/collections/{$created->json('id')}", ['name' => 'Novidades'])->assertOk()
            ->assertExactJsonStructure(self::COLLECTION);
    }

    public function test_entry_responses_have_a_fixed_list_of_fields(): void
    {
        [$site, $url] = $this->signedInOwner();
        $entries = "$url/collections/{$this->makeCollection($site)->id}/entries";

        $entry = $this->postJson($entries, ['status' => 'published', 'data' => ['title' => 'Casa']])->assertCreated()
            ->assertExactJsonStructure(self::ENTRY);
        $entryUrl = "$entries/{$entry->json('id')}";
        $this->patchJson($entryUrl, ['data' => ['title' => 'Casa no Gerês']])->assertOk()->assertExactJsonStructure(self::ENTRY);
        $this->getJson($entryUrl)->assertOk()->assertExactJsonStructure(self::ENTRY);
        $this->getJson($entries)->assertOk()->assertExactJsonStructure($this->paginated(self::ENTRY));

        $revisions = $this->getJson("$entryUrl/revisions")->assertOk()->assertExactJsonStructure(['*' => self::ENTRY_REVISION]);
        $this->postJson("$entryUrl/revisions/{$revisions->json('1.id')}/restore")->assertOk()->assertExactJsonStructure(self::ENTRY);
    }

    public function test_json_data_goes_out_with_its_keys_as_stored(): void
    {
        [$site, $url] = $this->signedInOwner();
        $collection = $this->makeCollection($site, 'stats', [['handle' => 'by_year', 'label' => 'Por ano', 'type' => 'json']]);
        $entry = $this->makeEntry($collection, ['by_year' => ['2024' => 120, '2026' => ['3' => 'março']]]);

        $response = $this->getJson("$url/collections/{$collection->id}/entries/{$entry->id}");

        $response->assertOk()->assertJsonPath('data.by_year', [2024 => 120, 2026 => [3 => 'março']]);
    }

    public function test_page_responses_have_a_fixed_list_of_fields(): void
    {
        [, $url] = $this->signedInOwner();

        $page = $this->postJson("$url/pages", [
            'title' => 'Sobre', 'blocks' => [['type' => 'hero', 'data' => ['title' => 'Olá']]],
        ])->assertCreated()->assertExactJsonStructure(self::PAGE);
        $pageUrl = "$url/pages/{$page->json('id')}";

        $this->patchJson($pageUrl, ['title' => 'Sobre nós'])->assertOk()->assertExactJsonStructure(self::PAGE);
        $this->getJson($pageUrl)->assertOk()->assertExactJsonStructure(self::PAGE);
        $this->postJson("$pageUrl/duplicate")->assertCreated()->assertExactJsonStructure(self::PAGE);
        $this->getJson("$url/pages")->assertOk()->assertExactJsonStructure(['data' => ['*' => self::PAGE_SUMMARY]]);
        $this->postJson("$url/pages/reorder", ['items' => [['id' => $page->json('id'), 'parent_id' => null, 'sort_order' => 3]]])
            ->assertOk()
            ->assertExactJsonStructure(['data' => ['*' => self::PAGE_SUMMARY]]);

        $revisions = $this->getJson("$pageUrl/revisions")->assertOk()->assertExactJsonStructure(['*' => self::PAGE_REVISION]);
        $this->postJson("$pageUrl/revisions/{$revisions->json('1.id')}/restore")->assertOk()->assertExactJsonStructure(self::PAGE);
    }

    public function test_menu_responses_have_a_fixed_list_of_fields(): void
    {
        [, $url] = $this->signedInOwner();

        $menu = $this->postJson("$url/menus", ['handle' => 'topo', 'name' => 'Topo', 'items' => [
            ['id' => 'new-1', 'parent_id' => null, 'label' => 'Blogue', 'type' => 'url', 'url' => '/blogue'],
        ]])->assertCreated()->assertExactJsonStructure(self::MENU);

        $this->putJson("$url/menus/{$menu->json('id')}", ['name' => 'Menu de topo'])->assertOk()->assertExactJsonStructure(self::MENU);
        $this->getJson("$url/menus/{$menu->json('id')}")->assertOk()->assertExactJsonStructure(self::MENU);
        $this->getJson("$url/menus")->assertOk()->assertExactJsonStructure(['data' => ['*' => self::MENU]]);
    }

    public function test_webhook_responses_have_a_fixed_list_of_fields_and_the_secret_only_when_created(): void
    {
        [, $url] = $this->signedInOwner();

        $created = $this->postJson("$url/webhooks", ['name' => 'Vercel', 'url' => self::WEBHOOK_URL])->assertCreated()
            ->assertExactJsonStructure(['webhook' => self::WEBHOOK, 'secret']);
        $webhook = Webhook::findOrFail($created->json('webhook.id'));
        WebhookDelivery::create([
            'webhook_id' => $webhook->id, 'delivery_id' => '5f1c0e7a-2b8d-4c3e-9a41-0d6b7e2f9c10', 'event' => 'ping',
            'payload' => ['event' => 'ping'], 'attempt' => 1, 'status_code' => 500, 'response_body' => 'Erro',
        ]);

        $this->patchJson("$url/webhooks/{$webhook->id}", ['name' => 'Netlify'])->assertOk()
            ->assertExactJsonStructure(self::WEBHOOK)
            ->assertDontSee($webhook->secret);
        $this->getJson("$url/webhooks")->assertOk()->assertExactJsonStructure([
            'data' => ['*' => [...self::WEBHOOK, 'last_delivery' => ['ok', 'status_code', 'error', 'created_at']]],
            'meta' => ['queued_deliveries'],
        ]);
        $this->getJson("$url/webhooks/{$webhook->id}/deliveries")->assertOk()->assertExactJsonStructure(['*' => [
            'id', 'webhook_id', 'delivery_id', 'event', 'payload', 'attempt', 'status_code', 'response_body', 'error', 'duration_ms', 'created_at',
        ]]);
    }

    public function test_activity_lines_have_a_fixed_list_of_fields(): void
    {
        [$site, $url] = $this->signedInOwner();
        $collection = $this->makeCollection($site);
        $this->makeEntry($collection, ['title' => 'Importado']);
        $this->postJson("$url/collections/{$collection->id}/entries", ['data' => ['title' => 'Casa']])->assertCreated();
        $this->postJson("$url/pages", ['title' => 'Sobre'])->assertCreated();

        $response = $this->getJson("$url/activity")->assertOk()->assertExactJsonStructure([...self::PAGINATOR, 'data']);

        $response->assertExactJsonStructure(self::ACTIVITY, $response->json('data.0'));
        $response->assertExactJsonStructure([...self::ACTIVITY, 'collection_id'], $response->json('data.1'));
        $response->assertJsonPath('data.2.collection_id', $collection->id)->assertJsonPath('data.2.user', null);
    }

    public function test_trash_responses_have_a_fixed_list_of_fields(): void
    {
        [$site, $url] = $this->signedInOwner();
        $parent = $this->postJson("$url/pages", ['title' => 'Serviços'])->assertCreated()->json('id');
        $page = $this->postJson("$url/pages", ['title' => 'Web', 'parent_id' => $parent])->assertCreated()->json('id');
        $this->deleteJson("$url/pages/$page")->assertNoContent();
        $this->travel(1)->minutes();
        $entry = $this->makeEntry($this->makeCollection($site), ['title' => 'Casa']);
        $entry->delete();
        $this->travel(1)->minutes();
        $media = new Media;
        $media->forceFill([
            'site_id' => $site->id, 'disk' => 'public', 'path' => 'sites/a.jpg', 'filename' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1,
        ])->save();
        $media->delete();

        $this->getJson("$url/trash")->assertOk()->assertExactJsonStructure([
            'data' => [self::TRASH_MEDIA, self::TRASH_ENTRY, self::TRASH_PAGE],
            'meta' => ['total', 'counts' => ['page', 'entry', 'media'], 'media_trash_days'],
        ]);
        $this->postJson("$url/trash/page/$page/restore")->assertOk()
            ->assertExactJsonStructure(['message', 'address', 'data' => self::TRASH_PAGE]);
    }

    /** S5: a column added to a table later (here, private notes on users and sites) never goes out by itself. */
    public function test_a_column_added_to_a_table_later_stays_out_of_the_responses(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->text('internal_notes')->nullable());
        Schema::table('sites', fn (Blueprint $table) => $table->text('billing_notes')->nullable());
        $owner = User::factory()->create();
        $site = $this->makeSite('acme', $owner);
        DB::table('users')->update(['internal_notes' => 'nota-da-conta']);
        DB::table('sites')->update(['billing_notes' => 'nota-interna']);
        Sanctum::actingAs($this->superAdmin());

        $this->getJson('/api/admin/users')->assertOk()->assertDontSee('nota-da-conta');
        $this->patchJson("/api/admin/users/{$owner->id}", ['name' => 'Olga'])->assertOk()->assertDontSee('nota-da-conta');
        $this->getJson('/api/admin/sites')->assertOk()->assertDontSee('nota-interna');
        $this->getJson("/api/admin/sites/{$site->id}")->assertOk()->assertDontSee('nota-interna');
    }
}
