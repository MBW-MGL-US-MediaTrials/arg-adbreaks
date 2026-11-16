<x-respondent.layout title="Thank you">
    <h1 class="text-3xl font-semibold tracking-tight text-balance">Thank you for watching.</h1>
    <p class="max-w-[72ch] text-graphite-400">Your playback experience is complete. This is a development redirect destination, not the final survey return page.</p>
    <section data-experience-results data-stats-url="{{ route('api.pause-creative-stats', ['experience' => $experience->id]) }}" class="flex flex-col gap-4 border-t border-graphite-700 pt-6" aria-labelledby="results-title">
        <h2 id="results-title" class="text-lg font-semibold">Development diagnostics</h2>
        <dl class="grid grid-cols-[max-content_minmax(0,1fr)] gap-x-6 gap-y-2 text-sm">
            <dt class="text-graphite-400">Experience</dt><dd class="break-all font-mono">{{ $experience->id }}</dd>
            <dt class="text-graphite-400">Content watched (s)</dt><dd class="tabular-nums">{{ number_format($experience->content_watched_ms / 1000, 3) }}</dd>
            <dt class="text-graphite-400">Saved events</dt><dd class="tabular-nums">{{ $eventCount }}</dd>
            <dt class="text-graphite-400">Completed at (UTC)</dt><dd>{{ $experience->completed_at->utc()->toIso8601String() }}</dd>
        </dl>
        <p data-results-status role="status" class="text-sm text-graphite-400">Requesting pause Creative statistics from the API…</p>
        <pre data-results-json class="overflow-x-auto border border-graphite-700 bg-graphite-900 p-4 text-sm"></pre>
    </section>
</x-respondent.layout>
