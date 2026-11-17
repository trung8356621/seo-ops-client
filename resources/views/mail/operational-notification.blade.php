@php
    // Laravel mail views reserve $message as Illuminate\Mail\Message — never echo it.
    $safeTitle = is_string($title ?? null) ? $title : '';
    $safeWebsite = is_string($website ?? null) ? $website : '';
    $safeStatus = is_string($status ?? null) ? $status : '';
    $safeBody = is_string($bodyText ?? null) ? $bodyText : '';
    $safeOccurredAt = is_string($occurredAt ?? null) ? $occurredAt : '';
    $safeLink = is_string($link ?? null) ? $link : '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $safeTitle }}</title>
</head>
<body style="font-family: system-ui, -apple-system, Segoe UI, sans-serif; line-height: 1.5; color: #111; padding: 24px;">
    <h1 style="font-size: 18px; margin: 0 0 16px;">{{ $safeTitle }}</h1>
    <table style="border-collapse: collapse; width: 100%; max-width: 640px;">
        <tr>
            <td style="padding: 6px 0; font-weight: 600; width: 120px;">Website</td>
            <td style="padding: 6px 0;">{{ $safeWebsite !== '' ? $safeWebsite : '—' }}</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; font-weight: 600;">Status</td>
            <td style="padding: 6px 0;">{{ $safeStatus }}</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; font-weight: 600; vertical-align: top;">Message</td>
            <td style="padding: 6px 0;">{{ $safeBody }}</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; font-weight: 600;">Occurred at</td>
            <td style="padding: 6px 0;">{{ $safeOccurredAt }}</td>
        </tr>
        @if ($safeLink !== '')
            <tr>
                <td style="padding: 6px 0; font-weight: 600;">Link</td>
                <td style="padding: 6px 0;"><a href="{{ $safeLink }}">{{ $safeLink }}</a></td>
            </tr>
        @endif
    </table>
    <p style="margin-top: 24px; font-size: 12px; color: #666;">SEO-OPS operational notification</p>
</body>
</html>
