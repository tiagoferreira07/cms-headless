{{--
    Layout of a page of the client's site (template "default"). Used by the public site and the live preview.
    Variables (App\Support\SiteContent::viewData):
      $site, $page, $seo (title, description, image as a media object or null, noindex),
      $blocksHtml (the blocks, already drawn), $preview,
      $menus (['topo' => tree|null, 'rodape' => tree|null]), $settings (site settings, media as objects),
      $themeColors (CSS variables from the color settings, only valid #rrggbb values: ['--color-ink' => '#1a2b3c']),
      $appearance (header and footer from the "Aparência" screen, with defaults: App\Support\Appearance).
    The header and the footer are partials (site/_header, site/_footer), each in the layout chosen in Aparência.
    <main data-cms-blocks> has no container of its own: every block brings its own (resources/views/blocks), so a
    slideshow or a coloured band can run edge to edge. The page editor swaps the content of [data-cms-blocks]
    while you edit; the layout spaces the blocks (resources/css/app.css). Built from 390 px up.
--}}
@php
    $appearance ??= \App\Support\Appearance::from($settings);
    $title = ($seo['title'] ?: $page->title).($settings['seo_title_suffix'] ? ' '.$settings['seo_title_suffix'] : ' · '.$site->name);
    $description = $seo['description'] ?: $settings['seo_description'];
    $shareImage = $seo['image'] ?? $settings['seo_image'];
    $topItems = $menus['topo']['items'] ?? [];
    $footerItems = $menus['rodape']['items'] ?? [];
    $currentUrl = rtrim(url($page->path), '/');
    $isCurrent = fn (array $item): bool => ($item['page']['id'] ?? null) === $page->id
        || ($item['url'] && rtrim($item['url'], '/') === $currentUrl);

    // A light "Cor de destaque" takes dark text: white on it would not reach a 4.5:1 contrast (WCAG relative luminance).
    $accentIsLight = false;
    if (isset($themeColors['--color-accent'])) {
        $channel = function (string $hex): float {
            $value = hexdec($hex) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };
        [$red, $green, $blue] = str_split(substr($themeColors['--color-accent'], 1), 2);
        $accentIsLight = 0.2126 * $channel($red) + 0.7152 * $channel($green) + 0.0722 * $channel($blue) > 0.18;
    }

    // Fonts from the Vite fonts plugin (vite.config.js). An older build without them must not break the site.
    $fonts = rescue(fn () => \Illuminate\Support\Facades\Vite::fonts(['inter', 'inter-tight']), '', report: false);
@endphp
<!DOCTYPE html>
<html lang="pt-PT" @if ($accentIsLight) data-accent="light" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
        <meta property="og:description" content="{{ $description }}">
    @endif
    <meta property="og:title" content="{{ $title }}">
    @if ($shareImage)
        <meta property="og:image" content="{{ $shareImage['url'] }}">
        @if ($shareImage['alt'])
            <meta property="og:image:alt" content="{{ $shareImage['alt'] }}">
        @endif
    @endif
    @if ($preview || $seo['noindex'])
        <meta name="robots" content="noindex, nofollow">
    @else
        <link rel="canonical" href="{{ \App\Support\PublicUrl::to($page->path) }}">
    @endif
    @if ($settings['favicon'])
        <link rel="icon" href="{{ $settings['favicon']['url'] }}">
    @endif
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        {{ $fonts }}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    @if ($themeColors)
        <style>:root {@foreach ($themeColors as $variable => $color) {{ $variable }}: {{ $color }};@endforeach }</style>
    @endif
</head>
<body id="topo" class="flex min-h-dvh flex-col bg-paper font-sans text-ink antialiased">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-button focus:bg-ink focus:px-5 focus:py-3 focus:text-paper">Saltar para o conteúdo</a>

    @include('site._header')

    <main id="conteudo" tabindex="-1" class="flex-1 outline-none" data-cms-blocks>
{!! $blocksHtml !!}
    </main>

    @include('site._footer')
</body>
</html>
