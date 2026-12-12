{{-- Galeria. Variables: $data (title, images: list of media, columns). --}}
<section class="py-12">
    @if ($data['title'])<h2 class="mb-8 font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
    <div @class(['grid gap-4 grid-cols-2', 'md:grid-cols-3' => ($data['columns'] ?? '3') === '3', 'md:grid-cols-4' => $data['columns'] === '4'])>
        @foreach ($data['images'] ?? [] as $image)
            @include('blocks._image', ['media' => $image, 'class' => 'aspect-square w-full object-cover'])
        @endforeach
    </div>
</section>
