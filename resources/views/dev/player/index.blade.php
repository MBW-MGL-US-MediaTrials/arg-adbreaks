<x-dev.layout title="Player">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('vendor/videojs-nuevo/skins/nuevo/videojs.min.css') }}">
    </x-slot:head>

    <div class="flex max-w-[72ch] flex-col gap-3 text-graphite-400">
        <p>Select a Content asset, then scrub through it to find candidate positions for Creative pods.</p>
        <p>Pod positions are saved separately in Creative pods. If playback fails, try another source or sync the catalog to refresh the playback link.</p>
    </div>

    @if ($contents->isEmpty())
        <div class="mt-6 max-w-5xl rounded-md border border-graphite-700 bg-graphite-900 px-6 py-8" role="status">
            <p class="font-medium text-graphite-100">There is no Content in the catalog yet.</p>
            <p class="mt-1 text-graphite-400">Sync the Content folder from Vimeo in the <a href="{{ route('dev.catalog.index') }}" class="text-playhead underline-offset-4 hover:underline">catalog</a>, then return here to review it.</p>
        </div>
    @else
        <div class="mt-6 flex max-w-5xl flex-wrap items-end gap-4">
            <form method="GET" action="{{ route('dev.player.index') }}" class="flex min-w-64 flex-1 flex-wrap items-end gap-4">
                <div class="flex min-w-64 flex-1 flex-col gap-1.5">
                    <label for="player-asset" class="text-sm font-medium text-graphite-100">Content</label>
                    <select
                        id="player-asset"
                        name="asset"
                        required
                        class="min-h-10 rounded border border-graphite-700 bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40"
                    >
                        <option value="">Choose Content</option>
                        @foreach ($contents as $content)
                            <option value="{{ $content->id }}" @selected($selectedAsset?->is($content))>{{ $content->title }}</option>
                        @endforeach
                    </select>
                </div>
                <button
                    type="submit"
                    class="min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-white focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950"
                >Load Content</button>
            </form>

            @if ($selectedAsset?->sources->isNotEmpty())
                <form method="GET" action="{{ route('dev.player.index') }}" class="flex items-end gap-4">
                    <input type="hidden" name="asset" value="{{ $selectedAsset->id }}">
                    <div class="flex min-w-48 flex-col gap-1.5">
                        <label for="player-source" class="text-sm font-medium text-graphite-100">Playback source</label>
                        <select
                            id="player-source"
                            name="source"
                            class="min-h-10 rounded border border-graphite-700 bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40"
                        >
                            @foreach ($selectedAsset->sources as $source)
                                <option value="{{ $source->source_key }}" @selected($selectedSource?->is($source))>
                                    {{ strtoupper($source->source_key) }}{{ $source->resolution ? " · {$source->resolution}" : '' }}{{ $source->is_default ? ' · default' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button
                        type="submit"
                        class="min-h-10 rounded border border-graphite-700 px-4 text-sm font-medium text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950"
                    >Use source</button>
                </form>
            @endif
        </div>

        @if ($selectedAsset)
            @if (! $selectedSource || blank($selectedSource->url))
                <div class="mt-6 max-w-5xl rounded-md border border-caution/60 bg-graphite-900 px-5 py-4 text-sm" role="alert">
                    <p class="font-medium text-caution">No playback source is available for {{ $selectedAsset->title }}.</p>
                    <p class="mt-1 text-graphite-400">Sync with Vimeo to refresh this Content's playback links, then try again.</p>
                </div>
            @else
                <section class="mt-6 max-w-6xl" aria-label="Content playback">
                    <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-medium text-graphite-100">{{ $selectedAsset->title }}</h2>
                        <p class="text-sm text-graphite-400">
                            {{ strtoupper($selectedSource->source_key) }}
                            @if ($selectedSource->resolution)
                                <span class="tabular-nums">· {{ $selectedSource->resolution }}</span>
                            @endif
                        </p>
                    </div>

                    <div data-nuevo-player class="overflow-hidden rounded-md border border-graphite-700 bg-black">
                        <p
                            data-player-error
                            class="m-3 rounded border border-caution/60 bg-graphite-900 px-4 py-3 text-sm text-caution"
                            role="alert"
                            hidden
                        ></p>
                        <video
                            id="content-player"
                            class="video-js vjs-fluid w-full"
                            controls
                            preload="metadata"
                            playsinline
                            aria-label="Play {{ $selectedAsset->title }}"
                        >
                            <source src="{{ $selectedSource->url }}" type="{{ $selectedSource->mime_type }}">
                        </video>
                    </div>
                </section>
            @endif
        @elseif ($contents->isNotEmpty())
            <p class="mt-6 max-w-5xl text-sm text-graphite-400" role="status">Choose a Content asset to load its player and seek through the timeline.</p>
        @endif
    @endif

    <x-slot:scripts>
        <script src="{{ route('nuevo.license') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/video.min.js') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/nuevo.min.js') }}"></script>
    </x-slot:scripts>
</x-dev.layout>
