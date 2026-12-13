{{-- Testemunhos. Variables: $data (title, items: [{quote, author, role, photo}]). One column on a phone, two from 768 px. --}}
<section class="py-section">
    @if ($data['title'])<h2 class="mb-6 font-serif text-title tracking-tight md:mb-8">{{ $data['title'] }}</h2>@endif
    <div class="grid gap-10 md:grid-cols-2 md:gap-x-12">
        @foreach ($data['items'] ?? [] as $item)
            <figure class="border-t border-line pt-6">
                <blockquote class="font-serif text-quote">“{{ $item['quote'] }}”</blockquote>
                <figcaption class="mt-5 flex items-center gap-3">
                    @include('blocks._image', ['media' => $item['photo'], 'class' => 'size-11 shrink-0 rounded-full object-cover'])
                    <span>
                        <span class="block">{{ $item['author'] }}</span>
                        @if ($item['role'])<span class="block text-sm text-muted">{{ $item['role'] }}</span>@endif
                    </span>
                </figcaption>
            </figure>
        @endforeach
    </div>
</section>
