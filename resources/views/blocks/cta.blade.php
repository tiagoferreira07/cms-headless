{{-- Chamada para ação. Variables: $data (title, text, button_label, button_url, style). --}}
<section @class([
    'my-12 px-8 py-14 text-center',
    'bg-ink text-paper' => $data['style'] === 'escuro',
    'bg-accent text-paper' => $data['style'] === 'destaque',
    'border border-line' => ! in_array($data['style'], ['escuro', 'destaque'], true),
])>
    <h2 class="font-serif text-4xl tracking-tight">{{ $data['title'] }}</h2>
    @if ($data['text'])<p class="mx-auto mt-4 max-w-xl text-lg opacity-80">{{ $data['text'] }}</p>@endif
    <a href="{{ $data['button_url'] }}" @class([
        'mt-8 inline-block rounded-full bg-paper px-6 py-3 text-ink hover:opacity-90',
        'focus-visible:outline-paper' => in_array($data['style'], ['escuro', 'destaque'], true),
    ])>{{ $data['button_label'] }}</a>
</section>
