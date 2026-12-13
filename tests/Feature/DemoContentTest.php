<?php

namespace Tests\Feature;

use App\Blocks\BlockRegistry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
