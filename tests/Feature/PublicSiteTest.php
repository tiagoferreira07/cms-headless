<?php

namespace Tests\Feature;

use App\Actions\SaveMenu;
use App\Actions\SavePage;
use App\Models\Page;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class PublicSiteTest extends TestCase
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

    public function test_a_published_page_is_shown_at_its_path_with_its_blocks_and_menus(): void
    {
        $services = $this->page(['title' => 'Serviços', 'status' => 'published']);
        $this->page(['title' => 'Web', 'parent_id' => $services->id, 'status' => 'published', 'seo' => ['description' => 'Sites à medida.'],
            'blocks' => [['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Sites que trabalham']]]]);
        $draft = $this->page(['title' => 'Rascunho']);
        app(SaveMenu::class)($this->site, null, ['handle' => 'topo', 'name' => 'Topo', 'items' => [
            ['id' => 'a', 'parent_id' => null, 'label' => 'Os serviços', 'type' => 'page', 'page_id' => $services->id],
            ['id' => 'b', 'parent_id' => null, 'label' => 'Página escondida', 'type' => 'page', 'page_id' => $draft->id],
        ]]);

        $this->get('/servicos/web/')->assertOk()
            ->assertSee('Sites que trabalham')
            ->assertSee('<meta name="description" content="Sites à medida.">', false)
            ->assertSee('data-cms-blocks', false)
            ->assertSee('Os serviços')
            ->assertDontSee('Página escondida');
    }

    public function test_drafts_scheduled_and_unknown_paths_give_404(): void
    {
        $this->page(['title' => 'Rascunho']);
        $this->page(['title' => 'Agendada', 'status' => 'published', 'published_at' => now()->addDay()->toIso8601String()]);

        $this->get('/rascunho')->assertNotFound();
        $this->get('/agendada')->assertNotFound();
        $this->get('/nao-existe')->assertNotFound();
    }

    public function test_the_home_page_replaces_the_demo_once_it_is_published(): void
    {
        $this->get('/')->assertOk()->assertViewIs('demo');

        $this->page(['title' => 'Início', 'slug' => '', 'status' => 'published',
            'blocks' => [['type' => 'text', 'data' => ['body' => '<p>Bem-vindos</p>']]]]);

        $this->get('/')->assertOk()->assertViewIs('site.default')->assertSee('Bem-vindos');
    }

    public function test_a_stored_social_link_that_is_not_a_web_address_is_never_shown(): void
    {
        $this->site->update(['settings' => ['instagram' => 'javascript:alert(document.cookie)', 'facebook' => 'https://facebook.com/oficina']]);
        $this->page(['title' => 'Início', 'slug' => '', 'status' => 'published']);
        [, $key] = $this->makeKey($this->site);

        $this->get('/')->assertOk()
            ->assertDontSee('javascript:', false)
            ->assertSee('href="https://facebook.com/oficina"', false);
        $this->withToken($key)->getJson('/api/v1/settings')->assertOk()
            ->assertJsonPath('data.instagram', null)
            ->assertJsonPath('data.facebook', 'https://facebook.com/oficina');
    }

    public function test_unknown_api_paths_still_answer_with_json(): void
    {
        $this->getJson('/api/nao-existe')->assertNotFound()->assertJsonStructure(['message']);
    }
}
