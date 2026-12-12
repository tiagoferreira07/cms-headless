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
}
