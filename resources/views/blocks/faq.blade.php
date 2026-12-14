{{--
    Perguntas frequentes. Variables: $data (title, items: [{question, answer}]).
    The title over the questions on a phone, at their left from 1024 px. Each answer opens under its question
    (<details>, no JavaScript); the plus turns into a cross while it is open.
--}}
<section class="site-container grid gap-7 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:gap-16">
    @if ($data['title'])<h2 class="font-display text-title font-semibold text-ink">{{ $data['title'] }}</h2>@endif
    <div @class(['border-b border-line', 'lg:col-start-2' => ! $data['title']])>
        @foreach ($data['items'] ?? [] as $item)
            <details class="group border-t border-line">
                <summary class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-6 py-4 text-lg font-medium text-ink hover:text-body md:text-[19px] [&::-webkit-details-marker]:hidden">
                    <span>{{ $item['question'] }}</span>
                    <svg class="size-5 shrink-0 text-muted transition-transform group-open:rotate-45 motion-reduce:transition-none" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg>
                </summary>
                <div class="rich-text max-w-[40rem] pb-6 text-body">{!! $item['answer'] !!}</div>
            </details>
        @endforeach
    </div>
</section>
