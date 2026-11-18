@php
    use App\Http\Requests\Dev\SaveCreativePodLineupRequest;
    use App\Support\Timecode;

    $fieldClass = 'min-h-10 w-full rounded border bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $primaryButton = 'min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950';
    $secondaryButton = 'min-h-9 rounded border border-graphite-700 px-3 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800';

    $podsById = $pods->keyBy('id');
    $summary = function (array $podIds) use ($podsById): string {
        $count = count($podIds);
        $seconds = collect($podIds)->sum(fn ($id) => $podsById->get($id)?->durationSeconds() ?? 0);

        return ($count === 1 ? '1 pod' : "{$count} pods").' · '.Timecode::format(Timecode::fromSeconds($seconds));
    };
    $breakLabel = fn (int $count): string => $count === 1 ? '1 break' : "{$count} breaks";
    $expectedBreaks = $breakCounts->expected();

    if ($isEditing) {
        $old = $errors->any() && is_array(old('breaks')) ? old('breaks') : null;

        if ($old !== null) {
            $old = array_filter($old, fn ($index) => is_int($index) && $index >= 0 && $index < SaveCreativePodLineupRequest::MaxBreaks, ARRAY_FILTER_USE_KEY);
            ksort($old);
            $filledBreaks = $old === [] ? 0 : max(array_keys($old)) + 1;
        } else {
            $saved = $selectedLineup?->lineupPods->groupBy('break_position') ?? collect();
            $filledBreaks = $selectedLineup?->breakCount() ?? 0;
        }

        // One empty break after the rest lets the team add a break; empty breaks at the end are dropped on save.
        $shownBreaks = min(max($filledBreaks, $expectedBreaks ?? 0, 1) + 1, SaveCreativePodLineupRequest::MaxBreaks);
        $podIdsByBreak = [];

        for ($index = 0; $index < $shownBreaks; $index++) {
            $podIdsByBreak[] = $old !== null
                ? array_values(array_filter((array) ($old[$index] ?? []), fn ($id) => $id !== null && $id !== ''))
                : $saved->get($index + 1, collect())->pluck('creative_pod_id')->all();
        }
    }
@endphp

