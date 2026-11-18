@php
    use App\Support\Timecode;

    $primaryButton = 'min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950';
    $secondaryButton = 'min-h-9 rounded border border-graphite-700 px-3 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800';

    $podsById = $pods->keyBy('id');
    $summary = function (array $podIds) use ($podsById): string {
        $count = count($podIds);
        $seconds = collect($podIds)->sum(fn ($id) => $podsById->get($id)?->durationSeconds() ?? 0);

        return ($count === 1 ? '1 pod' : "{$count} pods").' · '.Timecode::format(Timecode::fromSeconds($seconds));
    };

    $assignedPositions = fn ($content) => $content->breakPods->where('break_position', '<=', $content->creativeBreaks->count())->unique('break_position')->count();

    if ($selectedAsset) {
        $breakCount = $selectedAsset->creativeBreaks->count();
        $saved = $selectedAsset->breakPods->groupBy('break_position');
        $old = $errors->any() && is_array(old('breaks')) ? array_values(old('breaks')) : null;
        $podIdsByBreak = [];

        for ($index = 0; $index < $breakCount; $index++) {
            $podIdsByBreak[] = $old !== null
                ? array_values(array_filter((array) ($old[$index] ?? []), fn ($id) => $id !== null && $id !== ''))
                : $saved->get($index + 1, collect())->pluck('creative_pod_id')->all();
        }

        $orphaned = $saved->filter(fn ($rows, $position) => $position > $breakCount);
    }
@endphp

