<?php

namespace Database\Seeders;

use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Flat geometric posters (arch, circles, stripes, tiles, sun) for the demo content, as PNG files.
 *
 * Drawn in plain PHP, one row of pixels at a time, so the demo has the same images on every machine,
 * with or without the GD extension. Only zlib is needed (gzcompress). A light grain, the same on every
 * run, keeps the flat shapes from looking digital without making the files heavy.
 */
final class DemoPoster
{
    private const PAPER = [242, 239, 233];

    private const INK = [26, 26, 23];

    private const RUST = [194, 65, 12];

    private const SAND = [222, 205, 170];

    private const OLIVE = [86, 96, 64];

    private const SLATE = [70, 88, 104];

    /** The colours of each palette, by role: background, main shape, second shape, detail. */
    public const PALETTES = [
        'barro' => [self::SAND, self::RUST, self::INK, self::PAPER],
        'oliva' => [self::OLIVE, self::SAND, self::RUST, self::INK],
        'papel' => [self::PAPER, self::INK, self::RUST, self::SLATE],
        'ardosia' => [self::SLATE, self::PAPER, self::RUST, self::INK],
        'noite' => [self::INK, self::RUST, self::SLATE, self::SAND],
    ];

    public const COMPOSITIONS = ['arch', 'circles', 'stripes', 'tiles', 'sun'];

    /** One grain speck for every this many pixels. */
    private const GRAIN_EVERY = 90;

    private const GRAIN_STRENGTH = 14;

    public static function available(): bool
    {
        return function_exists('gzcompress');
    }

    /** The PNG file of a poster. */
    public static function png(string $composition, string $palette, int $width, int $height): string
    {
        if (! in_array($composition, self::COMPOSITIONS, true) || ! isset(self::PALETTES[$palette])) {
            throw new InvalidArgumentException("Unknown poster [$composition, $palette].");
        }

        [$background, $main, $second, $detail] = array_map(fn (array $rgb) => pack('C3', ...$rgb), self::PALETTES[$palette]);
        $shapes = match ($composition) {
            'arch' => self::arch($width, $height, $main, $second),
            'circles' => self::circles($width, $height, $main, $second),
            'stripes' => self::stripes($width, $height, $main, $second, $detail),
            'tiles' => self::tiles($width, $height, $background, $main, $second),
            'sun' => self::sun($width, $height, $main, $second, $detail),
        };

        $grain = new Randomizer(new Mt19937(crc32("$composition/$palette/{$width}x{$height}")));
        $specksPerRow = max(1, intdiv($width, self::GRAIN_EVERY));
        $emptyRow = str_repeat($background, $width);
        $pixels = '';

        for ($y = 0; $y < $height; $y++) {
            $row = $emptyRow;
            foreach ($shapes as $shape) {
                [$from, $to] = self::span($shape, $y + 0.5) ?? [0, 0];
                [$from, $to] = [max(0, $from), min($width, $to)];
                if ($to > $from) {
                    $row = substr_replace($row, str_repeat($shape['color'], $to - $from), $from * 3, ($to - $from) * 3);
                }
            }
            for ($speck = 0; $speck < $specksPerRow; $speck++) {
                $x = $grain->getInt(0, $width - 1);
                $shift = $speck % 2 === 0 ? self::GRAIN_STRENGTH : -self::GRAIN_STRENGTH;
                $rgb = array_map(fn (int $channel) => max(0, min(255, $channel + $shift)), array_values(unpack('C3', $row, $x * 3)));
                $row = substr_replace($row, pack('C3', ...$rgb), $x * 3, 3);
            }
            $pixels .= "\0".$row; // filter type 0 (none) for every row
        }

        return "\x89PNG\r\n\x1a\n"
            .self::chunk('IHDR', pack('NNC5', $width, $height, 8, 2, 0, 0, 0)) // 8 bits, RGB, no interlace
            .self::chunk('IDAT', gzcompress($pixels, 9))
            .self::chunk('IEND', '');
    }

