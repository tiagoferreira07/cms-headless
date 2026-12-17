<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Models\Media;
use App\Models\Site;
use App\Support\ImageVariants;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\RequiresFunction;
use RuntimeException;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** B11: smaller WebP copies of the images, made at upload and by cms:media-variants, and offered in srcset (needs GD with WebP, and exif as the README asks). */
#[RequiresFunction('imagewebp')]
#[RequiresFunction('exif_read_data')]
class ImageVariantsTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->site = $this->makeSite();
        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
    }

    private function upload(UploadedFile $file): array
    {
        return $this->postJson("/api/admin/sites/{$this->site->id}/media", ['file' => $file])->assertCreated()->json();
    }

    /** A JPEG of $width × $height pixels, as a phone saves it, with an EXIF orientation when given. */
    private function jpeg(int $width, int $height, ?int $orientation = null): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 200, 80, 40));
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();
        if ($orientation === null) {
            return $jpeg;
        }

        // An APP1 segment with one EXIF tag, Orientation (0x0112), right after the start of the file.
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01".pack('n', $orientation)."\x00\x00"."\x00\x00\x00\x00";
        $exif = "Exif\x00\x00".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    public function test_an_uploaded_photo_gets_webp_copies_narrower_than_itself(): void
    {
        $media = $this->upload(UploadedFile::fake()->image('obra.jpg', 2000, 1000));

        $this->assertSame([[480, 240], [960, 480], [1600, 800]], array_map(fn (array $v) => [$v['width'], $v['height']], $media['variants']));
        $saved = Media::findOrFail($media['id']);
        foreach (ImageVariants::paths($saved) as $i => $path) {
            $this->assertStringEndsWith('-'.$media['variants'][$i]['width'].'.webp', $path);
            $this->assertSame('image/webp', getimagesizefromstring(Storage::disk('public')->get($path))['mime']);
            $this->assertSame(Storage::disk('public')->url($path), $media['variants'][$i]['url']);
        }
    }

    public function test_small_images_gifs_and_other_files_get_no_copies(): void
    {
        $this->assertSame([], $this->upload(UploadedFile::fake()->image('icone.png', 400, 400))['variants']);
        $this->assertSame([], $this->upload(UploadedFile::fake()->image('animacao.gif', 1200, 800))['variants']);
        $this->assertSame([], $this->upload(UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf'))['variants']);
        $this->assertCount(3, Storage::disk('public')->allFiles());
    }

    public function test_a_photo_taken_sideways_comes_out_upright(): void
    {
        $media = $this->upload(UploadedFile::fake()->createWithContent('retrato.jpg', $this->jpeg(1200, 800, orientation: 6)));

        // Stored 1200 × 800, shown (and copied) 800 × 1200, as the browser shows the original.
        $this->assertSame([800, 1200], [$media['width'], $media['height']]);
        $this->assertSame([[480, 720]], array_map(fn (array $v) => [$v['width'], $v['height']], $media['variants']));
    }

    public function test_without_exif_a_photo_keeps_only_its_original_so_it_never_shows_sideways(): void
    {
        $this->partialMock(ImageVariants::class, fn ($mock) => $mock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('canReadOrientation')->andReturnFalse());
        Log::spy();

        $jpeg = $this->upload(UploadedFile::fake()->createWithContent('retrato.jpg', $this->jpeg(1200, 800, orientation: 6)));
        $png = $this->upload(UploadedFile::fake()->image('esquema.png', 1200, 800));

        $this->assertSame([], $jpeg['variants']);
        $this->assertCount(2, $png['variants']);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'exif'));
    }

    public function test_a_copy_the_disk_refuses_leaves_the_file_with_the_copies_it_had(): void
    {
        config(['cms.media.image_widths' => [480]]);
        $upload = $this->upload(UploadedFile::fake()->image('obra.png', 2000, 1000));
        $media = Media::findOrFail($upload['id']);
        [$copy] = ImageVariants::paths($media);

        // A folder where the 960 px copy would go: the disk cannot write it.
        config(['cms.media.image_widths' => [480, 960]]);
        Storage::disk('public')->makeDirectory(str_replace('-480.webp', '-960.webp', $copy));

        $this->artisan('cms:media-variants', ['--all' => true])
            ->expectsOutput('Cópias feitas para 0 imagens. Falharam 1.')
            ->assertFailed();

        $this->assertSame([$copy], ImageVariants::paths($media->fresh()));
        Storage::disk('public')->assertExists($copy);
    }

    public function test_the_command_reports_an_image_too_big_for_the_memory_and_skips_small_ones(): void
    {
        // Only the signature and the header of a 30000 × 30000 PNG: 900 million pixels.
        $header = "\x89PNG\r\n\x1A\n".pack('N', 13).'IHDR'.pack('NN', 30000, 30000)."\x08\x02\x00\x00\x00";
        $huge = $this->storedImage('enorme.png', $header.pack('N', crc32(substr($header, 12))), 30000, 30000);
        $this->storedImage('icone.png', UploadedFile::fake()->image('icone.png', 300, 200)->getContent(), 300, 200);

        $this->artisan('cms:media-variants')
            ->expectsOutputToContain('enorme.png: ficou sem cópias')
            ->expectsOutput('Cópias feitas para 0 imagens. Falharam 1.')
            ->assertFailed();

        $this->assertSame([], ImageVariants::paths($huge->fresh()));
    }

    private function storedImage(string $filename, string $bytes, int $width, int $height): Media
    {
        $path = "sites/{$this->site->id}/2026/11/$filename";
        Storage::disk('public')->put($path, $bytes);
        $media = new Media(['alt' => null]);
        $media->forceFill(['site_id' => $this->site->id, 'disk' => 'public', 'path' => $path, 'filename' => $filename,
            'mime_type' => 'image/png', 'size' => strlen($bytes), 'width' => $width, 'height' => $height])->save();

        return $media;
    }

    public function test_the_upload_counts_even_if_the_copies_fail(): void
    {
        $this->mock(ImageVariants::class)->shouldReceive('generate')->andThrow(new RuntimeException('GD sem memória'));

        $media = $this->upload(UploadedFile::fake()->image('obra.jpg', 2000, 1000));

        $this->assertSame([], $media['variants']);
        Storage::disk('public')->assertExists(Media::findOrFail($media['id'])->path);
    }

    public function test_the_site_offers_the_copies_in_srcset_and_never_a_huge_original(): void
    {
        config(['cms.media.image_widths' => [480, 960]]);
        $small = $this->upload(UploadedFile::fake()->image('pequena.jpg', 900, 450));
        $huge = $this->upload(UploadedFile::fake()->image('enorme.jpg', 1600, 800));
        app(SavePage::class)($this->site, null, ['title' => 'Início', 'slug' => '', 'status' => 'published', 'blocks' => [
            ['id' => 'a', 'type' => 'image-text', 'data' => ['title' => 'Oficina', 'text' => '<p>Texto</p>', 'image' => $small['id']]],
            ['id' => 'b', 'type' => 'gallery', 'data' => ['images' => [$huge['id']], 'columns' => '3']],
        ]], null);

        // Blade leaves runs of spaces around the optional attributes.
        $html = preg_replace('/ {2,}/', ' ', $this->get('/')->assertOk()->getContent());

        // 900 px: the copy and the original, which is not bigger than the largest width (960).
        $this->assertStringContainsString('src="'.$small['url'].'" srcset="'.$small['variants'][0]['url'].' 480w, '.$small['url'].' 900w"'
            .' sizes="(min-width: 1200px) 560px, (min-width: 768px) 50vw, 100vw"', $html);
        // 1600 px: only the copies, the largest in src.
        $this->assertStringContainsString('src="'.$huge['variants'][1]['url'].'" srcset="'.$huge['variants'][0]['url'].' 480w, '.$huge['variants'][1]['url'].' 960w"'
            .' sizes="(min-width: 1200px) 400px, (min-width: 768px) 33vw, 50vw"', $html);
        $this->assertStringNotContainsString($huge['url'], $html);
    }

    public function test_deleting_a_file_for_good_takes_its_copies_off_the_disk(): void
    {
        Sanctum::actingAs($this->member($this->site, Role::OWNER));
        $media = $this->upload(UploadedFile::fake()->image('obra.jpg', 2000, 1000));
        $paths = ImageVariants::paths(Media::findOrFail($media['id']));
        $this->assertCount(3, $paths);

        $this->deleteJson("/api/admin/sites/{$this->site->id}/media/{$media['id']}")->assertSuccessful();
        $this->deleteJson("/api/admin/sites/{$this->site->id}/trash/media/{$media['id']}")->assertNoContent();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_command_makes_copies_for_older_images_and_again_with_all(): void
    {
        $path = "sites/{$this->site->id}/2026/11/antiga.png";
        Storage::disk('public')->put($path, UploadedFile::fake()->image('antiga.png', 1000, 500)->getContent());
        $old = new Media(['alt' => null]);
        $old->forceFill(['site_id' => $this->site->id, 'disk' => 'public', 'path' => $path, 'filename' => 'antiga.png',
            'mime_type' => 'image/png', 'size' => 1, 'width' => 1000, 'height' => 500])->save();

        $this->artisan('cms:media-variants')->expectsOutput('Cópias feitas para 1 imagens.')->assertSuccessful();
        $this->assertSame(["sites/{$this->site->id}/2026/11/antiga-480.webp", "sites/{$this->site->id}/2026/11/antiga-960.webp"], ImageVariants::paths($old->fresh()));

        $this->artisan('cms:media-variants')->expectsOutput('Cópias feitas para 0 imagens.')->assertSuccessful();

        config(['cms.media.image_widths' => [640]]);
        $this->artisan('cms:media-variants', ['--all' => true])->expectsOutput('Cópias feitas para 1 imagens.')->assertSuccessful();
        $this->assertSame(["sites/{$this->site->id}/2026/11/antiga-640.webp"], ImageVariants::paths($old->fresh()));
        Storage::disk('public')->assertMissing("sites/{$this->site->id}/2026/11/antiga-480.webp");
    }
}
