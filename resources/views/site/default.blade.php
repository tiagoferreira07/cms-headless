{{--
    Layout of a page of the client's site (template "default"). Used by the public site and the live preview.
    Variables: $site, $page, $blocksHtml (the blocks, already drawn by App\Blocks\BlockRenderer), $preview.
    The element with data-cms-blocks must wrap the blocks: the page editor swaps its content while you edit.
--}}
@php
    $seo = $page->seo ?? [];
@endphp
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ ($seo['title'] ?? null) ?: $page->title }} · {{ $site->name }}</title>
    @if ($seo['description'] ?? null)
        <meta name="description" content="{{ $seo['description'] }}">
    @endif
    @if ($preview || ($seo['noindex'] ?? false))
        <meta name="robots" content="noindex, nofollow">
    @endif
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="bg-paper font-sans text-ink antialiased">
    <div class="mx-auto max-w-[1360px] px-5 md:px-10">
        <header class="flex items-baseline justify-between gap-6 border-b border-line py-6">
            <a href="{{ url('/') }}" class="font-serif text-2xl tracking-tight">{{ $site->name }}</a>
        </header>

        <main data-cms-blocks>
{!! $blocksHtml !!}
        </main>

        <footer class="mt-16 border-t border-line py-8 text-sm text-muted">
            © {{ date('Y') }} {{ $site->name }}
        </footer>
    </div>
</body>
</html>
