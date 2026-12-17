<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** Files in use (GET …/media/{media}/usage), deleting them (409 unless ?force=1) and the trash (cms:media-purge). */
class MediaUsageTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private function makeMedia(Site $site, string $filename): Media
    {
        $media = new Media(['alt' => null]);
        $media->forceFill([
            'site_id' => $site->id, 'disk' => 'public', 'path' => "sites/{$site->id}/$filename",
            'filename' => $filename, 'mime_type' => 'image/jpeg', 'size' => 10,
        ])->save();
        Storage::disk('public')->put($media->path, 'x');

        return $media;
    }

    private function page(Site $site, string $title, array $blocks, array $seo = []): Page
    {
        return Page::factory()->for($site)->create(['title' => $title, 'blocks' => $blocks, 'seo' => $seo]);
    }

    private function block(string $type, array $data, bool $hidden = false): array
    {
        return ['id' => substr(md5(json_encode($data).$type), 0, 10), 'type' => $type, 'data' => $data, 'hidden' => $hidden];
    }

    public function test_usage_lists_the_pages_entries_and_settings_that_use_the_file(): void
    {
        Storage::fake('public');
        $site = $this->makeSite();
        $photo = $this->makeMedia($site, 'equipa.jpg');
        $other = $this->makeMedia($site, 'outra.jpg');

        $sobre = $this->page($site, 'Sobre', [$this->block('hero', ['title' => 'Olá', 'image' => $photo->id])]);
        $servicos = $this->page($site, 'Serviços', [$this->block('cards', ['cards' => [['title' => 'A', 'image' => $other->id], ['title' => 'B', 'image' => $photo->id]]], hidden: true)]);
        $galeria = $this->page($site, 'Galeria', [$this->block('gallery', ['images' => [$other->id, $photo->id]])]);
        $contactos = $this->page($site, 'Contactos', [], ['image' => $photo->id]);
        $this->page($site, 'Só a outra', [$this->block('hero', ['image' => $other->id])]);
        $this->page($site, 'Só no texto', [$this->block('text', ['body' => "<p>{$photo->id}</p>"])]);
        $this->page($site, 'No lixo', [$this->block('hero', ['image' => $photo->id])])->delete();
        $this->page($this->makeSite('outro'), 'De outro site', [$this->block('hero', ['image' => $photo->id])]);

        $projects = $this->makeCollection($site, 'projetos', [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text'],
            ['handle' => 'cover', 'label' => 'Capa', 'type' => 'media'],
            ['handle' => 'steps', 'label' => 'Passos', 'type' => 'repeater', 'options' => ['fields' => [['handle' => 'photo', 'label' => 'Foto', 'type' => 'media']]]],
            ['handle' => 'content', 'label' => 'Conteúdo', 'type' => 'blocks'],
        ]);
        $casaA = $this->makeEntry($projects, ['title' => 'Casa A', 'cover' => $photo->id]);
        $casaB = $this->makeEntry($projects, ['title' => 'Casa B', 'steps' => [['photo' => $other->id], ['photo' => $photo->id]]]);
        $casaC = $this->makeEntry($projects, ['title' => 'Casa C', 'content' => [['type' => 'galeria', 'data' => ['imagens' => [$photo->id]]]]]);
        $this->makeEntry($projects, ['title' => 'Casa D', 'cover' => $other->id]);
        $this->makeEntry($projects, ['title' => 'Casa E', 'cover' => $photo->id])->delete();

        $site->update(['settings' => ['logo' => $photo->id, 'favicon' => $other->id, 'seo_image' => $photo->id]]);
        Sanctum::actingAs($this->member($site, Role::VIEWER));

        $this->getJson("/api/admin/sites/{$site->id}/media/{$photo->id}/usage")->assertOk()->assertExactJson(['data' => [
            ['type' => 'page', 'id' => $contactos->id, 'label' => 'Contactos'],
            ['type' => 'page', 'id' => $galeria->id, 'label' => 'Galeria'],
            ['type' => 'page', 'id' => $servicos->id, 'label' => 'Serviços'],
            ['type' => 'page', 'id' => $sobre->id, 'label' => 'Sobre'],
            ['type' => 'entry', 'id' => $casaA->id, 'collection_id' => $projects->id, 'label' => 'Casa A'],
            ['type' => 'entry', 'id' => $casaB->id, 'collection_id' => $projects->id, 'label' => 'Casa B'],
            ['type' => 'entry', 'id' => $casaC->id, 'collection_id' => $projects->id, 'label' => 'Casa C'],
            ['type' => 'settings', 'id' => 'logo', 'label' => 'Logótipo'],
            ['type' => 'settings', 'id' => 'seo_image', 'label' => 'Imagem de partilha'],
        ]]);

        $unused = $this->makeMedia($site, 'nada.jpg');
        $this->getJson("/api/admin/sites/{$site->id}/media/{$unused->id}/usage")->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_members_of_another_site_get_404(): void
    {
        Storage::fake('public');
        $site = $this->makeSite();
        $media = $this->makeMedia($site, 'a.jpg');
        Sanctum::actingAs($this->member($this->makeSite('outro'), Role::OWNER));

        $this->getJson("/api/admin/sites/{$site->id}/media/{$media->id}/usage")->assertNotFound();
        $this->deleteJson("/api/admin/sites/{$site->id}/media/{$media->id}?force=1")->assertNotFound();
        $this->assertNotSoftDeleted($media);
    }

    public function test_a_file_in_use_is_deleted_only_with_force(): void
    {
        Storage::fake('public');
        $site = $this->makeSite();
        $media = $this->makeMedia($site, 'equipa.jpg');
        $page = $this->page($site, 'Sobre', [$this->block('hero', ['image' => $media->id])]);
        $url = "/api/admin/sites/{$site->id}/media/{$media->id}";

        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $this->deleteJson("$url?force=1")->assertForbidden();

        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $this->deleteJson($url)->assertStatus(409)->assertExactJson([
            'message' => 'Este ficheiro está a ser usado. Se o apagar, deixa de aparecer nesses sítios.',
            'usage' => [['type' => 'page', 'id' => $page->id, 'label' => 'Sobre']],
        ]);
        $this->assertNotSoftDeleted($media);

        $this->deleteJson("$url?force=1")->assertNoContent();
        $this->assertSoftDeleted($media);
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_a_page_that_used_a_file_deleted_with_force_can_be_saved_again(): void
    {
        Storage::fake('public');
        $site = $this->makeSite();
        $kept = $this->makeMedia($site, 'fica.jpg');
        $deleted = $this->makeMedia($site, 'sai.jpg');
        $purged = $this->makeMedia($site, 'esvaziado.jpg');
        $page = $this->page($site, 'Sobre', [
            $this->block('hero', ['title' => 'Olá', 'image' => $deleted->id]),
            $this->block('gallery', ['images' => [$kept->id, $deleted->id, $purged->id]]),
            $this->block('cards', ['cards' => [['title' => 'A', 'image' => $deleted->id]]]),
        ], ['image' => $deleted->id]);
        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $this->deleteJson("/api/admin/sites/{$site->id}/media/{$deleted->id}?force=1")->assertNoContent();
        $this->deleteJson("/api/admin/sites/{$site->id}/media/{$purged->id}?force=1")->assertNoContent();
        $this->travel(31)->days();
        $this->artisan('cms:media-purge')->assertSuccessful();
        $this->assertSoftDeleted($purged);
        $this->travelBack();

        $sent = $this->getJson("/api/admin/sites/{$site->id}/pages/{$page->id}")->assertOk()->json();
        $saved = $this->patchJson("/api/admin/sites/{$site->id}/pages/{$page->id}", ['blocks' => $sent['blocks'], 'seo' => $sent['seo']])
            ->assertOk()->json();

        $this->assertNull($saved['blocks'][0]['data']['image']);
        $this->assertSame([$kept->id], $saved['blocks'][1]['data']['images']);
        $this->assertNull($saved['blocks'][2]['data']['cards'][0]['image']);
        $this->assertNull($saved['seo']['image']);
    }

    public function test_a_file_of_another_site_is_still_refused(): void
    {
        $site = $this->makeSite();
        $foreign = $this->makeMedia($this->makeSite('outro'), 'alheia.jpg');
        $page = $this->page($site, 'Sobre', []);
        Sanctum::actingAs($this->member($site, Role::EDITOR));

        $this->patchJson("/api/admin/sites/{$site->id}/pages/{$page->id}", ['blocks' => [$this->block('hero', ['title' => 'Olá', 'image' => $foreign->id])]])
            ->assertJsonValidationErrors('blocks.0.data.image');
        $this->patchJson("/api/admin/sites/{$site->id}/pages/{$page->id}", ['seo' => ['image' => $foreign->id]])
            ->assertJsonValidationErrors('seo.image');
    }

    public function test_a_file_not_in_use_goes_to_the_trash_and_stays_on_the_disk(): void
    {
        Storage::fake('public');
        $site = $this->makeSite();
        $media = $this->makeMedia($site, 'nada.jpg');
        Sanctum::actingAs($this->member($site, Role::EDITOR));

        $this->deleteJson("/api/admin/sites/{$site->id}/media/{$media->id}")->assertNoContent();

        $this->assertSoftDeleted($media);
        Storage::disk('public')->assertExists($media->path);
        $this->getJson("/api/admin/sites/{$site->id}/media")->assertJsonCount(0, 'data');
    }

    public function test_the_purge_deletes_files_that_have_been_in_the_trash_for_more_than_30_days(): void
    {
        Storage::fake('public');
        $site = $this->makeSite();
        $old = $this->makeMedia($site, 'antiga.jpg');
        $recent = $this->makeMedia($site, 'recente.jpg');
        $kept = $this->makeMedia($site, 'em-uso.jpg');
        $this->travel(-31)->days();
        $old->delete();
        $this->travelBack();
        $this->travel(-29)->days();
        $recent->delete();
        $this->travelBack();

        $this->artisan('cms:media-purge')->expectsOutput('Apagados 1 ficheiros do caixote.')->assertSuccessful();

        $this->assertModelMissing($old);
        Storage::disk('public')->assertMissing($old->path);
        $this->assertSoftDeleted($recent);
        Storage::disk('public')->assertExists($recent->path);
        $this->assertNotSoftDeleted($kept);
        Storage::disk('public')->assertExists($kept->path);

        $this->artisan('cms:media-purge', ['--days' => 0])->assertSuccessful();
        $this->assertModelMissing($recent);
        $this->artisan('cms:media-purge', ['--days' => 'muitos'])->assertFailed();
    }

    public function test_the_purge_runs_every_day(): void
    {
        $purge = collect(app(Schedule::class)->events())->filter(fn (Event $event) => str_contains((string) $event->command, 'cms:media-purge'));

        $this->assertSame(['0 0 * * *'], $purge->pluck('expression')->values()->all());
    }

    public function test_a_file_used_on_a_page_is_deleted_only_with_force_then_kept_in_the_trash_until_the_purge(): void
    {
        Storage::fake(config('cms.media.disk'));
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $base = "/api/admin/sites/{$site->id}";
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        $media = $this->postJson("$base/media", ['file' => UploadedFile::fake()->createWithContent('equipa.png', $png), 'alt' => 'Equipa'])
            ->assertCreated()->assertJsonPath('width', 1)->json();
        $blocks = [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Quem somos', 'image' => $media['id']]]];
        $page = $this->postJson("$base/pages", ['title' => 'Sobre', 'status' => 'published', 'blocks' => $blocks])->assertCreated()->json('id');
        $this->get('/sobre')->assertOk()->assertSee('src="'.$media['url'].'"', false);

        $this->deleteJson("$base/media/{$media['id']}")->assertStatus(409)
            ->assertJsonPath('usage', [['type' => 'page', 'id' => $page, 'label' => 'Sobre']]);
        $this->deleteJson("$base/media/{$media['id']}?force=1")->assertNoContent();

        $this->get('/sobre')->assertOk()->assertSee('Quem somos')->assertDontSee($media['url']);
        $this->getJson("$base/media")->assertOk()->assertJsonCount(0, 'data');
        $trashed = Media::withTrashed()->findOrFail($media['id']);
        Storage::disk($trashed->disk)->assertExists($trashed->path);

        $this->travel(30)->days();
        $this->artisan('cms:media-purge')->assertSuccessful();
        $this->assertSoftDeleted($trashed);

        // The page still names the file: the file leaves the disk, the row stays (out of the trash, see TrashTest)
        // so that the page can be saved again without it.
        $this->travel(1)->days();
        $this->artisan('cms:media-purge')
            ->expectsOutput('Apagados 0 ficheiros do caixote.')
            ->expectsOutputToContain('1 continuam nomeados numa página')
            ->assertSuccessful();
        $this->assertSoftDeleted($trashed);
        Storage::disk($trashed->disk)->assertMissing($trashed->path);
        $this->get('/sobre')->assertOk()->assertSee('Quem somos');

        // "Publicar alterações" (with the status): on a live page, "Gravar" would keep the change in the draft.
        $sent = $this->getJson("$base/pages/$page")->json('blocks');
        $this->patchJson("$base/pages/$page", ['blocks' => $sent, 'status' => 'published'])->assertOk()->assertJsonPath('blocks.0.data.image', null);
        $this->artisan('cms:media-purge')->assertSuccessful();
        $this->assertModelMissing($trashed);
    }
}
