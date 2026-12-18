<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Blocks\Block;
use App\Blocks\BlockRegistry;
use App\Jobs\SendWebhook;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** "Gravar" on a published page keeps the changes in a draft; the site changes with "Publicar". */
class PageDraftTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
        $this->page = app(SavePage::class)($this->site, null, [
            'title' => 'Sobre', 'status' => 'published', 'blocks' => $this->text('Versão publicada'),
        ], null);
        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
    }

    /** @return list<array<string, mixed>> */
    private function text(string $body): array
    {
        return [['id' => 't1', 'type' => 'text', 'data' => ['body' => "<p>$body</p>"]]];
    }

    private function url(string $suffix = ''): string
    {
        return "/api/admin/sites/{$this->site->id}/pages/{$this->page->id}".$suffix;
    }

    public function test_saving_a_live_page_keeps_the_changes_in_a_draft_that_the_site_does_not_show(): void
    {
        $this->patchJson($this->url(), ['title' => 'Quem somos', 'blocks' => $this->text('Versão nova')])->assertOk()
            ->assertJsonPath('title', 'Sobre')
            ->assertJsonPath('blocks.0.data.body', '<p>Versão publicada</p>')
            ->assertJsonPath('draft.title', 'Quem somos')
            ->assertJsonPath('draft.blocks.0.data.body', '<p>Versão nova</p>');

        $this->get('/sobre')->assertOk()->assertSee('Versão publicada')->assertDontSee('Versão nova')->assertDontSee('Quem somos');
        $this->getJson("/api/admin/sites/{$this->site->id}/pages")->assertOk()->assertJsonPath('data.0.has_draft', true);
        // Nor the public API, also with preview.
        [, $key] = $this->makeKey($this->site, ['read', 'preview']);
        $this->withToken($key)->getJson('/api/v1/pages?path=sobre&preview=1')->assertOk()
            ->assertJsonPath('data.title', 'Sobre')
            ->assertJsonPath('data.blocks.0.data.body', '<p>Versão publicada</p>');
        $this->flushHeaders();

        // The signed preview shows the draft.
        $this->get($this->getJson($this->url())->json('preview_url'))->assertOk()->assertSee('Versão nova');

        // A second save adds to the draft; the address applies at once.
        $this->patchJson($this->url(), ['slug' => 'quem-somos', 'seo' => ['title' => 'Quem somos | Oficina']])->assertOk()
            ->assertJsonPath('path', '/quem-somos')
            ->assertJsonPath('draft.blocks.0.data.body', '<p>Versão nova</p>')
            ->assertJsonPath('draft.seo.title', 'Quem somos | Oficina');
        $this->get('/quem-somos')->assertOk()->assertSee('Versão publicada');
    }

    public function test_publishing_moves_the_draft_into_the_page(): void
    {
        $this->patchJson($this->url(), ['title' => 'Quem somos', 'blocks' => $this->text('Versão nova')])->assertOk();

        // "Publicar alterações": the editor sends what it shows, with the status.
        $this->patchJson($this->url(), ['blocks' => $this->text('Versão final'), 'status' => 'published'])->assertOk()
            ->assertJsonPath('draft', null)
            ->assertJsonPath('title', 'Quem somos')
            ->assertJsonPath('blocks.0.data.body', '<p>Versão final</p>');

        $this->get('/sobre')->assertOk()->assertSee('Versão final')->assertSee('Quem somos');
        $this->getJson("/api/admin/sites/{$this->site->id}/pages")->assertOk()->assertJsonPath('data.0.has_draft', false);
        $this->assertSame(['page.draft_saved', 'page.published'], ActivityLog::where('subject_id', $this->page->id)->where('action', '!=', 'page.created')->orderBy('id')->pluck('action')->all());
    }

    public function test_unpublishing_keeps_the_draft_as_the_page(): void
    {
        $this->patchJson($this->url(), ['blocks' => $this->text('Versão nova')])->assertOk();

        $this->patchJson($this->url(), ['status' => 'draft'])->assertOk()
            ->assertJsonPath('draft', null)
            ->assertJsonPath('blocks.0.data.body', '<p>Versão nova</p>');
        $this->get('/sobre')->assertNotFound();

        // Not live: a save changes the page itself, without a draft.
        $this->patchJson($this->url(), ['blocks' => $this->text('Outra')])->assertOk()
            ->assertJsonPath('draft', null)
            ->assertJsonPath('blocks.0.data.body', '<p>Outra</p>');
    }

    public function test_discarding_the_draft_brings_back_what_the_site_shows(): void
    {
        $this->patchJson($this->url(), ['blocks' => $this->text('Versão nova')])->assertOk();

        Sanctum::actingAs($this->member($this->site, Role::VIEWER));
        $this->deleteJson($this->url('/draft'))->assertForbidden();

        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
        $this->deleteJson($this->url('/draft'))->assertOk()
            ->assertJsonPath('draft', null)
            ->assertJsonPath('blocks.0.data.body', '<p>Versão publicada</p>');
        $this->assertNull($this->page->fresh()->draft);
        $this->assertSame(1, ActivityLog::where('action', 'page.draft_discarded')->count());
    }

    public function test_undoing_every_change_leaves_no_draft(): void
    {
        $this->patchJson($this->url(), ['blocks' => $this->text('Versão nova')])->assertOk()->assertJsonPath('draft.blocks.0.data.body', '<p>Versão nova</p>');

        $this->patchJson($this->url(), ['blocks' => $this->text('Versão publicada')])->assertOk()->assertJsonPath('draft', null);

        // As the editor sends it, with the four SEO fields, on a page saved without SEO.
        $this->patchJson($this->url(), ['title' => 'Sobre', 'blocks' => $this->text('Versão publicada'),
            'seo' => ['title' => null, 'description' => null, 'image' => null, 'noindex' => false]])->assertOk()->assertJsonPath('draft', null);
    }

    public function test_a_change_that_only_looks_the_same_is_kept(): void
    {
        $hero = fn (string $title) => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => $title]]];
        $this->patchJson($this->url(), ['title' => '10', 'blocks' => $hero('351912345678'), 'status' => 'published'])->assertOk();

        $this->patchJson($this->url(), ['title' => '10.0'])->assertOk()->assertJsonPath('draft.title', '10.0');
        $this->patchJson($this->url(), ['title' => '10'])->assertOk()->assertJsonPath('draft', null);

        $this->patchJson($this->url(), ['blocks' => $hero('+351912345678')])->assertOk()
            ->assertJsonPath('draft.blocks.0.data.title', '+351912345678');
        $this->patchJson($this->url(), ['blocks' => $hero('351912345678')])->assertOk()->assertJsonPath('draft', null);
    }

    public function test_the_first_draft_of_a_page_without_seo_names_only_what_changed(): void
    {
        $this->patchJson($this->url(), ['title' => 'Quem somos', 'blocks' => $this->text('Versão publicada'),
            'seo' => ['title' => null, 'description' => null, 'image' => null, 'noindex' => false]])->assertOk();

        $this->assertSame(['fields' => ['title']], ActivityLog::where('action', 'page.draft_saved')->sole()->changes);
    }

    public function test_a_draft_save_sends_no_webhook_and_publishing_does(): void
    {
        Queue::fake();
        $webhook = $this->site->webhooks()->make(['name' => 'Site', 'url' => 'https://example.com/hook', 'events' => ['page.updated']]);
        $webhook->secret = 'whsec_test';
        $webhook->save();

        $this->patchJson($this->url(), ['blocks' => $this->text('Versão nova')])->assertOk();
        Queue::assertNothingPushed();

        $this->patchJson($this->url(), ['status' => 'published'])->assertOk();
        Queue::assertPushed(SendWebhook::class, 1);
    }

    public function test_a_file_named_only_in_the_draft_is_in_use(): void
    {
        $media = $this->page->site->media()->forceCreate([
            'disk' => 'public', 'path' => 'sites/x/foto.jpg', 'filename' => 'foto.jpg', 'mime_type' => 'image/jpeg', 'size' => 1,
        ]);
        $this->patchJson($this->url(), ['blocks' => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Olá', 'image' => $media->id]]]])->assertOk();

        $this->getJson("/api/admin/sites/{$this->site->id}/media/{$media->id}/usage")->assertOk()
            ->assertJsonPath('data', [['type' => 'page', 'id' => $this->page->id, 'label' => 'Sobre']]);
    }

    public function test_duplicating_copies_what_the_editor_shows(): void
    {
        $this->patchJson($this->url(), ['title' => 'Quem somos', 'blocks' => $this->text('Versão nova')])->assertOk();

        $this->postJson($this->url('/duplicate'))->assertCreated()
            ->assertJsonPath('title', 'Quem somos (cópia)')
            ->assertJsonPath('blocks.0.data.body', '<p>Versão nova</p>')
            ->assertJsonPath('draft', null);
    }

    public function test_an_entry_deleted_for_good_leaves_the_draft_so_that_it_can_still_be_published(): void
    {
        app(BlockRegistry::class)->register(new class extends Block
        {
            public function type(): string
            {
                return 'destaque-equipa';
            }

            public function name(): string
            {
                return 'Destaque da equipa';
            }

            public function fields(): array
            {
                return [['handle' => 'person', 'label' => 'Pessoa', 'type' => 'relation', 'options' => ['collection' => 'equipa']]];
            }
        });
        $team = $this->makeCollection($this->site, 'equipa', [['handle' => 'name', 'label' => 'Nome', 'type' => 'text']]);
        $ana = $this->makeEntry($team, ['name' => 'Ana']);
        $this->patchJson($this->url(), ['blocks' => [['id' => 'd1', 'type' => 'destaque-equipa', 'data' => ['person' => $ana->id]]]])
            ->assertOk()->assertJsonPath('draft.blocks.0.data.person', $ana->id);
        $ana->delete();

        Sanctum::actingAs($this->member($this->site, Role::OWNER));
        $this->deleteJson("/api/admin/sites/{$this->site->id}/trash/entry/{$ana->id}")->assertNoContent();

        $draft = $this->page->fresh()->draft;
        $this->assertNull($draft['blocks'][0]['data']['person']);
        $this->patchJson($this->url(), ['status' => 'published', 'blocks' => $draft['blocks']])->assertOk()
            ->assertJsonPath('draft', null);
    }

    public function test_saving_and_discarding_a_draft_leave_the_date_the_site_changed_alone(): void
    {
        $changed = $this->page->fresh()->updated_at;
        $this->travel(2)->hours();

        $this->patchJson($this->url(), ['blocks' => $this->text('Versão nova')])->assertOk()
            ->assertJsonPath('updated_at', $changed->toJSON());
        $this->deleteJson($this->url('/draft'))->assertOk()->assertJsonPath('updated_at', $changed->toJSON());
        $this->get('/sitemap.xml')->assertSee('<lastmod>'.$changed->toAtomString().'</lastmod>', false);

        // A change the site shows (here the address) moves it.
        $this->patchJson($this->url(), ['slug' => 'quem-somos'])->assertOk();
        $this->assertTrue($this->page->fresh()->updated_at->gt($changed));
    }

    public function test_discarding_the_draft_puts_the_published_version_on_top_of_the_versions(): void
    {
        $this->patchJson($this->url(), ['blocks' => $this->text('Versão nova')])->assertOk();
        $this->deleteJson($this->url('/draft'))->assertOk();

        $latest = PageRevision::where('page_id', $this->page->id)->latest('id')->first();
        $this->assertSame('published', $latest->status);
        $this->assertSame('<p>Versão publicada</p>', $latest->blocks[0]['data']['body']);
    }

    public function test_a_save_from_an_editor_that_opened_an_older_version_is_refused(): void
    {
        $opened = $this->getJson($this->url())->assertOk()->json('edit_version');

        // Someone else saves first.
        $this->patchJson($this->url(), ['blocks' => $this->text('Do colega'), 'edit_version' => $opened])->assertOk()
            ->assertJsonPath('edit_version', $opened + 1);

        $this->patchJson($this->url(), ['blocks' => $this->text('Minha'), 'edit_version' => $opened])
            ->assertStatus(409)->assertJsonPath('message', fn (string $message) => str_contains($message, 'Outra pessoa gravou esta página'));
        $this->assertSame('<p>Do colega</p>', $this->page->fresh()->draft['blocks'][0]['data']['body']);

        // Without edit_version (other API clients), the last save wins, as before.
        $this->patchJson($this->url(), ['blocks' => $this->text('Minha')])->assertOk();
    }

    public function test_an_empty_text_saved_by_a_seeder_matches_the_empty_value_the_editor_sends_back(): void
    {
        $page = app(SavePage::class)($this->site, null, [
            'title' => 'Serviços', 'status' => 'published',
            'blocks' => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Olá', 'subtitle' => '']]],
        ], null);
        $url = "/api/admin/sites/{$this->site->id}/pages/{$page->id}";
        $sent = $this->getJson($url)->json();

        $this->patchJson($url, ['blocks' => $sent['blocks'], 'title' => $sent['title'], 'seo' => $sent['seo']])->assertOk()
            ->assertJsonPath('draft', null);
    }

    public function test_every_change_from_the_editor_checks_the_version_it_opened(): void
    {
        $opened = $this->getJson($this->url())->json('edit_version');
        $this->patchJson($this->url(), ['blocks' => $this->text('Do colega')])->assertOk();
        $revision = PageRevision::where('page_id', $this->page->id)->oldest('id')->first();

        // Unpublishing, discarding the draft and restoring a version would all throw the colleague's draft away.
        $this->patchJson($this->url(), ['status' => 'draft', 'edit_version' => $opened])->assertStatus(409);
        $this->deleteJson($this->url("/draft?edit_version=$opened"))->assertStatus(409);
        $this->postJson($this->url("/revisions/{$revision->id}/restore"), ['edit_version' => $opened])->assertStatus(409);

        $page = $this->page->fresh();
        $this->assertSame('published', $page->status);
        $this->assertSame('<p>Do colega</p>', $page->draft['blocks'][0]['data']['body']);

        // With the current version they go through.
        $this->deleteJson($this->url('/draft?edit_version='.$page->edit_version))->assertOk()->assertJsonPath('draft', null);
    }

    public function test_a_page_that_is_not_on_the_site_also_refuses_an_older_version(): void
    {
        $draft = app(SavePage::class)($this->site, null, ['title' => 'Por publicar'], null);
        $url = "/api/admin/sites/{$this->site->id}/pages/{$draft->id}";
        $opened = $this->getJson($url)->json('edit_version');

        $this->patchJson($url, ['title' => 'Do colega', 'edit_version' => $opened])->assertOk();
        $this->patchJson($url, ['title' => 'Meu', 'edit_version' => $opened])->assertStatus(409);
        $this->assertSame('Do colega', $draft->fresh()->title);
    }
}
