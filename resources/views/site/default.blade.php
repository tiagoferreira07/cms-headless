{{--
    Layout of a page of the client's site (template "default"). Used by the public site and the live preview.
    Variables (App\Support\SiteContent::viewData):
      $site, $page, $blocksHtml (the blocks, already drawn), $preview,
      $menus (['topo' => tree|null, 'rodape' => tree|null]), $settings (site settings, media as objects).
    The element with data-cms-blocks must wrap the blocks: the page editor swaps its content while you edit.
--}}
@php
    $seo = $page->seo ?? [];
    $title = (($seo['title'] ?? null) ?: $page->title).($settings['seo_title_suffix'] ? ' '.$settings['seo_title_suffix'] : ' · '.$site->name);
    $description = ($seo['description'] ?? null) ?: $settings['seo_description'];
    $shareImage = $settings['seo_image']['url'] ?? null;
    $social = array_filter(['Instagram' => $settings['instagram'], 'Facebook' => $settings['facebook'], 'LinkedIn' => $settings['linkedin'], 'YouTube' => $settings['youtube']]);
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
        <meta property="og:image" content="{{ $shareImage }}">
    @endif
    @if ($preview || ($seo['noindex'] ?? false))
        <meta name="robots" content="noindex, nofollow">
    @else
        <link rel="canonical" href="{{ url($page->path) }}">
    @endif
    @if ($settings['favicon'])
        <link rel="icon" href="{{ $settings['favicon']['url'] }}">
    @endif
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="bg-paper font-sans text-ink antialiased">
    <div class="mx-auto max-w-[1360px] px-5 md:px-10">
        <header class="flex items-center justify-between gap-6 border-b border-line py-6">
            <a href="{{ url('/') }}" class="font-serif text-2xl tracking-tight">
                @if ($settings['logo'])
                    <img src="{{ $settings['logo']['url'] }}" alt="{{ $site->name }}" class="h-8 w-auto">
                @else
                    {{ $site->name }}
                @endif
            </a>
            @if ($menus['topo']['items'] ?? [])
                <nav aria-label="Principal">
                    <ul class="flex flex-wrap items-baseline gap-6 text-[15px]">
                        @foreach ($menus['topo']['items'] as $item)
                            @include('site._menu-item', ['item' => $item])
                        @endforeach
                    </ul>
                </nav>
            @endif
        </header>

        <main data-cms-blocks>
{!! $blocksHtml !!}
        </main>

        <footer class="mt-16 grid gap-8 border-t border-line py-10 text-sm text-muted md:grid-cols-3">
            <div>
                <p class="text-ink">{{ $site->name }}</p>
                @if ($settings['tagline'])<p class="mt-2">{{ $settings['tagline'] }}</p>@endif
            </div>
            <div class="space-y-1">
                @if ($settings['email'])<p><a href="mailto:{{ $settings['email'] }}" class="hover:text-accent">{{ $settings['email'] }}</a></p>@endif
                @if ($settings['phone'])<p><a href="tel:{{ preg_replace('/[^+0-9]/', '', $settings['phone']) }}" class="hover:text-accent">{{ $settings['phone'] }}</a></p>@endif
                @if ($settings['address'])<p class="whitespace-pre-line">{{ $settings['address'] }}</p>@endif
            </div>
            <div class="space-y-1">
                @if ($menus['rodape']['items'] ?? [])
                    <ul class="space-y-1">
                        @foreach ($menus['rodape']['items'] as $item)
                            @include('site._menu-item', ['item' => $item])
                        @endforeach
                    </ul>
                @endif
                @if ($social)
                    <p class="flex gap-4 pt-2">
                        @foreach ($social as $network => $link)<a href="{{ $link }}" class="hover:text-accent" rel="noopener">{{ $network }}</a>@endforeach
                    </p>
                @endif
                <p class="pt-2">© {{ date('Y') }} {{ $site->name }}</p>
            </div>
        </footer>
    </div>
</body>
</html>
