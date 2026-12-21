<!DOCTYPE html>
<html dir="{{ \App\Support\Localization\Languages::SUPPORTED[app()->getLocale()]['dir'] ?? 'ltr' }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @include('display-head')
        @if (in_array($page['component'], ['welcome', 'information'], true))
            <link rel="preload" href="/fonts/outfit.woff2" as="font" type="font/woff2" crossorigin>
        @endif

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'BoruTutor') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
