<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="font-family: system-ui, -apple-system, Segoe UI, sans-serif; line-height: 1.5; color: #111; padding: 24px;">
    <h1 style="font-size: 18px; margin: 0 0 16px;">{{ $title }}</h1>
    <table style="border-collapse: collapse; width: 100%; max-width: 640px;">
        <tr>
            <td style="padding: 6px 0; font-weight: 600; width: 120px;">Website</td>
            <td style="padding: 6px 0;">{{ $website !== '' ? $website : '—' }}</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; font-weight: 600;">Status</td>
            <td style="padding: 6px 0;">{{ $status }}</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; font-weight: 600; vertical-align: top;">Message</td>
            <td style="padding: 6px 0;">{{ $message }}</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; font-weight: 600;">Occurred at</td>
            <td style="padding: 6px 0;">{{ $occurredAt }}</td>
        </tr>
        @if (! empty($link))
            <tr>
                <td style="padding: 6px 0; font-weight: 600;">Link</td>
                <td style="padding: 6px 0;"><a href="{{ $link }}">{{ $link }}</a></td>
            </tr>
        @endif
    </table>
    <p style="margin-top: 24px; font-size: 12px; color: #666;">SEO-OPS operational notification</p>
</body>
</html>
