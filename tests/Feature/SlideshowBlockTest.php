<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** The "Slideshow" block (App\Blocks\SlideshowBlock): what a page may hold in it, and how its files reach the site. */
class SlideshowBlockTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function refusedSlideshows(): array
    {
        $slide = ['title' => 'Fazemos sites que trabalham por si'];

        return [
            'no slides' => [['slides' => []], 'blocks.0.data.slides'],
            'a slide without a title' => [['slides' => [$slide, ['kind' => 'fotografia', 'text' => 'Sem título']]], 'blocks.0.data.slides.1.title'],
            'seven slides' => [['slides' => array_fill(0, 7, $slide)], 'blocks.0.data.slides'],
            'two seconds a slide' => [['slides' => [$slide], 'interval' => 2], 'blocks.0.data.interval'],
            'sixteen seconds a slide' => [['slides' => [$slide], 'interval' => 16], 'blocks.0.data.interval'],
        ];
    }

    #[DataProvider('refusedSlideshows')]
    public function test_a_slideshow_is_refused_without_slides_titles_or_with_too_many_or_a_wrong_interval(array $data, string $error): void
    {
        $this->savePage($data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$error]);

        $this->assertSame(0, $this->site->pages()->count());
    }

    public function test_a_slideshow_takes_six_slides_and_between_3_and_15_seconds_a_slide(): void
    {
        $slides = array_fill(0, 6, ['title' => 'Fazemos sites que trabalham por si']);

        foreach ([3, 15] as $interval) {
            $this->savePage(['slides' => $slides, 'interval' => $interval], slug: "inicio-$interval")
                ->assertCreated()
                ->assertJsonCount(6, 'blocks.0.data.slides')
                ->assertJsonPath('blocks.0.data.interval', $interval);
        }
    }

    public function test_a_slide_takes_only_an_mp4_or_webm_video_as_its_video_and_only_images_as_its_pictures(): void
    {
        $photo = $this->makeMedia('estudio.jpg', 'image/jpeg');
        $mp4 = $this->makeMedia('estudio.mp4', 'video/mp4');
        $webm = $this->makeMedia('estudio.webm', 'video/webm');
        $mov = $this->makeMedia('estudio.mov', 'video/quicktime');
        $pdf = $this->makeMedia('precos.pdf', 'application/pdf');

        $this->savePage(['slides' => [
            ['kind' => 'vídeo', 'title' => 'Uma imagem no lugar do vídeo', 'video' => $photo->id],
            ['kind' => 'vídeo', 'title' => 'Um vídeo QuickTime', 'video' => $mov->id],
            ['kind' => 'vídeo', 'title' => 'Um vídeo como capa', 'image' => $mp4->id, 'image_mobile' => $pdf->id, 'video' => $webm->id],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'blocks.0.data.slides.0.video' => 'Escolha um vídeo MP4 ou WebM.',
                'blocks.0.data.slides.1.video' => 'Escolha um vídeo MP4 ou WebM.',
                'blocks.0.data.slides.2.image' => 'Escolha uma imagem.',
                'blocks.0.data.slides.2.image_mobile' => 'Escolha uma imagem.',
            ])
            ->assertJsonMissingValidationErrors(['blocks.0.data.slides.2.video']);
        $this->assertSame(0, $this->site->pages()->count());

        $this->savePage(['slides' => [
            ['kind' => 'vídeo', 'title' => 'MP4', 'image' => $photo->id, 'image_mobile' => $photo->id, 'video' => $mp4->id],
            ['kind' => 'vídeo', 'title' => 'WebM', 'video' => $webm->id],
        ]])
            ->assertCreated()
            ->assertJsonPath('blocks.0.data.slides.0.video', $mp4->id)
            ->assertJsonPath('blocks.0.data.slides.1.video', $webm->id);
    }

    public function test_a_video_slide_reaches_the_site_as_a_file_with_its_mime_type(): void
    {
        $poster = $this->makeMedia('estudio.jpg', 'image/jpeg');
        $video = $this->makeMedia('estudio.webm', 'video/webm');
        $this->savePage(['slides' => [['kind' => 'vídeo', 'title' => 'O estúdio por dentro', 'image' => $poster->id, 'video' => $video->id]]], slug: '')
            ->assertCreated();
        [, $key] = $this->makeKey($this->site);

        $this->withToken($key)->getJson('/api/v1/pages?'.http_build_query(['path' => '/']))
            ->assertOk()
            ->assertJsonPath('data.blocks.0.data.slides.0.video.url', $video->url())
            ->assertJsonPath('data.blocks.0.data.slides.0.video.mime_type', 'video/webm')
            ->assertJsonPath('data.blocks.0.data.slides.0.image.mime_type', 'image/jpeg');
    }

    /** POST /pages with one published page holding a slideshow with $data. */
    private function savePage(array $data, string $slug = 'inicio'): TestResponse
    {
        return $this->postJson("/api/admin/sites/{$this->site->id}/pages", [
            'title' => 'Início',
            'slug' => $slug,
            'status' => 'published',
            'blocks' => [['id' => 's1', 'type' => 'slideshow', 'data' => $data]],
        ]);
    }

    private function makeMedia(string $filename, string $mime): Media
    {
        $media = new Media(['alt' => null]);
        $media->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => "sites/{$this->site->id}/$filename",
            'filename' => $filename, 'mime_type' => $mime, 'size' => 10,
        ])->save();

        return $media;
    }
}
