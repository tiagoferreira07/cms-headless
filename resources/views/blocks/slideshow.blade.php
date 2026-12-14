{{--
    Slideshow. Variables: $data (slides: [{kind, image, image_mobile, video, eyebrow, title, text, button_label,
    button_url, button2_label, button2_url, align}], height, autoplay, interval, overlay). App\Blocks\SlideshowBlock.
    Runs edge to edge. A slide is a photo (with an optional portrait photo for phones) or a video, which plays
    muted and in a loop with the photo as its cover. Empty values: height "ecrã inteiro", autoplay off,
    6 seconds a slide, 30 % darker.

    Without JavaScript the first slide shows and works; the controls stay hidden. resources/js/site/slideshow.js
    adds the arrows, the progress bars (buttons), the counter, the pause button, the keyboard (left and right
    arrows) and swiping. It only moves on its own when "Passar sozinho" is on and the visitor does not prefer
    reduced motion, stops while the mouse is over it or a control has keyboard focus, and only plays the video of
    the slide on screen. Styles in resources/css/site/slideshow.css; as the first block of a page the header can
    sit on top of it (resources/css/site/header.css).
--}}
@php
    $slides = array_values(array_filter($data['slides'] ?? [], 'is_array'));
    $count = count($slides);
    $height = match ($data['height'] ?? null) {
        'grande' => 'grande',
        'média' => 'media',
        default => 'ecra-inteiro',
    };
    $interval = max(3, min(15, (int) ($data['interval'] ?? 6)));
    $overlay = max(0, min(80, (int) ($data['overlay'] ?? 30))) / 100;
    $autoplay = (bool) ($data['autoplay'] ?? false) && $count > 1;
    $isVideo = fn (array $slide): bool => ($slide['kind'] ?? null) === 'vídeo' && ! empty($slide['video']['url']);
    $hasVideo = collect($slides)->contains($isVideo);
    $what = $autoplay ? 'o slideshow' : 'o vídeo';
    $iconButton = 'inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-white/45 text-white hover:border-white hover:bg-white/10';
