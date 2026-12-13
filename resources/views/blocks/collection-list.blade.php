{{--
    Lista de coleção. Variables: $data (title, collection, limit, layout, link_label, link_url)
    and $entries (published entries, shaped like the public API: {id, slug, published_at, data}).
    "grelha": one column on a phone, two from 640 px, three from 1024 px. "lista": one row per entry,
    with a small image at the side.
--}}
@php
    $isList = $data['layout'] === 'lista';
@endphp
<section class="py-section">
    @if ($data['title'] || ($data['link_label'] && $data['link_url']))
        <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
            @if ($data['title'])<h2 class="font-serif text-title tracking-tight">{{ $data['title'] }}</h2>@endif
            @if ($data['link_label'] && $data['link_url'])
                <a href="{{ $data['link_url'] }}" class="inline-flex min-h-11 items-center gap-1.5 hover:text-accent">{{ $data['link_label'] }} <span aria-hidden="true">→</span></a>
            @endif
        </div>
    @endif
    <div @class([
        'mt-6 md:mt-8',
        'grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3' => ! $isList,
        'divide-y divide-line border-y border-line' => $isList,
    ])>
        @forelse ($entries as $entry)
            @php
                $image = collect($entry['data'])->first(fn ($value) => is_array($value) && isset($value['url']));
                $title = $entry['data']['titulo'] ?? $entry['data']['title'] ?? $entry['data']['nome'] ?? $entry['slug'];
            @endphp
            <article @class(['flex items-center gap-4 py-4' => $isList])>
                @include('blocks._image', ['media' => $image, 'class' => $isList ? 'aspect-[4/3] w-24 shrink-0 object-cover sm:w-32' : 'mb-4 aspect-[4/3] w-full object-cover'])
                <h3 class="text-lg">{{ $title }}</h3>
            </article>
        @empty
            @if ($preview)<p class="py-4 text-muted">Sem registos publicados em "{{ $data['collection'] }}".</p>@endif
        @endforelse
    </div>
</section>
