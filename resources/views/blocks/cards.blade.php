{{--
    Cartões. Variables: $data (title, intro, columns, cards: [{title, text, image, link}]).
    Without images: numbered cards under a dark rule, a list on a phone (the number at the right of the title) and
    the chosen number of columns from 768 px (2, then 3 or 4 from 1024 px). With images: the image, then the title.
    A card with a link is clickable as a whole: the title's link covers it.
--}}
@php
    $columns = $data['columns'] ?? '3';
    $cards = $data['cards'] ?? [];
    $withImages = collect($cards)->contains(fn (array $card): bool => (bool) ($card['image'] ?? null));
@endphp
<section class="site-container">
    @include('blocks._heading', ['title' => $data['title'], 'intro' => $data['intro'], 'link' => null])
    <div @class([
        'grid md:grid-cols-2 md:gap-8',
        'gap-10' => $withImages,
        'lg:grid-cols-3' => $columns === '3',
        'lg:grid-cols-4' => $columns === '4',
    ])>
        @foreach ($cards as $card)
            <article @class([
                'relative flex flex-col',
                'gap-3' => $withImages,
                'gap-1.5 border-t border-line-strong py-5 first:border-ink last:border-b md:gap-3 md:border-ink md:pt-6 md:pb-0 md:last:border-b-0' => ! $withImages,
            ])>
                @include('blocks._image', ['media' => $card['image'], 'class' => 'mb-2 aspect-[4/3] w-full rounded-image bg-surface object-cover', 'sizes' => '(min-width: 1024px) '.intdiv(1200, max(2, (int) $columns)).'px, (min-width: 768px) 50vw, 100vw'])
                <div @class(['flex items-baseline justify-between gap-4 md:flex-col-reverse md:items-start md:justify-start md:gap-3' => ! $withImages])>
                    <h3 class="font-display text-card font-semibold text-ink">
                        @if ($card['link'])
                            <a href="{{ $card['link'] }}" class="after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">{{ $card['title'] }}</a>
                        @else
                            {{ $card['title'] }}
                        @endif
                    </h3>
                    @if (! $withImages)<span class="shrink-0 font-mono text-xs text-muted md:text-[13px]" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>@endif
                </div>
                @if ($card['text'])<p class="text-body">{{ $card['text'] }}</p>@endif
                @if ($card['link'])<span class="mt-auto hidden pt-1 text-[15px] font-medium text-ink md:block" aria-hidden="true">Saber mais →</span>@endif
            </article>
        @endforeach
    </div>
</section>
