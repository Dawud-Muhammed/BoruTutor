<!doctype html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Localization\Languages::SUPPORTED[$locale]['dir'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $message }} · {{ $branding['name'] ?? 'BoruTutor' }}</title>
    <link rel="icon" href="{{ $branding['assets']['favicon'] ?? '/favicon.svg' }}">
    @include('display-head')
    <style>
        body { margin: 0; display: grid; place-items: center; min-height: 100svh; font: 1.1rem/1.7 system-ui, "Noto Sans Ethiopic", sans-serif; }
        main { max-width: 34rem; padding: 1.3rem; overflow-wrap: anywhere; }
        strong { color: var(--warning); }
        h1 { line-height: 1.4; font-size: clamp(1.55rem, 5vw, 2.2rem); }
        a { display: inline-block; padding: .7rem 1.15rem; border-radius: .65rem; color: var(--background); background: var(--link); }
        small { display: block; margin-block-start: 2rem; }
        [data-spacing=true] main { line-height: 1.75; letter-spacing: .12em; word-spacing: .16em; }
    </style>
</head>
<body>
<main>
    <img width="40" height="40" src="{{ $branding['assets']['logo'] ?? '/favicon.svg' }}" alt="{{ $branding['logoAlt'] ?? '' }}">
    <strong>{{ $branding['name'] ?? 'BoruTutor' }} · {{ $status }}</strong>
    <h1>{{ $message }}</h1>
    <p>{{ $hint }}</p>
    <a href="/">{{ $messages['home'] }}</a>
    @if ($reference)
        <small>{{ $messages['reference'] }} <bdi>{{ $reference }}</bdi></small>
    @endif
</main>
</body>
</html>
