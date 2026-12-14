{{--
    Lista de coleção. Variables: $data (title, collection, limit, layout, link_label, link_url)
    and $entries (published entries, shaped like the public API: {id, slug, published_at, data}).
    "grelha": one column on a phone, two from 640 px, three from 1024 px: the image, a line of details, the title.
    "lista": one row per entry, with a small image at the side.
    The title is the first of the fields titulo, title or nome; the image the first image field; the line of details
    joins the fields in $detailFields that are filled ("Identidade · 2025" in the demo's Trabalhos).
    The link sits at the right of the title from 768 px, and under the entries, as a button, on a phone.
--}}
@php
    $isList = $data['layout'] === 'lista';
    $link = $data['link_label'] && $data['link_url'] ? ['label' => $data['link_label'], 'url' => $data['link_url']] : null;
    $detailFields = ['categoria', 'category', 'ano', 'year', 'cargo', 'role'];
@endphp
<section class="site-container">
    @include('blocks._heading', ['title' => $data['title'], 'intro' => null, 'link' => $link])
    @if ($link && ! $data['title'])
        <div class="mb-7 hidden justify-end md:mb-10 md:flex">
            <a href="{{ $link['url'] }}" class="inline-flex min-h-11 items-center gap-1.5 text-[15px] font-medium text-ink hover:text-body">{{ $link['label'] }}<span aria-hidden="true">→</span></a>
        </div>
    @endif
    <div @class([
        'grid gap-8 sm:grid-cols-2 lg:grid-cols-3' => ! $isList,
        'divide-y divide-line border-y border-line' => $isList,
    ])>
        @forelse ($entries as $entry)
            @php
                $image = collect($entry['data'])->first(fn ($value) => is_array($value) && isset($value['url']));
                $title = $entry['data']['titulo'] ?? $entry['data']['title'] ?? $entry['data']['nome'] ?? $entry['slug'];
                $details = collect($detailFields)
                    ->map(fn (string $field) => $entry['data'][$field] ?? null)
                    ->filter(fn ($value) => is_string($value) || is_int($value) || is_float($value))
                    ->filter(fn ($value) => trim((string) $value) !== '')
                    ->implode(' · ');
            @endphp
            <article @class(['flex flex-col gap-2.5 md:gap-3.5' => ! $isList, 'flex items-center gap-4 py-4 md:gap-6' => $isList])>
                @include('blocks._image', ['media' => $image, 'class' => $isList
                    ? 'aspect-[4/3] w-24 shrink-0 rounded-[0.625rem] bg-surface object-cover sm:w-32'
                    : 'mb-1 aspect-[4/3] w-full rounded-image bg-surface object-cover md:mb-0',
                    'sizes' => $isList ? '128px' : '(min-width: 1200px) 380px, (min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw'])
                <div @class(['flex flex-col gap-1' => $isList, 'contents' => ! $isList])>
                    @if ($details !== '')<p class="text-[13px] text-muted md:text-sm">{{ $details }}</p>@endif
                    <h3 class="text-lg leading-[1.3] font-semibold tracking-[-0.01em] text-ink md:text-xl md:tracking-[-0.015em]">{{ $title }}</h3>
                </div>
            </article>
        @empty
            @if ($preview)<p class="py-4 text-muted">Sem registos publicados em "{{ $data['collection'] }}".</p>@endif
        @endforelse
    </div>
    @if ($link)
        @include('blocks._button', ['label' => $link['label'], 'url' => $link['url'], 'variant' => 'secondary', 'class' => 'mt-7 w-full md:hidden'])
    @endif
</section>
