{{-- Perguntas frequentes. Variables: $data (title, items: [{question, answer}]). Each answer opens under its question. --}}
<section class="max-w-3xl py-section">
    @if ($data['title'])<h2 class="mb-6 font-serif text-title tracking-tight md:mb-8">{{ $data['title'] }}</h2>@endif
    <div class="border-b border-line">
        @foreach ($data['items'] ?? [] as $item)
            <details class="group border-t border-line">
                <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-3 text-lg hover:text-accent [&::-webkit-details-marker]:hidden">
                    <span>{{ $item['question'] }}</span>
                    <svg class="size-4 shrink-0 group-open:rotate-180" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                </summary>
                <div class="rich-text pb-6 text-muted">{!! $item['answer'] !!}</div>
            </details>
        @endforeach
    </div>
</section>
