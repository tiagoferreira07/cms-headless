{{--
    Layout of a page of the client's site (template "default"). Used by the public site and the live preview.
    Variables (App\Support\SiteContent::viewData):
      $site, $page, $seo (title, description, image as a media object or null, noindex),
      $blocksHtml (the blocks, already drawn), $preview,
      $menus (['topo' => tree|null, 'rodape' => tree|null]), $settings (site settings, media as objects),
      $themeColors (CSS variables from the color settings, only valid #rrggbb values: ['--color-ink' => '#1a2b3c']).
    The element with data-cms-blocks must wrap the blocks: the page editor swaps its content while you edit.
    Built from 390 px up. The main menu (styles in resources/css/app.css, behaviour in resources/js/app.js)
    is a "Menu" button and a panel below 1024 px, and a row of links with drop-down sub-menus from there.
--}}
@php
    $title = ($seo['title'] ?: $page->title).($settings['seo_title_suffix'] ? ' '.$settings['seo_title_suffix'] : ' · '.$site->name);
    $description = $seo['description'] ?: $settings['seo_description'];
    $shareImage = $seo['image'] ?? $settings['seo_image'];
    $social = array_filter(['Instagram' => $settings['instagram'], 'Facebook' => $settings['facebook'], 'LinkedIn' => $settings['linkedin'], 'YouTube' => $settings['youtube']]);
    $topItems = $menus['topo']['items'] ?? [];
    $footerItems = $menus['rodape']['items'] ?? [];
    $hasContacts = $settings['email'] || $settings['phone'] || $settings['address'] || $settings['map_url'] || $settings['opening_hours'];
    $currentUrl = rtrim(url($page->path), '/');
    $isCurrent = fn (array $item): bool => ($item['page']['id'] ?? null) === $page->id
        || ($item['url'] && rtrim($item['url'], '/') === $currentUrl);
    $container = 'mx-auto w-full max-w-[1360px] px-5 md:px-10';
@endphp
<!DOCTYPE html>
<html lang="pt-PT">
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
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    @if ($themeColors)
        <style>:root {@foreach ($themeColors as $variable => $color) {{ $variable }}: {{ $color }};@endforeach }</style>
    @endif
</head>
<body class="flex min-h-dvh flex-col bg-paper font-sans text-ink antialiased">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-full focus:bg-ink focus:px-5 focus:py-3 focus:text-paper">Saltar para o conteúdo</a>

    <header class="border-b border-line" data-site-header>
        <div class="{{ $container }} flex flex-wrap items-center justify-between gap-x-6">
            <a href="{{ url('/') }}" class="flex min-h-16 items-center font-serif text-2xl tracking-tight lg:min-h-20">
                @if ($settings['logo'])
                    <img src="{{ $settings['logo']['url'] }}" alt="{{ $site->name }}" @if ($settings['logo']['width']) width="{{ $settings['logo']['width'] }}" height="{{ $settings['logo']['height'] }}" @endif class="h-8 w-auto">
                @else
                    {{ $site->name }}
                @endif
            </a>
            @if ($topItems)
                <button type="button" class="site-nav-toggle group -mr-3 min-h-11 min-w-11 items-center justify-center gap-2 rounded-full px-3 text-[15px]" aria-expanded="false" aria-controls="menu-principal" data-nav-toggle>
                    <svg class="size-5 group-aria-expanded:hidden" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M3 7h14M3 13h14"/></svg>
                    <svg class="hidden size-5 group-aria-expanded:block" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15"/></svg>
                    <span data-nav-toggle-label>Menu</span>
                </button>
                <nav id="menu-principal" class="site-nav basis-full pb-4 lg:basis-auto lg:pb-0" aria-label="Principal" data-site-nav>
                    <ul class="divide-y divide-line border-t border-line lg:flex lg:items-center lg:gap-x-1 lg:divide-y-0 lg:border-0">
                        @foreach ($topItems as $item)
                            @include('site._menu-item', ['item' => $item, 'depth' => 0, 'place' => 'topo'])
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
    </header>

    <main id="conteudo" tabindex="-1" class="{{ $container }} flex-1 outline-none" data-cms-blocks>
{!! $blocksHtml !!}
    </main>

    <footer class="mt-section border-t border-line text-[15px] text-muted">
        <div class="{{ $container }} grid gap-x-8 gap-y-10 py-12 md:grid-cols-2 lg:grid-cols-4">
            <div>
                <p class="font-serif text-xl text-ink">{{ $site->name }}</p>
                @if ($settings['tagline'])<p class="mt-2 max-w-xs">{{ $settings['tagline'] }}</p>@endif
            </div>
            @if ($hasContacts)
                <div>
                    <h2 class="sr-only">Contactos</h2>
                    <ul class="-mt-3">
                        @if ($settings['email'])<li><a href="mailto:{{ $settings['email'] }}" class="inline-flex min-h-11 items-center break-all hover:text-accent">{{ $settings['email'] }}</a></li>@endif
                        @if ($settings['phone'])<li><a href="tel:{{ preg_replace('/[^+0-9]/', '', $settings['phone']) }}" class="inline-flex min-h-11 items-center hover:text-accent">{{ $settings['phone'] }}</a></li>@endif
                        @if ($settings['address'])<li class="py-2.5 whitespace-pre-line">{{ $settings['address'] }}</li>@endif
                        @if ($settings['map_url'])<li><a href="{{ $settings['map_url'] }}" class="inline-flex min-h-11 items-center hover:text-accent" target="_blank" rel="noopener">Ver no mapa<span class="sr-only"> (abre noutra janela)</span></a></li>@endif
                    </ul>
                    @if ($settings['opening_hours'])<p class="whitespace-pre-line pt-2">{{ $settings['opening_hours'] }}</p>@endif
                </div>
            @endif
            @if ($footerItems)
                <nav aria-label="Rodapé">
                    <ul class="-mt-3">
                        @foreach ($footerItems as $item)
                            @include('site._menu-item', ['item' => $item, 'depth' => 0, 'place' => 'rodape'])
                        @endforeach
                    </ul>
                </nav>
            @endif
            @if ($social)
                <div>
                    <h2 class="sr-only">Redes sociais</h2>
                    <ul class="-mt-3">
                        @foreach ($social as $network => $link)
                            <li><a href="{{ $link }}" class="inline-flex min-h-11 items-center hover:text-accent" rel="noopener">{{ $network }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
        <div class="{{ $container }}">
            <p class="border-t border-line py-6 text-sm">© {{ date('Y') }} {{ $site->name }}</p>
        </div>
    </footer>
</body>
</html>
