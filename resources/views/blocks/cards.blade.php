{{--
    Cartões. Variables: $data (title, intro, columns, cards: [{title, text, image, link}]).
    One column on a phone, two from 640 px, then the chosen number of columns (3 from 768 px, 4 from 1024 px).
    A card with a link is clickable as a whole: the title's link covers it.
--}}
@php($columns = $data['columns'] ?? '3')
<section class="py-section">
    @if ($data['title'])<h2 class="font-serif text-title tracking-tight">{{ $data['title'] }}</h2>@endif
    @if ($data['intro'])<p class="mt-4 max-w-2xl text-lead text-muted">{{ $data['intro'] }}</p>@endif
    <div @class([
        'grid gap-x-6 gap-y-10 sm:grid-cols-2',
        'mt-8 md:mt-10' => $data['title'] || $data['intro'],
        'md:grid-cols-3' => $columns === '3',
        'lg:grid-cols-4' => $columns === '4',
    ])>
        @foreach ($data['cards'] ?? [] as $card)
            <article class="relative border-t border-line pt-5">
                @include('blocks._image', ['media' => $card['image'], 'class' => 'mb-4 aspect-[4/3] w-full object-cover'])
                <h3 class="text-xl">
                    @if ($card['link'])
                        <a href="{{ $card['link'] }}" class="after:absolute after:inset-0 hover:text-accent focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">{{ $card['title'] }}</a>
                    @else
                        {{ $card['title'] }}
                    @endif
                </h3>
                @if ($card['text'])<p class="mt-2 text-muted">{{ $card['text'] }}</p>@endif
            </article>
        @endforeach
    </div>
</section>
