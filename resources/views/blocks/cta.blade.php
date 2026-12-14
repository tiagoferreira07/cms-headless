{{--
    Chamada para ação. Variables: $data (title, text, button_label, button_url, style).
    A box with rounded corners, a little wider than the text: the title and the text at the left, the button at the
    right from 768 px (under them, as wide as the box, on a phone).
    "destaque": the accent color ("Cor de destaque"), "escuro": near black, "claro": light grey with the main button.
    On the filled boxes the focus ring turns light (--focus-ring).
--}}
@php
    $style = $data['style'] ?? 'claro';
    $button = match ($style) {
        'destaque' => 'on-accent',
        'escuro' => 'light',
        default => 'primary',
    };
@endphp
<section class="site-container-wide">
    <div @class([
        'flex flex-col gap-6 rounded-panel px-6 py-10 md:flex-row md:flex-wrap md:items-end md:justify-between md:gap-10 md:px-[clamp(2rem,5vw,4rem)] md:py-[clamp(3rem,6vw,5.5rem)]',
        'bg-accent text-on-accent [--focus-ring:var(--color-on-accent)]' => $style === 'destaque',
        'bg-night text-white [--focus-ring:#fff]' => $style === 'escuro',
        'bg-surface text-ink' => $style === 'claro',
    ])>
        <div class="max-w-[40rem]">
            <h2 class="font-display text-headline font-semibold">{{ $data['title'] }}</h2>
            @if ($data['text'])<p @class(['mt-3.5 text-lead md:mt-4', 'opacity-85' => $style !== 'claro', 'text-body' => $style === 'claro'])>{{ $data['text'] }}</p>@endif
        </div>
        @include('blocks._button', ['label' => $data['button_label'], 'url' => $data['button_url'], 'variant' => $button, 'class' => 'w-full sm:w-auto md:h-[52px] md:px-[26px] md:text-base'])
    </div>
</section>
