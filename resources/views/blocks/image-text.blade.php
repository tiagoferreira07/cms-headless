{{--
    Imagem e texto. Variables: $data (title, body, image, image_position, button_label, button_url).
    One column on a phone (text, then the image); from 768 px side by side, with the image on the chosen side.
--}}
<section class="site-container grid gap-8 md:grid-cols-2 md:items-center md:gap-12 lg:gap-20">
    <div @class(['md:order-2' => $data['image_position'] !== 'direita'])>
        @if ($data['title'])<h2 class="mb-5 font-display text-title font-semibold text-ink md:mb-6">{{ $data['title'] }}</h2>@endif
        @if ($data['body'])<div class="rich-text text-lead text-body">{!! $data['body'] !!}</div>@endif
        @if ($data['button_label'] && $data['button_url'])
            <div class="mt-7 md:mt-8">@include('blocks._button', ['label' => $data['button_label'], 'url' => $data['button_url'], 'class' => 'w-full sm:w-auto'])</div>
        @endif
    </div>
    @include('blocks._image', ['media' => $data['image'], 'class' => 'aspect-[4/3] w-full rounded-image bg-surface object-cover', 'sizes' => '(min-width: 1200px) 560px, (min-width: 768px) 50vw, 100vw'])
</section>
