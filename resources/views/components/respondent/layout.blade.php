@props(['title'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dev-shell">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="color-scheme" content="dark light">
        <title>{{ $title }}</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @isset($head)
            {{ $head }}
        @endisset
    </head>
    <body class="min-h-screen bg-graphite-950 font-sans text-graphite-100 antialiased">
        <main class="mx-auto flex min-h-screen w-full max-w-6xl flex-col justify-center gap-6 px-4 py-8 sm:px-8">
            {{ $slot }}
        </main>
        @isset($scripts)
            {{ $scripts }}
        @endisset
    </body>
</html>
