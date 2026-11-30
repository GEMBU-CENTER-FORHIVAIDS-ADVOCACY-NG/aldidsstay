<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Something went wrong · {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: ui-sans-serif, system-ui, sans-serif; background: #fafafa; color: #18181b; }
        @media (prefers-color-scheme: dark) { body { background: #09090b; color: #fafafa; } }
        main { max-width: 32rem; padding: 2rem; text-align: center; }
        .code { font-size: 4rem; font-weight: 800; letter-spacing: -0.05em; }
        p { color: #71717a; line-height: 1.6; }
        a { display: inline-block; margin-top: 1rem; padding: 0.7rem 1.4rem; border-radius: 0.5rem; background: #18181b; color: #fff; text-decoration: none; }
        @media (prefers-color-scheme: dark) { a { background: #fafafa; color: #18181b; } }
    </style>
</head>
<body>
    <main>
        <div class="code">500</div>
        <h1>Something went wrong</h1>
        <p>We're sorry — an unexpected error occurred. Please try again shortly, or contact us if the problem continues.</p>
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : '/' }}">Go back</a>
    </main>
</body>
</html>
