@php
    use App\Support\Timecode;

    $selectClass = 'min-h-10 rounded border border-graphite-700 bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $plural = fn (int $count, string $noun): string => $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";
@endphp

<x-dev.layout title="Preview">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('vendor/videojs-nuevo/skins/nuevo/videojs.min.css') }}">
    </x-slot:head>

    <p class="max-w-[72ch] text-graphite-400">
        Play a Content with a test cell's Creative pods and pause Creative. The skip button and free scrubbing are for testing; participants won't see them.
    </p>

    @if ($contents->isEmpty() || $cells->isEmpty())
        <div class="mt-6 max-w-5xl rounded-md border border-graphite-700 bg-graphite-900 px-6 py-8" role="status">
            <p class="font-medium text-graphite-100">{{ $contents->isEmpty() ? 'There is no Content in the catalog yet.' : 'There are no test cells yet.' }}</p>
            <p class="mt-1 text-graphite-400">
                @if ($contents->isEmpty())
                    Sync the Content folder in the <a href="{{ route('dev.catalog.index') }}" class="text-playhead underline-offset-4 hover:underline">catalog</a>, mark its pods, then return here.
                @else
                    Add one in <a href="{{ route('dev.test-cells.index', ['cell' => 'new']) }}" class="text-playhead underline-offset-4 hover:underline">test cells</a>, then return here.
                @endif
            </p>
        </div>
    @else
        <form method="GET" action="{{ route('dev.schedule-preview.index') }}" class="mt-6 flex max-w-5xl flex-wrap items-end gap-4">
            <div class="flex min-w-56 flex-1 flex-col gap-1.5">
                <label for="preview-content" class="text-sm font-medium text-graphite-100">Content</label>
                <select id="preview-content" name="content" required class="{{ $selectClass }}">
                    <option value="">Choose Content</option>
                    @foreach ($contents as $content)
                        <option value="{{ $content->id }}" @selected($selectedContent?->is($content))>{{ $content->title }} ({{ $plural($content->creative_pods_count, 'pod') }}){{ $content->is_active ? '' : ' · inactive' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex min-w-48 flex-1 flex-col gap-1.5">
                <label for="preview-cell" class="text-sm font-medium text-graphite-100">Test cell</label>
                <select id="preview-cell" name="cell" required class="{{ $selectClass }}">
                    <option value="">Choose a test cell</option>
                    @foreach ($cells as $cell)
                        <option value="{{ $cell->id }}" @selected($selectedCell?->is($cell))>{{ $cell->key }} · {{ $cell->label }} ({{ $plural($cell->podCreatives->pluck('pod_position')->unique()->count(), 'position') }})</option>
                    @endforeach
                </select>
            </div>
            <fieldset class="flex items-end gap-3">
                <legend class="sr-only">Skip button</legend>
                <input type="hidden" name="skip" value="0">
                <label class="flex min-h-10 items-center gap-2 text-sm text-graphite-100">
                    <input type="checkbox" name="skip" value="1" @checked($skipEnabled) class="size-4 accent-playhead">
                    Skip button
                </label>
                <div class="flex flex-col gap-1.5">
                    <label for="preview-skip-after" class="text-sm font-medium text-graphite-100">Skip after (s)</label>
                    <input id="preview-skip-after" name="skip_after" type="number" min="0" max="60" step="1" value="{{ $skipAfterSeconds }}" class="{{ $selectClass }} w-24 tabular-nums">
                </div>
            </fieldset>
            <div class="flex flex-col gap-1.5">
                <label for="preview-pause-delay" class="text-sm font-medium text-graphite-100">Pause delay (s)</label>
                <input id="preview-pause-delay" name="pause_delay" type="number" min="0" max="120" step="0.5" value="{{ $pauseDelaySeconds }}" aria-describedby="preview-pause-delay-help" class="{{ $selectClass }} w-24 tabular-nums">
            </div>
            <button type="submit" class="min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-white focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950">Load preview</button>
            <p id="preview-pause-delay-help" class="basis-full text-xs text-graphite-400">Pause delay: how long the Content must stay paused before the pause Creative appears.</p>
        </form>

        @if ($errors->any())
            <p class="mt-4 text-sm text-caution" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($schedule && ! $schedule->isPlayable())
            <div class="mt-6 max-w-5xl rounded-md border border-caution/60 bg-graphite-900 px-5 py-4 text-sm" role="alert">
                <p class="font-medium text-caution">This combination can't play yet.</p>
                <ul class="mt-2 flex list-disc flex-col gap-1 pl-5 text-graphite-100">
                    @foreach ($schedule->problems as $problem)
                        <li>{{ $problem }}</li>
                    @endforeach
                </ul>
                <p class="mt-2 text-graphite-400">Fix the pods in <a href="{{ route('dev.creative-pods.index', ['asset' => $selectedContent->id]) }}" class="text-playhead underline-offset-4 hover:underline">Creative pods</a> or the lineup in <a href="{{ route('dev.test-cells.index', ['cell' => $selectedCell->id]) }}" class="text-playhead underline-offset-4 hover:underline">test cells</a>.</p>
            </div>
        @elseif ($schedule)
            <div
                data-schedule-preview
                data-pause-delay="{{ $pauseDelaySeconds }}"
                @if ($skipEnabled) data-skip-after="{{ $skipAfterSeconds }}" @endif
                class="mt-6 grid overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 gap-px lg:grid-cols-[minmax(0,1fr)_24rem]"
            >
                <script type="application/json" data-creative-schedule>@json($schedule->toPlayerConfig())</script>

                <section class="flex min-w-0 flex-col bg-graphite-950" aria-label="Preview playback">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                        <h2 class="font-medium text-graphite-100">{{ $selectedContent->title }}</h2>
                        <p class="text-sm text-graphite-400">{{ $selectedCell->key }} · {{ $selectedCell->label }}</p>
                    </div>

                    <div data-nuevo-player class="bg-black">
                        <p data-player-error class="m-3 rounded border border-caution/60 bg-graphite-900 px-4 py-3 text-sm text-caution" role="alert" hidden></p>
                        <div class="mx-auto w-full max-w-[max(32rem,calc((100dvh-24rem)*16/9))]">
                            <video id="preview-player" class="video-js vjs-fluid w-full" controls preload="metadata" playsinline aria-label="Play {{ $selectedContent->title }}">
                                @foreach ($schedule->contentSources as $source)
                                    <source src="{{ $source['src'] }}" type="{{ $source['type'] }}">
                                @endforeach
                            </video>
                        </div>
                    </div>

                    {{-- Moved inside the player by creative-schedule.js; stops above the control bar so play stays reachable. --}}
                    <div data-pause-creative hidden class="pointer-events-none absolute inset-x-0 top-0 bottom-[3em] z-[1] flex items-center justify-center bg-black/70 p-[6%]">
                        <img src="{{ $schedule->pauseCreative['image_url'] }}" alt="{{ $schedule->pauseCreative['label'] }}" class="max-h-full max-w-full object-contain">
                    </div>

                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-graphite-700 bg-graphite-900 px-4 py-3 text-sm">
                        <p class="flex items-baseline gap-2">
                            <span class="text-graphite-400">Pause Creative</span>
                            <output data-pause-countdown aria-live="polite" class="font-medium text-graphite-100 tabular-nums">Pause the Content to start the countdown.</output>
                        </p>
                        <p class="text-graphite-400">Skip button: <span class="text-graphite-100">{{ $skipEnabled ? "after {$skipAfterSeconds} s" : 'off' }}</span></p>
                    </div>
                </section>

                <aside class="flex min-w-0 flex-col bg-graphite-950" aria-label="Schedule">
                    <div class="flex items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                        <h2 class="font-medium text-graphite-100">Schedule</h2>
                        <p class="text-sm text-graphite-400">{{ $plural(count($schedule->pods), 'pod') }}</p>
                    </div>
                    <ol class="divide-y divide-graphite-700">
                        @foreach ($schedule->pods as $pod)
                            <li class="flex flex-col gap-1.5 px-4 py-3">
                                <p class="flex items-center gap-2">
                                    <span class="size-2.5 shrink-0 rounded-full bg-pod" aria-hidden="true"></span>
                                    <span class="text-sm font-medium text-graphite-100">Pod {{ $pod['position'] }}</span>
                                    <span class="ml-auto text-sm text-graphite-400 tabular-nums">{{ Timecode::format(Timecode::fromSeconds($pod['at_seconds'])) }}</span>
                                </p>
                                <ol class="flex flex-col gap-0.5 pl-4.5 text-sm">
                                    @foreach ($pod['creatives'] as $creative)
                                        <li class="flex gap-2">
                                            <span class="w-4 shrink-0 text-right text-graphite-400 tabular-nums">{{ $loop->iteration }}</span>
                                            <span class="min-w-0 flex-1 truncate text-graphite-100">{{ $creative['title'] }}</span>
                                            <span class="text-graphite-400 tabular-nums">{{ $creative['duration_seconds'] === null ? '–' : Timecode::format(Timecode::fromSeconds($creative['duration_seconds'])) }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                            </li>
                        @endforeach
                        <li class="flex items-center gap-3 px-4 py-3">
                            <img src="{{ $schedule->pauseCreative['image_url'] }}" alt="" class="h-10 w-16 shrink-0 rounded-sm bg-black object-contain">
                            <p class="min-w-0 text-sm">
                                <span class="block font-medium text-graphite-100">Pause Creative</span>
                                <span class="block truncate text-graphite-400">{{ $schedule->pauseCreative['label'] }} · after {{ rtrim(rtrim(number_format($pauseDelaySeconds, 1), '0'), '.') }} s paused</span>
                            </p>
                        </li>
                    </ol>

                    <div class="mt-auto border-t border-graphite-700">
                        <h3 class="bg-graphite-900 px-4 py-2.5 text-sm font-medium text-graphite-100">Playback log</h3>
                        <p data-playback-log-empty class="px-4 py-3 text-sm text-graphite-400">Creative and pause Creative events appear here as they happen.</p>
                        <ol data-playback-log aria-live="polite" class="max-h-56 divide-y divide-graphite-800 overflow-y-auto"></ol>
                    </div>
                </aside>
            </div>
        @else
            <p class="mt-6 text-sm text-graphite-400" role="status">Choose a Content and a test cell, then select <span class="text-graphite-100">Load preview</span>.</p>
        @endif
    @endif

    <x-slot:scripts>
        <script src="{{ route('nuevo.license') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/video.min.js') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/nuevo.min.js') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/plugins/vroll.js') }}"></script>
    </x-slot:scripts>
</x-dev.layout>
