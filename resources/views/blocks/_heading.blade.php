{{--
    The heading of a block: the title (h2) with, from 768 px, the intro or a link at its right; on a phone the intro
    sits under the title and the link is left out (the block repeats it under its content, as a button).
    $title, $intro (optional), $link (['label' => …, 'url' => …] or null). Nothing when there is no title nor intro.
--}}
@php
    $intro ??= null;
    $link ??= null;
@endphp
@if ($title || $intro)
    <div class="mb-7 flex flex-col gap-2.5 md:mb-12 md:flex-row md:flex-wrap md:items-end md:justify-between md:gap-x-10 md:gap-y-4">
        @if ($title)<h2 class="font-display text-title font-semibold text-ink">{{ $title }}</h2>@endif
        @if ($intro)<p class="max-w-[26.25rem] text-body">{{ $intro }}</p>@endif
        @if ($link)
            <a href="{{ $link['url'] }}" class="hidden min-h-11 items-center gap-1.5 text-[15px] font-medium text-ink hover:text-body md:inline-flex">{{ $link['label'] }}<span aria-hidden="true">→</span></a>
        @endif
    </div>
@endif
