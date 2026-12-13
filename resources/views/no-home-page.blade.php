{{--
    What "/" shows while the site has no published home page: right after an install without demo data,
    or before the client's home page goes live. Neutral on purpose (no demo content, no design of its own)
    and kept out of search engines. Variables: $siteName.
--}}
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $siteName }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; box-sizing: border-box;
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #1d1d1f; background: #f5f5f7; }
        main { max-width: 32rem; }
        h1 { margin: 0 0 8px; font-size: 1.375rem; font-weight: 600; letter-spacing: -0.01em; }
        p { margin: 0; line-height: 1.5; color: #6e6e73; }
        @media (prefers-color-scheme: dark) {
            body { color: #f5f5f7; background: #1d1d1f; }
            p { color: #a1a1a6; }
        }
    </style>
</head>
<body>
    <main>
        <h1>Este site ainda não tem página inicial.</h1>
        <p>Quem gere o site pode criá-la no painel: uma página publicada no endereço /.</p>
    </main>
</body>
</html>
