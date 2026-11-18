@php
    use App\Support\Timecode;

    $selectClass = 'min-h-10 rounded border border-graphite-700 bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $plural = fn (int $count, string $noun): string => $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";
    $seconds = fn (float $value): string => rtrim(rtrim(number_format($value, 1), '0'), '.');
@endphp

<x-dev.layout title="Preview Content + Test Cell combination">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('vendor/videojs-nuevo/skins/nuevo/videojs.min.css') }}">
    </x-slot:head>

    <p class="max-w-[72ch] text-graphite-400">
        Play a Content with a test cell's Creative breaks, pause Creative and pause prompt. Controls, skipping and the five-second Continue requirement are provisional settings for testing.
    </p>

    @if ($contents->isEmpty() || $cells->isEmpty())
        <div class="mt-6 max-w-5xl rounded-md border border-graphite-700 bg-graphite-900 px-6 py-8" role="status">
            <p class="font-medium text-graphite-100">{{ $contents->isEmpty() ? 'There is no Content in the catalog yet.' : 'There are no test cells yet.' }}</p>
            <p class="mt-1 text-graphite-400">
                @if ($contents->isEmpty())
                    Sync the Content folder in the <a href="{{ route('dev.catalog.index') }}" class="text-playhead underline-offset-4 hover:underline">catalog</a>, mark its breaks, then return here.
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
                        <option value="{{ $content->id }}" @selected($selectedContent?->is($content))>{{ $content->title }} ({{ $plural($content->creative_breaks_count, 'break') }}){{ $content->is_active ? '' : ' · inactive' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex min-w-48 flex-1 flex-col gap-1.5">
                <label for="preview-cell" class="text-sm font-medium text-graphite-100">Test cell</label>
                <select id="preview-cell" name="cell" required class="{{ $selectClass }}">
                    <option value="">Choose a test cell</option>
                    @foreach ($cells as $cell)
                        <option value="{{ $cell->id }}" @selected($selectedCell?->is($cell))>{{ $cell->key }} · {{ $cell->label }} · {{ $cell->lineup?->description ?? 'no lineup' }}</option>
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
            <fieldset class="flex items-end gap-3">
                <legend class="sr-only">Pause prompt</legend>
                <input type="hidden" name="prompt" value="0">
                <label class="flex min-h-10 items-center gap-2 text-sm text-graphite-100">
                    <input type="checkbox" name="prompt" value="1" @checked($pausePromptEnabled) class="size-4 accent-playhead">
                    Pause prompt
                </label>
                <div class="flex flex-col gap-1.5">
                    <label for="preview-prompt-at" class="text-sm font-medium text-graphite-100">Prompt at (s)</label>
                    <input id="preview-prompt-at" name="prompt_at" type="number" min="0" max="14400" step="0.5" value="{{ $pausePromptAtSeconds }}" aria-describedby="preview-prompt-at-help" class="{{ $selectClass }} w-24 tabular-nums">
                </div>
            </fieldset>
            <div class="flex flex-col gap-1.5">
                <label for="preview-pause-window" class="text-sm font-medium text-graphite-100">Pause Creative window (s)</label>
                <input id="preview-pause-window" name="pause_creative_window_seconds" type="number" min="1" max="{{ \App\Support\ExperienceDefaultsCsv::MaxSeconds }}" step="1" value="{{ $windowOverrideSeconds }}" placeholder="{{ $defaultWindowSeconds }}" aria-describedby="preview-pause-window-help" class="{{ $selectClass }} w-28 tabular-nums">
            </div>
            <button type="submit" class="min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950">Load preview</button>
            <div class="flex basis-full flex-col gap-0.5 text-xs text-graphite-400">
                <p id="preview-pause-delay-help">Pause delay: how long the Content must stay paused before the pause Creative appears.</p>
                <p id="preview-prompt-at-help">Prompt at: the Content time when the pause prompt starts showing. It stays up while the Content plays until the pause Creative has appeared.</p>
                <p id="preview-pause-window-help">Leave the window blank to use the <a href="{{ route('dev.index') }}#defaults" class="text-playhead underline underline-offset-4">shared default</a> of {{ $defaultWindowSeconds }} s of Content playback.</p>
            </div>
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
                <p class="mt-2 text-graphite-400">Fix the breaks in <a href="{{ route('dev.creative-breaks.index', ['asset' => $selectedContent->id]) }}" class="text-playhead underline-offset-4 hover:underline">Creative breaks</a>, their pods in <a href="{{ $selectedCell->lineup ? route('dev.creative-pod-lineups.index', ['lineup' => $selectedCell->lineup->key]) : route('dev.creative-pod-lineups.index') }}" class="text-playhead underline-offset-4 hover:underline">Creative pod lineups</a>, or the test cell's pause Creative and lineup in <a href="{{ route('dev.test-cells.index', ['cell' => $selectedCell->id]) }}" class="text-playhead underline-offset-4 hover:underline">test cells</a>.</p>
            </div>
        @elseif ($schedule)
            @if ($schedule->warnings !== [])
                <div class="mt-6 max-w-5xl rounded-md border border-caution/60 bg-graphite-900 px-5 py-4 text-sm" role="status">
                    <p class="font-medium text-caution">This plays, but check the setup.</p>
                    <ul class="mt-2 flex list-disc flex-col gap-1 pl-5 text-graphite-100">
                        @foreach ($schedule->warnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-graphite-400">Mark breaks in <a href="{{ route('dev.creative-breaks.index', ['asset' => $selectedContent->id]) }}" class="text-playhead underline-offset-4 hover:underline">Creative breaks</a> and choose their pods in <a href="{{ route('dev.creative-pod-lineups.index') }}" class="text-playhead underline-offset-4 hover:underline">Creative pod lineups</a>.</p>
                </div>
            @endif
            <div
                data-schedule-preview
                data-continue-after-ms="{{ $continueAfterMs }}"
                data-pause-delay="{{ $pauseDelaySeconds }}"
                data-pause-creative-window-seconds="{{ $pauseCreativeWindowSeconds }}"
                @if ($skipEnabled) data-skip-after="{{ $skipAfterSeconds }}" @endif
                @if ($pausePromptEnabled) data-pause-prompt-at="{{ $pausePromptAtSeconds }}" @endif
                @if ($selectedContent->duration_seconds) data-content-duration="{{ $selectedContent->duration_seconds }}" @endif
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
                        <div class="mx-auto w-full max-w-[max(32rem,calc((100dvh-34rem)*16/9))]">
                            <video id="preview-player" class="video-js vjs-fluid w-full" controls preload="metadata" playsinline aria-label="Play {{ $selectedContent->title }}">
                                @foreach ($schedule->contentSources as $source)
                                    <source src="{{ $source['src'] }}" type="{{ $source['type'] }}">
                                @endforeach
                            </video>
                        </div>
                    </div>

                    <x-pause-creative-frame :pause-creative="$schedule->pauseCreative" :content="$schedule->content" />

                    {{-- Moved inside the player by creative-schedule.js. Placeholder copy and look until the research team decides (#42). --}}
                    <div data-pause-prompt hidden class="pointer-events-none absolute inset-x-0 top-[8%] z-[1] flex justify-center px-4">
                        <p class="rounded bg-black px-5 py-3 text-center text-lg font-medium text-white">Please press pause now.</p>
                    </div>

                    <div class="border-t border-graphite-700 bg-graphite-950 px-4 pt-2.5 pb-3" aria-label="Program timeline" role="group">
                        <div class="flex items-baseline justify-between gap-4 text-sm">
                            <p data-timeline-now class="text-graphite-100 tabular-nums">Content · 00:00:00.000</p>
                            <p class="text-graphite-400 tabular-nums">Program <span data-timeline-program class="text-graphite-100">–</span></p>
                        </div>
                        <div data-timeline-track class="relative mt-2 h-10 overflow-hidden rounded-sm bg-graphite-900" aria-hidden="true">
                            <div data-timeline-playhead class="pointer-events-none absolute inset-y-0 z-[1] -ml-px w-0.5 bg-playhead" style="left: 0%"></div>
                        </div>
                        <p class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-graphite-400">
                            <span class="flex items-center gap-1.5"><span class="h-2 w-3 rounded-[1px] bg-graphite-800" aria-hidden="true"></span>Content</span>
                            <span class="flex items-center gap-1.5"><span class="h-2 w-3 rounded-[1px] bg-break/45" aria-hidden="true"></span>Creative (break·order)</span>
                            <span class="flex items-center gap-1.5"><span class="h-2 w-3 rounded-[1px] bg-graphite-900 shadow-[inset_0_2px_0_var(--color-caution)]" aria-hidden="true"></span>Skipped or failed</span>
                            <span>Striped: length unknown until it plays</span>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-graphite-700 bg-graphite-900 px-4 py-3 text-sm">
                        <p data-continue-countdown class="basis-full text-graphite-100 tabular-nums">Continue available after 5.0 s more Content playback.</p>
                        <p class="flex items-baseline gap-2">
                            <span class="text-graphite-400">Pause Creative</span>
                            <output data-pause-countdown aria-live="polite" class="font-medium text-graphite-100 tabular-nums">Pause the Content to start the countdown.</output>
                        </p>
                        <p class="text-graphite-400">Skip button: <span class="text-graphite-100">{{ $skipEnabled ? "after {$skipAfterSeconds} s" : 'off' }}</span></p>
                        <p class="text-graphite-400">Pause prompt: <span class="text-graphite-100">{{ $pausePromptEnabled ? 'from '.Timecode::format(Timecode::fromSeconds($pausePromptAtSeconds)) : 'off' }}</span></p>
                        <p class="basis-full text-graphite-400">Pause Creative within {{ $pauseCreativeWindowSeconds }} s of Content playback:
                            <output data-pause-window-result class="font-medium text-graphite-100">Not yet shown</output>
                        </p>
                    </div>
                </section>

                <aside class="flex min-w-0 flex-col bg-graphite-950" aria-label="Schedule">
                    <div class="flex items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                        <h2 class="font-medium text-graphite-100">Schedule</h2>
                        <p class="text-sm text-graphite-400">{{ $plural(count($schedule->breaks), 'break') }}</p>
                    </div>
                    <ol class="divide-y divide-graphite-700">
                        @foreach ($schedule->breaks as $creativeBreak)
                            <li class="flex flex-col gap-1.5 px-4 py-3">
                                <p class="flex items-center gap-2">
                                    <span class="size-2.5 shrink-0 rounded-full bg-break" aria-hidden="true"></span>
                                    <span class="text-sm font-medium text-graphite-100">Break {{ $creativeBreak['position'] }}</span>
                                    <span class="ml-auto text-sm text-graphite-400 tabular-nums">{{ Timecode::format(Timecode::fromSeconds($creativeBreak['at_seconds'])) }}</span>
                                </p>
                                @if ($creativeBreak['creatives'] === [])
                                    <p class="pl-4.5 text-sm text-graphite-400">No pods; plays nothing.</p>
                                @endif
                                <ol class="flex flex-col gap-0.5 pl-4.5 text-sm">
                                    @foreach ($creativeBreak['creatives'] as $creative)
                                        <li data-timeline-item="break-{{ $creativeBreak['position'] }}-creative-{{ $loop->iteration }}" class="-mx-1.5 flex gap-2 rounded-sm px-1.5 data-active:bg-break/20 data-active:text-graphite-50">
                                            <span class="w-4 shrink-0 text-right text-graphite-400 tabular-nums">{{ $loop->iteration }}</span>
                                            <span class="min-w-0 flex-1 truncate text-graphite-100">{{ $creative['title'] }}</span>
                                            <span class="text-graphite-400 tabular-nums">{{ $creative['duration_seconds'] === null ? '–' : Timecode::format(Timecode::fromSeconds($creative['duration_seconds'])) }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                            </li>
                        @endforeach
                        <li class="flex items-center gap-3 px-4 py-3">
                            <img src="{{ $schedule->pauseCreative['image_url'] }}" alt="" style="background-color: {{ $schedule->pauseCreative['fill_color'] }}" class="h-10 w-16 shrink-0 rounded-sm object-contain object-right">
                            <p class="min-w-0 text-sm">
                                <span class="block font-medium text-graphite-100">Pause Creative</span>
                                <span class="block truncate text-graphite-400">{{ $schedule->pauseCreative['label'] }} · after {{ $seconds($pauseDelaySeconds) }} s paused</span>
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
