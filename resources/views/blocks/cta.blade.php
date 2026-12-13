{{--
    Chamada para ação. Variables: $data (title, text, button_label, button_url, style).
    "claro": a box with a border and the dark button; "escuro" and "destaque": a filled box with a light button
    (and a light focus ring, through --focus-ring).
--}}
@php($filled = in_array($data['style'], ['escuro', 'destaque'], true))
<section @class([
    'my-section px-5 py-14 text-center sm:px-10 md:py-20',
    'bg-ink text-paper' => $data['style'] === 'escuro',
    'bg-accent text-paper' => $data['style'] === 'destaque',
    '[--focus-ring:var(--color-paper)]' => $filled,
    'border border-line' => ! $filled,
])>
    <h2 class="mx-auto max-w-3xl font-serif text-headline tracking-tight">{{ $data['title'] }}</h2>
    @if ($data['text'])<p class="mx-auto mt-4 max-w-xl text-lead opacity-80">{{ $data['text'] }}</p>@endif
    @if ($data['button_label'] && $data['button_url'])
        <a href="{{ $data['button_url'] }}" @class([
            'mt-8 inline-flex min-h-11 items-center justify-center rounded-full px-6 py-2.5 text-[15px]',
            'bg-paper text-ink hover:opacity-90' => $filled,
            'bg-ink text-paper hover:bg-accent' => ! $filled,
        ])>{{ $data['button_label'] }}</a>
    @endif
</section>
