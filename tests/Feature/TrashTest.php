<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Jobs\SendWebhook;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * The trash ("Caixote", F12): GET …/trash, POST …/trash/{type}/{id}/restore and DELETE …/trash/{type}/{id}.
 * The field list of each response is pinned in AdminResponsesTest.
 */
class TrashTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->site = $this->makeSite();
        $this->url = "/api/admin/sites/{$this->site->id}";
    }

    private function signIn(string $role): User
    {
        $user = $this->member($this->site, $role);
        Sanctum::actingAs($user);

        return $user;
    }

    private function savePage(array $input, ?Page $page = null): Page
    {
        return app(SavePage::class)($this->site, $page, $input, null);
    }

    private function makeMedia(string $filename): Media
    {
        $media = new Media;
        $media->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => "sites/{$this->site->id}/$filename",
            'filename' => $filename, 'mime_type' => 'image/jpeg', 'size' => 10,
        ])->save();
        Storage::disk('public')->put($media->path, 'x');

        return $media;
    }

    /** A webhook for every event, created now: only what happens from here on is sent to it. */
    private function listenToWebhooks(): void
    {
        Queue::fake();
        $webhook = $this->site->webhooks()->make(['name' => 'Site', 'url' => 'https://example.com/hook', 'events' => ['*']]);
        $webhook->secret = 'whsec_test';
        $webhook->save();
    }

    /** @return list<string> */
    private function sentWebhookEvents(): array
    {
        return Queue::pushed(SendWebhook::class)->map(fn (SendWebhook $job) => $job->event)->values()->all();
    }

    public function test_the_trash_lists_what_the_site_deleted_newest_first(): void
    {
        $this->signIn(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Serviços']);
        $child = $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);
        $this->savePage(['title' => 'Sobre']);
        $entry = $this->makeEntry($this->makeCollection($this->site, 'projetos'), ['title' => 'Casa no Gerês']);
        $media = $this->makeMedia('equipa.jpg');
        $gone = $this->makeMedia('sem-ficheiro.jpg');
        $gone->forceFill(['file_deleted_at' => now()])->save();
        $gone->delete();
        Page::factory()->for($this->makeSite('outro'))->create()->delete();
        $this->travelTo('2026-12-10 09:00:00');
        $child->delete();
        $this->travelTo('2026-12-11 09:00:00');
        $entry->delete();
        $this->travelTo('2026-12-12 09:00:00');
        $media->delete();
        $this->travelTo('2026-12-12 10:00:00');
        $parent->delete();

        $response = $this->getJson("$this->url/trash");

        $response->assertOk()
            ->assertJsonPath('data.*.id', [$parent->id, $media->id, $entry->id, $child->id])
            ->assertJsonPath('data.*.type', ['page', 'media', 'entry', 'page'])
            ->assertJsonPath('data.*.label', ['Serviços', 'equipa.jpg', 'Casa no Gerês', 'Web'])
            ->assertJsonPath('data.0.deleted_at', '2026-12-12T10:00:00.000000Z')
            ->assertJsonPath('data.0.parent', null)
            ->assertJsonPath('data.1.purge_at', '2027-01-11T09:00:00.000000Z')
            ->assertJsonPath('data.2.collection.name', 'Projetos')
            ->assertJsonPath('data.3.path', '/servicos/web')
            ->assertJsonPath('data.3.parent', ['id' => $parent->id, 'title' => 'Serviços', 'in_trash' => true])
            ->assertJsonPath('meta', ['total' => 4, 'counts' => ['page' => 2, 'entry' => 1, 'media' => 1], 'media_trash_days' => 30]);
        $this->assertStringEndsWith("/sites/{$this->site->id}/equipa.jpg", $response->json('data.1.url'));
        $this->getJson("$this->url/trash?type=page")->assertOk()
            ->assertJsonPath('data.*.id', [$parent->id, $child->id])
            ->assertJsonPath('meta.total', 2);
    }

    public function test_a_viewer_gets_403_and_a_member_of_another_site_gets_404(): void
    {
        $page = Page::factory()->for($this->site)->create();
        $page->delete();
        $restore = "$this->url/trash/page/{$page->id}/restore";

        Sanctum::actingAs($this->member($this->site, Role::VIEWER));
        $this->getJson("$this->url/trash")->assertForbidden()->assertJsonPath('message', 'O seu papel neste site não permite fazer isto.');
        $this->postJson($restore)->assertForbidden();

        Sanctum::actingAs($this->member($this->makeSite('outro'), Role::OWNER));
        $this->getJson("$this->url/trash")->assertNotFound();
        $this->postJson($restore)->assertNotFound();
        $this->deleteJson("$this->url/trash/page/{$page->id}")->assertNotFound();

        $this->assertSoftDeleted($page);
    }

    public function test_only_what_is_in_the_trash_of_this_site_can_be_restored_or_deleted(): void
    {
        $other = $this->makeSite('outro');
        $foreign = Page::factory()->for($other)->create();
        $foreign->delete();
        $live = Page::factory()->for($this->site)->create();
        $this->signIn(Role::OWNER);

        $this->postJson("$this->url/trash/page/{$foreign->id}/restore")->assertNotFound();
        $this->deleteJson("$this->url/trash/page/{$foreign->id}")->assertNotFound();
        $this->postJson("$this->url/trash/page/{$live->id}/restore")->assertNotFound();
        $this->deleteJson("$this->url/trash/page/{$live->id}")->assertNotFound();
        $this->getJson("$this->url/trash?type=pagina")->assertJsonValidationErrors(['type' => 'O valor do campo tipo não é válido.']);

        $this->assertSoftDeleted($foreign);
        $this->assertNotSoftDeleted($live);
    }

    public function test_only_who_manages_the_site_deletes_for_good(): void
    {
        $page = Page::factory()->for($this->site)->create();
        $page->delete();
        $url = "$this->url/trash/page/{$page->id}";

        $this->signIn(Role::EDITOR);
        $this->deleteJson($url)->assertForbidden();
        $this->assertSoftDeleted($page);

        $this->signIn(Role::OWNER);
        $this->deleteJson($url)->assertNoContent();
        $this->assertModelMissing($page);
    }

    public function test_restoring_a_page_puts_it_back_on_the_site_and_in_its_menu(): void
    {
        [, $key] = $this->makeKey($this->site);
        $editor = $this->signIn(Role::EDITOR);
        $page = $this->savePage(['title' => 'Sobre', 'status' => 'published']);
        $menu = Menu::factory()->for($this->site)->create(['handle' => 'topo']);
        MenuItem::factory()->for($menu)->toPage($page)->create();
        $this->deleteJson("$this->url/pages/{$page->id}")->assertNoContent();
        $this->get('/sobre')->assertNotFound();
        $this->listenToWebhooks();

        $response = $this->postJson("$this->url/trash/page/{$page->id}/restore");

        $response->assertOk()
            ->assertJsonPath('message', 'Página reposta.')
            ->assertJsonPath('address', null)
            ->assertJsonPath('data.path', '/sobre')
            ->assertJsonPath('data.deleted_at', null);
        $this->assertNotSoftDeleted($page);
        $this->get('/sobre')->assertOk();
        $this->withToken($key)->getJson('/api/v1/menus/topo')->assertOk()->assertJsonPath('data.items.0.page.path', '/sobre');
        $this->assertSame(['page.updated', 'page.published'], $this->sentWebhookEvents());
        $this->getJson("$this->url/activity?subject_type=page&subject_id={$page->id}")->assertOk()
            ->assertJsonPath('data.0.action', 'page.restored')
            ->assertJsonPath('data.0.user.id', $editor->id)
            ->assertJsonPath('data.0.changes', []);
    }

    public function test_a_page_whose_address_was_taken_comes_back_with_a_free_one(): void
    {
        $this->signIn(Role::EDITOR);
        $old = $this->savePage(['title' => 'Sobre']);
        $old->delete();
        $this->savePage(['title' => 'Sobre nós', 'slug' => 'sobre']);

        $response = $this->postJson("$this->url/trash/page/{$old->id}/restore");

        $response->assertOk()
            ->assertJsonPath('message', 'Página reposta com o endereço /sobre-2, porque /sobre já está ocupado.')
            ->assertJsonPath('address', ['from' => '/sobre', 'to' => '/sobre-2'])
            ->assertJsonPath('data.path', '/sobre-2');
        $this->assertSame('sobre-2', $old->fresh()->slug);
        $this->getJson("$this->url/activity?subject_type=page&subject_id={$old->id}")->assertOk()
            ->assertJsonPath('data.0.changes.address.from', '/sobre')
            ->assertJsonPath('data.0.changes.address.to', '/sobre-2');
    }

    public function test_a_home_page_whose_address_was_taken_comes_back_as_inicio(): void
    {
        $this->signIn(Role::EDITOR);
        $old = $this->savePage(['title' => 'Início', 'slug' => '']);
        $old->delete();
        $this->savePage(['title' => 'Nova página inicial', 'slug' => '']);

        $response = $this->postJson("$this->url/trash/page/{$old->id}/restore");

        $response->assertOk()
            ->assertJsonPath('message', 'Página reposta com o endereço /inicio, porque / já está ocupado.')
            ->assertJsonPath('data.path', '/inicio');
    }

    public function test_a_sub_page_comes_back_only_after_its_parent_and_under_its_current_address(): void
    {
        $this->signIn(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Serviços']);
        $child = $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);
        $child->delete();
        $parent->delete();
        $restoreChild = "$this->url/trash/page/{$child->id}/restore";

        $this->postJson($restoreChild)->assertConflict()
            ->assertExactJson(['message' => 'A página-mãe «Serviços» também está no caixote. Reponha-a primeiro.']);
        $this->assertSoftDeleted($child);

        $this->postJson("$this->url/trash/page/{$parent->id}/restore")->assertOk();
        $this->savePage(['slug' => 'o-que-fazemos'], $parent->fresh());
        $this->postJson($restoreChild)->assertOk()
            ->assertJsonPath('message', 'Página reposta com o endereço /o-que-fazemos/web.')
            ->assertJsonPath('data.path', '/o-que-fazemos/web');
    }

    public function test_a_deleted_entry_frees_its_slug_and_comes_back_with_a_free_one(): void
    {
        $editor = $this->signIn(Role::EDITOR);
        $collection = $this->makeCollection($this->site);
        $entries = "$this->url/collections/{$collection->id}/entries";
        $old = $this->makeEntry($collection, ['title' => 'Casa'], extra: ['slug' => 'casa']);
        $this->deleteJson("$entries/{$old->id}")->assertNoContent();
        $this->postJson($entries, ['slug' => 'casa', 'data' => ['title' => 'Casa nova']])->assertCreated();
        $this->listenToWebhooks();

        $response = $this->postJson("$this->url/trash/entry/{$old->id}/restore");

        $response->assertOk()
            ->assertJsonPath('message', 'Registo reposto com o endereço casa-2, porque casa já está ocupado.')
            ->assertJsonPath('address', ['from' => 'casa', 'to' => 'casa-2'])
            ->assertJsonPath('data.slug', 'casa-2');
        $this->assertNotSoftDeleted($old);
        $this->assertSame(['entry.updated', 'entry.published'], $this->sentWebhookEvents());
        $this->getJson("$this->url/activity?subject_type=entry&subject_id={$old->id}")->assertOk()
            ->assertJsonPath('data.0.action', 'entry.restored')
            ->assertJsonPath('data.0.user.id', $editor->id)
            ->assertJsonPath('data.0.changes.address.from', 'casa')
            ->assertJsonPath('data.0.changes.address.to', 'casa-2');
    }

    public function test_an_entry_is_not_restored_while_another_entry_has_its_unique_value(): void
    {
        $this->signIn(Role::EDITOR);
        $team = $this->makeCollection($this->site, 'equipa', [
            ['handle' => 'name', 'label' => 'Nome', 'type' => 'text'],
            ['handle' => 'email', 'label' => 'Email', 'type' => 'email', 'is_unique' => true],
        ]);
        $old = $this->makeEntry($team, ['name' => 'Ana', 'email' => 'ana@exemplo.pt']);
        $old->delete();
        $this->makeEntry($team, ['name' => 'Ana Silva', 'email' => 'ana@exemplo.pt']);

        $response = $this->postJson("$this->url/trash/entry/{$old->id}/restore");

        $response->assertConflict()->assertExactJson([
            'message' => 'O valor de «Email» deste registo já está a ser usado noutro registo. Mude-o nesse registo antes de repor este.',
        ]);
        $this->assertSoftDeleted($old);
    }

    public function test_an_entry_of_a_singleton_is_not_restored_while_the_singleton_has_another(): void
    {
        $this->signIn(Role::EDITOR);
        $contacts = $this->makeCollection($this->site, 'contactos', kind: 'singleton');
        $old = $this->makeEntry($contacts, ['title' => 'Antigo']);
        $old->delete();
        $this->makeEntry($contacts, ['title' => 'Novo']);

        $response = $this->postJson("$this->url/trash/entry/{$old->id}/restore");

        $response->assertConflict()->assertExactJson([
            'message' => '«Contactos» só pode ter um registo e já tem outro. Apague esse registo antes de repor este.',
        ]);
        $this->assertSoftDeleted($old);
    }

    public function test_restoring_a_file_brings_it_back_to_the_library(): void
    {
        $this->signIn(Role::EDITOR);
        $media = $this->makeMedia('equipa.jpg');
        $media->delete();

        $this->postJson("$this->url/trash/media/{$media->id}/restore")->assertOk()->assertJsonPath('message', 'Ficheiro reposto.');

        $this->assertNotSoftDeleted($media);
        $this->getJson("$this->url/media")->assertOk()->assertJsonPath('data.*.id', [$media->id]);
    }

    public function test_deleting_a_page_for_good_takes_its_versions_and_menu_links_and_frees_its_sub_pages(): void
    {
        $owner = $this->signIn(Role::OWNER);
        $parent = $this->savePage(['title' => 'Serviços']);
        $child = $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);
        $menu = Menu::factory()->for($this->site)->create(['handle' => 'topo']);
        $link = MenuItem::factory()->for($menu)->toPage($parent)->create();
        $subLink = MenuItem::factory()->for($menu)->create(['parent_id' => $link->id, 'label' => 'Blogue', 'url' => '/blogue']);
        $child->delete();
        $parent->delete();

        $this->deleteJson("$this->url/trash/page/{$parent->id}")->assertNoContent();

        $this->assertModelMissing($parent);
        $this->assertDatabaseMissing('page_revisions', ['page_id' => $parent->id]);
        $this->assertModelMissing($link);
        $this->assertNull($subLink->fresh()->parent_id);
        $this->assertDatabaseHas('activity_log', ['action' => 'page.purged', 'subject_id' => $parent->id, 'user_id' => $owner->id]);
        $this->postJson("$this->url/trash/page/{$child->id}/restore")->assertOk()->assertJsonPath('data.path', '/web');
    }

    public function test_deleting_an_entry_for_good_drops_it_from_the_entries_that_relate_to_it(): void
    {
        $owner = $this->signIn(Role::OWNER);
        $team = $this->makeCollection($this->site, 'equipa', [['handle' => 'name', 'label' => 'Nome', 'type' => 'text']]);
        $projects = $this->makeCollection($this->site, 'projetos', [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text'],
            ['handle' => 'lead', 'label' => 'Responsável', 'type' => 'relation', 'options' => ['collection' => 'equipa']],
            ['handle' => 'team', 'label' => 'Equipa', 'type' => 'relation', 'options' => ['collection' => 'equipa', 'multiple' => true]],
        ]);
        $ana = $this->makeEntry($team, ['name' => 'Ana']);
        $rui = $this->makeEntry($team, ['name' => 'Rui']);
        $project = $this->makeEntry($projects, ['title' => 'Casa', 'lead' => $ana->id, 'team' => [$ana->id, $rui->id]]);
        $ana->delete();

        $this->deleteJson("$this->url/trash/entry/{$ana->id}")->assertNoContent();

        $this->assertModelMissing($ana);
        $this->assertDatabaseMissing('entry_revisions', ['entry_id' => $ana->id]);
        $data = $project->fresh()->data;
        ksort($data); // PostgreSQL's jsonb keeps its own key order
        $this->assertSame(['lead' => null, 'team' => [$rui->id], 'title' => 'Casa'], $data);
        $this->assertSame(1, $project->revisions()->count());
        $this->assertDatabaseHas('activity_log', ['action' => 'entry.purged', 'subject_id' => $ana->id, 'user_id' => $owner->id]);
        $this->patchJson("$this->url/collections/{$projects->id}/entries/{$project->id}", ['data' => $data])->assertOk();
    }

    public function test_deleting_a_file_for_good_takes_it_off_the_disk_and_out_of_the_trash_even_while_a_page_names_it(): void
    {
        $owner = $this->signIn(Role::OWNER);
        $unused = $this->makeMedia('sem-uso.jpg');
        $named = $this->makeMedia('equipa.jpg');
        $this->savePage(['title' => 'Sobre', 'blocks' => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Olá', 'image' => $named->id]]]]);
        $unused->delete();
        $named->delete();

        $this->deleteJson("$this->url/trash/media/{$unused->id}")->assertNoContent();
        $this->deleteJson("$this->url/trash/media/{$named->id}")->assertNoContent();

        $this->assertModelMissing($unused);
        Storage::disk('public')->assertMissing($unused->path);
        // The page still names it: the row stays, out of the trash, so that the page drops the id when saved.
        $this->assertSoftDeleted($named);
        $this->assertNotNull($named->fresh()->file_deleted_at);
        Storage::disk('public')->assertMissing($named->path);
        $this->getJson("$this->url/trash")->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson("$this->url/trash/media/{$named->id}/restore")->assertNotFound();
        $this->assertDatabaseHas('activity_log', ['action' => 'media.purged', 'subject_id' => $named->id, 'user_id' => $owner->id]);
    }

    public function test_apagar_ja_takes_a_file_off_the_disk_without_the_trash_and_only_for_who_manages_the_site(): void
    {
        $this->listenToWebhooks();
        $media = $this->makeMedia('dados-pessoais.jpg');
        $url = "$this->url/media/{$media->id}?purge=1";

        $this->signIn(Role::EDITOR);
        $this->deleteJson($url)->assertForbidden();
        Storage::disk('public')->assertExists($media->path);

        $owner = $this->signIn(Role::OWNER);
        $this->deleteJson($url)->assertNoContent();

        $this->assertModelMissing($media);
        Storage::disk('public')->assertMissing($media->path);
        $this->getJson("$this->url/trash")->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertSame(['media.deleted'], $this->sentWebhookEvents());
        $this->assertDatabaseHas('activity_log', ['action' => 'media.purged', 'subject_id' => $media->id, 'user_id' => $owner->id]);
        $this->assertDatabaseMissing('activity_log', ['action' => 'media.deleted', 'subject_id' => $media->id]);
    }

    public function test_apagar_ja_on_a_file_in_use_asks_first_then_keeps_the_row_for_the_page_that_names_it(): void
    {
        $this->signIn(Role::OWNER);
        $media = $this->makeMedia('equipa.jpg');
        $page = $this->savePage(['title' => 'Sobre', 'blocks' => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Olá', 'image' => $media->id]]]]);

        $this->deleteJson("$this->url/media/{$media->id}?purge=1")->assertConflict()
            ->assertJsonPath('usage.0.id', $page->id);
        Storage::disk('public')->assertExists($media->path);

        $this->deleteJson("$this->url/media/{$media->id}?purge=1&force=1")->assertNoContent();

        Storage::disk('public')->assertMissing($media->path);
        $this->assertNotNull($media->fresh()->file_deleted_at);
        $this->getJson("$this->url/trash")->assertOk()->assertJsonPath('meta.total', 0);
        $this->patchJson("$this->url/pages/{$page->id}", ['blocks' => $page->blocks])->assertOk()
            ->assertJsonPath('blocks.0.data.image', null);
    }

    public function test_the_daily_purge_deletes_a_row_kept_for_content_as_soon_as_nothing_names_it(): void
    {
        $kept = $this->makeMedia('ainda-nomeado.jpg');
        $released = $this->makeMedia('ja-sem-uso.jpg');
        $this->savePage(['title' => 'Sobre', 'blocks' => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Olá', 'image' => $kept->id]]]]);
        foreach ([$kept, $released] as $media) {
            $media->forceFill(['file_deleted_at' => now()])->save();
            $media->delete();
        }

        $this->artisan('cms:media-purge')->expectsOutput('Apagados 1 ficheiros do caixote.')->assertSuccessful();

        $this->assertModelMissing($released);
        $this->assertSoftDeleted($kept);
    }

    public function test_a_page_and_an_entry_restored_after_their_image_was_deleted_for_good_can_still_be_saved(): void
    {
        $this->signIn(Role::OWNER);
        $image = $this->makeMedia('equipa.jpg');
        $page = $this->savePage(['title' => 'Sobre', 'blocks' => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Olá', 'image' => $image->id]]]]);
        $collection = $this->makeCollection($this->site, 'equipa', [
            ['handle' => 'title', 'label' => 'Nome', 'type' => 'text', 'is_required' => true],
            ['handle' => 'photo', 'label' => 'Fotografia', 'type' => 'media'],
        ]);
        $photo = $this->makeMedia('ana.jpg');
        $entry = $this->makeEntry($collection, ['title' => 'Ana', 'photo' => $photo->id]);
        $page->delete();
        $entry->delete();
        $image->delete();
        $photo->delete();

        // The page and the entry in the trash still name the files: the files leave the disk, the rows stay.
        foreach ([$image, $photo] as $media) {
            $this->deleteJson("$this->url/trash/media/{$media->id}")->assertNoContent();
            $this->assertNotNull($media->fresh()->file_deleted_at);
            Storage::disk('public')->assertMissing($media->path);
        }

        $this->postJson("$this->url/trash/page/{$page->id}/restore")->assertOk();
        $sent = $this->getJson("$this->url/pages/{$page->id}")->assertOk()->json('blocks');
        $this->patchJson("$this->url/pages/{$page->id}", ['blocks' => $sent])->assertOk()
            ->assertJsonPath('blocks.0.data.image', null);

        $this->postJson("$this->url/trash/entry/{$entry->id}/restore")->assertOk();
        $entryUrl = "$this->url/collections/{$collection->id}/entries/{$entry->id}";
        $data = $this->getJson($entryUrl)->assertOk()->json('data');
        $this->patchJson($entryUrl, ['data' => $data])->assertOk()->assertJsonPath('data.photo', null);
    }

    public function test_a_sub_page_whose_parent_became_the_home_page_comes_back_at_the_top(): void
    {
        $this->signIn(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Início provisório']);
        $child = $this->savePage(['title' => 'Admin', 'slug' => 'admin-equipa', 'parent_id' => $parent->id]);
        $child->delete();
        $this->savePage(['slug' => ''], $parent->fresh());

        $this->postJson("$this->url/trash/page/{$child->id}/restore")->assertOk()
            ->assertJsonPath('data.path', '/admin-equipa')
            ->assertJsonPath('data.parent', null);
    }

    public function test_a_sub_page_that_comes_back_at_the_top_on_a_reserved_address_says_so(): void
    {
        $this->signIn(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Equipa']);
        $child = $this->savePage(['title' => 'Admin', 'slug' => 'admin', 'parent_id' => $parent->id]);
        $child->delete();
        $this->savePage(['slug' => ''], $parent->fresh());

        $this->postJson("$this->url/trash/page/{$child->id}/restore")->assertOk()
            ->assertJsonPath('message', 'Página reposta com o endereço /admin-2, porque /admin está reservado pelo CMS.')
            ->assertJsonPath('data.path', '/admin-2');
    }
}
