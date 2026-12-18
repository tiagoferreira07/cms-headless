<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_login_returns_a_token_and_wrong_password_fails(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test']);

        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'wrong'])->assertUnprocessable();

        $token = $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/admin/me')->assertJsonPath('user.id', $user->id);
    }

    public function test_the_panel_signs_in_on_another_address_or_port_than_app_url(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test']);
        $panel = ['Origin' => 'http://127.0.0.1:8765', 'Referer' => 'http://127.0.0.1:8765/admin/login'];

        $this->withHeaders($panel)
            ->postJson('http://127.0.0.1:8765/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])
            ->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
        $this->withHeaders($panel)->getJson('http://127.0.0.1:8765/api/admin/me')->assertJsonPath('user.id', $user->id);
    }

    public function test_another_site_cannot_use_the_panel_session(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test']);

        $this->withHeaders(['Origin' => 'http://outro-site.test', 'Referer' => 'http://outro-site.test/'])
            ->postJson('http://127.0.0.1:8765/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password']);

        $this->assertGuest('web');
    }

    public function test_the_panel_signs_in_with_a_session_cookie_and_no_token(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test']);
        $panel = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/admin/login'];

        $this->withHeaders($panel)
            ->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonMissingPath('token');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame(0, $user->tokens()->count());

        $this->withHeaders($panel)->getJson('/api/admin/me')->assertJsonPath('user.id', $user->id);
        $this->withHeaders($panel)->postJson('/api/admin/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'ana@example.test']);

        foreach (range(1, 5) as $_) {
            $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertTooManyRequests();
    }

    public function test_login_is_also_rate_limited_per_ip_across_emails(): void
    {
        foreach (range(1, 20) as $i) {
            $this->postJson('/api/admin/login', ['email' => "pessoa{$i}@example.test", 'password' => 'errada'])->assertUnprocessable();
        }

        $this->postJson('/api/admin/login', ['email' => 'outra@example.test', 'password' => 'errada'])->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson('/api/admin/login', ['email' => 'outra@example.test', 'password' => 'errada'])->assertUnprocessable();
    }

    public function test_admin_routes_need_a_token(): void
    {
        $this->getJson('/api/admin/sites')->assertUnauthorized();
    }

    public function test_only_super_admins_create_users(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $this->postJson('/api/admin/users', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'abcdefgh1234'])->assertForbidden();

        Sanctum::actingAs($this->superAdmin());
        $this->postJson('/api/admin/users', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'short'])->assertUnprocessable();
    }

    public function test_non_members_get_404_and_roles_are_enforced(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $base = "/api/admin/sites/{$site->id}";
        $newCollection = ['name' => 'Blog', 'handle' => 'blog', 'fields' => [['handle' => 'title', 'label' => 'Title', 'type' => 'text']]];

        Sanctum::actingAs(User::factory()->create());
        $this->getJson($base)->assertNotFound();
        $this->getJson("$base/collections")->assertNotFound();

        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $this->getJson("$base/collections")->assertOk();
        $this->postJson("$base/collections/{$collection->id}/entries", ['data' => ['title' => 'x']])->assertForbidden();

        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $this->postJson("$base/collections/{$collection->id}/entries", ['data' => ['title' => 'x']])->assertCreated();
        $this->postJson("$base/collections", $newCollection)->assertForbidden();
        $this->getJson("$base/api-keys")->assertForbidden();

        Sanctum::actingAs($this->member($site, Role::OWNER));
        $this->postJson("$base/collections", $newCollection)->assertCreated();
    }

    public function test_resources_of_another_site_cannot_be_reached_through_this_site(): void
    {
        $owner = User::factory()->create();
        $mine = $this->makeSite('mine', $owner);
        $other = $this->makeSite('other');
        $otherCollection = $this->makeCollection($other);
        $otherEntry = $this->makeEntry($otherCollection, ['title' => 'Secret']);
        Sanctum::actingAs($owner);

        $this->getJson("/api/admin/sites/{$mine->id}/collections/{$otherCollection->id}")->assertNotFound();
        $this->getJson("/api/admin/sites/{$mine->id}/collections/{$otherCollection->id}/entries/{$otherEntry->id}")->assertNotFound();
    }

    public function test_collection_builder_validates_fields(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/collections";

        $this->postJson($url, ['name' => 'Bad', 'handle' => 'Bad Handle'])->assertJsonValidationErrors('handle');
        $this->postJson($url, ['name' => 'X', 'handle' => 'x', 'fields' => [['handle' => 'slug', 'label' => 'Slug', 'type' => 'text']]])
            ->assertJsonValidationErrors('fields.0.handle');
        $this->postJson($url, ['name' => 'X', 'handle' => 'x', 'fields' => [['handle' => 'kind', 'label' => 'Kind', 'type' => 'select']]])
            ->assertJsonValidationErrors('fields.0.options.choices');
        $this->postJson($url, ['name' => 'X', 'handle' => 'x', 'fields' => [['handle' => 'rel', 'label' => 'Rel', 'type' => 'relation', 'options' => ['collection' => 'nope']]]])
            ->assertJsonValidationErrors('fields.0.options.collection');

        $id = $this->postJson($url, ['name' => 'Projects', 'handle' => 'projects', 'fields' => [
            ['handle' => 'title', 'label' => 'Title', 'type' => 'text', 'is_required' => true],
            ['handle' => 'old', 'label' => 'Old', 'type' => 'text'],
        ]])->assertCreated()->json('id');

        // Fields are synced by handle: "old" is removed, "link" is added, order follows the list.
        $this->putJson("$url/$id", ['fields' => [
            ['handle' => 'link', 'label' => 'Link', 'type' => 'url'],
            ['handle' => 'title', 'label' => 'Name', 'type' => 'text'],
        ]])->assertOk()
            ->assertJsonCount(2, 'fields')
            ->assertJsonPath('fields.0.handle', 'link')
            ->assertJsonPath('fields.1.label', 'Name');
    }

    public function test_entries_are_validated_cleaned_and_revisioned(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $collection = $this->makeCollection($site, 'posts', [
            ['handle' => 'title', 'label' => 'Title', 'type' => 'text', 'is_required' => true, 'is_unique' => true],
            ['handle' => 'body', 'label' => 'Body', 'type' => 'richtext'],
            ['handle' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => ['choices' => ['news']]],
        ]);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/collections/{$collection->id}/entries";

        $this->postJson($url, ['data' => ['body' => 'x']])->assertJsonValidationErrors('data.title');
        $this->postJson($url, ['data' => ['title' => 'T', 'category' => 'other']])->assertJsonValidationErrors('data.category');

        $entry = $this->postJson($url, ['status' => 'published', 'data' => [
            'title' => 'First post',
            'body' => '<p onclick="steal()">Hi <script>alert(1)</script><a href="javascript:x">link</a></p>',
            'not_a_field' => 'dropped',
        ]])->assertCreated()->json();

        $this->assertSame('first-post', $entry['slug']);
        $this->assertNotNull($entry['published_at']);
        $this->assertArrayNotHasKey('not_a_field', $entry['data']);
        $this->assertStringNotContainsString('script', $entry['data']['body']);
        $this->assertStringNotContainsString('onclick', $entry['data']['body']);
        $this->assertStringNotContainsString('javascript', $entry['data']['body']);

        $this->postJson($url, ['data' => ['title' => 'First post']])->assertJsonValidationErrors('data.title'); // unique

        // A partial update keeps the other fields; each save adds a revision.
        $this->patchJson("$url/{$entry['id']}", ['data' => ['title' => 'Renamed']])
            ->assertOk()->assertJsonPath('data.title', 'Renamed')->assertJsonPath('slug', 'first-post');

        $revisions = $this->getJson("$url/{$entry['id']}/revisions")->assertJsonCount(2)->json();
        $first = end($revisions);

        $this->postJson("$url/{$entry['id']}/revisions/{$first['id']}/restore")
            ->assertOk()->assertJsonPath('data.title', 'First post');

        $this->getJson("$url?q=first")->assertJsonCount(1, 'data');
    }

    public function test_api_keys_are_shown_once_and_can_be_revoked(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/api-keys";

        $response = $this->postJson($url, ['name' => 'Website'])->assertCreated();
        $plain = $response->json('key');
        $this->assertStringStartsWith('cms_', $plain);

        $this->getJson($url)->assertJsonMissingPath('0.key_hash')->assertDontSee($plain);

        $this->withToken($plain)->getJson('/api/v1/collections')->assertOk();
        $this->deleteJson("$url/".$response->json('api_key.id'))->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->getJson('/api/v1/collections')->assertUnauthorized();
    }

    public function test_media_upload_rejects_svg_and_stores_images(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/media";

        $this->postJson($url, ['file' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])->assertJsonValidationErrors('file');

        $media = $this->postJson($url, ['file' => UploadedFile::fake()->image('photo.jpg', 640, 480), 'alt' => 'Team'])
            ->assertCreated()
            ->assertJsonPath('width', 640)
            ->assertJsonPath('alt', 'Team')
            ->json();

        $path = $site->media()->find($media['id'])->path;
        Storage::disk('public')->assertExists($path);
        $this->assertStringStartsWith("sites/{$site->id}/", $path);

        // Deleting moves it to the trash; the file leaves the disk only with cms:media-purge (MediaUsageTest).
        $this->deleteJson("$url/{$media['id']}")->assertNoContent();
        Storage::disk('public')->assertExists($path);
        $this->assertSoftDeleted('media', ['id' => $media['id']]);
    }

    public function test_the_last_owner_cannot_be_removed(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/admin/sites/{$site->id}/members/{$owner->id}")->assertUnprocessable();
        $this->patchJson("/api/admin/sites/{$site->id}/members/{$owner->id}", ['role' => 'editor'])->assertUnprocessable();
    }
}
