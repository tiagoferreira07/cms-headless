<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Models\Page;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class PagePreviewTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
        $this->page = app(SavePage::class)($this->site, null, [
            'title' => 'Sobre',
            'blocks' => [['id' => 'hero1', 'type' => 'hero', 'data' => ['title' => 'Texto gravado']]],
        ], null);
    }

    public function test_the_signed_preview_link_draws_the_draft_page_with_the_site_layout(): void
    {
        $url = URL::temporarySignedRoute('preview.page', now()->addMinutes(30), ['page' => $this->page->id]);

        $this->get($url)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('data-cms-blocks', false)
            ->assertSee('data-block-id="hero1"', false)
            ->assertSee('Texto gravado');
    }

    public function test_the_preview_refuses_an_unsigned_tampered_or_expired_link(): void
    {
        $other = app(SavePage::class)($this->site, null, ['title' => 'Outra'], null);
        $url = URL::temporarySignedRoute('preview.page', now()->addMinutes(30), ['page' => $this->page->id]);

        $this->get("/preview/pagina/{$this->page->id}")->assertForbidden();
        $this->get(str_replace($this->page->id, $other->id, $url))->assertForbidden();

        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_rendering_a_draft_returns_the_blocks_html_without_saving(): void
    {
        Sanctum::actingAs($this->member($this->site, Role::EDITOR));

        $this->postJson("/api/admin/sites/{$this->site->id}/preview/render", ['page' => [
            'title' => 'Sobre',
            'blocks' => [['id' => 'hero1', 'type' => 'hero', 'data' => ['title' => 'Texto por gravar']]],
        ]])->assertOk()
            ->assertJsonPath('html', fn (string $html) => str_contains($html, 'data-block-id="hero1"') && str_contains($html, 'Texto por gravar'));

        $this->assertSame('Texto gravado', $this->page->fresh()->blocks[0]['data']['title']);
    }

    public function test_rendering_a_draft_needs_edit_rights_and_valid_blocks(): void
    {
        $url = "/api/admin/sites/{$this->site->id}/preview/render";

        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
        $this->postJson($url, ['page' => ['blocks' => [['type' => 'hero', 'data' => []]]]])
            ->assertJsonValidationErrors('blocks.0.data.title');
        $this->postJson($url, ['page' => ['blocks' => 'x']])->assertJsonValidationErrors('page.blocks');

        Sanctum::actingAs($this->member($this->site, Role::VIEWER));
        $this->postJson($url, ['page' => ['blocks' => []]])->assertForbidden();
    }
}
