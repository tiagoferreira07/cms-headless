{{--
    Galeria. Variables: $data (title, images: list of media, columns).
    Two columns on a phone; three from 768 px when 3 or 4 are chosen, and four from 1024 px when 4.
--}}
@php($columns = $data['columns'] ?? '3')
<section class="py-section">
    @if ($data['title'])<h2 class="mb-6 font-serif text-title tracking-tight md:mb-8">{{ $data['title'] }}</h2>@endif
    <div @class(['grid grid-cols-2 gap-3 md:gap-4', 'md:grid-cols-3' => $columns !== '2', 'lg:grid-cols-4' => $columns === '4'])>
        @foreach ($data['images'] ?? [] as $image)
            @include('blocks._image', ['media' => $image, 'class' => 'aspect-square w-full object-cover'])
        @endforeach
    </div>
</section>
