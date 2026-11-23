@props(['title', 'section' => null, 'sectionRoute' => null, 'theme' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dev-shell', $theme => $theme !== null])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <meta name="color-scheme" content="dark light">
        <title>{{ $title }}</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-graphite-950 font-sans text-graphite-100 antialiased">
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-4 focus:z-10 focus:bg-graphite-900 focus:px-3 focus:py-2">Skip to content</a>
        <header @class([
            'border-b',
            'border-t-2 border-t-caution border-b-caution/50 bg-[color-mix(in_oklab,var(--color-graphite-900),var(--color-caution)_20%)]' => app()->isProduction(),
            'border-graphite-700 bg-graphite-900' => ! app()->isProduction(),
        ])>
            <div class="mx-auto flex min-h-12 max-w-6xl flex-wrap items-center gap-3 px-5 text-sm font-semibold sm:px-8">
                @if (app()->isLocal())
                    <a href="{{ route('home') }}" @if ($section === null) aria-current="page" @endif class="min-w-0 wrap-anywhere underline-offset-4 hover:underline">{{ config('app.name') }}</a>
                @else
                    <span class="min-w-0 wrap-anywhere">{{ config('app.name') }}</span>
                @endif
                @if ($section !== null)
                    <a href="{{ route($sectionRoute) }}" aria-current="page" class="rounded-sm bg-playhead/10 px-2 py-1 text-playhead hover:bg-playhead/20">{{ $section }}</a>
                @endif
                @if (app()->isProduction())
                    <div class="ml-auto"><x-portal.production-warning /></div>
                @endif
            </div>
        </header>
        <main id="main" class="mx-auto max-w-6xl px-5 pt-10 pb-16 sm:px-8 sm:pt-16">
            {{ $slot }}
        </main>
    </body>
</html>
