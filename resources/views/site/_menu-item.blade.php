{{--
    One menu item ({id, label, url, open_in_new_tab, page, children}) and its sub-items (menus go 3 levels deep).
    $place is "topo" (main menu) or "rodape" (footer); $depth starts at 0; $isCurrent comes from the layout.
    In the main menu a top item with sub-items gets a button that opens them (resources/js/app.js):
    next to the link when the item has one, or as the item itself when it is only a label.
    Deeper items are always listed under their parent. Items with no URL and no sub-items show as text.
--}}
@php
    $current = $isCurrent($item);
    $inSection = ! $current && collect($item['children'])->contains(
        fn (array $child): bool => $isCurrent($child) || collect($child['children'])->contains($isCurrent)
    );
    $isTop = $place === 'topo';
    $hasSubmenu = $isTop && $depth === 0 && $item['children'];
    $linkClass = match (true) {
        $isTop && $depth === 0 => 'flex min-h-12 items-center text-lg lg:min-h-11 lg:rounded-full lg:px-3 lg:text-[15px]',
        $isTop && $depth === 1 => 'flex min-h-11 items-center lg:rounded-md lg:px-3',
        $isTop => 'flex min-h-11 items-center text-[15px] text-muted lg:rounded-md lg:px-3',
        default => 'inline-flex min-h-11 items-center',
    };
@endphp
<li @class(['site-nav-item' => $hasSubmenu]) @if ($hasSubmenu) data-nav-item @endif>
    @if ($hasSubmenu)
        <div class="flex items-center justify-between gap-1">
            @if ($item['url'])
                <a href="{{ $item['url'] }}" @class([$linkClass, 'hover:text-accent', 'underline underline-offset-4' => $current || $inSection]) @if ($current) aria-current="page" @endif @if ($item['open_in_new_tab']) target="_blank" rel="noopener" @endif>{{ $item['label'] }}@if ($item['open_in_new_tab'])<span class="sr-only"> (abre noutra janela)</span>@endif</a>
                <button type="button" class="site-submenu-toggle site-submenu-chevron group -mr-2.5 inline-flex size-11 shrink-0 items-center justify-center rounded-full hover:text-accent lg:-ml-4 lg:mr-0" aria-expanded="false" aria-controls="submenu-{{ $item['id'] }}" data-submenu-toggle>
                    <span class="sr-only">Submenu de {{ $item['label'] }}</span>
                    <svg class="size-4 group-aria-expanded:rotate-180" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                </button>
            @else
                <button type="button" @class([$linkClass, 'site-submenu-toggle group w-full justify-between gap-2 text-left hover:text-accent lg:w-auto', 'underline underline-offset-4' => $inSection]) aria-expanded="false" aria-controls="submenu-{{ $item['id'] }}" data-submenu-toggle>
                    {{ $item['label'] }}
                    <svg class="size-4 shrink-0 group-aria-expanded:rotate-180" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                </button>
            @endif
        </div>
        <ul id="submenu-{{ $item['id'] }}" class="site-submenu pb-3 pl-4 lg:rounded-xl lg:border lg:border-line lg:bg-paper lg:p-2 lg:shadow-lg lg:shadow-ink/5">
            @foreach ($item['children'] as $child)
                @include('site._menu-item', ['item' => $child, 'depth' => $depth + 1])
            @endforeach
        </ul>
    @else
        @if ($item['url'])
            <a href="{{ $item['url'] }}" @class([$linkClass, 'hover:text-accent', 'underline underline-offset-4' => $current || $inSection]) @if ($current) aria-current="page" @endif @if ($item['open_in_new_tab']) target="_blank" rel="noopener" @endif>{{ $item['label'] }}@if ($item['open_in_new_tab'])<span class="sr-only"> (abre noutra janela)</span>@endif</a>
        @else
            <span @class([$linkClass, 'text-muted' => $depth > 0 || ! $isTop])>{{ $item['label'] }}</span>
        @endif
        @if ($item['children'])
            <ul @class(['pl-4', 'lg:pl-3' => $isTop])>
                @foreach ($item['children'] as $child)
                    @include('site._menu-item', ['item' => $child, 'depth' => $depth + 1])
                @endforeach
            </ul>
        @endif
    @endif
</li>
