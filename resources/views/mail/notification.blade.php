{{--
    Plain HTML email for the CMS notifications (contact form, password reset). No Markdown, so nothing
    a visitor writes can turn into a link or a button; every value is escaped.
    Variables: $heading, $lines (list), $details (label => value), $quote (long text, line breaks kept),
    $action (['label' => …, 'url' => …] or null), $footer (list).
--}}
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f5f5f7;color:#1d1d1f;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px 28px;">
        <h1 style="margin:0 0 16px;font-size:20px;font-weight:600;">{{ $heading }}</h1>
        @foreach ($lines ?? [] as $line)
            <p style="margin:0 0 12px;">{{ $line }}</p>
        @endforeach
        @if (! empty($details))
            <table role="presentation" style="margin:8px 0 16px;border-collapse:collapse;">
                @foreach ($details as $label => $value)
                    <tr>
                        <td style="padding:2px 16px 2px 0;color:#6e6e73;vertical-align:top;">{{ $label }}</td>
                        <td style="padding:2px 0;">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        @if (! empty($quote))
            <div style="margin:0 0 16px;padding:12px 16px;background:#f5f5f7;border-radius:8px;white-space:pre-line;">{{ $quote }}</div>
        @endif
        @if (! empty($action))
            <p style="margin:24px 0;">
                <a href="{{ $action['url'] }}" style="display:inline-block;padding:10px 18px;background:#1d1d1f;color:#ffffff;border-radius:8px;text-decoration:none;font-weight:500;">{{ $action['label'] }}</a>
            </p>
            <p style="margin:0 0 12px;font-size:13px;color:#6e6e73;">Se o botão não funcionar, copie este endereço para o navegador:<br><span style="word-break:break-all;">{{ $action['url'] }}</span></p>
        @endif
        @foreach ($footer ?? [] as $line)
            <p style="margin:0 0 8px;font-size:13px;color:#6e6e73;">{{ $line }}</p>
        @endforeach
    </div>
</body>
</html>
