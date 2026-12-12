@if (($label ?? null) && ($url ?? null))
    <a href="{{ $url }}" class="inline-block rounded-full bg-ink px-6 py-3 text-[15px] text-paper hover:bg-accent">{{ $label }}</a>
@endif
