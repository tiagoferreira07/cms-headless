{{--
    The site's logo, linking to the home page: the image from Definições (Logótipo), or the site's name in the
    display font. With "Logótipo claro" (Aparência) that image takes over while the header is transparent over
    a slideshow; without it the normal logo is shown in white (resources/css/site/header.css).
    $size: "bar" (default) or "large" (layout Centrado, from 1024 px). Variables from the layout: $site, $settings, $header.
--}}
@php
    $size ??= 'bar';
    $logo = $settings['logo'];
    $logoLight = $header['logo_light'];
    $imageClass = $size === 'large' ? 'h-8 w-auto lg:h-11' : 'h-7 w-auto lg:h-8';
@endphp
<a href="{{ url('/') }}" class="{{ $class ?? '' }} inline-flex min-h-11 items-center text-(--hd-fg) hover:text-(--hd-fg-hover)">
    @if ($logo)
        <img src="{{ $logo['url'] }}" alt="{{ $site->name }}" @if ($logo['width']) width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" @endif class="site-logo-dark {{ $imageClass }}">@if ($logoLight)<img src="{{ $logoLight['url'] }}" alt="{{ $site->name }}" @if ($logoLight['width']) width="{{ $logoLight['width'] }}" height="{{ $logoLight['height'] }}" @endif class="site-logo-light {{ $imageClass }}">@endif
    @else
        <span @class([
            'font-display font-semibold tracking-[-0.025em] whitespace-nowrap',
            'text-lg lg:text-[26px] lg:tracking-[-0.03em]' => $size === 'large',
            'text-lg lg:text-xl' => $size !== 'large',
        ])>{{ $site->name }}</span>
    @endif
</a>
