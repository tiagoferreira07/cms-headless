{{--
    Demo website. Every text and image comes from the CMS (see DemoSiteController).
    For a client, replace this file with their design, or build a separate frontend on the public API.
    Fonts and colors live in resources/css/app.css.
--}}
@php
    $siteName = $site?->name ?? config('app.name');
    $img = function (?array $media, string $class = '', bool $eager = false): string {
        if (! $media) {
            return '<div class="'.$class.' bg-line"></div>';
        }

        return '<img src="'.e($media['url']).'" alt="'.e($media['alt'] ?? '').'" width="'.e($media['width']).'" height="'.e($media['height']).'" class="'.$class.'"'.($eager ? '' : ' loading="lazy"').'>';
    };
    $date = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->locale('pt_PT')->isoFormat('D MMM YYYY') : '';
    $city = $contacts ? trim(\Illuminate\Support\Str::afterLast($contacts['data']['morada'] ?? '', ' ')) : null;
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
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @fonts
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="bg-paper font-sans text-ink antialiased selection:bg-accent selection:text-paper">
    <div class="mx-auto max-w-[1360px] px-5 md:px-10">
        <header class="flex items-baseline justify-between gap-6 border-b border-line py-6">
            <a href="{{ url('/') }}" class="font-serif text-2xl tracking-tight">{{ $siteName }}</a>
            <nav class="hidden items-baseline gap-8 text-[15px] md:flex" aria-label="Principal">
                @if ($projects)<a href="#trabalho" class="hover:text-accent">Trabalho</a>@endif
                @if ($home['data']['sobre'] ?? $team)<a href="#estudio" class="hover:text-accent">Estúdio</a>@endif
                @if ($articles)<a href="#notas" class="hover:text-accent">Notas</a>@endif
                @if ($contacts)<a href="#contacto" class="hover:text-accent">Contacto</a>@endif
            </nav>
            <a href="{{ route('admin') }}" class="text-[15px] text-muted underline decoration-line underline-offset-4 hover:text-ink">Entrar no painel</a>
        </header>

        @if (! $home && ! $projects && ! $articles)
            <section class="py-32">
                <h1 class="max-w-[16ch] font-serif text-5xl leading-[1.05] tracking-tight md:text-7xl">Ainda não há nada publicado.</h1>
                <p class="mt-8 max-w-xl text-lg text-muted">Entra no painel para criar coleções e registos, ou corre <code class="font-mono text-base text-ink">composer run demo</code> para carregar os dados de demonstração.</p>
                <a href="{{ route('admin') }}" class="mt-10 inline-block border-b border-ink pb-1 text-lg hover:border-accent hover:text-accent">Abrir o painel</a>
            </section>
        @endif

        @if ($home)
            <section class="pt-16 pb-14 md:pt-28 md:pb-20">
                <h1 class="max-w-[17ch] font-serif text-[clamp(2.75rem,7.4vw,7.25rem)] leading-[0.98] tracking-[-0.025em]">
                    {{ $home['data']['titulo'] }}
                    @if ($home['data']['titulo_destaque'] ?? null)
                        <em class="text-accent">{{ $home['data']['titulo_destaque'] }}</em>
                    @endif
                </h1>
                <div class="mt-14 grid gap-8 border-t border-line pt-6 md:grid-cols-12">
                    <ul class="text-sm leading-7 text-muted md:col-span-4">
                        @foreach ($home['data']['servicos'] ?? [] as $service)
                            <li>{{ $service }}</li>
                        @endforeach
                    </ul>
                    @if ($home['data']['subtitulo'] ?? null)
                        <p class="max-w-[46ch] text-xl leading-relaxed md:col-span-6 md:col-start-7">{{ $home['data']['subtitulo'] }}</p>
                    @endif
                </div>
            </section>

            @if ($home['data']['imagem'] ?? null)
                <figure class="pb-24 md:pb-32">
                    {!! $img($home['data']['imagem'], 'aspect-[2/1] w-full object-cover', eager: true) !!}
                    @if ($home['data']['legenda'] ?? null)
                        <figcaption class="mt-3 text-sm text-muted">{{ $home['data']['legenda'] }}</figcaption>
                    @endif
                </figure>
            @endif
        @endif

        @if ($projects)
            <section id="trabalho" class="scroll-mt-8 pb-24 md:pb-36">
                <div class="flex items-baseline justify-between border-b border-ink pb-4">
                    <h2 class="font-serif text-3xl md:text-4xl">Trabalho selecionado</h2>
                    <span class="text-sm text-muted tabular-nums">{{ str_pad(count($projects), 2, '0', STR_PAD_LEFT) }} projetos</span>
                </div>

                <div class="mt-12 flex flex-col gap-20 md:mt-16 md:gap-32">
                    @foreach ($projects as $i => $project)
                        @php $flip = $i % 2 === 1; @endphp
                        <article class="group grid items-end gap-6 md:grid-cols-12 md:gap-10">
                            <div @class(['overflow-hidden md:col-span-7', 'md:order-2 md:col-start-6' => $flip])>
                                {!! $img($project['data']['imagem'] ?? null, 'aspect-[4/3] w-full object-cover transition duration-700 ease-out group-hover:scale-[1.025]') !!}
                            </div>
                            <div @class(['md:col-span-4', 'md:col-start-9' => ! $flip, 'md:order-1 md:col-start-1' => $flip])>
                                <p class="flex gap-3 text-sm text-muted tabular-nums">
                                    <span>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                    <span>{{ collect([$project['data']['categoria'] ?? null, $project['data']['ano'] ?? null])->filter()->join(', ') }}</span>
                                </p>
                                <h3 class="mt-4 font-serif text-3xl leading-tight md:text-4xl">{{ $project['data']['cliente'] ?? $project['data']['titulo'] }}</h3>
                                @if ($project['data']['cliente'] ?? null)
                                    <p class="mt-1 text-lg">{{ $project['data']['titulo'] }}</p>
                                @endif
                                @if ($project['data']['resumo'] ?? null)
                                    <p class="mt-4 leading-relaxed text-muted">{{ $project['data']['resumo'] }}</p>
                                @endif
                                @if ($project['data']['link'] ?? null)
                                    <a href="{{ $project['data']['link'] }}" class="mt-6 inline-block border-b border-ink pb-0.5 text-sm hover:border-accent hover:text-accent" rel="noopener">Ver o projeto</a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if (($home['data']['sobre'] ?? null) || $team)
            <section id="estudio" class="scroll-mt-8 border-t border-ink pt-6 pb-24 md:pb-36">
                <div class="grid gap-10 md:grid-cols-12">
                    <h2 class="text-sm text-muted md:col-span-3">O estúdio</h2>
                    @if ($home['data']['sobre'] ?? null)
                        <p class="font-serif text-3xl leading-snug tracking-tight md:col-span-9 md:text-[2.75rem]">{{ $home['data']['sobre'] }}</p>
                    @endif
                </div>

                @if ($team)
                    <ul class="mt-16 border-t border-line md:mt-24">
                        @foreach ($team as $person)
                            <li class="grid gap-x-10 gap-y-1 border-b border-line py-6 md:grid-cols-12 md:items-baseline">
                                <span class="font-serif text-2xl md:col-span-4">{{ $person['data']['nome'] }}</span>
                                <span class="text-sm text-muted md:col-span-3">{{ $person['data']['cargo'] ?? '' }}</span>
                                <span class="mt-2 leading-relaxed md:col-span-5 md:mt-0">{{ $person['data']['bio'] ?? '' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if ($articles)
            <section id="notas" class="scroll-mt-8 pb-24 md:pb-36">
                <div class="flex items-baseline justify-between border-b border-ink pb-4">
                    <h2 class="font-serif text-3xl md:text-4xl">Notas</h2>
                    <span class="text-sm text-muted">Do nosso diário</span>
                </div>
                <ul>
                    @foreach ($articles as $article)
                        <li class="group grid gap-4 border-b border-line py-8 md:grid-cols-12 md:items-center md:gap-10">
                            <span class="text-sm text-muted tabular-nums md:col-span-2">{{ $date($article['published_at'] ?? null) }}</span>
                            <div class="md:col-span-8">
                                <h3 class="font-serif text-2xl leading-snug group-hover:text-accent md:text-3xl">{{ $article['data']['titulo'] }}</h3>
                                @if ($article['data']['autor']['data']['nome'] ?? null)
                                    <p class="mt-2 text-sm text-muted">por {{ $article['data']['autor']['data']['nome'] }}</p>
                                @endif
                            </div>
                            <div class="hidden overflow-hidden md:col-span-2 md:block">
                                {!! $img($article['data']['imagem'] ?? null, 'aspect-[3/2] w-full object-cover transition duration-700 ease-out group-hover:scale-[1.04]') !!}
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @if ($contacts)
        <footer id="contacto" class="bg-ink text-paper">
            <div class="mx-auto max-w-[1360px] px-5 pt-20 pb-10 md:px-10 md:pt-32">
                <p class="text-sm text-paper/60">Tem um projeto em mente?</p>
                @if ($contacts['data']['email'] ?? null)
                    <a href="mailto:{{ $contacts['data']['email'] }}" class="mt-4 inline-block break-all font-serif text-[clamp(2.25rem,6.5vw,6rem)] leading-none tracking-tight decoration-accent decoration-2 underline-offset-[0.12em] hover:underline">{{ $contacts['data']['email'] }}</a>
                @endif

                <div class="mt-20 grid gap-10 border-t border-paper/20 pt-8 text-[15px] leading-7 md:grid-cols-12">
                    @if ($contacts['data']['morada'] ?? null)
                        <p class="whitespace-pre-line md:col-span-4">{{ $contacts['data']['morada'] }}</p>
                    @endif
                    <p class="md:col-span-4">
                        @if ($contacts['data']['telefone'] ?? null)
                            <a href="tel:{{ preg_replace('/\s+/', '', $contacts['data']['telefone']) }}" class="hover:text-accent">{{ $contacts['data']['telefone'] }}</a><br>
                        @endif
                        <span class="text-paper/60">{{ $contacts['data']['horario'] ?? '' }}</span>
                    </p>
                    <p class="flex gap-6 md:col-span-4 md:justify-end">
                        @if ($contacts['data']['instagram'] ?? null)<a href="{{ $contacts['data']['instagram'] }}" class="hover:text-accent" rel="noopener">Instagram</a>@endif
                        @if ($contacts['data']['linkedin'] ?? null)<a href="{{ $contacts['data']['linkedin'] }}" class="hover:text-accent" rel="noopener">LinkedIn</a>@endif
                    </p>
                </div>

                <p class="mt-20 flex justify-between text-sm text-paper/50">
                    <span>© {{ date('Y') }} {{ $siteName }}</span>
                    @if ($city)<span>{{ $city }}</span>@endif
                </p>
            </div>
        </footer>
    @else
        <footer class="mx-auto max-w-[1360px] px-5 py-10 text-sm text-muted md:px-10">© {{ date('Y') }} {{ $siteName }}</footer>
    @endif
</body>
</html>
