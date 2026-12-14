{{--
    The site's header: the announcement bar, then the header in one of four layouts ($appearance['header'],
    App\Support\Appearance): "classico", "centrado", "flutuante" or "ecra-inteiro". Every layout shows the
    "topo" menu once, in #menu-principal: a row of links from 1024 px and a panel under a menu button below that,
    or, in "ecra-inteiro", a dark full-screen menu at every width. Styles in resources/css/site/header.css,
    behaviour in resources/js/site/header.js. Variables from the layout: $site, $settings, $appearance,
    $topItems, $isCurrent.

    Attributes on <header> that the CSS and the JavaScript read:
      data-header-layout   the layout;
      data-nav-mode        "bar" or "overlay" (how #menu-principal opens);
      data-sticky          "Fixo no topo": stays at the top and turns solid once the page scrolls;
      data-overlay         sits on top of a slideshow that opens the page ("Transparente", or the floating layout);
      data-transparent     no background while it is over that slideshow.
--}}
@php
    $header = $appearance['header'];
    $layout = $header['layout'];
    $navMode = $layout === 'ecra-inteiro' ? 'overlay' : 'bar';
    $button = $header['button'];
    $announcement = $header['announcement'];
    $hasMenu = (bool) $topItems;
    $phoneHref = $settings['phone'] ? 'tel:'.preg_replace('/[^+0-9]/', '', $settings['phone']) : null;
    $social = array_filter(['Instagram' => $settings['instagram'], 'Facebook' => $settings['facebook'], 'LinkedIn' => $settings['linkedin'], 'YouTube' => $settings['youtube']]);
    $barButtonClass = 'inline-flex h-[42px] shrink-0 items-center justify-center rounded-button bg-(--hd-btn-bg) px-[18px] text-sm font-medium whitespace-nowrap text-(--hd-btn-fg) hover:opacity-85';
@endphp
@if ($announcement)
    <div class="bg-ink text-sm leading-snug text-white [--focus-ring:#fff]" data-site-announcement>
        <div class="site-container flex min-h-10 flex-wrap items-center justify-center gap-x-3 gap-y-0.5 py-2 text-center">
            <p>{{ $announcement['text'] }}</p>
            @if ($announcement['link'])
                <a href="{{ $announcement['link']['url'] }}" class="relative font-medium underline decoration-1 underline-offset-[3px] before:absolute before:-inset-x-2 before:-inset-y-3 hover:decoration-2">{{ $announcement['link']['label'] }}</a>
            @endif
        </div>
    </div>
@endif

