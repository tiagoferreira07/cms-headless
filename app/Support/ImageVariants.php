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
 * (EXIF orientation, read with the exif extension; without it a JPEG gets no copies) comes out upright, and the
 * file's width and height become the upright ones. An image too big for PHP's memory_limit is left without copies
 * (the site shows the original) and noted in the log: run `php -d memory_limit=1G artisan cms:media-variants` for it.
 */
class ImageVariants
{
    /** The images that get smaller copies, by MIME type. */
    public const SOURCE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Above this many pixels (a 60 MP photo) an image gets no copies, also when PHP has no memory_limit. */
    public const MAX_PIXELS = 60_000_000;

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
     * Makes the copies (again, when the file has some) and saves them in meta.variants. The new copies are written
     * first and checked, then meta.variants changes, and only then do the old copies that are no longer listed
     * leave the disk: a failure halfway leaves the file as it was.
     *
     * Returns the copies made. An empty list when the image never gets any (narrow, not an image, a type without
     * copies, or no GD with WebP). Null when they could not be made now (too big for the memory, a JPEG whose
     * orientation cannot be read, or the disk refused a copy): the log says why.
     *
     * @return list<array{width: int, height: int, path: string, size: int}>|null
     */
    public function generate(Media $media): ?array
    {
        if (! self::available() || ! self::appliesTo($media)) {
            return $this->replace($media, []);
        }

        // Without exif the copies of a photo taken sideways would come out sideways, while browsers show the
        // original upright: better the original everywhere.
        if ($media->mime_type === 'image/jpeg' && ! $this->canReadOrientation()) {
            return $this->skipped($media, 'Sem a extensão exif do PHP não se sabe a orientação das fotografias: o JPEG ficou sem cópias mais pequenas.');
        }

        $disk = Storage::disk($media->disk);
        $bytes = $disk->get($media->path);
        $size = $bytes === null ? false : @getimagesizefromstring($bytes);
        if ($size === false) {
            return $this->replace($media, []);
        }

        [$width, $height] = $size;
        $orientation = $media->mime_type === 'image/jpeg' ? $this->orientation($disk->readStream($media->path)) : 1;
        if ($width * $height > self::MAX_PIXELS) {
            return $this->skipped($media, 'Imagem com mais de 60 milhões de píxeis: ficou sem cópias mais pequenas (o site mostra o original).', [
                'width' => $width, 'height' => $height,
            ]);
        }
        if (! $this->fitsInMemory($width, $height, $orientation)) {
            return $this->skipped($media, 'Imagem grande demais para a memória do PHP: ficou sem cópias mais pequenas.', [
                'width' => $width, 'height' => $height, 'memory_limit' => ini_get('memory_limit'),
            ]);
        }

        $image = @imagecreatefromstring($bytes);
        unset($bytes);
        if (! $image instanceof GdImage) {
            return $this->replace($media, []);
        }

        $image = $this->upright($image, $orientation);
        [$width, $height] = [imagesx($image), imagesy($image)];

        $variants = [];
        $oldPaths = self::paths($media);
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
            if ($webp === '' || ! $disk->put($path, $webp)) {
                // The copies written so far go, except those that keep the name of an older copy still listed.
                $disk->delete(array_values(array_diff(array_column($variants, 'path'), $oldPaths)));

                return $this->skipped($media, 'O disco recusou uma cópia mais pequena da imagem: ficou como estava.', ['path' => $path]);
            }
            $variants[] = ['width' => $targetWidth, 'height' => $targetHeight, 'path' => $path, 'size' => strlen($webp)];
        }

        $media->forceFill(['width' => $width, 'height' => $height]);

        return $this->replace($media, $variants);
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

    /** Whether this PHP can read a JPEG's EXIF orientation (a method, so that a test can turn it off). */
    protected function canReadOrientation(): bool
    {
        return function_exists('exif_read_data');
    }

    /**
     * The EXIF orientation of a JPEG (1 = upright, also when it has none or cannot be read).
     *
     * @param  resource|null  $stream
     */
    private function orientation($stream): int
    {
        if (! is_resource($stream)) {
            return 1;
        }

        try {
            $orientation = (int) (@exif_read_data($stream)['Orientation'] ?? 1);
        } catch (Throwable) {
            $orientation = 1;
        } finally {
            fclose($stream);
        }

        return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /** Turns a JPEG taken sideways or upside down (EXIF orientation) upright, as browsers show the original. */
    private function upright(GdImage $image, int $orientation): GdImage
    {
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
     * Whether GD can hold the image, its turned copy when it has to be turned, and its largest copy (about 5 bytes
     * a pixel each) in what is left of the memory_limit, with some room to spare.
     */
    private function fitsInMemory(int $width, int $height, int $orientation): bool
    {
        $limit = $this->bytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return true;
        }

        $largest = min(max($width, $height), max(config('cms.media.image_widths', [0]) ?: [0]));
        $turned = in_array($orientation, [3, 4, 5, 6, 7, 8], true) ? $width * $height : 0;
        $needed = (int) (($width * $height + $turned + $largest * max($width, $height)) * 5) + 16 * 1024 * 1024;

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
     * Saves the new list of copies, then deletes the old copies it no longer names.
     *
     * @param  list<array{width: int, height: int, path: string, size: int}>  $variants
     * @return list<array{width: int, height: int, path: string, size: int}>
     */
    private function replace(Media $media, array $variants): array
    {
        $oldPaths = self::paths($media);
        $meta = $media->meta ?? [];
        unset($meta['variants']);
        if ($variants !== []) {
            $meta['variants'] = $variants;
        }
        $media->forceFill(['meta' => $meta])->saveQuietly();

        $gone = array_values(array_diff($oldPaths, array_column($variants, 'path')));
        if ($gone !== []) {
            Storage::disk($media->disk)->delete($gone);
        }

        return $variants;
    }

    /**
     * The copies could not be made now: the file keeps the copies it had, and the log says why.
     *
     * @param  array<string, mixed>  $context
     */
    private function skipped(Media $media, string $reason, array $context = []): null
    {
        Log::warning($reason, ['media' => $media->id, ...$context]);

        return null;
    }
}
