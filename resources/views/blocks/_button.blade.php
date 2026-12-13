{{-- The site's main button (a link), or nothing when the label or the URL is missing. At least 44 px high. --}}
@if (($label ?? null) && ($url ?? null))
    <a href="{{ $url }}" class="inline-flex min-h-11 items-center justify-center rounded-full bg-ink px-6 py-2.5 text-[15px] text-paper hover:bg-accent">{{ $label }}</a>
@endif
