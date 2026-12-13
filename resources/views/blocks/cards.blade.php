{{-- Cartões. Variables: $data (title, intro, columns, cards: [{title, text, image, link}]). --}}
<section class="py-12">
    @if ($data['title'])<h2 class="font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
    @if ($data['intro'])<p class="mt-4 max-w-2xl text-lg text-muted">{{ $data['intro'] }}</p>@endif
    <div @class(['mt-8 grid gap-6', 'md:grid-cols-2' => $data['columns'] === '2', 'md:grid-cols-3' => ($data['columns'] ?? '3') === '3', 'md:grid-cols-4' => $data['columns'] === '4'])>
        @foreach ($data['cards'] ?? [] as $card)
            <article class="border-t border-line pt-6">
                @include('blocks._image', ['media' => $card['image'], 'class' => 'mb-4 aspect-[4/3] w-full object-cover'])
                <h3 class="text-xl">
                    @if ($card['link'])<a href="{{ $card['link'] }}" class="hover:text-accent">{{ $card['title'] }}</a>@else{{ $card['title'] }}@endif
                </h3>
                @if ($card['text'])<p class="mt-2 text-muted">{{ $card['text'] }}</p>@endif
            </article>
        @endforeach
    </div>
</section>