<x-dev.layout title="Break pods">
    <p class="max-w-[72ch] text-graphite-400">
        Choose the Creative pods that play at each of a Content's breaks, in order. A break without pods plays nothing. Every save updates the
        database and <code class="text-graphite-100">080_creative_break_pods.csv</code>; commit it to keep the change.
    </p>

    @if (session('status'))
        <p class="mt-4 text-graphite-100" role="status">{{ session('status') }}</p>
    @endif

    <x-dev.break-count-warning :break-counts="$breakCounts" class="mt-4 max-w-6xl" />

    <div class="mt-6 grid max-w-6xl overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 gap-px lg:grid-cols-[20rem_minmax(0,1fr)]">
        <nav aria-labelledby="contents-heading" class="flex min-w-0 flex-col bg-graphite-950">
            <div class="bg-graphite-900 px-4 py-2.5">
                <h2 id="contents-heading" class="font-medium text-graphite-100">Content</h2>
            </div>

            @if ($contents->isEmpty())
                <p class="px-4 py-6 text-sm text-graphite-400">
                    There is no Content yet. <a href="{{ route('dev.catalog.index') }}" class="text-playhead underline-offset-4 hover:underline">Sync the catalog</a> first.
                </p>
            @else
                <ul class="grid gap-px bg-graphite-700">
                    @foreach ($contents as $content)
                        @php
                            $contentBreaks = $content->creativeBreaks->count();
                            $differs = $breakCounts->isMismatched($content, $contentBreaks);
                            $isSelected = $selectedAsset?->is($content);
                        @endphp
                        <li>
                            <a
                                href="{{ route('dev.break-pods.index', ['asset' => $content->id]) }}"
                                @if ($isSelected) aria-current="page" @endif
                                @class([
                                    'flex flex-col gap-0.5 px-4 py-3 transition-colors duration-150',
                                    'bg-graphite-800 shadow-[inset_2px_0_0_var(--color-playhead)]' => $isSelected,
                                    'bg-graphite-950 hover:bg-graphite-900' => ! $isSelected,
                                ])
                            >
                                <span class="flex items-baseline justify-between gap-3">
                                    <span class="truncate font-medium text-graphite-100">{{ $content->title }}</span>
                                    <span @class(['shrink-0 text-xs tabular-nums', 'text-caution' => $differs, 'text-graphite-400' => ! $differs])>
                                        {{ $contentBreaks === 1 ? '1 break' : "{$contentBreaks} breaks" }}{{ $differs ? ' · differs' : '' }}
                                    </span>
                                </span>
                                <span class="text-sm text-graphite-400 tabular-nums">
                                    {{ $assignedPositions($content) === 0 ? 'No pods' : 'Pods at '.$assignedPositions($content).' of '.$contentBreaks }}{{ $content->is_active ? '' : ' · inactive' }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </nav>

        <section aria-labelledby="editor-heading" class="flex min-w-0 flex-col bg-graphite-950">
            @if (! $selectedAsset)
                <div class="bg-graphite-900 px-4 py-2.5">
                    <h2 id="editor-heading" class="font-medium text-graphite-100">Breaks</h2>
                </div>
                <p class="px-4 py-6 text-graphite-400">Choose a Content to assign pods to its breaks.</p>
            @else
                <div class="flex flex-wrap items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                    <h2 id="editor-heading" class="font-medium text-graphite-100">{{ $selectedAsset->title }}</h2>
                    <a href="{{ route('dev.creative-breaks.index', ['asset' => $selectedAsset->id]) }}" class="text-sm text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">Edit break times</a>
                </div>

                @if ($orphaned->isNotEmpty())
                    <div class="m-4 rounded border border-caution/60 bg-graphite-900 px-4 py-3 text-sm" role="alert">
                        <p class="font-medium text-caution">Pods are saved for {{ $orphaned->count() === 1 ? 'a break' : 'breaks' }} this Content no longer has, so they never play.</p>
                        <ul class="mt-1 text-graphite-100">
                            @foreach ($orphaned as $position => $rows)
                                <li>Break {{ $position }}: {{ $rows->map(fn ($row) => $row->creativePod->description)->join(', ') }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-1 text-graphite-400">Mark the break again to play them, or save below to remove them.</p>
                    </div>
                @endif

                @if ($breakCount === 0 && $orphaned->isEmpty())
                    <p class="px-4 py-6 text-graphite-400">
                        This Content has no breaks yet.
                        <a href="{{ route('dev.creative-breaks.index', ['asset' => $selectedAsset->id]) }}" class="text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">Mark its breaks</a>, then return here.
                    </p>
                @elseif ($pods->isEmpty())
                    <p class="px-4 py-6 text-graphite-400">
                        There are no Creative pods yet.
                        <a href="{{ route('dev.creative-pods.index', ['pod' => 'new']) }}" class="text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">Build one</a>, then return here.
                    </p>
                @else
                    <form
                        method="POST"
                        action="{{ route('dev.break-pods.update', $selectedAsset) }}"
                        data-creative-lineup-editor
                        data-item-noun="pod"
                        data-fixed-positions
                        class="flex flex-col"
                    >
                        @csrf
                        @method('PUT')

                        @if ($errors->has('breaks'))
                            <p class="mx-4 mt-4 text-sm text-caution" role="alert">{{ $errors->first('breaks') }}</p>
                        @endif

                        <ol data-positions class="flex flex-col gap-px bg-graphite-700">
                            @foreach ($podIdsByBreak as $position => $podIds)
                                @php
                                    $creativeBreak = $selectedAsset->creativeBreaks[$position];
                                    $positionError = $errors->first("breaks.{$position}") ?: $errors->first("breaks.{$position}.*");
                                @endphp
                                <li data-position class="bg-graphite-950 px-4 py-3">
                                    <div role="group" aria-labelledby="break-{{ $position }}-label" data-position-group class="flex flex-col gap-2">
                                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                                            <span id="break-{{ $position }}-label" data-position-label class="flex items-center gap-2 font-medium text-graphite-100">
                                                <span class="size-2.5 shrink-0 rounded-full bg-break" aria-hidden="true"></span>
                                                Break {{ $creativeBreak->position }}
                                                <span class="text-sm font-normal text-graphite-400 tabular-nums">at {{ Timecode::format(Timecode::fromSeconds($creativeBreak->at_seconds)) }}</span>
                                            </span>
                                            <span data-position-summary class="text-sm text-graphite-400 tabular-nums">{{ $summary($podIds) }}</span>
                                        </div>
                                        <ol data-rows class="flex flex-col gap-2">
                                            @foreach ($podIds as $order => $podId)
                                                <x-dev.creative-lineup-row :pods="$pods" :position="$position" :order="$order" :selected="$podId" />
                                            @endforeach
                                            <x-dev.creative-lineup-row :pods="$pods" :position="$position" :order="count($podIds)" spare />
                                        </ol>
                                        <button type="button" data-add-row hidden class="{{ $secondaryButton }} self-start">Add pod</button>
                                        @if ($positionError)
                                            <p class="text-sm text-caution" role="alert">{{ $positionError }}</p>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>

                        <template data-row-template>
                            <x-dev.creative-lineup-row :pods="$pods" />
                        </template>

                        <div class="flex flex-wrap items-center gap-3 border-t border-graphite-700 bg-graphite-900 px-4 py-3">
                            <button type="submit" class="{{ $primaryButton }} ml-auto">Save pods</button>
                        </div>
                    </form>
                @endif
            @endif
        </section>
    </div>
</x-dev.layout>
