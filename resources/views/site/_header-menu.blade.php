{{--
    #menu-principal in bar mode (layouts "classico", "centrado" and "flutuante"): the "topo" menu, plus what the
    phone panel adds under the links (the header's button and the contacts), hidden from 1024 px.
    $ulClass: how the list lays out from 1024 px; $menuClass: extra classes for the panel.
    Variables from the header: $topItems, $isCurrent, $button, $settings, $phoneHref.
--}}
<div id="menu-principal" class="site-menu {{ $menuClass ?? '' }}" data-site-nav>
    <nav aria-label="Principal">
        <ul class="{{ $ulClass }}">
            @foreach ($topItems as $item)
                @include('site._menu-item', ['item' => $item, 'depth' => 0, 'place' => 'topo', 'variant' => 'bar'])
            @endforeach
        </ul>
    </nav>
    @if ($button || $settings['email'] || $phoneHref)
        <div class="flex flex-col pt-4 lg:hidden">
            @if ($button)
                <a href="{{ $button['url'] }}" class="inline-flex h-[50px] items-center justify-center rounded-button bg-accent px-6 font-medium text-on-accent hover:opacity-85">{{ $button['label'] }}</a>
            @endif
            @if ($settings['email'] || $phoneHref)
                <p class="flex flex-wrap items-center gap-x-2 pt-2 text-sm text-muted">
                    @if ($settings['email'])<a href="mailto:{{ $settings['email'] }}" class="inline-flex min-h-11 items-center break-all hover:text-ink">{{ $settings['email'] }}</a>@endif
                    @if ($settings['email'] && $phoneHref)<span aria-hidden="true">·</span>@endif
                    @if ($phoneHref)<a href="{{ $phoneHref }}" class="inline-flex min-h-11 items-center hover:text-ink">{{ $settings['phone'] }}</a>@endif
                </p>
            @endif
        </div>
    @endif
</div>
