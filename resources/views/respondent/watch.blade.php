<x-respondent.layout :title="$experience->content->title">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('vendor/videojs-nuevo/skins/nuevo/videojs.min.css') }}">
    </x-slot:head>

    <h1 class="text-xl font-semibold text-balance">{{ $experience->content->title }}</h1>
    @if (! $schedule->isPlayable())
        <p role="alert" class="max-w-[72ch] text-caution">This video experience is temporarily unavailable. Please contact the study team.</p>
    @else
        <div data-respondent-playback data-page-id="{{ $experience->active_page_id }}"
            data-events-url="{{ route('respondent.events', $experience) }}"
            data-continue-after-ms="{{ $continueAfterMs }}" data-watched-ms="{{ $experience->content_watched_ms }}"
            class="flex flex-col gap-5">
            <script type="application/json" data-creative-schedule>@json($schedule->toPlayerConfig())</script>
            <div data-nuevo-player class="bg-black">
                <p data-player-error role="alert" class="border border-caution bg-graphite-950 p-4 text-caution" hidden></p>
                <video id="watch-player" class="video-js vjs-fluid w-full" controls preload="metadata" playsinline aria-label="Play {{ $experience->content->title }}">
                    @foreach ($schedule->contentSources as $source)
                        <source src="{{ $source['src'] }}" type="{{ $source['type'] }}">
                    @endforeach
                </video>
            </div>
            @if ($schedule->pauseCreative)
                <div data-pause-creative hidden class="pointer-events-none absolute inset-x-0 top-0 bottom-[3em] z-[1] flex items-center justify-center bg-black/70 p-[6%]">
                    <img src="{{ $schedule->pauseCreative['image_url'] }}" alt="{{ $schedule->pauseCreative['label'] }}" class="max-h-full max-w-full object-contain">
                </div>
                <div data-pause-prompt hidden class="pointer-events-none absolute inset-x-0 top-[8%] z-[1] flex justify-center px-4">
                    <p class="rounded bg-black px-5 py-3 text-center text-lg font-medium text-white">Please press pause now.</p>
                </div>
            @endif
            <p data-save-status role="alert" class="max-w-[72ch] text-caution" hidden></p>
            <button data-retry-save type="button" class="self-start rounded border border-graphite-400 px-4 py-2 hover:bg-graphite-800" hidden>Retry saving playback data</button>
            <div class="flex justify-end">
                <button data-continue type="button" class="min-h-11 rounded bg-playhead px-6 py-2 font-semibold text-graphite-950 hover:bg-graphite-50 disabled:cursor-wait disabled:opacity-60" hidden>Continue</button>
            </div>
            <noscript><p role="alert">JavaScript is required to play this experience and save your progress.</p></noscript>
        </div>
    @endif

    <x-slot:scripts>
        <script src="{{ route('nuevo.license') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/video.min.js') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/nuevo.min.js') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/plugins/vroll.js') }}"></script>
    </x-slot:scripts>
</x-respondent.layout>
