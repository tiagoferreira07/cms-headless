<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Models\Media;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * What the block views (resources/views/blocks) draw on the public site beyond the saved texts, which
 * BlockComponentsTest already covers: the Slideshow as an accessible carousel, and the details of each entry
 * in the collection list.
 */
class SiteBlockViewsTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
    }

    public function test_a_slideshow_is_a_carousel_with_numbered_slides_and_controls_that_stay_hidden_without_javascript(): void
    {
        $html = $this->homeWith('slideshow', ['slides' => [
            ['title' => 'Marcas e sites para negócios'],
            ['title' => 'Rótulos para uma quinta do Douro'],
            ['title' => 'Reservas em três toques'],
        ]]);

        $this->assertStringContainsString('aria-roledescription="carousel"', $html);
        $this->assertStringContainsString('<div class="slideshow-controls" data-slideshow-controls hidden>', $html);
        $this->assertMatchesRegularExpression('#aria-label="1 de 3" data-slide data-current>.*Marcas e sites para negócios.*aria-label="2 de 3" data-slide>.*aria-label="3 de 3" data-slide>#s', $html);
        $this->assertStringContainsString('aria-label="Ver o slide 2: Rótulos para uma quinta do Douro"', $html);
        $this->assertStringContainsString('aria-label="Slide anterior"', $html);
        $this->assertStringContainsString('aria-label="Slide seguinte"', $html);
        $this->assertStringContainsString('01 / 03', $html);
        $this->assertSame(1, substr_count($html, 'data-current'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_a_slideshow_that_moves_on_its_own_gets_its_interval_and_a_pause_button_and_a_still_one_gets_neither(): void
    {
        $slides = [['title' => 'Primeiro'], ['title' => 'Segundo']];

        $moving = $this->homeWith('slideshow', ['slides' => $slides, 'autoplay' => true, 'interval' => 8, 'overlay' => 50, 'height' => 'grande']);
        $still = $this->homeWith('slideshow', ['slides' => $slides]);

        $this->assertStringContainsString('data-height="grande" data-interval="8" data-autoplay style="--overlay: 0.5; --interval: 8s"', $moving);
        $this->assertStringContainsString('aria-label="Pausar o slideshow" data-label-pause="Pausar o slideshow" data-label-play="Continuar o slideshow" data-slideshow-toggle', $moving);
        $this->assertStringContainsString('data-height="ecra-inteiro" data-interval="6" style="--overlay: 0.3; --interval: 6s"', $still);
        $this->assertStringNotContainsString('data-autoplay', $still);
        $this->assertStringNotContainsString('data-slideshow-toggle', $still);
    }

    public function test_a_video_slide_plays_its_video_muted_in_a_loop_with_the_image_as_its_cover(): void
    {
        $cover = $this->media('estudio.jpg', 'image/jpeg');
        $video = $this->media('estudio.webm', 'video/webm');

        $html = $this->homeWith('slideshow', ['slides' => [['kind' => 'vídeo', 'title' => 'O estúdio por dentro', 'image' => $cover->id, 'video' => $video->id]]]);

        $this->assertStringContainsString('<video muted loop playsinline preload="metadata" poster="'.e($cover->url()).'"', $html);
        $this->assertStringContainsString('<source src="'.e($video->url()).'" type="video/webm">', $html);
        $this->assertStringContainsString('aria-label="Pausar o vídeo"', $html);
        $this->assertStringNotContainsString('<img src="'.e($cover->url()).'"', $html);
    }

    public function test_a_video_slide_without_a_video_shows_its_image(): void
    {
        $cover = $this->media('estudio.jpg', 'image/jpeg');

        $html = $this->homeWith('slideshow', ['slides' => [['kind' => 'vídeo', 'title' => 'O estúdio por dentro', 'image' => $cover->id]]]);

        $this->assertStringContainsString('<img src="'.e($cover->url()).'"', $html);
        $this->assertStringNotContainsString('<video', $html);
        $this->assertStringNotContainsString('data-slideshow-controls', $html);
    }

    public function test_the_first_slide_image_loads_first_the_others_wait_and_a_phone_gets_its_portrait_image(): void
    {
        $first = $this->media('estudio.jpg', 'image/jpeg');
        $portrait = $this->media('estudio-ao-alto.jpg', 'image/jpeg');
        $second = $this->media('quinta.jpg', 'image/jpeg');

        $html = $this->homeWith('slideshow', ['slides' => [
            ['title' => 'Primeiro', 'image' => $first->id, 'image_mobile' => $portrait->id],
            ['title' => 'Segundo', 'image' => $second->id],
        ]]);

        $this->assertStringContainsString('<source media="(max-width: 767px)" srcset="'.e($portrait->url()).'"', $html);
        $this->assertMatchesRegularExpression('#<img src="'.preg_quote(e($first->url()), '#').'"[^>]* fetchpriority="high">#', $html);
        $this->assertMatchesRegularExpression('#<img src="'.preg_quote(e($second->url()), '#').'"[^>]* loading="lazy" decoding="async">#', $html);
    }

    public function test_the_collection_list_shows_the_category_and_year_of_each_entry_over_its_title(): void
    {
        $projects = $this->makeCollection($this->site, 'projetos');
        $this->makeEntry($projects, ['title' => 'Rótulos para uma quinta do Douro', 'category' => 'web', 'year' => 2025]);
        $this->makeEntry($projects, ['title' => 'Uma mercearia de bairro'], extra: ['published_at' => now()->subDay()]);

        $html = $this->homeWith('collection-list', ['collection' => 'projetos', 'layout' => 'grelha']);

        $this->assertMatchesRegularExpression('#>web · 2025</p>\s*<h3[^>]*>Rótulos para uma quinta do Douro</h3>#', $html);
        $this->assertMatchesRegularExpression('#<div class="contents">\s*<h3[^>]*>Uma mercearia de bairro</h3>#', $html);
    }

    /**
     * The HTML of / for a published home page holding one block of $type, with the runs of spaces that Blade
     * leaves around optional attributes squeezed to one (and none before the end of a tag).
     */
    private function homeWith(string $type, array $data): string
    {
        $this->site->pages()->forceDelete();
        app(SavePage::class)($this->site, null, ['title' => 'Início', 'slug' => '', 'status' => 'published',
            'blocks' => [['id' => 'b1', 'type' => $type, 'data' => $data]]], null);

        $html = $this->get('/')->assertOk()->getContent();

        return str_replace(' >', '>', preg_replace('/ {2,}/', ' ', $html));
    }

    private function media(string $filename, string $mime): Media
    {
        $media = new Media(['alt' => null]);
        $media->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => "sites/{$this->site->id}/$filename",
            'filename' => $filename, 'mime_type' => $mime, 'size' => 10,
        ])->save();

        return $media;
    }
}
