<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Jobs\SendWebhook;
use App\Models\Page;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class PageApiTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
    }

    private function url(string $suffix = ''): string
    {
        return "/api/admin/sites/{$this->site->id}/pages".$suffix;
    }

    private function actingAsRole(string $role): void
    {
        Sanctum::actingAs($this->member($this->site, $role));
    }

    private function savePage(array $input, ?Page $page = null): Page
    {
        return app(SavePage::class)($this->site, $page, $input, null);
    }

    public function test_an_editor_creates_a_page_with_blocks_and_a_path_built_from_its_parent(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $services = $this->savePage(['title' => 'Serviços']);

        $response = $this->postJson($this->url(), [
            'title' => 'Web Design',
            'parent_id' => $services->id,
            'blocks' => [['id' => 'abc', 'type' => 'hero', 'data' => ['title' => 'Sites à medida']]],
            'seo' => ['description' => 'Sites rápidos.'],
        ])->assertCreated();

        $response->assertJsonPath('path', '/servicos/web-design')
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('blocks.0.data.title', 'Sites à medida')
            ->assertJsonPath('seo.noindex', false)
            ->assertJsonPath('url', null);
        $this->assertStringContainsString('/preview/pagina/'.$response->json('id'), $response->json('preview_url'));
        $this->assertSame(1, Page::find($response->json('id'))->revisions()->count());
    }

    public function test_a_viewer_can_list_pages_but_not_change_them_and_outsiders_get_404(): void
    {
        $page = $this->savePage(['title' => 'Sobre']);

        $this->actingAsRole(Role::VIEWER);
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.0.path', '/sobre');
        $this->patchJson($this->url("/{$page->id}"), ['title' => 'Outro'])->assertForbidden();

        $other = $this->makeSite('other');
        Sanctum::actingAs($this->member($other, Role::OWNER));
        $this->getJson($this->url())->assertNotFound();
    }

    public function test_a_page_of_another_site_cannot_be_reached_through_this_site(): void
    {
        $other = $this->makeSite('other');
        $foreign = app(SavePage::class)($other, null, ['title' => 'Alheia'], null);

        $this->actingAsRole(Role::OWNER);
        $this->getJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->postJson($this->url(), ['title' => 'Filha', 'parent_id' => $foreign->id])->assertJsonValidationErrors('parent_id');
    }

    public function test_paths_must_be_free_and_not_reserved_and_the_home_page_has_an_empty_slug(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $this->savePage(['title' => 'Contactos']);

        $this->postJson($this->url(), ['title' => 'Contactos'])->assertJsonValidationErrors('slug');
        $this->postJson($this->url(), ['title' => 'Admin'])->assertJsonValidationErrors('slug');
        $this->postJson($this->url(), ['title' => 'Início', 'slug' => ''])->assertCreated()->assertJsonPath('path', '/');
    }

    public function test_a_page_with_sub_pages_cannot_become_the_home_page(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Serviços']);
        $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);

        $this->patchJson($this->url("/{$parent->id}"), ['slug' => ''])
            ->assertJsonValidationErrors(['slug' => 'Uma página com subpáginas não pode ser a página inicial.']);
        $this->assertSame('/servicos', $parent->fresh()->path);
    }

    public function test_making_a_page_the_home_page_gives_the_old_one_an_address_from_its_title(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $home = $this->savePage(['title' => 'Início', 'slug' => '', 'status' => 'published']);
        $about = $this->savePage(['title' => 'Sobre', 'status' => 'published']);
        $team = $this->savePage(['title' => 'Equipa', 'parent_id' => $about->id, 'status' => 'published']);

        $this->postJson($this->url("/{$team->id}/home"))->assertOk()
            ->assertJsonPath('path', '/')->assertJsonPath('slug', '')->assertJsonPath('parent_id', null);

        $this->assertSame('/inicio', $home->fresh()->path);
        $this->assertSame(0, $team->fresh()->sort_order);
        $this->assertGreaterThan(0, $about->fresh()->sort_order);
        $this->get('/')->assertOk()->assertSee('Equipa');
        $this->get('/inicio')->assertOk();
    }

    public function test_the_old_home_page_gets_the_first_free_address_that_is_not_reserved(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $home = $this->savePage(['title' => 'Sobre', 'slug' => '']);
        $this->savePage(['title' => 'Sobre nós', 'slug' => 'sobre']);
        $contacts = $this->savePage(['title' => 'Contactos']);

        $this->postJson($this->url("/{$contacts->id}/home"))->assertOk()->assertJsonPath('path', '/');
        $this->assertSame('/sobre-2', $home->fresh()->path);

        $contacts->update(['title' => 'Admin']);
        $this->postJson($this->url("/{$home->id}/home"))->assertOk();
        $this->assertSame('/admin-2', $contacts->fresh()->path);

        $home->update(['title' => str_repeat('a', 189).' fim']);
        $this->postJson($this->url("/{$contacts->id}/home"))->assertOk();
        $this->assertSame('/'.str_repeat('a', 189), $home->fresh()->path);
    }

    public function test_a_page_with_sub_pages_cannot_be_made_the_home_page_and_a_viewer_cannot_change_it(): void
    {
        $home = $this->savePage(['title' => 'Início', 'slug' => '']);
        $parent = $this->savePage(['title' => 'Serviços']);
        $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);

        $this->actingAsRole(Role::VIEWER);
        $this->postJson($this->url("/{$parent->id}/home"))->assertForbidden();

        $this->actingAsRole(Role::EDITOR);
        $this->postJson($this->url("/{$parent->id}/home"))->assertJsonValidationErrors('page');
        $this->assertSame('/', $home->fresh()->path);
        $this->assertSame('/servicos', $parent->fresh()->path);
    }

    public function test_renaming_a_slug_moves_the_sub_pages(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Serviços']);
        $child = $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);
        $grandchild = $this->savePage(['title' => 'Lojas', 'parent_id' => $child->id]);

        $this->patchJson($this->url("/{$parent->id}"), ['slug' => 'o-que-fazemos'])->assertOk();

        $this->assertSame('/o-que-fazemos/web', $child->fresh()->path);
        $this->assertSame('/o-que-fazemos/web/lojas', $grandchild->fresh()->path);
    }

    public function test_a_page_cannot_be_moved_inside_its_own_sub_page(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Serviços']);
        $child = $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);

        $this->patchJson($this->url("/{$parent->id}"), ['parent_id' => $child->id])->assertJsonValidationErrors('parent_id');
    }

    public function test_publishing_sets_the_date_and_sends_the_page_published_webhook_once(): void
    {
        Queue::fake();
        $webhook = $this->site->webhooks()->make(['name' => 'Site', 'url' => 'https://example.com/hook', 'events' => ['page.published']]);
        $webhook->secret = 'whsec_test';
        $webhook->save();
        $this->actingAsRole(Role::EDITOR);
        $page = $this->savePage(['title' => 'Sobre']);

        $this->patchJson($this->url("/{$page->id}"), ['status' => 'published'])->assertOk()->assertJsonPath('url', url('/sobre'));
        $this->patchJson($this->url("/{$page->id}"), ['title' => 'Sobre nós'])->assertOk();

        $this->assertNotNull($page->fresh()->published_at);
        Queue::assertPushed(SendWebhook::class, 1);
    }

    public function test_restoring_a_revision_brings_back_its_blocks_as_a_new_revision(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $page = $this->savePage(['title' => 'Sobre', 'blocks' => [['type' => 'text', 'data' => ['body' => '<p>v1</p>']]]]);
        $this->savePage(['blocks' => [['type' => 'text', 'data' => ['body' => '<p>v2</p>']]]], $page);
        $first = $page->revisions()->reorder()->oldest('id')->first();

        $this->postJson($this->url("/{$page->id}/revisions/{$first->id}/restore"))
            ->assertOk()->assertJsonPath('blocks.0.data.body', '<p>v1</p>');

        $this->getJson($this->url("/{$page->id}/revisions"))->assertOk()->assertJsonCount(3);
    }

    public function test_duplicating_makes_a_draft_copy_with_a_free_slug_and_new_block_ids(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $page = $this->savePage(['title' => 'Sobre', 'status' => 'published', 'blocks' => [['id' => 'one', 'type' => 'text', 'data' => ['body' => '<p>x</p>']]]]);

        $this->postJson($this->url("/{$page->id}/duplicate"))->assertCreated()
            ->assertJsonPath('title', 'Sobre (cópia)')->assertJsonPath('path', '/sobre-copia')->assertJsonPath('status', 'draft');
        $second = $this->postJson($this->url("/{$page->id}/duplicate"))->assertCreated()->assertJsonPath('path', '/sobre-copia-2');

        $this->assertNotSame('one', $second->json('blocks.0.id'));
    }

    public function test_reordering_moves_pages_and_rebuilds_paths_and_refuses_loops(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $a = $this->savePage(['title' => 'A']);
        $b = $this->savePage(['title' => 'B']);
        $c = $this->savePage(['title' => 'C', 'parent_id' => $a->id]);

        $this->postJson($this->url('/reorder'), ['items' => [
            ['id' => $a->id, 'parent_id' => $b->id, 'sort_order' => 0],
            ['id' => $b->id, 'parent_id' => null, 'sort_order' => 0],
        ]])->assertOk();

        $this->assertSame('/b/a', $a->fresh()->path);
        $this->assertSame('/b/a/c', $c->fresh()->path);

        $this->postJson($this->url('/reorder'), ['items' => [
            ['id' => $b->id, 'parent_id' => $c->id, 'sort_order' => 0],
        ]])->assertJsonValidationErrors('items');
    }

    public function test_reordering_refuses_to_move_a_page_to_a_reserved_address(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Serviços']);
        $admin = $this->savePage(['title' => 'Admin', 'parent_id' => $parent->id]);

        $this->postJson($this->url('/reorder'), ['items' => [
            ['id' => $admin->id, 'parent_id' => null, 'sort_order' => 0],
        ]])->assertJsonValidationErrors('items');

        $this->assertSame('/servicos/admin', $admin->fresh()->path);
    }

    public function test_a_page_with_sub_pages_cannot_be_deleted_and_a_deleted_path_can_be_reused(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $parent = $this->savePage(['title' => 'Serviços']);
        $child = $this->savePage(['title' => 'Web', 'parent_id' => $parent->id]);

        $this->deleteJson($this->url("/{$parent->id}"))->assertJsonValidationErrors('page');
        $this->deleteJson($this->url("/{$child->id}"))->assertNoContent();

        $this->postJson($this->url(), ['title' => 'Web', 'parent_id' => $parent->id])->assertCreated()->assertJsonPath('path', '/servicos/web');
    }

    public function test_a_page_built_in_the_editor_goes_live_everywhere_and_leaves_everywhere_when_unpublished(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $this->savePage(['title' => 'Início', 'slug' => '', 'status' => 'published']);
        [, $key] = $this->makeKey($this->site);
        $hero = fn (string $title) => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => $title]]];

        $page = $this->postJson($this->url(), ['title' => 'Serviços', 'blocks' => $hero('Sites que trabalham')])->assertCreated();
        $this->postJson("/api/admin/sites/{$this->site->id}/preview/render", ['page' => ['blocks' => $hero('Ainda por gravar')]])
            ->assertOk()->assertJsonPath('html', fn (string $html) => str_contains($html, 'Ainda por gravar'));
        $this->get($page->json('preview_url'))->assertOk()->assertSee('Sites que trabalham');
        $this->postJson("/api/admin/sites/{$this->site->id}/menus", ['handle' => 'topo', 'name' => 'Topo', 'items' => [
            ['id' => 'a', 'parent_id' => null, 'label' => 'Os nossos serviços', 'type' => 'page', 'page_id' => $page->json('id')],
        ]])->assertCreated();

        $this->assertPageIsNotOnTheSite($key);

        $this->patchJson($this->url('/'.$page->json('id')), ['status' => 'published'])->assertOk()->assertJsonPath('url', url('/servicos'));

        $this->get('/servicos')->assertOk()->assertSee('Sites que trabalham')->assertDontSee('Ainda por gravar');
        $this->get('/')->assertOk()->assertSee('Os nossos serviços');
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.url('/servicos').'</loc>', false);
        $this->withToken($key)->getJson('/api/v1/pages?path=/servicos')->assertOk()->assertJsonPath('data.blocks.0.data.title', 'Sites que trabalham');
        $this->withToken($key)->getJson('/api/v1/pages')->assertOk()->assertJsonPath('data.*.path', ['/', '/servicos']);
        $this->withToken($key)->getJson('/api/v1/menus/topo')->assertOk()->assertJsonPath('data.items.0.page.path', '/servicos');

        $this->patchJson($this->url('/'.$page->json('id')), ['status' => 'draft'])->assertOk()->assertJsonPath('url', null);

        $this->assertPageIsNotOnTheSite($key);
    }

    public function test_a_scheduled_page_goes_live_on_its_date_and_the_scheduler_announces_it_once(): void
    {
        Queue::fake();
        $webhook = $this->site->webhooks()->make(['name' => 'Site', 'url' => 'https://example.com/hook', 'events' => ['page.published']]);
        $webhook->secret = 'whsec_test';
        $webhook->save();
        $this->actingAsRole(Role::EDITOR);

        $this->postJson($this->url(), ['title' => 'Natal', 'status' => 'published', 'published_at' => now()->addDay()->toIso8601String()])
            ->assertCreated()->assertJsonPath('url', null);
        $this->artisan('cms:publish-scheduled')->assertSuccessful();

        $this->get('/natal')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee(url('/natal'));
        Queue::assertNothingPushed();

        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->get('/natal')->assertOk();
        $this->get('/sitemap.xml')->assertSee('<loc>'.url('/natal').'</loc>', false);

        $this->artisan('cms:publish-scheduled')->assertSuccessful();
        $this->artisan('cms:publish-scheduled')->assertSuccessful();
        Queue::assertPushed(SendWebhook::class, 1);
    }

    public function test_restoring_an_older_version_of_a_live_page_waits_in_the_draft_until_it_is_published(): void
    {
        $this->actingAsRole(Role::EDITOR);
        $text = fn (string $body) => [['id' => 't1', 'type' => 'text', 'data' => ['body' => "<p>$body</p>"]]];
        $id = $this->postJson($this->url(), ['title' => 'Sobre', 'status' => 'published', 'blocks' => $text('Primeira versão')])
            ->assertCreated()->json('id');
        $this->patchJson($this->url("/$id"), ['blocks' => $text('Segunda versão'), 'status' => 'published'])->assertOk();
        $this->get('/sobre')->assertSee('Segunda versão');

        $first = collect($this->getJson($this->url("/$id/revisions"))->assertOk()->json())
            ->firstWhere(fn (array $revision) => $revision['blocks'][0]['data']['body'] === '<p>Primeira versão</p>');
        $this->postJson($this->url("/$id/revisions/{$first['id']}/restore"))->assertOk()
            ->assertJsonPath('status', 'published')
            ->assertJsonPath('draft.blocks.0.data.body', '<p>Primeira versão</p>');
        $this->get('/sobre')->assertOk()->assertSee('Segunda versão');

        $this->patchJson($this->url("/$id"), ['status' => 'published'])->assertOk()->assertJsonPath('draft', null);
        $this->get('/sobre')->assertOk()->assertSee('Primeira versão')->assertDontSee('Segunda versão');
    }

    /** "/servicos" is not on the public site, in its menu, in the sitemap or in the public API. */
    private function assertPageIsNotOnTheSite(string $key): void
    {
        $this->get('/servicos')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('Os nossos serviços');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee(url('/servicos'));
        $this->withToken($key)->getJson('/api/v1/pages?path=/servicos')->assertNotFound();
        $this->withToken($key)->getJson('/api/v1/pages')->assertOk()->assertJsonPath('data.*.path', ['/']);
        $this->withToken($key)->getJson('/api/v1/menus/topo')->assertOk()->assertJsonCount(0, 'data.items');
    }
}
