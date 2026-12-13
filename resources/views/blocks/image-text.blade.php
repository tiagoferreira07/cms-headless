{{-- Imagem e texto. Variables: $data (title, body, image, image_position, button_label, button_url). --}}
<section class="grid gap-10 py-12 md:grid-cols-2 md:items-center">
    <div @class(['md:order-2' => $data['image_position'] !== 'direita'])>
        @if ($data['title'])<h2 class="mb-6 font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
        @if ($data['body'])<div class="space-y-4 text-lg leading-relaxed">{!! $data['body'] !!}</div>@endif
        <div class="mt-8">@include('blocks._button', ['label' => $data['button_label'], 'url' => $data['button_url']])</div>
    </div>
    @include('blocks._image', ['media' => $data['image'], 'class' => 'aspect-[4/3] w-full object-cover'])
</section>