    /** @return list<array<string, mixed>> */
    private static function arch(int $w, int $h, string $main, string $second): array
    {
        $archWidth = $h * 0.62;
        $left = $w * 0.56;

        return [
            self::rect($main, $left, $h * 0.42, $left + $archWidth, $h),
            self::ellipse($main, $left + $archWidth / 2, $h * 0.42, $archWidth / 2, $archWidth / 2),
            self::ellipse($second, $w * 0.2, $h * 0.3, $h * 0.08, $h * 0.08),
            self::rect($second, 0, $h * 0.86, $w, $h),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function circles(int $w, int $h, string $main, string $second): array
    {
        return [
            self::ellipse($main, $w * 0.38, $h * 0.55, $h * 0.375, $h * 0.375),
            self::ellipse($second, $w * 0.62, $h * 0.45, $h * 0.375, $h * 0.375),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function stripes(int $w, int $h, string $main, string $second, string $detail): array
    {
        $shapes = [];
        $x = $w * 0.08;
        foreach ([0.05, 0.02, 0.09, 0.015, 0.04, 0.12, 0.025] as $i => $band) {
            $shapes[] = self::rect($i === 5 ? $detail : $main, $x, 0, $x + $w * $band, $h);
            $x += $w * $band + $w * 0.05;
        }
        $shapes[] = self::ellipse($second, $w * 0.78, $h * 0.3, $h * 0.15, $h * 0.15);

        return $shapes;
    }

    /**
     * Quarter circles turned cell by cell, like a wall of azulejos.
     *
     * @return list<array<string, mixed>>
     */
    private static function tiles(int $w, int $h, string $background, string $main, string $second): array
    {
        $size = intdiv($h, 4);
        // Corner of the cell the quarter circle starts from, and the direction it opens to.
        $corners = [[0, 0, 1, 1], [1, 0, -1, 1], [1, 1, -1, -1], [0, 1, 1, -1]];
        $shapes = [];
        for ($row = 0; $row * $size < $h; $row++) {
            for ($col = 0; $col * $size < $w; $col++) {
                [$x, $y] = [$col * $size, $row * $size];
                $dark = ($row + $col) % 2 === 0;
                $shapes[] = self::rect($dark ? $main : $background, $x, $y, $x + $size, $y + $size);
                [$cornerX, $cornerY, $towardsX, $towardsY] = $corners[($row * 3 + $col) % 4];
                $color = ($row + $col) % 5 === 0 ? $second : ($dark ? $background : $main);
                $shapes[] = ['type' => 'quarter', 'color' => $color, 'cx' => $x + $cornerX * $size, 'cy' => $y + $cornerY * $size,
                    'r' => $size, 'towardsX' => $towardsX, 'towardsY' => $towardsY];
            }
        }

        return $shapes;
    }

    /** @return list<array<string, mixed>> */
    private static function sun(int $w, int $h, string $main, string $second, string $detail): array
    {
        $shapes = [
            self::ellipse($main, $w / 2, $h * 0.62, $h * 0.35, $h * 0.35),
            self::rect($second, 0, $h * 0.62, $w, $h),
        ];
        $lineHeight = max(2, $h / 225);
        for ($line = 0; $line < 5; $line++) {
            $y = $h * (0.68 + $line * 0.06);
            $shapes[] = self::rect($detail, $w * (0.3 + $line * 0.03), $y, $w * (0.7 - $line * 0.03), $y + $lineHeight);
        }

        return $shapes;
    }

    /** @return array<string, mixed> */
    private static function rect(string $color, float $x0, float $y0, float $x1, float $y1): array
    {
        return ['type' => 'rect', 'color' => $color, 'x0' => $x0, 'y0' => $y0, 'x1' => $x1, 'y1' => $y1];
    }

    /** @return array<string, mixed> */
    private static function ellipse(string $color, float $cx, float $cy, float $rx, float $ry): array
    {
        return ['type' => 'ellipse', 'color' => $color, 'cx' => $cx, 'cy' => $cy, 'rx' => $rx, 'ry' => $ry];
    }

    /**
     * The pixels [from, to) a shape covers on the row whose centre is at $y, or null when it misses the row.
     *
     * @param  array<string, mixed>  $shape
     * @return array{int, int}|null
     */
    private static function span(array $shape, float $y): ?array
    {
        switch ($shape['type']) {
            case 'rect':
                return $y >= $shape['y0'] && $y < $shape['y1'] ? [(int) round($shape['x0']), (int) round($shape['x1'])] : null;
            case 'ellipse':
                $t = ($y - $shape['cy']) / $shape['ry'];
                if (abs($t) >= 1) {
                    return null;
                }
                $half = $shape['rx'] * sqrt(1 - $t * $t);

                return [(int) round($shape['cx'] - $half), (int) round($shape['cx'] + $half)];
            default: // quarter
                $distance = ($y - $shape['cy']) * $shape['towardsY'];
                if ($distance < 0 || $distance >= $shape['r']) {
                    return null;
                }
                $half = sqrt($shape['r'] ** 2 - $distance ** 2);

                return $shape['towardsX'] > 0
                    ? [(int) round($shape['cx']), (int) round($shape['cx'] + $half)]
                    : [(int) round($shape['cx'] - $half), (int) round($shape['cx'])];
        }
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