@endphp
@if ($count)
    <section class="slideshow" aria-roledescription="carousel" aria-label="Destaques" data-slideshow data-height="{{ $height }}" data-interval="{{ $interval }}" @if ($autoplay) data-autoplay @endif style="--overlay: {{ $overlay }}; --interval: {{ $interval }}s">
        @if ($count > 1 || $hasVideo)
            <div class="slideshow-controls" data-slideshow-controls hidden>
                <div class="site-container flex items-end gap-4 md:flex-wrap md:justify-between md:gap-x-10 md:gap-y-4">
                    @if ($count > 1)
                        <div class="flex min-w-0 flex-1 gap-2 md:max-w-[38.75rem] md:basis-[26.25rem] md:gap-4">
                            @foreach ($slides as $index => $slide)
                                <button type="button" class="slideshow-dot" aria-label="Ver o slide {{ $index + 1 }}: {{ $slide['title'] ?? '' }}" aria-current="{{ $index === 0 ? 'true' : 'false' }}" data-slide-dot="{{ $index }}">
                                    <span class="slideshow-dot-bar" aria-hidden="true"><span class="slideshow-dot-fill"></span></span>
                                    <span class="slideshow-dot-label" aria-hidden="true">{{ $slide['title'] ?? '' }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                    <div class="ml-auto flex items-center gap-2">
                        @if ($count > 1)
                            <span class="mr-1 font-mono text-xs leading-11 text-white/85 md:mr-2 md:text-[13px]" aria-hidden="true">
                                <span class="hidden md:inline" data-slideshow-counter="long">{{ sprintf('%02d / %02d', 1, $count) }}</span><span class="md:hidden" data-slideshow-counter="short">1/{{ $count }}</span>
                            </span>
                            <button type="button" class="{{ $iconButton }} max-md:hidden" aria-label="Slide anterior" data-slideshow-prev>
                                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                            </button>
                            <button type="button" class="{{ $iconButton }} max-md:hidden" aria-label="Slide seguinte" data-slideshow-next>
                                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            </button>
                        @endif
                        @if ($autoplay || $hasVideo)
                            <button type="button" class="{{ $iconButton }}" aria-label="Pausar {{ $what }}" data-label-pause="Pausar {{ $what }}" data-label-play="Continuar {{ $what }}" data-slideshow-toggle>
                                <svg class="slideshow-icon-pause size-3.5 md:size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg>
                                <svg class="slideshow-icon-play size-3.5 md:size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5.5v13a1 1 0 0 0 1.5.86l10.4-6.5a1 1 0 0 0 0-1.72L8.5 4.64A1 1 0 0 0 7 5.5z"/></svg>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div class="slideshow-track" aria-live="{{ $autoplay ? 'off' : 'polite' }}" data-slideshow-track>
            @foreach ($slides as $index => $slide)
                @php
                    $image = $slide['image'] ?? null;
                    $mobileImage = $slide['image_mobile'] ?? null;
                    $cover = $image ?? $mobileImage;
                    $isFirst = $index === 0;
                    $centered = ($slide['align'] ?? null) === 'centro';
                    $buttons = array_filter([
                        ['label' => $slide['button_label'] ?? null, 'url' => $slide['button_url'] ?? null, 'variant' => 'light'],
                        ['label' => $slide['button2_label'] ?? null, 'url' => $slide['button2_url'] ?? null, 'variant' => 'outline-light'],
                    ], fn (array $button): bool => $button['label'] && $button['url']);
                    $video = $isVideo($slide) ? $slide['video'] : null;
                    // Smaller copies (srcset): a landscape photo on a phone held upright fills the screen's height,
                    // so it is drawn about 1.5 times as wide as the screen is tall.
                    $coverSources = $cover ? \App\Support\ResponsiveImage::sources($cover) : null;
                    $mobileSources = $image && $mobileImage ? \App\Support\ResponsiveImage::sources($mobileImage) : null;
                @endphp
                <div class="slideshow-slide" role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} de {{ $count }}" data-slide @if ($isFirst) data-current @endif @if ($centered) data-align="center" @endif>
                    <div class="slideshow-media">
                        @if ($video)
                            <video muted loop playsinline preload="{{ $isFirst ? 'metadata' : 'none' }}" @if ($cover) poster="{{ \App\Support\ResponsiveImage::url($cover, 1600) }}" @endif aria-hidden="true" data-slide-video>
                                <source src="{{ $video['url'] }}" @if ($video['mime_type'] ?? null) type="{{ $video['mime_type'] }}" @endif>
                            </video>
                        @elseif ($cover)
                            <picture>
                                @if ($mobileSources)
                                    <source media="(max-width: 767px)" srcset="{{ $mobileSources['srcset'] ?? $mobileSources['src'] }}" sizes="100vw" @if ($mobileImage['width'] ?? null) width="{{ $mobileImage['width'] }}" height="{{ $mobileImage['height'] }}" @endif>
                                @endif
                                <img src="{{ $coverSources['src'] }}" @if ($coverSources['srcset']) srcset="{{ $coverSources['srcset'] }}" sizes="{{ $mobileSources ? '100vw' : '(max-width: 767px) 150vh, 100vw' }}" @endif alt="{{ $cover['alt'] ?? '' }}" @if ($cover['width'] ?? null) width="{{ $cover['width'] }}" height="{{ $cover['height'] }}" @endif @if ($isFirst) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
                            </picture>
                        @endif
                    </div>
                    <div class="slideshow-shade" aria-hidden="true"></div>
                    <div class="site-container relative">
                        <div @class(['flex flex-col', 'items-center text-center' => $centered])>
                            @if ($slide['eyebrow'] ?? null)
                                <p class="mb-3.5 text-[13px] font-medium text-white/85 md:mb-5 md:text-[15px]">{{ $slide['eyebrow'] }}</p>
                            @endif
                            @if ($isFirst)
                                <h1 @class(['font-display text-display font-semibold', 'max-w-[16ch]' => $centered, 'max-w-[18ch]' => ! $centered])>{{ $slide['title'] ?? '' }}</h1>
                            @else
                                <h2 @class(['font-display text-display font-semibold', 'max-w-[16ch]' => $centered, 'max-w-[18ch]' => ! $centered])>{{ $slide['title'] ?? '' }}</h2>
                            @endif
                            @if ($slide['text'] ?? null)
                                <p class="mt-4 max-w-[32.5rem] text-base text-white/85 md:mt-6 md:text-[19px]">{{ $slide['text'] }}</p>
                            @endif
                            @if ($buttons)
                                <div @class(['mt-6 flex w-full flex-col gap-2.5 sm:w-auto sm:flex-row sm:flex-wrap sm:gap-3 md:mt-8', 'sm:justify-center' => $centered])>
                                    @foreach ($buttons as $button)
                                        @include('blocks._button', $button + ['class' => 'w-full sm:w-auto'])
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
