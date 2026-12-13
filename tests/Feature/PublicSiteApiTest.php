<?php

namespace Tests\Feature;

use App\Actions\SaveMenu;
use App\Actions\SavePage;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class PublicSiteApiTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
    }

    private function page(array $input): Page
    {
        return app(SavePage::class)($this->site, null, $input, null);
    }

    private function media(): Media
    {
        $media = new Media(['alt' => 'Equipa']);
        $media->forceFill(['site_id' => $this->site->id, 'disk' => 'public', 'path' => 'media/e.jpg', 'filename' => 'e.jpg',
            'mime_type' => 'image/jpeg', 'size' => 10, 'width' => 10, 'height' => 10])->save();

        return $media;
    }

    public function test_a_page_by_path_comes_with_blocks_and_seo_media_as_objects(): void
    {
        $media = $this->media();
        $this->page(['title' => 'Sobre', 'status' => 'published', 'seo' => ['image' => $media->id],
            'blocks' => [
                ['id' => 'h', 'type' => 'hero', 'data' => ['title' => 'Olá', 'image' => $media->id]],
                ['id' => 'x', 'type' => 'text', 'data' => ['body' => '<p>escondido</p>'], 'hidden' => true],
            ]]);
        [, $key] = $this->makeKey($this->site);

        $this->withToken($key)->getJson('/api/v1/pages?path=sobre')->assertOk()
            ->assertJsonPath('data.path', '/sobre')
            ->assertJsonPath('data.seo.image.alt', 'Equipa')
            ->assertJsonPath('data.blocks.0.data.image.url', $media->url())
            ->assertJsonCount(1, 'data.blocks');
    }

    public function test_drafts_need_a_preview_key_and_are_left_out_of_the_list(): void
    {
        $this->page(['title' => 'Publicada', 'status' => 'published']);
        $this->page(['title' => 'Rascunho']);
        [, $read] = $this->makeKey($this->site);
        [, $preview] = $this->makeKey($this->site, ['read', 'preview']);

        $this->withToken($read)->getJson('/api/v1/pages')->assertOk()->assertJsonPath('data.*.path', ['/publicada']);
        $this->withToken($read)->getJson('/api/v1/pages?path=/rascunho&preview=1')->assertNotFound();
        $this->withToken($preview)->getJson('/api/v1/pages?path=/rascunho&preview=1')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_menus_come_as_trees_without_links_to_hidden_pages(): void
    {
        $page = $this->page(['title' => 'Serviços', 'status' => 'published']);
        $draft = $this->page(['title' => 'Rascunho']);
        app(SaveMenu::class)($this->site, null, ['handle' => 'topo', 'name' => 'Topo', 'items' => [
            ['id' => 'a', 'parent_id' => null, 'label' => 'Serviços', 'type' => 'page', 'page_id' => $page->id],
            ['id' => 'b', 'parent_id' => 'a', 'label' => 'Blog', 'type' => 'url', 'url' => 'https://blog.example.com'],
            ['id' => 'c', 'parent_id' => null, 'label' => 'Escondida', 'type' => 'page', 'page_id' => $draft->id],
        ]]);
        [, $key] = $this->makeKey($this->site);

        $this->withToken($key)->getJson('/api/v1/menus/topo')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.page.path', '/servicos')
            ->assertJsonPath('data.items.0.children.0.url', 'https://blog.example.com');
        $this->withToken($key)->getJson('/api/v1/menus/rodape')->assertNotFound();
    }

    public function test_settings_and_pages_of_another_site_are_never_returned(): void
    {
        $other = $this->makeSite('other');
        $other->update(['settings' => ['email' => 'outro@example.test']]);
        app(SavePage::class)($other, null, ['title' => 'Alheia', 'status' => 'published'], null);
        $this->site->update(['settings' => ['email' => 'ola@example.test']]);
        [, $key] = $this->makeKey($this->site);

        $this->withToken($key)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.email', 'ola@example.test');
        $this->withToken($key)->getJson('/api/v1/pages?path=/alheia')->assertNotFound();
    }
}
