{{-- One image from a media field ({url, alt, width, height}), or nothing. --}}
@if ($media)
    <img src="{{ $media['url'] }}" alt="{{ $media['alt'] ?? '' }}" @if ($media['width']) width="{{ $media['width'] }}" height="{{ $media['height'] }}" @endif class="{{ $class ?? '' }}" loading="lazy">
@endif
