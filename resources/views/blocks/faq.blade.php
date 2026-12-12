{{-- Perguntas frequentes. Variables: $data (title, items: [{question, answer}]). --}}
<section class="max-w-3xl py-12">
    @if ($data['title'])<h2 class="mb-8 font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
    @foreach ($data['items'] ?? [] as $item)
        <details class="border-t border-line py-4">
            <summary class="cursor-pointer text-lg">{{ $item['question'] }}</summary>
            <div class="mt-3 space-y-3 text-muted">{!! $item['answer'] !!}</div>
        </details>
    @endforeach
</section>
