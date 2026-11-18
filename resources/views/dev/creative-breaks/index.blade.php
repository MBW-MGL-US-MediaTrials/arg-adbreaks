@php
    use App\Http\Requests\Dev\SaveCreativeBreakRequest;
    use App\Models\MediaAsset;
    use App\Support\Timecode;

    $selectClass = 'min-h-10 rounded border border-graphite-700 bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $secondaryButton = 'min-h-10 rounded border border-graphite-700 px-4 text-sm font-medium text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950';
    $bumpButton = 'min-h-9 min-w-14 rounded border border-graphite-700 px-2.5 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 disabled:cursor-not-allowed disabled:opacity-40';
    $markErrors = $errors->getBag('mark');
    $frameRateLabel = isset($selectedAsset) && $selectedAsset?->frame_rate !== null ? rtrim(rtrim($selectedAsset->frame_rate, '0'), '.') : null;
    $contentLabel = fn (MediaAsset $asset): string => $asset->title.' · '.($asset->content_id?->value ?? "Vimeo {$asset->vimeo_video_id}");
@endphp

<x-dev.layout title="Creative breaks">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('vendor/videojs-nuevo/skins/nuevo/videojs.min.css') }}">
    </x-slot:head>

    <p class="max-w-[72ch] text-graphite-400">
        Play each Content to its dead air and mark where a Creative break interrupts it. Every save updates the database and
        <code class="text-graphite-100">020_creative_breaks.csv</code>; commit the CSV to keep the change.
    </p>

    @if ($contents->isEmpty())
        <div class="mt-6 max-w-5xl rounded-md border border-graphite-700 bg-graphite-900 px-6 py-8" role="status">
            <p class="font-medium text-graphite-100">There is no Content in the catalog yet.</p>
            <p class="mt-1 text-graphite-400">Sync the Content folder from Vimeo in the <a href="{{ route('dev.catalog.index') }}" class="text-playhead underline-offset-4 hover:underline">catalog</a>, then return here to mark its breaks.</p>
        </div>
    @else
        <div class="mt-6 flex flex-wrap items-end gap-4">
            <form method="GET" action="{{ route('dev.creative-breaks.index') }}" class="flex min-w-64 max-w-2xl flex-1 flex-wrap items-end gap-4">
                <div class="flex min-w-64 flex-1 flex-col gap-1.5">
                    <label for="break-content" class="text-sm font-medium text-graphite-100">Content</label>
                    <select id="break-content" name="asset" required class="{{ $selectClass }}">
                        <option value="">Choose Content</option>
                        @foreach ($contents as $content)
                            <option value="{{ $content->id }}" @selected($selectedAsset?->is($content))>{{ $contentLabel($content) }} ({{ $content->creative_breaks_count === 1 ? '1 break' : "{$content->creative_breaks_count} breaks" }}{{ $breakCounts->isMismatched($content, $content->creative_breaks_count) ? ' · differs' : '' }})</option>
                        @endforeach
                    </select>
                </div>
                <button
                    type="submit"
                    class="min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950"
                >Load Content</button>
            </form>

            @if ($selectedAsset?->sources->isNotEmpty())
                <form method="GET" action="{{ route('dev.creative-breaks.index') }}" class="flex items-end gap-4">
                    <input type="hidden" name="asset" value="{{ $selectedAsset->id }}">
                    <div class="flex min-w-48 flex-col gap-1.5">
                        <label for="break-source" class="text-sm font-medium text-graphite-100">Playback source</label>
                        <select id="break-source" name="source" class="{{ $selectClass }}">
                            @foreach ($selectedAsset->sources as $source)
                                <option value="{{ $source->source_key }}" @selected($selectedSource?->is($source))>
                                    {{ strtoupper($source->source_key) }}{{ $source->resolution ? " · {$source->resolution}" : '' }}{{ $source->is_default ? ' · default' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="{{ $secondaryButton }}">Use source</button>
                </form>
            @endif
        </div>

        @if (session('status'))
            <p class="mt-4 text-graphite-100" role="status">{{ session('status') }}</p>
        @endif

        <x-dev.break-count-warning :break-counts="$breakCounts" class="mt-4 max-w-5xl" />

        @if ($selectedAsset)
            @if (! $selectedSource || blank($selectedSource->url))
                <div class="mt-6 max-w-5xl rounded-md border border-caution/60 bg-graphite-900 px-5 py-4 text-sm" role="alert">
                    <p class="font-medium text-caution">No playback source is available for {{ $contentLabel($selectedAsset) }}.</p>
                    <p class="mt-1 text-graphite-400">Sync with Vimeo to refresh this Content's playback links, then try again.</p>
                </div>
            @else
                <div
                    data-creative-break-marker
                    data-start-at="{{ $startAt }}"
                    data-frame-rate="{{ $selectedAsset->frame_rate }}"
                    class="mt-6 grid overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 gap-px lg:grid-cols-[minmax(0,1fr)_24rem]"
                >
                    <section class="flex min-w-0 flex-col bg-graphite-950" aria-label="Content playback">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                            <h2 class="font-medium text-graphite-100">{{ $contentLabel($selectedAsset) }}</h2>
                            <p class="text-sm text-graphite-400">
                                {{ strtoupper($selectedSource->source_key) }}{{ $selectedSource->resolution ? " · {$selectedSource->resolution}" : '' }}
                            </p>
                        </div>

                        <div data-nuevo-player class="bg-black">
                            <p data-player-error class="m-3 rounded border border-caution/60 bg-graphite-900 px-4 py-3 text-sm text-caution" role="alert" hidden></p>
                            {{-- Width capped so the picture and the transport bar below it share the first laptop viewport. --}}
                            <div class="mx-auto w-full max-w-[max(32rem,calc((100dvh-27rem)*16/9))]">
                            <video
                                id="content-player"
                                class="video-js vjs-fluid w-full"
                                controls
                                preload="metadata"
                                playsinline
                                aria-label="Play {{ $contentLabel($selectedAsset) }}"
                            >
                                <source src="{{ $selectedSource->url }}" type="{{ $selectedSource->mime_type }}">
                            </video>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-6 gap-y-3 border-t border-graphite-700 bg-graphite-900 px-4 py-3">
                            <p class="text-graphite-400">
                                <span class="sr-only">Current time</span>
                                <output data-current-time class="text-xl font-medium text-graphite-100">0:00.000</output>
                                @if ($selectedAsset->duration_seconds !== null)
                                    <span class="text-sm">/ {{ Timecode::format(Timecode::fromSeconds($selectedAsset->duration_seconds)) }}</span>
                                @endif
                            </p>

                            <div class="flex items-center gap-1.5" role="group" aria-label="Nudge the playhead">
                                <button type="button" data-seek-by="-5" class="{{ $bumpButton }}" disabled>−5 s</button>
                                <button type="button" data-seek-by="-1" class="{{ $bumpButton }}" disabled>−1 s</button>
                                <button type="button" data-seek-by="1" class="{{ $bumpButton }}" disabled>+1 s</button>
                                <button type="button" data-seek-by="5" class="{{ $bumpButton }}" disabled>+5 s</button>
                            </div>

                            @if ($selectedAsset->frame_rate !== null)
                                <div class="flex items-center gap-1.5" role="group" aria-label="Step one frame at {{ $frameRateLabel }} fps">
                                    <button type="button" data-step-frames="-1" aria-keyshortcuts="," class="{{ $bumpButton }}" disabled>−1 frame</button>
                                    <button type="button" data-step-frames="1" aria-keyshortcuts="." class="{{ $bumpButton }}" disabled>+1 frame</button>
                                    <span class="text-xs text-graphite-400">{{ $frameRateLabel }} fps</span>
                                </div>
                            @else
                                <p class="text-xs text-graphite-400">Frame stepping needs the frame rate from Vimeo. Sync the catalog to load it.</p>
                            @endif

                            <form method="POST" action="{{ route('dev.creative-breaks.store', $selectedAsset) }}" data-mark-form class="ml-auto">
                                @csrf
                                <input type="hidden" name="time" value="">
                                <input type="hidden" name="source" value="{{ $selectedSource->source_key }}">
                                <button
                                    type="submit"
                                    disabled
                                    aria-keyshortcuts="M"
                                    @if ($markErrors->has('time')) aria-describedby="mark-error" @endif
                                    class="min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-900 disabled:cursor-not-allowed disabled:opacity-40"
                                >Mark break here</button>
                            </form>

                            <p class="basis-full text-xs text-graphite-400">
                                Shortcuts outside the player: <kbd class="rounded border border-graphite-700 px-1">M</kbd> mark,
                                <kbd class="rounded border border-graphite-700 px-1">←</kbd> <kbd class="rounded border border-graphite-700 px-1">→</kbd> 1 s,
                                <kbd class="rounded border border-graphite-700 px-1">Shift</kbd> + arrows 5 s.
                                @if ($selectedAsset->frame_rate !== null)
                                    <kbd class="rounded border border-graphite-700 px-1">,</kbd> <kbd class="rounded border border-graphite-700 px-1">.</kbd> step 1 frame.
                                @endif
                            </p>

                            @if ($markErrors->has('time'))
                                <p id="mark-error" class="basis-full text-sm text-caution" role="alert">{{ $markErrors->first('time') }}</p>
                            @endif
                        </div>
                    </section>

                    <aside class="flex min-w-0 flex-col bg-graphite-950" aria-labelledby="breaks-heading">
                        <div class="flex items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                            <h2 id="breaks-heading" class="font-medium text-graphite-100">Breaks</h2>
                            <p class="text-sm text-graphite-400">{{ $selectedAsset->creativeBreaks->count() === 1 ? '1 break' : "{$selectedAsset->creativeBreaks->count()} breaks" }}</p>
                        </div>

                        @if ($selectedAsset->creativeBreaks->isEmpty())
                            <p class="px-4 py-6 text-sm text-graphite-400">No breaks yet. Play to the dead air, then select <span class="text-graphite-100">Mark break here</span>.</p>
                        @else
                            <ol class="divide-y divide-graphite-700">
                                @foreach ($selectedAsset->creativeBreaks as $creativeBreak)
                                    @php
                                        $breakErrors = $errors->getBag(SaveCreativeBreakRequest::errorBagFor($creativeBreak));
                                        $formId = "break-{$creativeBreak->id}";
                                        $breakSeconds = Timecode::toSeconds(Timecode::fromSeconds($creativeBreak->at_seconds));
                                    @endphp
                                    <li class="flex flex-col gap-2 px-4 py-3" data-break-seconds="{{ $breakSeconds }}">
                                        <div class="flex items-center gap-2">
                                            <span class="size-2.5 shrink-0 rounded-full bg-break" aria-hidden="true"></span>
                                            <label for="{{ $formId }}-time" class="text-sm font-medium text-graphite-100">Break {{ $creativeBreak->position }}</label>
                                            <button
                                                type="button"
                                                data-jump-to="{{ $breakSeconds }}"
                                                class="ml-auto rounded px-2 py-1 text-sm text-playhead underline-offset-4 hover:underline disabled:cursor-not-allowed disabled:opacity-40"
                                                disabled
                                            >Go to {{ Timecode::format(Timecode::fromSeconds($creativeBreak->at_seconds)) }}</button>
                                        </div>
                                        <div class="flex items-start gap-2">
                                            <form id="{{ $formId }}" method="POST" action="{{ route('dev.creative-breaks.update', [$selectedAsset, $creativeBreak]) }}" class="flex flex-1 items-start gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="source" value="{{ $selectedSource->source_key }}">
                                                <div class="flex flex-1 flex-col gap-1">
                                                    <input
                                                        id="{{ $formId }}-time"
                                                        name="time"
                                                        value="{{ $breakErrors->has('time') ? old('time') : Timecode::format(Timecode::fromSeconds($creativeBreak->at_seconds)) }}"
                                                        inputmode="decimal"
                                                        autocomplete="off"
                                                        spellcheck="false"
                                                        @if ($breakErrors->has('time')) aria-invalid="true" aria-describedby="{{ $formId }}-error" @endif
                                                        @class([
                                                            'min-h-9 w-full rounded border bg-graphite-950 px-2.5 text-sm text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40',
                                                            'border-graphite-700' => ! $breakErrors->has('time'),
                                                            'border-caution' => $breakErrors->has('time'),
                                                        ])
                                                    >
                                                    @if ($breakErrors->has('time'))
                                                        <p id="{{ $formId }}-error" class="text-xs text-caution">{{ $breakErrors->first('time') }}</p>
                                                    @endif
                                                </div>
                                                <button type="submit" class="min-h-9 rounded border border-graphite-700 px-3 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800">Save</button>
                                            </form>
                                            <form method="POST" action="{{ route('dev.creative-breaks.destroy', [$selectedAsset, $creativeBreak]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="source" value="{{ $selectedSource->source_key }}">
                                                <button type="submit" class="min-h-9 rounded px-3 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution" aria-label="Delete break {{ $creativeBreak->position }}">Delete</button>
                                            </form>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </aside>
                </div>
            @endif
        @elseif ($contents->isNotEmpty())
            <p class="mt-6 text-sm text-graphite-400" role="status">Choose a Content asset to load its player and mark its breaks.</p>
        @endif
    @endif

    <x-slot:scripts>
        <script src="{{ route('nuevo.license') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/video.min.js') }}"></script>
        <script src="{{ asset('vendor/videojs-nuevo/nuevo.min.js') }}"></script>
    </x-slot:scripts>
</x-dev.layout>
