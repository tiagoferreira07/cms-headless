<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ config('app.name') }} · Painel</title>
    {{-- The nonce lets this script run under the panel's Content-Security-Policy (App\Http\Middleware\SecurityHeaders). --}}
    <script nonce="{{ Vite::cspNonce() }}">
        {{-- Set the theme before the panel loads, so a dark page never flashes white. --}}
        (function () {
            var theme = localStorage.getItem('cms:theme') || 'system';
            if (theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    @fonts
    @vite(['resources/css/admin.css', 'resources/js/admin/main.js'])
</head>
<body class="bg-canvas text-ink font-sans antialiased">
    <div id="admin"></div>
</body>
</html>
