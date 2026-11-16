@props(['title'])

@php
    $availableTools = collect(config('dev.tools'))->filter(fn (array $tool): bool => filled($tool['route']));
    $environment = app()->environment();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dev-shell">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <meta name="color-scheme" content="dark light">

        <title>{{ $title }} · Brand x Content dev</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @isset($head)
            {{ $head }}
        @endisset
    </head>
    <body class="min-h-screen bg-graphite-950 font-sans text-graphite-100 antialiased">
        <a
            href="#main"
            class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-2 focus:z-20 focus:rounded focus:bg-playhead focus:px-3 focus:py-1.5 focus:text-sm focus:font-medium focus:text-graphite-950"
        >Skip to content</a>

        <header class="sticky top-0 z-10 border-b border-graphite-700 bg-graphite-900">
            <div class="flex h-12 items-stretch gap-6 px-6">
                <a
                    href="{{ route('dev.index') }}"
                    @if (request()->routeIs('dev.index')) aria-current="page" @endif
                    class="flex items-center gap-2 text-sm font-semibold text-graphite-100 hover:text-graphite-50"
                >
                    Brand x Content
                    <span class="font-normal text-graphite-400">Dev</span>
                </a>

                @if ($availableTools->isNotEmpty())
                    <nav aria-label="Dev tools" class="flex">
                        <ul class="flex items-stretch gap-1">
                            @foreach ($availableTools as $tool)
                                @php
                                    $isCurrent = request()->routeIs(Str::beforeLast($tool['route'], '.index').'*');
                                @endphp
                                <li class="flex">
                                    <a
                                        href="{{ route($tool['route']) }}"
                                        @if ($isCurrent) aria-current="page" @endif
                                        @class([
                                            'relative flex items-center px-3 text-sm transition-colors duration-150',
                                            'text-graphite-50 after:absolute after:inset-x-3 after:bottom-0 after:h-0.5 after:bg-playhead' => $isCurrent,
                                            'text-graphite-400 hover:text-graphite-100' => ! $isCurrent,
                                        ])
                                    >{{ $tool['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif

                <div class="ml-auto flex items-center gap-4 text-sm text-graphite-400">
                    <span
                        @class([
                            'rounded border px-1.5 py-0.5 text-xs font-medium',
                            'border-caution/60 text-caution' => $environment === 'production',
                            'border-graphite-700 text-graphite-400' => $environment !== 'production',
                        ])
                        title="Application environment"
                    >{{ $environment }}</span>
                </div>
            </div>
        </header>

        <main id="main" class="px-6 pt-8 pb-12">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                <h1 class="text-2xl font-semibold tracking-tight text-balance">{{ $title }}</h1>

                @isset($actions)
                    <div class="flex items-center gap-2">{{ $actions }}</div>
                @endisset
            </div>

            {{ $slot }}
        </main>

        @isset($scripts)
            {!! $scripts !!}
        @endisset
    </body>
</html>
