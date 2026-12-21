<!DOCTYPE html>
<html dir="{{ \App\Support\Localization\Languages::SUPPORTED[app()->getLocale()]['dir'] ?? 'ltr' }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @include('display-head')
        @if (in_array($page['component'], ['welcome', 'information'], true))
            <link rel="preload" href="/fonts/outfit.woff2" as="font" type="font/woff2" crossorigin>
        @endif

        <meta name="application-name" content="{{ $page['props']['branding']['name'] ?? config('app.name') }}">
        <link rel="icon" id="site-icon" href="{{ $page['props']['branding']['assets']['favicon'] ?? '/favicon.svg' }}">
        @if (isset($page['props']['branding']['assets']['favicon_small']))
            <link rel="icon" id="site-icon-small" sizes="32x32" href="{{ $page['props']['branding']['assets']['favicon_small'] }}">
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ $page['props']['branding']['name'] ?? config('app.name', 'BoruTutor') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
