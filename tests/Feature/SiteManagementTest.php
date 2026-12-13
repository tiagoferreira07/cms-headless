<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** The site's settings, its members and its API keys. */
class SiteManagementTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_a_member_sees_only_their_sites_and_a_super_admin_sees_all(): void
    {
        $ana = User::factory()->create();
        $this->makeSite('mine', $ana);
        $this->makeSite('other');

        Sanctum::actingAs($ana);
        $this->getJson('/api/admin/sites')->assertJsonCount(1)->assertJsonPath('0.slug', 'mine');

        Sanctum::actingAs($this->superAdmin());
        $this->getJson('/api/admin/sites')->assertJsonCount(2);
    }

    public function test_an_owner_updates_the_site_name_slug_and_domains(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/admin/sites/{$site->id}", [
            'name' => 'Oficina Norte', 'slug' => 'oficina-norte', 'domains' => ['oficina.pt'],
        ])->assertOk()->assertJsonPath('name', 'Oficina Norte');

        $site->refresh();
        $this->assertSame('oficina-norte', $site->slug);
        $this->assertSame(['oficina.pt'], $site->domains);
    }

    public function test_site_settings_cannot_be_written_through_the_site_route(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $site->update(['settings' => ['instagram' => 'https://instagram.com/oficina']]);
        Sanctum::actingAs($owner);

        foreach ([['instagram' => 'javascript:alert(1)'], [], null] as $settings) {
            $this->patchJson("/api/admin/sites/{$site->id}", ['name' => 'Novo', 'settings' => $settings])
                ->assertJsonValidationErrors('settings');
        }

        $this->assertSame(['instagram' => 'https://instagram.com/oficina'], $site->fresh()->settings);
    }

    public function test_site_domains_must_be_host_names(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/admin/sites/{$site->id}", ['domains' => ['oficina.pt', 'localhost:8000']])->assertOk();
        foreach (['"><script>', 'https://oficina.pt', 'a..b', 'Oficina.pt'] as $domain) {
            $this->patchJson("/api/admin/sites/{$site->id}", ['domains' => [$domain]])->assertJsonValidationErrors('domains.0');
        }
    }

    public function test_the_site_slug_must_be_lowercase_words(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/admin/sites/{$site->id}", ['slug' => 'Oficina Norte'])->assertJsonValidationErrors('slug');
    }

    public function test_an_editor_cannot_change_the_site_settings(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::EDITOR));

        $this->patchJson("/api/admin/sites/{$site->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->assertSame('Acme', $site->fresh()->name);
    }

    public function test_an_owner_adds_changes_and_removes_a_member(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $rita = User::factory()->create(['email' => 'rita@example.test']);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/members";

        $this->postJson($url, ['email' => 'rita@example.test', 'role' => Role::EDITOR])->assertCreated();
        $this->assertSame(Role::EDITOR, $rita->roleIn($site));

        $this->patchJson("$url/{$rita->id}", ['role' => Role::VIEWER])->assertOk();
        $this->assertSame(Role::VIEWER, $rita->roleIn($site));

        $this->deleteJson("$url/{$rita->id}")->assertNoContent();
        $this->assertNull($rita->roleIn($site));
    }

    public function test_a_member_needs_an_existing_account_and_a_known_role(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        User::factory()->create(['email' => 'rita@example.test']);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/members";

        $this->postJson($url, ['email' => 'nobody@example.test', 'role' => Role::EDITOR])->assertJsonValidationErrors('email');
        $this->postJson($url, ['email' => 'rita@example.test', 'role' => 'admin'])->assertJsonValidationErrors('role');
    }

    public function test_an_owner_can_step_down_when_another_owner_remains(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $this->member($site, Role::OWNER);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/admin/sites/{$site->id}/members/{$owner->id}", ['role' => Role::EDITOR])->assertOk();
        $this->assertSame(Role::EDITOR, $owner->roleIn($site));
    }

    public function test_the_last_owner_cannot_be_demoted_by_adding_them_again(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->postJson("/api/admin/sites/{$site->id}/members", ['email' => 'owner@example.test', 'role' => Role::VIEWER])
            ->assertUnprocessable();
        $this->assertSame(Role::OWNER, $owner->roleIn($site));
    }

    public function test_an_editor_cannot_see_or_change_members(): void
    {
        $site = $this->makeSite();
        $owner = $this->member($site, Role::OWNER);
        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $url = "/api/admin/sites/{$site->id}/members";

        $this->getJson($url)->assertForbidden();
        $this->deleteJson("$url/{$owner->id}")->assertForbidden();
    }

    public function test_a_user_of_another_site_cannot_be_changed_through_this_site(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('mine', $owner);
        $stranger = $this->member($this->makeSite('other'), Role::OWNER);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/admin/sites/{$site->id}/members/{$stranger->id}", ['role' => Role::VIEWER])->assertNotFound();
        $this->deleteJson("/api/admin/sites/{$site->id}/members/{$stranger->id}")->assertNotFound();
    }

    public function test_an_api_key_can_have_the_preview_ability_and_an_expiry_date(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/api-keys";

        $this->postJson($url, ['name' => 'X', 'abilities' => ['write']])->assertJsonValidationErrors('abilities.0');
        $this->postJson($url, ['name' => 'X', 'abilities' => ['preview']])
            ->assertJsonValidationErrors(['abilities' => 'Uma chave precisa da permissão de leitura.']);
        $this->postJson($url, ['name' => 'X', 'abilities' => []])
            ->assertJsonValidationErrors(['abilities' => 'Uma chave precisa da permissão de leitura.']);
        $this->assertSame(0, $site->apiKeys()->count());
        $this->postJson($url, ['name' => 'X', 'expires_at' => now()->subDay()->toIso8601String()])->assertJsonValidationErrors('expires_at');

        $this->postJson($url, ['name' => 'Preview', 'abilities' => ['read', 'preview'], 'expires_at' => now()->addMonth()->toIso8601String()])
            ->assertCreated()
            ->assertJsonPath('api_key.abilities', ['read', 'preview']);
    }

    public function test_an_api_key_of_another_site_cannot_be_revoked_through_this_site(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('mine', $owner);
        [$foreignKey, $plain] = $this->makeKey($this->makeSite('other'));
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/admin/sites/{$site->id}/api-keys/{$foreignKey->id}")->assertNotFound();
        $this->assertNull($foreignKey->fresh()->revoked_at);
    }

    /** @return array<string, array{string}> */
    public static function rolesThatDoNotManage(): array
    {
        return ['editor' => [Role::EDITOR], 'viewer' => [Role::VIEWER]];
    }

    #[DataProvider('rolesThatDoNotManage')]
    public function test_only_who_manages_the_site_sees_or_changes_its_settings_keys_webhooks_and_members(string $role): void
    {
        Queue::fake();
        $site = $this->makeSite();
        $site->update(['name' => 'Acme', 'settings' => ['tagline' => 'Antes']]);
        $owner = $this->member($site, Role::OWNER);
        $outsider = User::factory()->create();
        [$apiKey] = $this->makeKey($site);
        $webhook = $site->webhooks()->make(['name' => 'Site', 'url' => 'https://example.com/hook', 'events' => ['page.published']]);
        $webhook->secret = 'whsec_antes';
        $webhook->save();
        $user = $this->member($site, $role);
        Sanctum::actingAs($user);
        $base = "/api/admin/sites/{$site->id}";

        $requests = [
            ['PATCH', $base, ['name' => 'Outro nome']],
            ['GET', "$base/settings", []],
            ['PATCH', "$base/settings", ['values' => ['tagline' => 'Depois']]],
            ['GET', "$base/api-keys", []],
            ['POST', "$base/api-keys", ['name' => 'Minha']],
            ['DELETE', "$base/api-keys/{$apiKey->id}", []],
            ['GET', "$base/webhooks", []],
            ['POST', "$base/webhooks", ['name' => 'Meu', 'url' => 'https://example.com/meu', 'events' => ['page.published']]],
            ['PATCH', "$base/webhooks/{$webhook->id}", ['url' => 'https://example.com/outro']],
            ['POST', "$base/webhooks/{$webhook->id}/rotate-secret", []],
            ['POST', "$base/webhooks/{$webhook->id}/test", []],
            ['GET', "$base/webhooks/{$webhook->id}/deliveries", []],
            ['DELETE', "$base/webhooks/{$webhook->id}", []],
            ['GET', "$base/members", []],
            ['POST', "$base/members", ['email' => $outsider->email, 'role' => Role::OWNER]],
            ['PATCH', "$base/members/{$user->id}", ['role' => Role::OWNER]],
            ['PATCH', "$base/members/{$owner->id}", ['role' => Role::VIEWER]],
            ['DELETE', "$base/members/{$owner->id}", []],
        ];
        foreach ($requests as [$method, $uri, $data]) {
            $this->assertSame(403, $this->json($method, $uri, $data)->status(), "$method $uri");
        }

        $site->refresh();
        $this->assertSame('Acme', $site->name);
        $this->assertSame('Antes', $site->settings['tagline']);
        $this->assertModelExists($apiKey);
        $this->assertSame(1, $site->apiKeys()->count());
        $this->assertSame(1, $site->webhooks()->count());
        $this->assertSame(['https://example.com/hook', 'whsec_antes'], [$webhook->fresh()->url, $webhook->fresh()->secret]);
        $this->assertEquals([$owner->id => Role::OWNER, $user->id => $role], $site->users->mapWithKeys(fn (User $member) => [$member->id => $member->pivot->role])->all());
        Queue::assertNothingPushed();
    }
}
