@php($page = \App\Support\ErrorPage::context((int) $__code, request(), $exception ?? null))
<!DOCTYPE html>
<html lang="{{ $page['locale'] }}" dir="{{ $page['dir'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $page['title'] }} · {{ $page['brand'] }}</title>
    <style>
        {!! $page['fontCss'] !!}
        :root{--coral:#f37335;--coral-soft:#ffe8d9;--coral-600:#c2501a;--coral-700:#a8410e;--cream-50:#f7f8fa;--cream-100:#fff;--cream-200:#f1f2f5;--ink-900:#1a1a1a;--ink-700:#4a4a4a;--ink-500:#6b6b6b;--ink-200:#e5e7eb}
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1rem;background:var(--cream-50);color:var(--ink-900);-webkit-font-smoothing:antialiased;font-family:'Noto Kufi Arabic','Poppins',system-ui,sans-serif}
        html[lang=en] body{font-family:'Poppins','Noto Kufi Arabic',system-ui,sans-serif}
        main{width:100%;max-width:28rem;text-align:center}
        .brand{margin-bottom:1.5rem;font-size:1.875rem;font-weight:800;color:var(--coral);text-decoration:none;display:inline-block}
        .card{border:1px solid var(--ink-200);border-radius:1rem;background:var(--cream-100);padding:2rem 1.5rem;box-shadow:0 1px 2px rgba(0,0,0,.05)}
        .icon{display:inline-flex;width:4rem;height:4rem;align-items:center;justify-content:center;border-radius:9999px;background:var(--coral-soft);color:var(--coral)}
        .icon svg{width:2rem;height:2rem}
        .code{margin:1rem 0 0;font-size:.875rem;font-weight:700;letter-spacing:.08em;color:var(--ink-500);font-family:'Poppins',system-ui,sans-serif}
        h1{margin:.25rem 0 0;font-size:1.5rem;font-weight:800;line-height:1.4}
        .message{margin:.75rem 0 0;font-size:.9375rem;line-height:1.8;color:var(--ink-700)}
        .hint{margin:.75rem 0 0;font-size:.8125rem;color:var(--ink-500)}
        .actions{display:flex;flex-wrap:wrap;gap:.75rem;justify-content:center;margin-top:1.5rem}
        .btn{display:inline-flex;align-items:center;justify-content:center;border-radius:.75rem;padding:.625rem 1.25rem;font-size:.875rem;font-weight:700;text-decoration:none;border:1px solid var(--ink-200);background:var(--cream-100);color:var(--ink-700)}
        .btn:hover{background:var(--cream-200)}
        .btn.primary{background:var(--coral-600);border-color:var(--coral-600);color:#fff}
        .btn.primary:hover{background:var(--coral-700)}
        a:focus-visible{outline:2px solid var(--coral-600);outline-offset:2px}
        @media (max-width:420px){.actions{flex-direction:column}.btn{width:100%}}
    </style>
</head>
<body>
    <main id="main">
        <span class="brand" aria-hidden="true">QBazaar</span>
        @include('errors.partials.card', ['page' => $page])
    </main>
</body>
</html>
