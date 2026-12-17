{{--
    Herói. Variables: $data (eyebrow, title, subtitle, image, button_label, button_url).
    Opens a page: the title in large type, the text and the button under it, and the image across the container
    (4:3 on a phone, 16:9 from 768 px). Its image is the only one that is not lazy: the hero is meant to open the page.
--}}
<section class="site-container">
    @if ($data['eyebrow'])<p class="mb-4 text-[13px] font-medium text-muted md:mb-5 md:text-[15px]">{{ $data['eyebrow'] }}</p>@endif
    <h1 class="max-w-[20ch] font-display text-display font-semibold text-ink">{{ $data['title'] }}</h1>
    @if ($data['subtitle'])<p class="mt-5 max-w-[40rem] text-lead text-body md:mt-6">{{ $data['subtitle'] }}</p>@endif
    @if ($data['button_label'] && $data['button_url'])
        <div class="mt-7 md:mt-8">@include('blocks._button', ['label' => $data['button_label'], 'url' => $data['button_url'], 'class' => 'w-full sm:w-auto'])</div>
    @endif
    @include('blocks._image', ['media' => $data['image'], 'class' => 'mt-10 aspect-[4/3] w-full rounded-image bg-surface object-cover md:mt-16 md:aspect-video', 'eager' => true, 'sizes' => '(min-width: 1200px) 1160px, 100vw'])
</section>
