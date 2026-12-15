<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Account Pending Approval') }} - {{ config('app.name', 'SEO-OPS') }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            max-width: 480px;
            width: 100%;
            padding: 32px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
            text-align: center;
        }
        .badge {
            display: inline-block;
            background: #fef3c7;
            color: #92400e;
            font-size: 12px;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 999px;
            margin-bottom: 16px;
        }
        h1 {
            font-size: 20px;
            font-weight: 600;
            margin: 0 0 12px;
        }
        p {
            font-size: 15px;
            line-height: 1.6;
            color: #475569;
            margin: 0 0 20px;
        }
        .email {
            font-size: 13px;
            color: #64748b;
            background: #f1f5f9;
            padding: 8px 12px;
            border-radius: 8px;
            margin-bottom: 24px;
            word-break: break-all;
        }
        button {
            background: #0f172a;
            color: #ffffff;
            border: 0;
            border-radius: 8px;
            padding: 10px 20px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
        }
        button:hover {
            background: #1e293b;
        }
    </style>
</head>
<body>
    <div class="card">
        <span class="badge">{{ __('Pending approval') }}</span>
        <h1>{{ __('Account registered. Please wait for Owner to grant access.') }}</h1>
        <p>{{ __('Your Google account has been authenticated, but an Owner must link your account to a Member profile before you can access the workspace.') }}</p>
        <div class="email">{{ $user->email }}</div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">{{ __('Log Out') }}</button>
        </form>
    </div>
</body>
</html>
