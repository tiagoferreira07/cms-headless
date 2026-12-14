<?php

namespace App\Support;

use App\Models\Media;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Smaller copies of an uploaded image (B11), so a phone does not download a 10 MB photo: WebP files at the widths of
 * cms.media.image_widths that are narrower than the original, next to it on the disk ("photo.jpg" gets
 * "photo-480.webp", "photo-960.webp"…). They are listed in the file's meta.variants, and the site offers them in
 * srcset (App\Support\ResponsiveImage), so the browser picks the one that fits the screen.
 *
 * Made with GD when the file is uploaded, by cms:media-variants for older files, and by the demonstration. Only
 * JPEG, PNG and WebP: a GIF would lose its animation, and SVG and AVIF stay as they are. A photo taken sideways
 * (EXIF orientation) comes out upright, and the file's width and height become the upright ones. An image too big
 * for PHP's memory_limit is left without copies (the site shows the original) and noted in the log: run
 * `php -d memory_limit=1G artisan cms:media-variants` for it.
 */
class ImageVariants
{
    /** The images that get smaller copies, by MIME type. */
    public const SOURCE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Whether this PHP can make the copies (GD with WebP). */
    public static function available(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromstring');
    }

    /** Whether this file is an image that gets smaller copies. */
    public static function appliesTo(Media $media): bool
    {
        return in_array($media->mime_type, self::SOURCE_TYPES, true);
    }

    /**
     * Makes the copies (again: older copies of this file are deleted first) and saves them in meta.variants.
     *
     * @return list<array{width: int, height: int, path: string, size: int}> the copies made (none when the image
     *                                                                       is narrow, too big for memory, or not an image that gets them)
     */
    public function generate(Media $media): array
    {
        $this->deleteFiles($media);
        if (! self::available() || ! self::appliesTo($media)) {
            return $this->save($media, []);
        }

        $disk = Storage::disk($media->disk);
        $bytes = $disk->get($media->path);
        $size = $bytes === null ? false : @getimagesizefromstring($bytes);
        if ($size === false) {
            return $this->save($media, []);
        }

        [$width, $height] = $size;
        if (! $this->fitsInMemory($width, $height)) {
            Log::warning('Imagem grande demais para a memória do PHP: ficou sem cópias mais pequenas.', [
                'media' => $media->id, 'width' => $width, 'height' => $height, 'memory_limit' => ini_get('memory_limit'),
            ]);

            return $this->save($media, []);
        }

        $image = @imagecreatefromstring($bytes);
        unset($bytes);
        if (! $image instanceof GdImage) {
            return $this->save($media, []);
        }

        $image = $this->upright($image, $media, $media->mime_type === 'image/jpeg' ? $disk->readStream($media->path) : null);
        [$width, $height] = [imagesx($image), imagesy($image)];
        $media->forceFill(['width' => $width, 'height' => $height]);

        $variants = [];
        foreach ($this->widthsFor($width) as $targetWidth) {
            $targetHeight = max(1, (int) round($height * $targetWidth / $width));
            $copy = imagecreatetruecolor($targetWidth, $targetHeight);
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
            imagecopyresampled($copy, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            ob_start();
            imagewebp($copy, null, (int) config('cms.media.image_quality', 80));
            $webp = (string) ob_get_clean();
            unset($copy);

            $path = $this->pathFor($media, $targetWidth);
            $disk->put($path, $webp);
            $variants[] = ['width' => $targetWidth, 'height' => $targetHeight, 'path' => $path, 'size' => strlen($webp)];
        }

        return $this->save($media, $variants);
    }

    /**
     * The paths of the file's copies on its disk (to delete them with it).
     *
     * @return list<string>
     */
    public static function paths(Media $media): array
    {
        return collect($media->meta['variants'] ?? [])->pluck('path')->filter(fn ($path) => is_string($path) && $path !== '')->values()->all();
    }

    /** Deletes the copies from the disk (not the original) and forgets them. */
    public function deleteFiles(Media $media): void
    {
        $paths = self::paths($media);
        if ($paths !== []) {
            Storage::disk($media->disk)->delete($paths);
        }
    }

    /** @return list<int> the configured widths narrower than the image, smallest first. */
    private function widthsFor(int $width): array
    {
        return collect(config('cms.media.image_widths', []))
            ->map(fn ($target) => (int) $target)
            ->filter(fn (int $target) => $target > 0 && $target < $width)
            ->unique()->sort()->values()->all();
    }

    /** "sites/…/2026/12/abc.jpg" → "sites/…/2026/12/abc-960.webp". */
    private function pathFor(Media $media, int $width): string
    {
        $info = pathinfo($media->path);
        $directory = ($info['dirname'] ?? '.') === '.' ? '' : $info['dirname'].'/';

        return $directory.$info['filename'].'-'.$width.'.webp';
    }

    /**
     * Turns a JPEG taken sideways or upside down (EXIF orientation) upright, as browsers show the original.
     *
     * @param  resource|null  $stream
     */
    private function upright(GdImage $image, Media $media, $stream): GdImage
    {
        if ($media->mime_type !== 'image/jpeg' || ! function_exists('exif_read_data') || ! is_resource($stream)) {
            return $image;
        }

        try {
            $orientation = (int) (@exif_read_data($stream)['Orientation'] ?? 1);
        } catch (Throwable) {
            $orientation = 1;
        } finally {
            fclose($stream);
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /**
     * Whether GD can hold the image and its largest copy (about 5 bytes a pixel each) in what is left of the
     * memory_limit, with some room to spare.
     */
    private function fitsInMemory(int $width, int $height): bool
    {
        $limit = $this->bytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return true;
        }

        $largest = min($width, max(config('cms.media.image_widths', [0]) ?: [0]));
        $needed = (int) (($width * $height + $largest * $height) * 5) + 16 * 1024 * 1024;

        return memory_get_usage() + $needed < $limit;
    }

    /** "256M" → bytes; -1 (no limit) → -1. */
    private function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * @param  list<array{width: int, height: int, path: string, size: int}>  $variants
     * @return list<array{width: int, height: int, path: string, size: int}>
     */
    private function save(Media $media, array $variants): array
    {
        $meta = $media->meta ?? [];
        unset($meta['variants']);
        if ($variants !== []) {
            $meta['variants'] = $variants;
        }
        $media->forceFill(['meta' => $meta])->saveQuietly();

        return $variants;
    }
}
