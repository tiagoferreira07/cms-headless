{{-- Herói. Variables: $data (eyebrow, title, subtitle, image, button_label, button_url). --}}
<section class="grid gap-10 py-16 md:grid-cols-2 md:items-center md:py-24">
    <div>
        @if ($data['eyebrow'])<p class="mb-4 text-sm uppercase tracking-widest text-muted">{{ $data['eyebrow'] }}</p>@endif
        <h1 class="font-serif text-5xl leading-tight tracking-tight md:text-6xl">{{ $data['title'] }}</h1>
        @if ($data['subtitle'])<p class="mt-6 max-w-xl text-lg text-muted">{{ $data['subtitle'] }}</p>@endif
        <div class="mt-8">@include('blocks._button', ['label' => $data['button_label'], 'url' => $data['button_url']])</div>
    </div>
    @include('blocks._image', ['media' => $data['image'], 'class' => 'aspect-[4/3] w-full object-cover'])
</section>
