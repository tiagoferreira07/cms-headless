{{--
    Testemunhos. Variables: $data (title, items: [{quote, author, role, photo}]).
    A grey band across the page; one quote under the other on a phone, two from 768 px and three from 1024 px.
--}}
<section class="bg-surface py-16 md:py-28">
    <div class="site-container">
        @if ($data['title'])<h2 class="mb-8 font-display text-title font-semibold text-ink md:mb-14">{{ $data['title'] }}</h2>@endif
        <div class="grid gap-9 md:grid-cols-2 md:gap-10 lg:grid-cols-3">
            @foreach ($data['items'] ?? [] as $item)
                <figure class="flex flex-col gap-4 md:gap-6">
                    <blockquote class="text-quote text-ink">«{{ $item['quote'] }}»</blockquote>
                    <figcaption class="mt-auto flex items-center gap-3 text-sm text-muted">
                        @include('blocks._image', ['media' => $item['photo'], 'class' => 'size-11 shrink-0 rounded-full bg-paper object-cover', 'sizes' => '44px'])
                        <span>
                            <span class="block font-medium text-ink">{{ $item['author'] }}</span>
                            @if ($item['role']){{ $item['role'] }}@endif
                        </span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>
