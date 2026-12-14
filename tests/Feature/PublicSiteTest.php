<?php

namespace Tests\Feature;

use App\Actions\SaveMenu;
use App\Actions\SavePage;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_until_the_home_page_is_published_the_root_shows_a_notice_search_engines_leave_out(): void
    {
        $this->page(['title' => 'Início', 'slug' => '', 'blocks' => [['type' => 'text', 'data' => ['body' => '<p>Bem-vindos</p>']]]]);

        $this->get('/')->assertOk()
            ->assertViewIs('no-home-page')
            ->assertSee('Este site ainda não tem página inicial.')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertDontSee('Bem-vindos');

        $this->site->pages()->sole()->update(['status' => 'published', 'published_at' => now()]);

        $this->get('/')->assertOk()->assertViewIs('site.default')->assertSee('Bem-vindos')->assertHeaderMissing('X-Robots-Tag');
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

    public function test_a_stored_appearance_link_that_is_not_safe_is_never_shown(): void
    {
        $this->site->update(['settings' => [
            'header_button' => true, 'header_button_label' => 'Pedir orçamento', 'header_button_url' => 'javascript:alert(document.cookie)',
            'announcement' => true, 'announcement_text' => 'Aviso', 'announcement_link_label' => 'Saber mais', 'announcement_url' => '/servicos',
            'footer_layout' => 'grande', 'footer_cta_title' => 'Tem um projeto em mente?', 'footer_cta_button_label' => 'Escrever', 'footer_cta_button_url' => 'data:text/html,x',
        ]]);
        $this->page(['title' => 'Início', 'slug' => '', 'status' => 'published']);
        [, $key] = $this->makeKey($this->site);

        $this->get('/')->assertOk()
            ->assertDontSee('javascript:', false)
            ->assertDontSee('data:text', false)
            ->assertSee('href="/servicos"', false);
        $this->withToken($key)->getJson('/api/v1/settings')->assertOk()
            ->assertJsonPath('data.header_button_url', null)
            ->assertJsonPath('data.footer_cta_button_url', null)
            ->assertJsonPath('data.announcement_url', '/servicos');
    }

    private function media(string $filename, ?string $alt = null): Media
    {
        $media = new Media(['alt' => $alt]);
        $media->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => "sites/{$this->site->id}/$filename",
            'filename' => $filename, 'mime_type' => 'image/jpeg', 'size' => 10, 'width' => 1200, 'height' => 630,
        ])->save();

        return $media;
    }

    public function test_the_share_image_of_the_page_comes_before_the_one_in_the_settings(): void
    {
        Storage::fake('public');
        $team = $this->media('equipa.jpg', 'A equipa na oficina');
        $default = $this->media('partilha.jpg');
        $this->site->update(['settings' => ['seo_image' => $default->id]]);
        $this->page(['title' => 'Sobre', 'status' => 'published', 'seo' => ['image' => $team->id]]);
        $this->page(['title' => 'Equipa', 'status' => 'published']);

        $this->get('/sobre')->assertOk()
            ->assertSee('<meta property="og:image" content="'.e($team->url()).'">', false)
            ->assertSee('<meta property="og:image:alt" content="A equipa na oficina">', false)
            ->assertDontSee($default->url(), false);
        $this->get('/equipa')->assertOk()
            ->assertSee('<meta property="og:image" content="'.e($default->url()).'">', false)
            ->assertDontSee('og:image:alt', false);

        $team->delete();
        $this->get('/sobre')->assertSee('<meta property="og:image" content="'.e($default->url()).'">', false);
    }

    public function test_valid_color_settings_become_css_variables_and_nothing_else_reaches_the_style(): void
    {
        $this->page(['title' => 'Início', 'slug' => '', 'status' => 'published']);

        $this->get('/')->assertOk()->assertDontSee('<style>:root', false);

        $this->site->update(['settings' => ['color_primary' => '#1A2B3C', 'color_accent' => '#fff;}</style><script>alert(1)</script>']]);
        $this->get('/')->assertOk()
            ->assertSee('<style>:root { --color-ink: #1a2b3c; }</style>', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->site->update(['settings' => ['color_primary' => "#1a2b3c\n", 'color_accent' => '#c2410c']]);
        $this->get('/')->assertOk()->assertSee('<style>:root { --color-accent: #c2410c; }</style>', false);
    }

    public function test_the_footer_shows_the_opening_hours_and_the_map_link(): void
    {
        $this->site->update(['settings' => ['opening_hours' => "Segunda a sexta, 9h às 18h\nSábado, 10h às 13h", 'map_url' => 'https://maps.example/oficina']]);
        $this->page(['title' => 'Início', 'slug' => '', 'status' => 'published']);

        $this->get('/')->assertOk()
            ->assertSee("Segunda a sexta, 9h às 18h\nSábado, 10h às 13h")
            ->assertSee('href="https://maps.example/oficina"', false)
            ->assertSee('target="_blank" rel="noopener">Ver no mapa<span class="sr-only"> (abre noutra janela)</span></a>', false);
    }

    public function test_the_main_menu_marks_the_current_page_and_gives_sub_menus_a_button(): void
    {
        $services = $this->page(['title' => 'Serviços', 'status' => 'published']);
        $web = $this->page(['title' => 'Web', 'parent_id' => $services->id, 'status' => 'published']);
        app(SaveMenu::class)($this->site, null, ['handle' => 'topo', 'name' => 'Topo', 'items' => [
            ['id' => 'a', 'parent_id' => null, 'label' => 'Serviços', 'type' => 'page', 'page_id' => $services->id],
            ['id' => 'b', 'parent_id' => 'a', 'label' => 'Sites', 'type' => 'page', 'page_id' => $web->id],
        ]]);

        $response = $this->get('/servicos/web')->assertOk()
            ->assertSee('aria-controls="menu-principal"', false)
            ->assertSee('<span class="sr-only">Submenu de Serviços</span>', false);

        $this->assertSame(1, substr_count($response->getContent(), 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#href="'.preg_quote(url('/servicos/web'), '#').'"[^>]*aria-current="page"#', $response->getContent());
    }

    public function test_unknown_api_paths_still_answer_with_json(): void
    {
        $this->getJson('/api/nao-existe')->assertNotFound()->assertJsonStructure(['message']);
    }
}
