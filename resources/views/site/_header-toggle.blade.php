{{--
    The button that opens #menu-principal (resources/js/site/header.js keeps aria-expanded and the label in step).
    Bar mode: an icon below 1024 px, hidden from there. Overlay mode ("ecra-inteiro"): "Menu" / "Fechar" at every width.
    $toggleClass: extra classes (the floating layout has no negative margin). Without JavaScript it is never shown.
--}}
@if ($navMode === 'overlay')
    <button type="button" class="site-nav-toggle group h-11 shrink-0 items-center gap-2.5 rounded-full border border-(--hd-pill-line) pr-4 pl-[18px] font-medium text-(--hd-fg) hover:border-(--hd-fg)" aria-expanded="false" aria-controls="menu-principal" data-nav-toggle>
        <span data-nav-toggle-label>Menu</span>
        <svg class="size-[18px] group-aria-expanded:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 9h16M4 15h16"/></svg>
        <svg class="hidden size-[18px] group-aria-expanded:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
    </button>
@else
    <button type="button" class="site-nav-toggle group {{ $toggleClass ?? '-mr-2.5' }} size-11 shrink-0 items-center justify-center rounded-full text-(--hd-fg) hover:text-(--hd-fg-hover)" aria-expanded="false" aria-controls="menu-principal" data-nav-toggle>
        <svg class="size-[22px] group-aria-expanded:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 9h16M4 15h16"/></svg>
        <svg class="hidden size-[22px] group-aria-expanded:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
        <span class="sr-only" data-nav-toggle-label>Menu</span>
    </button>
@endif
