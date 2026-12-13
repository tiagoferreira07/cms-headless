<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\User;
use App\Support\Activity;
use App\Support\Role;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_page_changes_are_logged_with_who_did_them_and_listed_newest_first(): void
    {
        $site = $this->makeSite();
        $editor = $this->member($site, Role::EDITOR);
        Sanctum::actingAs($editor);
        $pages = "/api/admin/sites/{$site->id}/pages";

        $id = $this->postJson($pages, ['title' => 'Sobre'])->json('id');
        $this->patchJson("$pages/$id", ['title' => 'Sobre nós'])->assertOk();
        $this->patchJson("$pages/$id", ['status' => 'published'])->assertOk();
        $this->deleteJson("$pages/$id")->assertNoContent();

        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertOk()
            ->assertJsonPath('data.*.action', ['page.deleted', 'page.published', 'page.updated', 'page.created'])
            ->assertJsonPath('data.2.changes.fields', ['title'])
            ->assertJsonPath('data.0.subject_label', 'Sobre nós')
            ->assertJsonPath('data.0.user.name', $editor->name);
    }

    public function test_the_log_is_filtered_by_subject_and_hidden_from_other_sites(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $entry = $this->makeEntry($collection, ['title' => 'Projeto A']);
        $this->makeEntry($collection, ['title' => 'Projeto B']);

        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $this->getJson("/api/admin/sites/{$site->id}/activity?subject_type=entry&subject_id={$entry->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.subject_label', 'Projeto A');

        Sanctum::actingAs($this->member($this->makeSite('other'), Role::OWNER));
        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertNotFound();
    }

    public function test_entry_lines_carry_their_collection_id_loaded_in_one_query(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $this->makeEntry($collection, ['title' => 'Projeto A']);
        $this->makeEntry($collection, ['title' => 'No caixote'])->delete();
        $this->makeEntry($collection, ['title' => 'Apagado de vez'])->forceDelete();
        app(Activity::class)->record($site, null, 'page.created', Page::factory()->for($site)->create(['title' => 'Sobre nós']));

        Sanctum::actingAs($this->member($site, Role::VIEWER));
        DB::enableQueryLog();
        $lines = collect($this->getJson("/api/admin/sites/{$site->id}/activity")->assertOk()->json('data'))->keyBy('subject_label');
        $entryQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "entries"'));

        $this->assertSame($collection->id, $lines['Projeto A']['collection_id']);
        $this->assertSame($collection->id, $lines['No caixote']['collection_id']);
        $this->assertArrayHasKey('collection_id', $lines['Apagado de vez']);
        $this->assertNull($lines['Apagado de vez']['collection_id']);
        $this->assertArrayNotHasKey('collection_id', $lines['Sobre nós']);
        $this->assertCount(1, $entryQueries);
    }

    /**
     * Every line of the log, oldest first, with the columns these tests check.
     * The keys of "changes" are sorted, because PostgreSQL's jsonb does not keep their order.
     *
     * @return list<array{action: string, user_id: ?int, subject_type: ?string, subject_label: ?string, changes: array<string, mixed>}>
     */
    private function logged(): array
    {
        return ActivityLog::query()->orderBy('id')->get()
            ->map(fn (ActivityLog $log) => [
                'action' => $log->action,
                'user_id' => $log->user_id,
                'subject_type' => $log->subject_type,
                'subject_label' => $log->subject_label,
                'changes' => collect($log->changes)->sortKeys()->all(),
            ])
            ->all();
    }

    private function assertLogHasNoneOf(string ...$secrets): void
    {
        $log = ActivityLog::all()->toJson();
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertStringNotContainsString('$2y$', $log, 'A password hash reached the activity log.');
    }

    public function test_failed_sign_ins_leave_the_log_after_90_days_in_a_daily_task(): void
    {
        $site = $this->makeSite();
        $activity = app(Activity::class);
        $this->travel(-91)->days();
        $old = $activity->recordForInstall(null, 'auth.failed', changes: ['email' => 'antigo@example.test']);
        $oldPage = $activity->record($site, null, 'page.created', Page::factory()->for($site)->create());
        $this->travelBack();
        $this->travel(-89)->days();
        $recent = $activity->recordForInstall(null, 'auth.failed', changes: ['email' => 'recente@example.test']);
        $this->travelBack();

        $this->artisan('cms:activity-purge')->expectsOutput('Apagadas 1 tentativas de entrada falhadas do histórico.')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertModelExists($oldPage);
        $this->artisan('cms:activity-purge', ['--days' => 'muitos'])->assertFailed();

        $purge = collect(app(Schedule::class)->events())->filter(fn (Event $event) => str_contains((string) $event->command, 'cms:activity-purge'));
        $this->assertSame(['0 0 * * *'], $purge->pluck('expression')->values()->all());
    }

    public function test_sign_ins_and_failed_attempts_are_logged_with_the_email_but_never_the_password(): void
    {
        $site = $this->makeSite();
        $ana = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'Segredo-da-Ana-2026']);

        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'Palpite-errado-123'])->assertUnprocessable();
        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'Segredo-da-Ana-2026'])->assertOk();
        $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/admin/login'])
            ->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'Segredo-da-Ana-2026'])->assertOk();

        $this->assertSame([
            ['action' => 'auth.failed', 'user_id' => null, 'subject_type' => null, 'subject_label' => null, 'changes' => ['email' => 'ana@example.test']],
            ['action' => 'auth.login', 'user_id' => $ana->id, 'subject_type' => 'user', 'subject_label' => 'Ana', 'changes' => ['via' => 'token']],
            ['action' => 'auth.login', 'user_id' => $ana->id, 'subject_type' => 'user', 'subject_label' => 'Ana', 'changes' => ['via' => 'session']],
        ], $this->logged());
        $this->assertSame([$site->id], ActivityLog::query()->distinct()->pluck('site_id')->all());
        $this->assertLogHasNoneOf('Palpite-errado-123', 'Segredo-da-Ana-2026');
    }

    public function test_a_sign_in_before_the_site_exists_is_logged_without_a_site(): void
    {
        User::factory()->create(['email' => 'ana@example.test']);

        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertOk();

        $this->assertNull(ActivityLog::sole()->site_id);
    }

    public function test_account_changes_are_logged_with_the_names_of_the_changed_fields_only(): void
    {
        $site = $this->makeSite();
        $admin = $this->superAdmin();
        Sanctum::actingAs($admin);

        $id = $this->postJson('/api/admin/users', ['name' => 'Rita', 'email' => 'rita@example.test', 'password' => 'Primeira-senha-123'])
            ->assertCreated()->json('id');
        $this->patchJson("/api/admin/users/$id", ['name' => 'Rita Sousa', 'password' => 'Segunda-senha-456'])->assertOk();
        $this->patchJson("/api/admin/users/$id", ['name' => 'Rita Sousa'])->assertOk();
        $this->deleteJson("/api/admin/users/$id")->assertNoContent();

        $this->assertSame([
            ['action' => 'user.created', 'user_id' => $admin->id, 'subject_type' => 'user', 'subject_label' => 'Rita', 'changes' => ['is_super_admin' => false]],
            ['action' => 'user.updated', 'user_id' => $admin->id, 'subject_type' => 'user', 'subject_label' => 'Rita Sousa', 'changes' => ['fields' => ['name', 'password']]],
            ['action' => 'user.deleted', 'user_id' => $admin->id, 'subject_type' => 'user', 'subject_label' => 'Rita Sousa', 'changes' => []],
        ], $this->logged());
        $this->assertSame([$site->id], ActivityLog::query()->distinct()->pluck('site_id')->all());
        $this->assertLogHasNoneOf('Primeira-senha-123', 'Segunda-senha-456');
    }

    public function test_member_changes_are_logged_with_the_roles(): void
    {
        $site = $this->makeSite();
        $owner = $this->member($site, Role::OWNER);
        $rita = User::factory()->create(['name' => 'Rita', 'email' => 'rita@example.test']);
        Sanctum::actingAs($owner);
        $members = "/api/admin/sites/{$site->id}/members";

        $this->postJson($members, ['email' => 'rita@example.test', 'role' => Role::EDITOR])->assertCreated();
        $this->patchJson("$members/{$rita->id}", ['role' => Role::VIEWER])->assertOk();
        $this->postJson($members, ['email' => 'rita@example.test', 'role' => Role::EDITOR])->assertCreated();
        $this->deleteJson("$members/{$rita->id}")->assertNoContent();

        $this->assertSame([
            ['action' => 'member.added', 'user_id' => $owner->id, 'subject_type' => 'user', 'subject_label' => 'Rita', 'changes' => ['role' => 'editor']],
            ['action' => 'member.role_changed', 'user_id' => $owner->id, 'subject_type' => 'user', 'subject_label' => 'Rita', 'changes' => ['from' => 'editor', 'to' => 'viewer']],
            ['action' => 'member.role_changed', 'user_id' => $owner->id, 'subject_type' => 'user', 'subject_label' => 'Rita', 'changes' => ['from' => 'viewer', 'to' => 'editor']],
            ['action' => 'member.removed', 'user_id' => $owner->id, 'subject_type' => 'user', 'subject_label' => 'Rita', 'changes' => ['role' => 'editor']],
        ], $this->logged());
    }

    public function test_api_key_and_webhook_changes_are_logged_without_keys_secrets_or_urls(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $base = "/api/admin/sites/{$site->id}";

        $key = $this->postJson("$base/api-keys", ['name' => 'Site', 'abilities' => ['read']])->assertCreated();
        $this->deleteJson("$base/api-keys/{$key->json('api_key.id')}")->assertNoContent();
        $hook = $this->postJson("$base/webhooks", ['name' => 'Vercel', 'url' => 'https://93.184.216.34/deploy/token-secreto-do-url'])->assertCreated();
        $webhook = "$base/webhooks/{$hook->json('webhook.id')}";
        $this->patchJson($webhook, ['name' => 'Netlify'])->assertOk();
        $rotated = $this->postJson("$webhook/rotate-secret")->assertOk()->json('secret');
        $this->deleteJson($webhook)->assertNoContent();

        $this->assertSame(
            [['api_key.created', 'Site', ['abilities' => ['read']]], ['api_key.revoked', 'Site', []],
                ['webhook.created', 'Vercel', []], ['webhook.updated', 'Netlify', ['fields' => ['name']]],
                ['webhook.secret_rotated', 'Netlify', []], ['webhook.deleted', 'Netlify', []]],
            array_map(fn (array $log) => [$log['action'], $log['subject_label'], $log['changes']], $this->logged()),
        );
        $this->assertLogHasNoneOf($key->json('key'), $hook->json('secret'), $rotated, 'token-secreto-do-url');
    }

    public function test_collection_changes_are_logged(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $collections = "/api/admin/sites/{$site->id}/collections";

        $id = $this->postJson($collections, ['name' => 'Serviços', 'handle' => 'servicos'])->assertCreated()->json('id');
        $this->patchJson("$collections/$id", ['name' => 'Os serviços'])->assertOk();
        $this->deleteJson("$collections/$id")->assertNoContent();

        $this->assertSame(
            [['collection.saved', 'Serviços'], ['collection.saved', 'Os serviços'], ['collection.deleted', 'Os serviços']],
            array_map(fn (array $log) => [$log['action'], $log['subject_label']], $this->logged()),
        );
    }

    public function test_security_events_are_listed_only_to_those_who_manage_the_site(): void
    {
        $site = $this->makeSite();
        $owner = $this->member($site, Role::OWNER);
        $editor = $this->member($site, Role::EDITOR);
        Sanctum::actingAs($owner);
        $this->postJson("/api/admin/sites/{$site->id}/api-keys", ['name' => 'Site'])->assertCreated();
        Sanctum::actingAs($editor);
        $this->postJson("/api/admin/sites/{$site->id}/pages", ['title' => 'Sobre'])->assertCreated();

        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertOk()
            ->assertJsonPath('data.*.action', ['page.created']);

        Sanctum::actingAs($owner);
        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertOk()
            ->assertJsonPath('data.*.action', ['page.created', 'api_key.created']);
    }
}
