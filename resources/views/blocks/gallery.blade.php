{{--
    Galeria. Variables: $data (title, images: list of media, columns).
    Two columns on a phone; three from 768 px when 3 or 4 are chosen, and four from 1024 px when 4.
--}}
@php($columns = $data['columns'] ?? '3')
<section class="site-container">
    @include('blocks._heading', ['title' => $data['title'], 'intro' => null, 'link' => null])
    <div @class(['grid grid-cols-2 gap-3 md:gap-5', 'md:grid-cols-3' => $columns !== '2', 'lg:grid-cols-4' => $columns === '4'])>
        @foreach ($data['images'] ?? [] as $image)
            @include('blocks._image', ['media' => $image, 'class' => 'aspect-[4/3] w-full rounded-image bg-surface object-cover'])
        @endforeach
    </div>
</section>
