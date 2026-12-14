<?php

namespace Tests\Feature;

use App\Blocks\BlockRegistry;
use App\Models\ApiKey;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use App\Support\Appearance;
use App\Support\SiteContent;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The demo a client is shown after "composer run demo" or "cms:novo-cliente --seed". */
class DemoContentTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->site = Site::sole();
    }

    public function test_the_published_pages_use_every_block_and_there_is_a_draft_and_a_scheduled_page(): void
    {
        $published = $this->site->pages()->published()->get();

        $this->assertEqualsCanonicalizing(
            ['/', '/servicos', '/servicos/sites', '/trabalhos', '/sobre', '/contactos'],
            $published->pluck('path')->all(),
        );
        $this->assertEqualsCanonicalizing(
            app(BlockRegistry::class)->types(),
            $published->flatMap(fn (Page $page) => array_column($page->blocks, 'type'))->unique()->values()->all(),
        );
        $this->assertSame('draft', $this->site->pages()->firstWhere('path', '/recrutamento')->status);
        $scheduled = $this->site->pages()->firstWhere('path', '/servicos/formacao');
        $this->assertSame('published', $scheduled->status);
        $this->assertTrue($scheduled->published_at->isFuture());
    }

    public function test_the_header_menu_has_a_submenu_and_the_footer_menu_an_external_link(): void
    {
        $header = $this->site->menus()->firstWhere('handle', 'topo');
        $services = $header->items()->firstWhere('label', 'Serviços');

        $this->assertSame(['Sites e lojas online', 'Formação'], $services->children()->pluck('label')->all());
        $this->assertTrue($this->site->menus()->firstWhere('handle', 'rodape')->items()
            ->where('type', 'url')->where('url', 'like', 'https://%')->where('open_in_new_tab', true)->exists());
    }

    public function test_the_settings_are_filled_with_web_addresses_and_a_share_image(): void
    {
        $settings = $this->site->settings;

        foreach (['tagline', 'email', 'phone', 'address', 'opening_hours', 'seo_title_suffix', 'seo_description'] as $handle) {
            $this->assertNotEmpty($settings[$handle], "The setting $handle is empty");
        }
        foreach (['map_url', 'instagram', 'facebook', 'linkedin'] as $handle) {
            $this->assertStringStartsWith('https://', $settings[$handle]);
        }
        $this->assertStringEndsWith('.example', $settings['email']);
        $this->assertTrue($this->site->media()->whereKey($settings['seo_image'])->exists());
    }

    public function test_the_header_is_the_classic_one_without_a_button_and_the_footer_has_columns_and_a_call_to_action(): void
    {
        $appearance = Appearance::from(app(SiteContent::class)->settings($this->site));

        $this->assertSame(
            ['layout' => 'classico', 'sticky' => true, 'transparent' => true, 'button' => null],
            Arr::only($appearance['header'], ['layout', 'sticky', 'transparent', 'button']),
        );
        $this->assertSame('colunas', $appearance['footer']['layout']);
        $this->assertSame([
            'title' => 'Tem um projeto em mente?',
            'text' => 'Conte-nos a ideia num email curto. Respondemos em dois dias úteis.',
            'button' => ['label' => 'Pedir orçamento', 'url' => '/contactos'],
        ], $appearance['footer']['cta']);
    }

    public function test_a_visitor_can_go_through_every_published_page_and_the_sitemap(): void
    {
        $published = $this->site->pages()->published()->get();
        $cover = Media::find($this->site->pages()->firstWhere('path', '/')->blocks[0]['data']['slides'][0]['image']);

        foreach ($published as $page) {
            $this->get($page->path)->assertOk()
                ->assertViewIs('site.default')
                ->assertSee('href="'.url('/servicos/sites').'"', false)
                ->assertDontSee(url('/servicos/formacao'))
                ->assertSee('ola@oficinanorte.example');
        }
        $this->get('/')->assertSee($cover->url())->assertSee('Encomendas de pão feitas na véspera');
        $this->get('/trabalhos')->assertSee('Identidade para um festival de música à beira-rio');
        $this->get('/contactos')->assertSee('action="'.route('forms.contact').'"', false);
        $this->get('/recrutamento')->assertNotFound();
        $this->get('/servicos/formacao')->assertNotFound();

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        foreach ($published as $page) {
            $this->assertStringContainsString('<loc>'.url($page->path).'</loc>', $sitemap);
        }
        $this->assertSame($published->count(), substr_count($sitemap, '<loc>'));
    }

    public function test_an_api_client_reads_the_home_page_and_the_header_menu(): void
    {
        [, $key] = ApiKey::generate($this->site, 'Teste', ['read']);

        // Encoded like real clients send it: the test client would cut a bare trailing "/" from the URL.
        $this->withToken($key)->getJson('/api/v1/pages?'.http_build_query(['path' => '/']))->assertOk()
            ->assertJsonPath('data.title', 'Início')
            ->assertJsonPath('data.blocks.0.type', 'slideshow')
            ->assertJsonCount(3, 'data.blocks.0.data.slides')
            ->assertJsonPath('data.blocks.0.data.slides.0.title', 'Marcas e sites para negócios que fazem as coisas bem')
            ->assertJsonPath('data.blocks.0.data.slides.0.button2_url', '/contactos')
            ->assertJsonPath('data.blocks.0.data.slides.0.image.mime_type', 'image/png');

        $this->withToken($key)->getJson('/api/v1/menus/topo')->assertOk()
            ->assertJsonPath('data.items.0.label', 'Serviços')
            ->assertJsonPath('data.items.0.children.0.url', url('/servicos/sites'))
            ->assertJsonCount(1, 'data.items.0.children')
            ->assertJsonCount(4, 'data.items');
    }

    public function test_the_images_are_png_files_of_the_media_library_on_the_configured_disk(): void
    {
        $media = $this->site->media()->get();

        $this->assertCount(11, $media);
        foreach ($media as $image) {
            /** @var Media $image */
            $this->assertSame('public', $image->disk);
            $size = getimagesizefromstring(Storage::disk('public')->get($image->path));
            $this->assertSame([$image->width, $image->height, 'image/png'], [$size[0], $size[1], $size['mime']], $image->filename);
            $this->assertSame(strlen(Storage::disk('public')->get($image->path)), $image->size);
        }
    }
}