<header class="site-header" data-site-header data-header-layout="{{ $layout }}" data-nav-mode="{{ $navMode }}"
    @if ($header['sticky']) data-sticky @endif
    @if ($header['transparent'] || $layout === 'flutuante') data-overlay @endif
    @if ($header['transparent'] && $layout !== 'flutuante') data-transparent @endif>
    @if ($layout === 'centrado')
        <div class="site-header-bar">
            <div class="site-container flex min-h-15 items-center justify-between gap-x-6 lg:grid lg:min-h-21 lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
                <div class="hidden lg:flex">
                    @if ($phoneHref)
                        <a href="{{ $phoneHref }}" class="inline-flex min-h-11 items-center text-sm text-(--hd-muted) hover:text-(--hd-fg)">{{ $settings['phone'] }}</a>
                    @endif
                </div>
                @include('site._logo', ['size' => 'large', 'class' => 'lg:justify-self-center'])
                <div class="flex items-center justify-end gap-2">
                    @if ($button)
                        <a href="{{ $button['url'] }}" @class([$barButtonClass, 'max-lg:hidden' => $hasMenu])>{{ $button['label'] }}</a>
                    @elseif ($settings['email'])
                        <a href="mailto:{{ $settings['email'] }}" class="hidden min-h-11 items-center text-sm break-all text-(--hd-muted) hover:text-(--hd-fg) lg:inline-flex">{{ $settings['email'] }}</a>
                    @endif
                    @if ($hasMenu)
                        @include('site._header-toggle')
                    @endif
                </div>
            </div>
            @if ($hasMenu)
                @include('site._header-menu', ['ulClass' => 'lg:flex lg:flex-wrap lg:justify-center lg:gap-x-10', 'menuClass' => 'lg:pb-1.5'])
            @endif
        </div>
    @elseif ($layout === 'flutuante')
        <div class="site-header-bar">
            <div class="flex min-h-15 items-center gap-x-7 py-0 pr-2 pl-5 lg:py-2 lg:pl-[22px]">
                @include('site._logo', ['class' => 'mr-auto lg:mr-0 lg:flex-1 lg:basis-0'])
                @if ($hasMenu)
                    @include('site._header-menu', ['ulClass' => 'lg:flex lg:flex-wrap lg:items-center lg:justify-center lg:gap-x-7'])
                @endif
                @if ($button)
                    <span @class(['justify-end lg:flex lg:flex-1 lg:basis-0', 'hidden' => $hasMenu, 'flex' => ! $hasMenu])>
                        <a href="{{ $button['url'] }}" class="{{ $barButtonClass }} h-11 rounded-[9px]">{{ $button['label'] }}</a>
                    </span>
                @elseif ($hasMenu)
                    <span class="hidden lg:block lg:flex-1 lg:basis-0" aria-hidden="true"></span>
                @endif
                @if ($hasMenu)
                    @include('site._header-toggle', ['toggleClass' => ''])
                @endif
            </div>
        </div>
    @elseif ($layout === 'ecra-inteiro')
        <div class="site-header-bar">
            <div class="site-container flex min-h-15 items-center gap-x-7 lg:min-h-20">
                @include('site._logo', ['class' => 'mr-auto'])
                @if ($button)
                    <a href="{{ $button['url'] }}" @class(['min-h-11 items-center font-medium text-(--hd-fg) underline decoration-1 underline-offset-4 hover:decoration-2', 'hidden md:inline-flex' => $hasMenu, 'inline-flex' => ! $hasMenu])>{{ $button['label'] }}</a>
                @endif
                @if ($hasMenu)
                    @include('site._header-toggle')
                @endif
            </div>
        </div>
        @if ($hasMenu)
            <div id="menu-principal" class="site-menu" data-site-nav>
                <div class="site-container flex flex-wrap gap-x-24 gap-y-12 pb-16">
                    <nav aria-label="Principal" class="min-w-0 flex-[999_1_30rem]">
                        <ul class="border-b border-white/15">
                            @foreach ($topItems as $item)
                                @include('site._menu-item', ['item' => $item, 'depth' => 0, 'place' => 'topo', 'variant' => 'overlay', 'number' => $loop->iteration])
                            @endforeach
                        </ul>
                    </nav>
                    <div class="flex flex-[1_1_16rem] flex-col gap-7 pt-4 text-[15px] text-night-soft">
                        @if ($settings['email'] || $phoneHref)
                            <div class="flex flex-col">
                                <p class="text-[13px] text-night-muted">Contactos</p>
                                @if ($settings['email'])<a href="mailto:{{ $settings['email'] }}" class="inline-flex min-h-11 items-center break-all text-white hover:text-white/70">{{ $settings['email'] }}</a>@endif
                                @if ($phoneHref)<a href="{{ $phoneHref }}" class="inline-flex min-h-11 items-center text-white hover:text-white/70">{{ $settings['phone'] }}</a>@endif
                            </div>
                        @endif
                        @if ($settings['address'])
                            <div class="flex flex-col gap-1">
                                <p class="text-[13px] text-night-muted">Morada</p>
                                <p class="whitespace-pre-line">{{ $settings['address'] }}</p>
                            </div>
                        @endif
                        @if ($social)
                            <ul class="flex flex-wrap gap-x-5">
                                @foreach ($social as $network => $link)
                                    <li><a href="{{ $link }}" class="inline-flex min-h-11 items-center text-white hover:text-white/70" rel="noopener">{{ $network }}<span class="ml-1" aria-hidden="true">↗</span></a></li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($button)
                            <a href="{{ $button['url'] }}" class="inline-flex h-[50px] items-center justify-center rounded-button bg-white px-6 font-medium text-ink hover:opacity-85 md:hidden">{{ $button['label'] }}</a>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    @else
        <div class="site-header-bar">
            <div class="site-container flex min-h-15 flex-wrap items-center gap-x-9 lg:min-h-19">
                @include('site._logo', ['class' => 'mr-auto'])
                @if ($hasMenu)
                    @include('site._header-toggle')
                    @include('site._header-menu', ['ulClass' => 'lg:flex lg:flex-wrap lg:items-center lg:gap-x-7'])
                @endif
                @if ($button)
                    <a href="{{ $button['url'] }}" @class([$barButtonClass, 'max-lg:hidden' => $hasMenu])>{{ $button['label'] }}</a>
                @endif
            </div>
        </div>
    @endif
</header>
