<?php

namespace App\Support;

/**
 * The src and srcset of an image of the site, from a media object as views and the API get it (Media::toPublicArray:
 * url, width, variants). With the smaller copies of App\Support\ImageVariants, the browser downloads the one that
 * fits the space the image takes ("sizes", given by each block). The original goes in the srcset only when it is
 * not much bigger than the largest copy, so a 6000 px photo is never sent whole.
 */
final class ResponsiveImage
{
    /**
     * @param  array{url: string, width?: ?int, variants?: list<array{url: string, width: int}>}  $media
     * @return array{src: string, srcset: ?string}
     */
    public static function sources(array $media): array
    {
        $variants = collect($media['variants'] ?? [])->sortBy('width')->values();
        if ($variants->isEmpty()) {
            return ['src' => $media['url'], 'srcset' => null];
        }

        $candidates = $variants->map(fn (array $variant) => ['url' => $variant['url'], 'width' => (int) $variant['width']]);
        $width = (int) ($media['width'] ?? 0);
        $withOriginal = $width > 0 && $width <= max(config('cms.media.image_widths', [0]) ?: [0]);
        if ($withOriginal) {
            $candidates->push(['url' => $media['url'], 'width' => $width]);
        }

        return [
            'src' => $withOriginal ? $media['url'] : $candidates->last()['url'],
            'srcset' => $candidates->map(fn (array $candidate) => $candidate['url'].' '.$candidate['width'].'w')->implode(', '),
        ];
    }

    /**
     * One address for a place with no srcset (a video's poster): the smallest copy at least $width wide,
     * else the original.
     *
     * @param  array{url: string, variants?: list<array{url: string, width: int}>}  $media
     */
    public static function url(array $media, int $width): string
    {
        $variant = collect($media['variants'] ?? [])->sortBy('width')->first(fn (array $variant) => $variant['width'] >= $width);

        return $variant['url'] ?? $media['url'];
    }
}
