{{--
    Demo website. Every text and image comes from the CMS (see DemoSiteController).
    For a client, replace this file with their design, or build a separate frontend on the public API.
    Fonts and colors live in resources/css/app.css.
--}}
@php
    $siteName = $site?->name ?? config('app.name');
    $img = function (?array $media, string $class = '', bool $eager = false): string {
        if (! $media) {
            return '<div class="'.$class.' bg-tile"></div>';
        }

        return '<img src="'.e($media['url']).'" alt="'.e($media['alt'] ?? '').'" width="'.e($media['width']).'" height="'.e($media['height']).'" class="'.$class.'"'.($eager ? '' : ' loading="lazy"').'>';
    };
    $date = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->locale('pt_PT')->isoFormat('D [de] MMMM') : '';
    $initials = fn (string $name) => collect(explode(' ', $name))->filter()->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->join('');
    $headline = trim(($home['data']['titulo'] ?? '').' '.($home['data']['titulo_destaque'] ?? ''));
    $link = 'underline decoration-1 underline-offset-[0.3em] hover:decoration-2';
@endphp
<!DOCTYPE html>
<html lang="pt-PT" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $siteName }}</title>
    @if ($home['data']['subtitulo'] ?? null)
        <meta name="description" content="{{ $home['data']['subtitulo'] }}">
    @endif
    <meta name="theme-color" content="#2445c8">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @fonts
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="bg-paper font-sans text-[17px] leading-relaxed text-ink antialiased selection:bg-cobalt selection:text-white">
    <div class="bg-cobalt text-white">
        <header class="mx-auto flex max-w-[1320px] flex-wrap items-center justify-between gap-x-8 gap-y-3 px-5 py-6 md:px-10">
            <a href="{{ url('/') }}" class="font-display text-xl font-semibold">{{ $siteName }}</a>
            <nav class="order-last flex w-full gap-6 text-[15px] md:order-none md:w-auto md:gap-8" aria-label="Principal">
                @if ($projects)<a href="#trabalho" class="hover:underline hover:underline-offset-4">Trabalho</a>@endif
                @if (($home['data']['sobre'] ?? null) || $team)<a href="#estudio" class="hover:underline hover:underline-offset-4">Estúdio</a>@endif
                @if ($articles)<a href="#notas" class="hover:underline hover:underline-offset-4">Notas</a>@endif
                @if ($contacts)<a href="#contacto" class="hover:underline hover:underline-offset-4">Contacto</a>@endif
            </nav>
            <a href="{{ route('admin') }}" class="rounded-full bg-white px-4 py-1.5 text-[15px] font-medium text-cobalt hover:bg-tile focus-visible:outline-white">Entrar no painel</a>
        </header>

        @if (! $home && ! $projects && ! $articles)
            <section class="mx-auto max-w-[1320px] px-5 pt-20 pb-28 md:px-10 md:pt-32">
                <h1 class="max-w-[14ch] font-display text-5xl leading-[1.02] font-bold tracking-[-0.03em] md:text-7xl">Ainda não há nada publicado.</h1>
                <p class="mt-8 max-w-xl text-lg text-tile">Entra no painel para criar coleções e registos, ou corre <code class="rounded bg-white/15 px-1.5 py-0.5 text-base text-white">composer run demo</code> para carregar os dados de demonstração.</p>
                <a href="{{ route('admin') }}" class="mt-10 inline-block rounded-full bg-white px-6 py-3 font-medium text-cobalt hover:bg-tile focus-visible:outline-white">Abrir o painel</a>
            </section>
        @endif

        @if ($home)
            <section class="mx-auto max-w-[1320px] px-5 pt-14 pb-16 md:px-10 md:pt-24 md:pb-24">
                <h1 class="max-w-[15ch] font-display text-[clamp(2.75rem,7.6vw,7.5rem)] leading-[0.96] font-bold tracking-[-0.035em] text-balance">{{ $headline }}</h1>
                <div class="mt-12 grid gap-8 md:mt-16 md:grid-cols-12">
                    @if ($home['data']['subtitulo'] ?? null)
                        <p class="max-w-[44ch] text-xl leading-relaxed text-tile md:col-span-6">{{ $home['data']['subtitulo'] }}</p>
                    @endif
                    @if ($home['data']['servicos'] ?? [])
                        <ul class="flex flex-wrap content-start gap-2 md:col-span-5 md:col-start-8" aria-label="Serviços">
                            @foreach ($home['data']['servicos'] as $service)
                                <li class="rounded-full border border-white/40 px-4 py-1.5 text-[15px]">{{ $service }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        @endif
    </div>

    @if ($home['data']['imagem'] ?? null)
        <figure class="bg-[linear-gradient(var(--color-cobalt)_45%,transparent_45%)]">
            <div class="mx-auto max-w-[1320px] px-5 md:px-10">
                {!! $img($home['data']['imagem'], 'aspect-[16/9] w-full object-cover md:aspect-[2/1]', eager: true) !!}
                @if ($home['data']['legenda'] ?? null)
                    <figcaption class="mt-3 text-sm text-muted">{{ $home['data']['legenda'] }}</figcaption>
                @endif
            </div>
        </figure>
    @endif

    <main class="mx-auto max-w-[1320px] px-5 md:px-10">
        @if ($projects)
            <section id="trabalho" class="scroll-mt-6 pt-24 md:pt-36" aria-labelledby="trabalho-titulo">
                <div class="flex flex-wrap items-baseline justify-between gap-4">
                    <h2 id="trabalho-titulo" class="font-display text-4xl font-bold tracking-[-0.02em] md:text-6xl">Trabalho selecionado</h2>
                    <p class="text-muted">{{ count($projects) }} {{ count($projects) === 1 ? 'projeto' : 'projetos' }} recentes</p>
                </div>

                <div class="mt-12 grid gap-x-10 gap-y-16 md:mt-16 md:grid-cols-2 md:gap-y-24">
                    @foreach ($projects as $i => $project)
                        <article @class(['md:mt-40' => $i % 2 === 1])>
                            {!! $img($project['data']['imagem'] ?? null, 'aspect-[4/3] w-full object-cover') !!}
                            <div class="mt-6 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                                <h3 class="font-display text-3xl font-semibold tracking-[-0.02em]">{{ $project['data']['cliente'] ?? $project['data']['titulo'] }}</h3>
                                <p class="text-[15px] text-muted">{{ collect([$project['data']['categoria'] ?? null, $project['data']['ano'] ?? null])->filter()->join(', ') }}</p>
                            </div>
                            @if ($project['data']['cliente'] ?? null)
                                <p class="mt-1 text-lg">{{ $project['data']['titulo'] }}</p>
                            @endif
                            @if ($project['data']['resumo'] ?? null)
                                <p class="mt-3 max-w-[52ch] text-muted">{{ $project['data']['resumo'] }}</p>
                            @endif
                            @if ($project['data']['link'] ?? null)
                                <a href="{{ $project['data']['link'] }}" class="mt-4 inline-block font-medium text-cobalt {{ $link }}" rel="noopener">Ver o projeto</a>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if (($home['data']['sobre'] ?? null) || $team)
            <section id="estudio" class="scroll-mt-6 pt-28 md:pt-44" aria-labelledby="estudio-titulo">
                <h2 id="estudio-titulo" class="font-display text-4xl font-bold tracking-[-0.02em] md:text-6xl">O estúdio</h2>
                @if ($home['data']['sobre'] ?? null)
                    <p class="mt-8 max-w-[34ch] font-display text-2xl leading-snug font-medium tracking-[-0.01em] md:text-4xl">{{ $home['data']['sobre'] }}</p>
                @endif

                @if ($team)
                    <ul class="mt-16 grid gap-x-8 gap-y-12 sm:grid-cols-2 md:mt-24 lg:grid-cols-4">
                        @foreach ($team as $person)
                            <li>
                                @if ($person['data']['foto'] ?? null)
                                    {!! $img($person['data']['foto'], 'aspect-square w-24 object-cover') !!}
                                @else
                                    <span class="grid aspect-square w-24 place-items-center bg-tile font-display text-3xl font-bold text-cobalt" aria-hidden="true">{{ $initials($person['data']['nome']) }}</span>
                                @endif
                                <h3 class="mt-5 font-display text-xl font-semibold">{{ $person['data']['nome'] }}</h3>
                                @if ($person['data']['cargo'] ?? null)
                                    <p class="text-cobalt">{{ $person['data']['cargo'] }}</p>
                                @endif
                                @if ($person['data']['bio'] ?? null)
                                    <p class="mt-3 text-[15px] text-muted">{{ $person['data']['bio'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if ($articles)
            <section id="notas" class="scroll-mt-6 pt-28 pb-28 md:pt-44 md:pb-40" aria-labelledby="notas-titulo">
                <h2 id="notas-titulo" class="font-display text-4xl font-bold tracking-[-0.02em] md:text-6xl">Notas</h2>
                <p class="mt-3 max-w-[50ch] text-muted">O que aprendemos com cada projeto, escrito pela equipa.</p>
                <ul class="mt-12 grid gap-x-10 gap-y-14 md:grid-cols-3">
                    @foreach ($articles as $article)
                        <li>
                            <article>
                                {!! $img($article['data']['imagem'] ?? null, 'aspect-[3/2] w-full object-cover') !!}
                                <p class="mt-5 text-[15px] text-muted">
                                    <time datetime="{{ $article['published_at'] ?? '' }}">{{ $date($article['published_at'] ?? null) }}</time>@if ($article['data']['autor']['data']['nome'] ?? null), por {{ $article['data']['autor']['data']['nome'] }}@endif
                                </p>
                                <h3 class="mt-2 font-display text-2xl leading-tight font-semibold tracking-[-0.01em] text-pretty">{{ $article['data']['titulo'] }}</h3>
                            </article>
                        </li>
                    @endforeach
                </ul>
            </section>
        @else
            <div class="pb-28 md:pb-40"></div>
        @endif
    </main>

    @if ($contacts)
        <footer id="contacto" class="bg-cobalt text-white">
            <div class="mx-auto max-w-[1320px] px-5 pt-20 pb-10 md:px-10 md:pt-28">
                <h2 class="font-display text-4xl font-bold tracking-[-0.02em] md:text-6xl">Tem um projeto em mente?</h2>
                @if ($contacts['data']['email'] ?? null)
                    <a href="mailto:{{ $contacts['data']['email'] }}" class="mt-8 inline-block rounded-full bg-white px-7 py-3.5 text-lg font-medium break-all text-cobalt hover:bg-tile focus-visible:outline-white">{{ $contacts['data']['email'] }}</a>
                @endif

                <div class="mt-20 grid gap-10 border-t border-white/25 pt-8 text-[15px] leading-7 md:grid-cols-3">
                    @if ($contacts['data']['morada'] ?? null)
                        <p class="whitespace-pre-line">{{ $contacts['data']['morada'] }}</p>
                    @endif
                    <p>
                        @if ($contacts['data']['telefone'] ?? null)
                            <a href="tel:{{ preg_replace('/\s+/', '', $contacts['data']['telefone']) }}" class="hover:underline hover:underline-offset-4">{{ $contacts['data']['telefone'] }}</a><br>
                        @endif
                        <span class="text-tile">{{ $contacts['data']['horario'] ?? '' }}</span>
                    </p>
                    <p class="flex gap-6 md:justify-end">
                        @if ($contacts['data']['instagram'] ?? null)<a href="{{ $contacts['data']['instagram'] }}" class="hover:underline hover:underline-offset-4" rel="noopener">Instagram</a>@endif
                        @if ($contacts['data']['linkedin'] ?? null)<a href="{{ $contacts['data']['linkedin'] }}" class="hover:underline hover:underline-offset-4" rel="noopener">LinkedIn</a>@endif
                    </p>
                </div>

                <p class="mt-16 text-sm text-tile">© {{ date('Y') }} {{ $siteName }}</p>
            </div>
        </footer>
    @else
        <footer class="mx-auto max-w-[1320px] px-5 py-10 text-sm text-muted md:px-10">© {{ date('Y') }} {{ $siteName }}</footer>
    @endif
</body>
</html>