<x-dev.layout title="Creative pod lineups">
    <p class="max-w-[72ch] text-graphite-400">
        A lineup sets the Creative pods that play at each break, in order: break 1 is each Content's first marked break, break 2 its second,
        and so on. Each test cell chooses a lineup, and test cells can share one. Every save updates the database,
        <code class="text-graphite-100">080_creative_pod_lineups.csv</code>, and <code class="text-graphite-100">090_creative_pod_lineup_pods.csv</code>;
        commit them to keep the change.
    </p>

    @if (session('status'))
        <p class="mt-4 text-graphite-100" role="status">{{ session('status') }}</p>
    @endif

    <x-dev.break-count-warning :break-counts="$breakCounts" class="mt-4 max-w-6xl" />

    <div class="mt-6 grid max-w-6xl overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 gap-px lg:grid-cols-[20rem_minmax(0,1fr)]">
        <nav aria-labelledby="lineups-heading" class="flex min-w-0 flex-col bg-graphite-950">
            <div class="flex items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                <h2 id="lineups-heading" class="font-medium text-graphite-100">Lineups</h2>
                <a href="{{ route('dev.creative-pod-lineups.index', ['lineup' => 'new']) }}" class="text-sm text-playhead hover:text-graphite-50" @if ($isEditing && ! $selectedLineup) aria-current="page" @endif>New lineup</a>
            </div>

            @if ($lineups->isEmpty())
                <p class="px-4 py-6 text-sm text-graphite-400">No Creative pod lineups yet.</p>
            @else
                <ul class="grid gap-px bg-graphite-700">
                    @foreach ($lineups as $lineup)
                        @php
                            $isSelected = $selectedLineup?->is($lineup);
                            $lineupBreaks = $lineup->breakCount();
                            $differs = $expectedBreaks !== null && $lineupBreaks !== $expectedBreaks;
                        @endphp
                        <li>
                            <a
                                href="{{ route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key]) }}"
                                @if ($isSelected) aria-current="page" @endif
                                @class([
                                    'flex flex-col gap-0.5 px-4 py-3 transition-colors duration-150',
                                    'bg-graphite-800 shadow-[inset_2px_0_0_var(--color-playhead)]' => $isSelected,
                                    'bg-graphite-950 hover:bg-graphite-900' => ! $isSelected,
                                ])
                            >
                                <span class="flex items-baseline justify-between gap-3">
                                    <span class="truncate font-medium text-graphite-100">{{ $lineup->description }}</span>
                                    <span @class(['shrink-0 text-xs tabular-nums', 'text-caution' => $differs, 'text-graphite-400' => ! $differs])>
                                        {{ $breakLabel($lineupBreaks) }}{{ $differs ? ' · differs' : '' }}
                                    </span>
                                </span>
                                <span class="text-sm text-graphite-400 tabular-nums">
                                    {{ $lineup->test_cells_count === 0 ? 'No test cells' : ($lineup->test_cells_count === 1 ? 'Used by 1 test cell' : "Used by {$lineup->test_cells_count} test cells") }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </nav>

        <section aria-labelledby="editor-heading" class="flex min-w-0 flex-col bg-graphite-950">
            @if (! $isEditing)
                <div class="bg-graphite-900 px-4 py-2.5">
                    <h2 id="editor-heading" class="font-medium text-graphite-100">Lineup</h2>
                </div>
                <p class="px-4 py-6 text-graphite-400">
                    Choose a lineup to edit its breaks, or
                    <a href="{{ route('dev.creative-pod-lineups.index', ['lineup' => 'new']) }}" class="text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">add a new one</a>.
                </p>
            @else
                <div class="flex flex-wrap items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                    <h2 id="editor-heading" class="font-medium text-graphite-100">{{ $selectedLineup ? $selectedLineup->description : 'New Creative pod lineup' }}</h2>
                    @if ($selectedLineup)
                        <p class="text-xs text-graphite-400 tabular-nums">Key {{ $selectedLineup->key }}</p>
                    @endif
                </div>

                <form
                    method="POST"
                    action="{{ $selectedLineup ? route('dev.creative-pod-lineups.update', $selectedLineup) : route('dev.creative-pod-lineups.store') }}"
                    data-creative-lineup-editor
                    data-item-noun="pod"
                    class="flex flex-col"
                >
                    @csrf
                    @if ($selectedLineup)
                        @method('PUT')
                    @endif

                    <div class="flex max-w-xl flex-col gap-1.5 border-b border-graphite-700 px-4 py-4">
                        <label for="lineup-description" class="text-sm font-medium text-graphite-100">Description</label>
                        <input
                            id="lineup-description"
                            name="description"
                            value="{{ old('description', $selectedLineup?->description) }}"
                            required
                            maxlength="255"
                            autocomplete="off"
                            aria-describedby="lineup-description-hint{{ $errors->has('description') ? ' lineup-description-error' : '' }}"
                            @if ($errors->has('description')) aria-invalid="true" @endif
                            @class([$fieldClass, 'border-caution' => $errors->has('description'), 'border-graphite-700' => ! $errors->has('description')])
                        >
                        <p id="lineup-description-hint" class="text-xs text-graphite-400">A name the team recognises, such as Study rotation. Each lineup also gets a generated key that never changes.</p>
                        @if ($errors->has('description'))
                            <p id="lineup-description-error" class="text-xs text-caution">{{ $errors->first('description') }}</p>
                        @endif
                    </div>

                    @if ($pods->isEmpty())
                        <p class="m-4 text-sm text-caution" role="alert">
                            There are no Creative pods yet. <a href="{{ route('dev.creative-pods.index', ['pod' => 'new']) }}" class="underline underline-offset-4 hover:text-graphite-50">Build one</a> first.
                        </p>
                    @endif

                    @if ($errors->has('breaks'))
                        <p class="mx-4 mt-4 text-sm text-caution" role="alert">{{ $errors->first('breaks') }}</p>
                    @endif

                    <p class="px-4 pt-4 text-sm text-graphite-400">
                        A break with no pods plays nothing. Empty breaks after the last filled one are dropped when you save; fill the last break shown to add another.
                    </p>

                    <ol data-positions class="mt-3 flex flex-col gap-px border-t border-graphite-700 bg-graphite-700">
                        @foreach ($podIdsByBreak as $position => $podIds)
                            @php
                                $positionError = $errors->first("breaks.{$position}") ?: $errors->first("breaks.{$position}.*");
                            @endphp
                            <li data-position class="bg-graphite-950 px-4 py-3">
                                <div role="group" aria-labelledby="break-{{ $position }}-label" data-position-group class="flex flex-col gap-2">
                                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                                        <span id="break-{{ $position }}-label" data-position-label class="flex items-center gap-2 font-medium text-graphite-100">
                                            <span class="size-2.5 shrink-0 rounded-full bg-break" aria-hidden="true"></span>
                                            Break {{ $position + 1 }}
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
                        <button type="submit" class="{{ $primaryButton }} ml-auto">{{ $selectedLineup ? 'Save lineup' : 'Add lineup' }}</button>
                    </div>
                </form>

                @if ($selectedLineup)
                    <form method="POST" action="{{ route('dev.creative-pod-lineups.destroy', $selectedLineup) }}" data-confirm="Delete Creative pod lineup {{ $selectedLineup->description }}?" class="flex flex-wrap items-center justify-end gap-3 border-t border-graphite-700 px-4 py-3">
                        @csrf
                        @method('DELETE')
                        @error('delete')
                            <p class="text-sm text-caution" role="alert">{{ $message }} <a href="{{ route('dev.test-cells.index') }}" class="text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">Open Test cells</a></p>
                        @enderror
                        <button type="submit" class="min-h-9 rounded px-3 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution">Delete lineup</button>
                    </form>
                @endif
            @endif
        </section>
    </div>
</x-dev.layout>
