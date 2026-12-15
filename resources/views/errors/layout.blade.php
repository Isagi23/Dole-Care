<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') — @yield('title') | DOLE-CARE</title>
    <link rel="icon" type="image/png" href="{{ asset('dole-logo.png') }}">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8fafc;
            color: #0f172a;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 460px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 36px 32px;
            text-align: center;
            box-shadow: 0 4px 24px rgba(15, 23, 42, 0.06);
        }
        .logo {
            width: 56px;
            height: 56px;
            object-fit: contain;
            margin: 0 auto 14px;
            display: block;
        }
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.06em;
            color: #1e3a8a;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            margin-bottom: 12px;
        }
        h1 {
            margin: 0 0 10px;
            font-size: 22px;
            font-weight: 800;
            color: #0f172a;
        }
        p {
            margin: 0 0 24px;
            font-size: 14px;
            line-height: 1.55;
            color: #475569;
        }
        .actions {
            display: flex;
            gap: 10px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-block;
            padding: 10px 18px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary {
            background: #1e40af;
            color: #ffffff;
        }
        .btn-primary:hover { background: #1e3a8a; }
        .btn-secondary {
            background: #ffffff;
            color: #334155;
            border-color: #cbd5e1;
        }
        .btn-secondary:hover { background: #f1f5f9; }
        .footer {
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid #f1f5f9;
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="card">
        <img src="{{ asset('dole-logo.png') }}" alt="DOLE Logo" class="logo">
        <div class="badge">ERROR @yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @yield('actions')
        </div>
        <div class="footer">
            DOLE-CARE &middot; Department of Labor and Employment — Bukidnon Field Office
        </div>
    </div>
</body>
</html>
