{{--
    A button-looking link, or nothing when the label or the URL is missing. 48 px high (50 px when it fills
    the width of a phone), 8 px corners.
    $variant: "primary" (the accent color, default), "secondary" (outlined), "light" (white, on dark photos and
    boxes), "outline-light" (outlined in white, on dark photos) or "on-accent" (on an accent-colored box: the
    accent's text color as background). $class: extra classes (width).
--}}
@php
    $variant ??= 'primary';
    $class ??= '';
@endphp
@if (($label ?? null) && ($url ?? null))
    <a href="{{ $url }}" @class([
        'inline-flex h-12 items-center justify-center rounded-button px-[22px] text-[15px] font-medium whitespace-nowrap',
        'max-sm:h-[50px] max-sm:text-base' => str_contains($class, 'w-full'),
        'bg-accent text-on-accent hover:opacity-85' => $variant === 'primary',
        'border border-line-strong text-ink hover:border-ink' => $variant === 'secondary',
        'bg-white text-ink hover:bg-white/85' => $variant === 'light',
        'border border-white/60 text-white hover:border-white hover:bg-white/10' => $variant === 'outline-light',
        'bg-on-accent text-accent hover:opacity-90' => $variant === 'on-accent',
        $class => $class !== '',
    ])>{{ $label }}</a>
@endif
