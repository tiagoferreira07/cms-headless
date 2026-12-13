{{--
    Herói. Variables: $data (eyebrow, title, subtitle, image, button_label, button_url).
    One column up to 1024 px (text, then the image), two from there. Its image is the only one that is not lazy:
    the hero is meant to open the page.
--}}
<section class="grid gap-8 py-section lg:grid-cols-2 lg:items-center lg:gap-16">
    <div>
        @if ($data['eyebrow'])<p class="mb-4 text-sm tracking-[0.12em] text-muted uppercase">{{ $data['eyebrow'] }}</p>@endif
        <h1 class="font-serif text-display tracking-tight">{{ $data['title'] }}</h1>
        @if ($data['subtitle'])<p class="mt-5 max-w-xl text-lead text-muted">{{ $data['subtitle'] }}</p>@endif
        @if ($data['button_label'] && $data['button_url'])
            <div class="mt-8">@include('blocks._button', ['label' => $data['button_label'], 'url' => $data['button_url']])</div>
        @endif
    </div>
    @include('blocks._image', ['media' => $data['image'], 'class' => 'aspect-[4/3] w-full object-cover', 'eager' => true])
</section>
