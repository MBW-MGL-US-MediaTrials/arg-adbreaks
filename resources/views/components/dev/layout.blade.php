@props(['title'])

@php
    $availableTools = collect(config('dev.tools'))->filter(fn (array $tool): bool => filled($tool['route']));
    $isProduction = app()->isProduction();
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

        <header @class([
            'sticky top-0 z-10 border-t-2 border-b',
            'border-t-caution border-b-caution/50 bg-[color-mix(in_oklab,var(--color-graphite-900),var(--color-caution)_20%)]' => $isProduction,
            'border-t-playhead border-b-playhead/35 bg-[color-mix(in_oklab,var(--color-graphite-900),var(--color-playhead)_15%)]' => ! $isProduction,
        ])>
            <div class="flex min-h-12 flex-wrap items-stretch gap-x-6 px-4 sm:px-6">
                <div class="flex min-h-12 shrink-0 items-center gap-3 text-sm font-semibold">
                    @if (app()->isLocal())
                        <a href="{{ route('home') }}" class="underline-offset-4 hover:text-graphite-50 hover:underline">Brand x Content</a>
                    @else
                        <span>Brand x Content</span>
                    @endif
                    <a
                        href="{{ route('dev.index') }}"
                        @if (request()->routeIs('dev.index')) aria-current="page" @endif
                        class="rounded-sm bg-playhead/10 px-2 py-1 text-playhead hover:bg-playhead/20"
                    >Dev</a>
                </div>

                @if ($availableTools->isNotEmpty())
                    <nav aria-label="Dev tools" class="order-last flex w-full min-w-0 overflow-x-auto lg:order-0 lg:w-auto lg:flex-1">
                        <ul class="flex min-h-10 items-stretch gap-1 px-1 pb-1">
                            @foreach ($availableTools as $tool)
                                @php
                                    $isCurrent = request()->routeIs(Str::beforeLast($tool['route'], '.index').'*');
                                @endphp
                                <li class="flex">
                                    <a
                                        href="{{ route($tool['route']) }}"
                                        @if ($isCurrent) aria-current="page" @endif
                                        @class([
                                            'relative flex items-center px-3 text-sm whitespace-nowrap transition-colors duration-150',
                                            'bg-playhead/10 text-graphite-50 after:absolute after:inset-x-3 after:bottom-0 after:h-0.5 after:bg-playhead' => $isCurrent,
                                            'text-graphite-100 hover:bg-playhead/10 hover:text-graphite-50' => ! $isCurrent,
                                        ])
                                    >{{ $tool['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif

                <div class="ml-auto flex items-center gap-4 text-sm text-graphite-400">
                    @if ($isProduction)
                        <x-portal.production-warning />
                    @else
                        <span class="rounded border border-graphite-700 px-1.5 py-0.5 text-xs font-medium text-graphite-400" title="Application environment">{{ app()->environment() }}</span>
                    @endif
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
