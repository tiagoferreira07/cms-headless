{{--
    Lista de coleção. Variables: $data (title, collection, limit, layout, link_label, link_url)
    and $entries (published entries, shaped like the public API: {id, slug, published_at, data}).
--}}
<section class="py-12">
    <div class="flex items-baseline justify-between gap-6">
        @if ($data['title'])<h2 class="font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
        @if ($data['link_label'] && $data['link_url'])<a href="{{ $data['link_url'] }}" class="hover:text-accent">{{ $data['link_label'] }} →</a>@endif
    </div>
    <div @class(['mt-8', 'grid gap-6 md:grid-cols-3' => $data['layout'] !== 'lista', 'divide-y divide-line' => $data['layout'] === 'lista'])>
        @forelse ($entries as $entry)
            @php
                $image = collect($entry['data'])->first(fn ($value) => is_array($value) && isset($value['url']));
                $title = $entry['data']['titulo'] ?? $entry['data']['title'] ?? $entry['data']['nome'] ?? $entry['slug'];
            @endphp
            <article class="py-2">
                @include('blocks._image', ['media' => $image, 'class' => 'mb-3 aspect-[4/3] w-full object-cover'])
                <h3 class="text-lg">{{ $title }}</h3>
            </article>
        @empty
            @if ($preview)<p class="text-muted">Sem registos publicados em "{{ $data['collection'] }}".</p>@endif
        @endforelse
    </div>
</section>
