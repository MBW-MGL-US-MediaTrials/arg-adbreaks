<x-respondent.layout title="{{ config('app.name') }}">
    <h1 class="text-3xl font-semibold tracking-tight text-balance">{{ config('app.name') }}</h1>
    <p class="max-w-[72ch] text-graphite-400">
        This site plays video content with ad breaks. If you were invited to take part in a study, return to your survey invitation and follow the link from there.
    </p>
    <p class="text-graphite-400">
        <a href="{{ route('dev.index') }}" class="underline hover:text-graphite-50">Staff sign-in</a>
    </p>
</x-respondent.layout>
