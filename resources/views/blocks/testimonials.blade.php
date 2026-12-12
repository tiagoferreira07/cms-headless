{{-- Testemunhos. Variables: $data (title, items: [{quote, author, role, photo}]). --}}
<section class="py-12">
    @if ($data['title'])<h2 class="mb-8 font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
    <div class="grid gap-8 md:grid-cols-2">
        @foreach ($data['items'] ?? [] as $item)
            <figure>
                <blockquote class="font-serif text-2xl leading-snug">“{{ $item['quote'] }}”</blockquote>
                <figcaption class="mt-4 flex items-center gap-3 text-muted">
                    @include('blocks._image', ['media' => $item['photo'], 'class' => 'size-10 rounded-full object-cover'])
                    <span>{{ $item['author'] }}@if ($item['role']), {{ $item['role'] }}@endif</span>
                </figcaption>
            </figure>
        @endforeach
    </div>
</section>
