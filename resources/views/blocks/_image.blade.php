{{--
    One image from a media field ({url, alt, width, height}), or nothing. The alt text is the one saved with the file.
    $class: classes for the <img>; give it an aspect ratio (aspect-*) so the space is kept while it loads,
    also when the file's size is unknown. $eager: true only for the image at the top of the page (the hero),
    which loads at once and first; every other image waits until it is about to scroll into view.
--}}
@if ($media)
    <img src="{{ $media['url'] }}" alt="{{ $media['alt'] ?? '' }}" @if ($media['width'] ?? null) width="{{ $media['width'] }}" height="{{ $media['height'] }}" @endif class="{{ $class ?? '' }}" @if ($eager ?? false) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
@endif
