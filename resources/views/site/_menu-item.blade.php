{{--
    One menu item ({id, label, url, open_in_new_tab, page, children}) and its sub-items (menus go 3 levels deep).
    $place is "topo" (main menu) or "rodape" (footer); $depth starts at 0; $isCurrent comes from the layout.
    $variant (main menu only): "bar" (a row of links from 1024 px, a list in the menu panel below that) or
    "overlay" (the full-screen menu, large type); $number numbers the top items of the overlay.
    In the main menu a top item with sub-items gets a button that opens them (resources/js/site/header.js):
    next to the link when the item has one, or as the item itself when it is only a label.
    Deeper items are always listed under their parent. Items with no URL and no sub-items show as text.
--}}
@php
    $variant ??= 'bar';
    $current = $isCurrent($item);
    $inSection = ! $current && collect($item['children'])->contains(
        fn (array $child): bool => $isCurrent($child) || collect($child['children'])->contains($isCurrent)
    );
    $isTop = $place === 'topo';
    $isOverlay = $isTop && $variant === 'overlay';
    $hasSubmenu = $isTop && $depth === 0 && $item['children'];
    $marked = $current || $inSection;
    $linkClass = match (true) {
        $isOverlay && $depth === 0 => 'flex min-h-11 items-baseline gap-5 py-3 font-display text-[clamp(2.25rem,1.4rem+3.4vw,3.5rem)] leading-[1.05] font-semibold tracking-[-0.035em] text-white hover:text-white/70 md:gap-6',
        $isOverlay => 'flex min-h-11 items-center text-lg text-night-soft hover:text-white md:text-xl',
        $isTop && $depth === 0 => 'flex min-h-14 items-center font-display text-2xl font-semibold tracking-[-0.02em] text-(--hd-fg) hover:text-(--hd-fg-hover) lg:min-h-11 lg:font-sans lg:text-[15px] lg:font-medium lg:tracking-normal',
        $isTop && $depth === 1 => 'flex min-h-11 items-center text-base text-body hover:text-ink lg:rounded-lg lg:px-3 lg:text-[15px] lg:text-ink lg:hover:bg-surface',
        $isTop => 'flex min-h-11 items-center text-[15px] text-muted hover:text-ink lg:rounded-lg lg:px-3 lg:hover:bg-surface',
        $depth === 0 => 'inline-flex min-h-11 items-center text-(--ft-fg) hover:text-(--ft-fg-hover)',
        default => 'inline-flex min-h-11 items-center text-(--ft-soft) hover:text-(--ft-fg)',
    };
    $markClass = $isOverlay && $depth === 0 ? 'underline decoration-2 underline-offset-[0.15em]' : 'underline decoration-[1.5px] underline-offset-[6px]';
    $chevronClass = $isOverlay
        ? 'size-11 self-center text-white hover:text-white/70'
        : 'size-11 text-(--hd-fg) hover:text-(--hd-fg-hover) lg:-ml-2 lg:size-7';
    $itemClass = match (true) {
        $isOverlay && $depth === 0 => 'border-t border-white/15',
        $isTop && $depth === 0 => 'border-b border-line last:border-b-0 lg:border-0',
        default => null,
    };
    $submenuClass = $isOverlay ? 'pb-5 pl-11 md:pl-12' : 'pb-3 pl-4';
@endphp
<li @class([$itemClass, 'site-nav-item' => $hasSubmenu]) @if ($hasSubmenu) data-nav-item @endif>
    @if ($hasSubmenu)
        <div class="flex items-center justify-between gap-1 lg:justify-start">
            @if ($item['url'])
                <a href="{{ $item['url'] }}" class="{{ $linkClass }}" @if ($current) aria-current="page" @endif @if ($item['open_in_new_tab']) target="_blank" rel="noopener" @endif>@if ($isOverlay && $depth === 0)<span class="w-6 shrink-0 font-mono text-[13px] font-normal tracking-normal text-night-muted" aria-hidden="true">{{ sprintf('%02d', $number ?? 0) }}</span>@endif<span @if ($marked) class="{{ $markClass }}" @endif>{{ $item['label'] }}</span>@if ($item['open_in_new_tab'])<span class="sr-only"> (abre noutra janela)</span>@endif</a>
                <button type="button" class="site-submenu-toggle site-submenu-chevron group -mr-2.5 inline-flex shrink-0 items-center justify-center rounded-full {{ $chevronClass }} lg:mr-0" aria-expanded="false" aria-controls="submenu-{{ $item['id'] }}" data-submenu-toggle>
                    <span class="sr-only">Submenu de {{ $item['label'] }}</span>
                    <svg class="size-4 group-aria-expanded:rotate-180 lg:size-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                </button>
            @else
                <button type="button" class="{{ $linkClass }} site-submenu-toggle group w-full justify-between gap-2 text-left lg:w-auto lg:justify-start lg:gap-1" aria-expanded="false" aria-controls="submenu-{{ $item['id'] }}" data-submenu-toggle>
                    <span>@if ($isOverlay)<span class="mr-5 inline-block w-6 font-mono text-[13px] font-normal tracking-normal text-night-muted md:mr-6" aria-hidden="true">{{ sprintf('%02d', $number ?? 0) }}</span>@endif<span @if ($inSection) class="{{ $markClass }}" @endif>{{ $item['label'] }}</span></span>
                    <svg class="size-4 shrink-0 self-center group-aria-expanded:rotate-180 lg:size-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                </button>
            @endif
        </div>
        <ul id="submenu-{{ $item['id'] }}" class="site-submenu {{ $submenuClass }}">
            @foreach ($item['children'] as $child)
                @include('site._menu-item', ['item' => $child, 'depth' => $depth + 1])
            @endforeach
        </ul>
    @else
        @if ($item['url'])
            <a href="{{ $item['url'] }}" class="{{ $linkClass }}" @if ($current) aria-current="page" @endif @if ($item['open_in_new_tab']) target="_blank" rel="noopener" @endif>@if ($isOverlay && $depth === 0)<span class="w-6 shrink-0 font-mono text-[13px] font-normal tracking-normal text-night-muted" aria-hidden="true">{{ sprintf('%02d', $number ?? 0) }}</span>@endif<span @if ($marked) class="{{ $markClass }}" @endif>{{ $item['label'] }}</span>@if ($item['open_in_new_tab'])<span class="sr-only"> (abre noutra janela)</span><span class="ml-1" aria-hidden="true">↗</span>@endif</a>
        @else
            <span @class([$linkClass, 'text-(--ft-soft)' => ! $isTop])>{{ $item['label'] }}</span>
        @endif
        @if ($item['children'])
            <ul class="{{ $isOverlay ? 'pb-5 pl-11 md:pl-12' : ($isTop ? 'pl-4 lg:pl-3' : 'pl-4') }}">
                @foreach ($item['children'] as $child)
                    @include('site._menu-item', ['item' => $child, 'depth' => $depth + 1])
                @endforeach
            </ul>
        @endif
    @endif
</li>
