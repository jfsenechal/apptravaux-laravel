<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('code') · @yield('title') — App Travaux</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    {{-- Styles are inlined on purpose: an error page must render even when the asset build is broken. --}}
    <style>
        :root {
            --primary: #db2777;
            --primary-hover: #be185d;
            --bg: #fafafa;
            --card: #ffffff;
            --text: #18181b;
            --muted: #71717a;
            --border: #e4e4e7;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --primary: #f472b6;
                --primary-hover: #f9a8d4;
                --bg: #09090b;
                --card: #18181b;
                --text: #fafafa;
                --muted: #a1a1aa;
                --border: #27272a;
            }
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            background: var(--bg);
            color: var(--text);
            font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        main {
            width: 100%;
            max-width: 32rem;
            padding: 2.5rem 2rem;
            text-align: center;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 1rem;
        }

        .brand {
            margin: 0 0 2rem;
            font-size: .875rem;
            font-weight: 600;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: var(--muted);
        }

        .code {
            margin: 0;
            font-size: 5rem;
            font-weight: 700;
            line-height: 1;
            letter-spacing: -.04em;
            color: var(--primary);
            font-variant-numeric: tabular-nums;
        }

        h1 {
            margin: 1rem 0 .5rem;
            font-size: 1.375rem;
            font-weight: 600;
            text-wrap: balance;
        }

        .message {
            margin: 0 auto;
            max-width: 26rem;
            color: var(--muted);
            line-height: 1.6;
            text-wrap: pretty;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: .75rem;
            margin-top: 2rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            padding: .625rem 1.125rem;
            border-radius: .5rem;
            border: 1px solid var(--border);
            font: inherit;
            font-size: .9375rem;
            font-weight: 500;
            text-decoration: none;
            color: var(--text);
            background: transparent;
            cursor: pointer;
            transition: background-color .15s, border-color .15s;
        }

        .btn:hover { border-color: var(--muted); }

        .btn-primary {
            border-color: var(--primary);
            background: var(--primary);
            color: #fff;
        }

        .btn-primary:hover {
            border-color: var(--primary-hover);
            background: var(--primary-hover);
        }

        @media (prefers-color-scheme: dark) {
            .btn-primary { color: #18181b; }
        }

        .btn:focus-visible {
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }
    </style>
</head>
<body>
    <main>
        <p class="brand">App Travaux</p>
        <p class="code">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p class="message">@yield('message')</p>
        <div class="actions">
            <a href="{{ url('/admin') }}" class="btn btn-primary">Retour au tableau de bord</a>
            <button type="button" class="btn" onclick="history.back()">Page précédente</button>
        </div>
    </main>
</body>
</html>
