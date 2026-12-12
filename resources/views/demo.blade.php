{{--
    Demo website. Every text and image comes from the CMS (see DemoSiteController).
    For a client, replace this file with their design or build a separate frontend on the public API.
--}}
@php
    $img = fn ($media, $class = '') => $media
        ? '<img src="'.e($media['url']).'" alt="'.e($media['alt'] ?? '').'" width="'.e($media['width']).'" height="'.e($media['height']).'" class="'.$class.'" loading="lazy">'
        : '<div class="'.$class.' bg-stone-200"></div>';
    $siteName = $site?->name ?? config('app.name');
@endphp
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $siteName }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="bg-stone-50 font-sans text-stone-900 antialiased">
    <header class="border-b border-stone-200 bg-white">
        <nav class="mx-auto flex max-w-6xl items-center justify-between gap-6 px-6 py-4">
            <a href="{{ url('/') }}" class="text-lg font-semibold">{{ $siteName }}</a>
            <div class="flex items-center gap-5 text-sm">
                @if ($projects)<a href="#projetos" class="hover:underline">Projetos</a>@endif
                @if ($team)<a href="#equipa" class="hover:underline">Equipa</a>@endif
                @if ($articles)<a href="#artigos" class="hover:underline">Artigos</a>@endif
                @if ($contacts)<a href="#contactos" class="hover:underline">Contactos</a>@endif
                <a href="{{ route('admin') }}" class="rounded-md bg-stone-900 px-3 py-1.5 text-white">Painel</a>
            </div>
        </nav>
    </header>

    <main>
        @if (! $home && ! $projects && ! $articles)
            <section class="mx-auto max-w-3xl px-6 py-24 text-center">
                <h1 class="text-4xl font-semibold tracking-tight">{{ $siteName }}</h1>
                <p class="mt-4 text-stone-600">Ainda não há conteúdo publicado. Entra no painel para criar coleções e registos, ou corre <code class="rounded bg-stone-200 px-1.5 py-0.5 text-sm">php artisan db:seed</code> para carregar os dados de demonstração.</p>
                <a href="{{ route('admin') }}" class="mt-8 inline-block rounded-md bg-stone-900 px-5 py-3 text-white">Abrir o painel</a>
            </section>
        @endif

        @if ($home)
            <section class="mx-auto grid max-w-6xl items-center gap-10 px-6 py-20 md:grid-cols-2">
                <div>
                    <h1 class="text-4xl font-semibold tracking-tight md:text-5xl">{{ $home['data']['titulo'] ?? '' }}</h1>
                    @if (! empty($home['data']['subtitulo']))
                        <p class="mt-5 text-lg text-stone-600">{{ $home['data']['subtitulo'] }}</p>
                    @endif
                    @if (! empty($home['data']['botao_texto']) && ! empty($home['data']['botao_link']))
                        <a href="{{ $home['data']['botao_link'] }}" class="mt-8 inline-block rounded-md bg-stone-900 px-5 py-3 text-white">{{ $home['data']['botao_texto'] }}</a>
                    @endif
                </div>
                {!! $img($home['data']['imagem'] ?? null, 'aspect-[3/2] w-full rounded-xl object-cover') !!}
            </section>
        @endif

        @if ($projects)
            <section id="projetos" class="border-t border-stone-200 bg-white">
                <div class="mx-auto max-w-6xl px-6 py-16">
                    <h2 class="text-2xl font-semibold">Projetos</h2>
                    <div class="mt-8 grid gap-8 sm:grid-cols-2">
                        @foreach ($projects as $project)
                            <article>
                                {!! $img($project['data']['imagem'] ?? null, 'aspect-[3/2] w-full rounded-lg object-cover') !!}
                                <p class="mt-4 text-sm text-stone-500">{{ collect([$project['data']['categoria'] ?? null, $project['data']['ano'] ?? null, $project['data']['cliente'] ?? null])->filter()->join(' · ') }}</p>
                                <h3 class="mt-1 text-lg font-semibold">{{ $project['data']['titulo'] }}</h3>
                                <p class="mt-1 text-stone-600">{{ $project['data']['resumo'] ?? '' }}</p>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($team)
            <section id="equipa" class="border-t border-stone-200">
                <div class="mx-auto max-w-6xl px-6 py-16">
                    <h2 class="text-2xl font-semibold">Equipa</h2>
                    <div class="mt-8 grid gap-8 sm:grid-cols-3">
                        @foreach ($team as $person)
                            <div>
                                {!! $img($person['data']['foto'] ?? null, 'aspect-square w-full rounded-lg object-cover') !!}
                                <h3 class="mt-3 font-semibold">{{ $person['data']['nome'] }}</h3>
                                <p class="text-sm text-stone-500">{{ $person['data']['cargo'] ?? '' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($articles)
            <section id="artigos" class="border-t border-stone-200 bg-white">
                <div class="mx-auto max-w-6xl px-6 py-16">
                    <h2 class="text-2xl font-semibold">Artigos</h2>
                    <div class="mt-8 grid gap-8 md:grid-cols-3">
                        @foreach ($articles as $article)
                            <article>
                                {!! $img($article['data']['imagem'] ?? null, 'aspect-[3/2] w-full rounded-lg object-cover') !!}
                                <p class="mt-4 text-sm text-stone-500">
                                    {{ isset($article['published_at']) ? \Illuminate\Support\Carbon::parse($article['published_at'])->locale('pt_PT')->isoFormat('D MMM YYYY') : '' }}
                                    @if (! empty($article['data']['autor']['data']['nome'])) · {{ $article['data']['autor']['data']['nome'] }} @endif
                                </p>
                                <h3 class="mt-1 text-lg font-semibold">{{ $article['data']['titulo'] }}</h3>
                                <p class="mt-1 text-stone-600">{{ $article['data']['resumo'] ?? '' }}</p>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($contacts)
            <section id="contactos" class="border-t border-stone-200">
                <div class="mx-auto grid max-w-6xl gap-8 px-6 py-16 md:grid-cols-3">
                    <h2 class="text-2xl font-semibold">Contactos</h2>
                    <div class="space-y-1 text-stone-700">
                        @if (! empty($contacts['data']['email']))<p><a href="mailto:{{ $contacts['data']['email'] }}" class="underline">{{ $contacts['data']['email'] }}</a></p>@endif
                        @if (! empty($contacts['data']['telefone']))<p>{{ $contacts['data']['telefone'] }}</p>@endif
                        @if (! empty($contacts['data']['horario']))<p class="text-stone-500">{{ $contacts['data']['horario'] }}</p>@endif
                    </div>
                    @if (! empty($contacts['data']['morada']))
                        <p class="whitespace-pre-line text-stone-700">{{ $contacts['data']['morada'] }}</p>
                    @endif
                </div>
            </section>
        @endif
    </main>

    <footer class="border-t border-stone-200 bg-white">
        <p class="mx-auto max-w-6xl px-6 py-6 text-sm text-stone-500">© {{ date('Y') }} {{ $siteName }}</p>
    </footer>
</body>
</html>
