<?php

namespace Tests\Feature;

use App\Actions\SaveEntry;
use App\Actions\SavePage;
use App\Models\Entry;
use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * Entries and collections from creation to deletion: slugs, singletons,
 * revisions, deletion and the collection builder rules not covered in AdminApiTest.
 */
class EntryLifecycleTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    /** An entry in the trash no longer holds its slug (F12): restoring it gives it a free one (TrashTest). */
    public function test_a_taken_slug_gets_a_number_and_a_deleted_entry_frees_its_slug(): void
    {
        $collection = $this->makeCollection($this->makeSite());

        $first = $this->makeEntry($collection, ['title' => 'Casa do Rio']);
        $second = $this->makeEntry($collection, ['title' => 'Casa do Rio']);
        $first->delete();
        $third = $this->makeEntry($collection, ['title' => 'Casa do Rio']);

        $this->assertSame('casa-do-rio-2', $second->slug);
        $this->assertSame('casa-do-rio', $third->slug);
    }

    public function test_the_same_slug_is_allowed_in_different_collections(): void
    {
        $site = $this->makeSite();

        $project = $this->makeEntry($this->makeCollection($site, 'projects'), ['title' => 'Lisboa']);
        $post = $this->makeEntry($this->makeCollection($site, 'posts'), ['title' => 'Lisboa']);

        $this->assertSame('lisboa', $project->slug);
        $this->assertSame('lisboa', $post->slug);
    }

    public function test_an_explicit_slug_must_be_lowercase_words_and_unique_in_the_collection(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $collection = $this->makeCollection($site);
        $this->makeEntry($collection, ['title' => 'Taken']);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/collections/{$collection->id}/entries";

        $this->postJson($url, ['slug' => 'Not A Slug', 'data' => ['title' => 'A']])->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => 'taken', 'data' => ['title' => 'B']])->assertJsonValidationErrors('slug');
        // Without the HTTP middleware that trims strings, a line break after the slug is still refused.
        $this->assertThrows(fn () => $this->makeEntry($collection, ['title' => 'D'], extra: ['slug' => "com-quebra\n"]), ValidationException::class);
        $this->postJson($url, ['slug' => 'my-own-slug', 'data' => ['title' => 'C']])
            ->assertCreated()
            ->assertJsonPath('slug', 'my-own-slug');
    }

    public function test_a_singleton_accepts_only_one_entry_and_has_no_slug(): void
    {
        $contact = $this->makeCollection($this->makeSite(), 'contact', [
            ['handle' => 'title', 'label' => 'Title', 'type' => 'text'],
        ], 'singleton');

        $entry = $this->makeEntry($contact, ['title' => 'Contactos']);
        $this->assertNull($entry->slug);

        $this->expectException(ValidationException::class);
        $this->makeEntry($contact, ['title' => 'Second']);
    }

    public function test_only_the_latest_revisions_are_kept(): void
    {
        $collection = $this->makeCollection($this->makeSite());
        $save = app(SaveEntry::class);
        $entry = $this->makeEntry($collection, ['title' => 'v1']);

        foreach (range(2, SaveEntry::KEEP_REVISIONS + 5) as $version) {
            $entry = $save($collection, $entry, ['data' => ['title' => "v$version"]], null);
        }

        $titles = $entry->revisions()->get()->pluck('data.title');
        $this->assertCount(SaveEntry::KEEP_REVISIONS, $titles);
        $this->assertSame('v'.(SaveEntry::KEEP_REVISIONS + 5), $titles->first());
        $this->assertNotContains('v1', $titles);
    }

    public function test_a_revision_of_another_entry_cannot_be_restored(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $collection = $this->makeCollection($site);
        $mine = $this->makeEntry($collection, ['title' => 'Mine']);
        $other = $this->makeEntry($collection, ['title' => 'Other']);
        Sanctum::actingAs($owner);

        $revision = $other->revisions()->first();

        $this->postJson("/api/admin/sites/{$site->id}/collections/{$collection->id}/entries/{$mine->id}/revisions/{$revision->id}/restore")
            ->assertNotFound();
        $this->assertSame('Mine', $mine->fresh()->data['title']);
    }

    public function test_a_viewer_cannot_restore_a_revision(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $entry = $this->makeEntry($collection, ['title' => 'Mine']);
        Sanctum::actingAs($this->member($site, Role::VIEWER));

        $this->postJson("/api/admin/sites/{$site->id}/collections/{$collection->id}/entries/{$entry->id}/revisions/{$entry->revisions()->first()->id}/restore")
            ->assertForbidden();
    }

    public function test_a_deleted_entry_leaves_the_admin_list_and_the_public_api(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $entry = $this->makeEntry($collection, ['title' => 'Gone soon']);
        [, $key] = $this->makeKey($site);
        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $url = "/api/admin/sites/{$site->id}/collections/{$collection->id}/entries";

        $this->deleteJson("$url/{$entry->id}")->assertNoContent();

        $this->assertSoftDeleted($entry);
        $this->getJson($url)->assertJsonCount(0, 'data');
        $this->getJson("$url/{$entry->id}")->assertNotFound();
        $this->withToken($key)->getJson('/api/v1/content/projects/gone-soon')->assertNotFound();
    }

    public function test_the_admin_list_filters_by_status(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $this->makeEntry($collection, ['title' => 'Live']);
        $this->makeEntry($collection, ['title' => 'Draft'], 'draft');
        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $url = "/api/admin/sites/{$site->id}/collections/{$collection->id}/entries";

        $this->getJson("$url?status=draft")->assertJsonCount(1, 'data')->assertJsonPath('data.0.data.title', 'Draft');
        $this->getJson("$url?status=deleted")->assertJsonValidationErrors('status');
    }

    public function test_the_kind_of_a_collection_cannot_change_after_it_is_created(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $collection = $this->makeCollection($site);
        Sanctum::actingAs($owner);

        $this->putJson("/api/admin/sites/{$site->id}/collections/{$collection->id}", ['kind' => 'singleton'])
            ->assertJsonValidationErrors('kind');
        $this->assertSame('collection', $collection->fresh()->kind);
    }

    public function test_slug_from_must_name_one_of_the_fields(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->postJson("/api/admin/sites/{$site->id}/collections", [
            'name' => 'Posts', 'handle' => 'posts',
            'settings' => ['slug_from' => 'headline'],
            'fields' => [['handle' => 'title', 'label' => 'Title', 'type' => 'text']],
        ])->assertJsonValidationErrors('settings.slug_from');
    }

    public function test_a_relation_may_point_to_the_collection_being_created(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);

        $this->postJson("/api/admin/sites/{$site->id}/collections", [
            'name' => 'Pages', 'handle' => 'pages',
            'fields' => [
                ['handle' => 'title', 'label' => 'Title', 'type' => 'text'],
                ['handle' => 'parent', 'label' => 'Parent', 'type' => 'relation', 'options' => ['collection' => 'pages']],
            ],
        ])->assertCreated();
    }

    public function test_deleting_a_collection_deletes_its_fields_and_entries(): void
    {
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        $collection = $this->makeCollection($site);
        $this->makeEntry($collection, ['title' => 'One']);
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/admin/sites/{$site->id}/collections/{$collection->id}")->assertNoContent();

        $this->assertModelMissing($collection);
        $this->assertDatabaseMissing('fields', ['collection_id' => $collection->id]);
        $this->assertSame(0, Entry::withTrashed()->where('collection_id', $collection->id)->count());
    }

    public function test_an_editor_cannot_delete_a_collection(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        Sanctum::actingAs($this->member($site, Role::EDITOR));

        $this->deleteJson("/api/admin/sites/{$site->id}/collections/{$collection->id}")->assertForbidden();
        $this->assertModelExists($collection);
    }

    public function test_a_collection_built_in_the_panel_serves_its_published_entries_to_the_site_and_the_public_api(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $base = "/api/admin/sites/{$site->id}";
        $collection = $this->postJson("$base/collections", [
            'name' => 'Projetos', 'handle' => 'projetos', 'settings' => ['slug_from' => 'titulo'],
            'fields' => [
                ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
                ['handle' => 'ano', 'label' => 'Ano', 'type' => 'number', 'options' => ['integer' => true]],
            ],
        ])->assertCreated()->json('id');
        $key = $this->postJson("$base/api-keys", ['name' => 'Site'])->assertCreated()->json('key');
        app(SavePage::class)($site, null, ['title' => 'Obras', 'status' => 'published', 'blocks' => [
            ['id' => 'lista', 'type' => 'collection-list', 'data' => ['collection' => 'projetos']],
        ]], null);

        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $entries = "$base/collections/$collection/entries";
        $this->postJson($entries, ['data' => ['ano' => 2026]])->assertJsonValidationErrors(['data.titulo']);
        $entry = $this->postJson($entries, ['data' => ['titulo' => 'Casa no Alentejo', 'ano' => 2026]])
            ->assertCreated()->assertJsonPath('status', 'draft')->assertJsonPath('slug', 'casa-no-alentejo')->json('id');

        $this->withToken($key)->getJson('/api/v1/content/projetos')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($key)->getJson('/api/v1/content/projetos/casa-no-alentejo')->assertNotFound();
        $this->get('/obras')->assertOk()->assertDontSee('Casa no Alentejo');

        $this->patchJson("$entries/$entry", ['status' => 'published'])->assertOk()->assertJsonPath('status', 'published');

        $this->withToken($key)->getJson('/api/v1/content/projetos')->assertOk()
            ->assertJsonPath('data.*.slug', ['casa-no-alentejo'])
            ->assertJsonPath('data.0.data', ['titulo' => 'Casa no Alentejo', 'ano' => 2026]);
        $this->withToken($key)->getJson('/api/v1/content/projetos/casa-no-alentejo')->assertOk()->assertJsonPath('data.id', $entry);
        $this->get('/obras')->assertOk()->assertSee('Casa no Alentejo');

        $this->withoutToken()->getJson('/api/v1/content/projetos')->assertUnauthorized();
    }
}
