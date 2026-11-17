@php
    use App\Support\Timecode;

    $fieldClass = 'min-h-10 w-full rounded border bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $primaryButton = 'min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950';
    $secondaryButton = 'min-h-9 rounded border border-graphite-700 px-3 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800';

    if ($errors->any() && is_array(old('breaks'))) {
        $lineup = array_values(array_map(fn ($ids) => is_array($ids) ? array_values($ids) : [], old('breaks')));
    } elseif ($selectedCell) {
        $lineup = $selectedCell->breakCreatives->groupBy('break_position')->map(fn ($rows) => $rows->pluck('creative_id')->all())->values()->all();
    } else {
        $lineup = array_fill(0, $expectedPositions ?? 1, []);
    }

    $durations = $creatives->pluck('duration_seconds', 'id');
    $positionSummary = function (array $creativeIds) use ($durations): string {
        $count = count($creativeIds);
        $seconds = collect($creativeIds)->sum(fn ($id) => (float) ($durations[$id] ?? 0));

        return ($count === 1 ? '1 Creative' : "{$count} Creatives").' · '.Timecode::format(Timecode::fromSeconds($seconds));
    };
@endphp

<x-dev.layout title="Test cells">
    <p class="max-w-[72ch] text-graphite-400">
        The survey assigns each participant a test cell by its key. A cell sets the Creatives that play at each break position, in order,
        and the pause Creative. Every save updates the database, <code class="text-graphite-100">040_test_cells.csv</code>, and
        <code class="text-graphite-100">050_test_cell_break_creatives.csv</code>; commit them to keep the change.
    </p>

    @if (session('status'))
        <p class="mt-4 text-graphite-100" role="status">{{ session('status') }}</p>
    @endif

    <div class="mt-6 grid max-w-6xl overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 gap-px lg:grid-cols-[20rem_minmax(0,1fr)]">
        <nav aria-labelledby="cells-heading" class="flex min-w-0 flex-col bg-graphite-950">
            <div class="flex items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                <h2 id="cells-heading" class="font-medium text-graphite-100">Test cells</h2>
                <a href="{{ route('dev.test-cells.index', ['cell' => 'new']) }}" class="text-sm text-playhead hover:text-graphite-50" @if ($isEditing && ! $selectedCell) aria-current="page" @endif>New test cell</a>
            </div>

            @if ($cells->isEmpty())
                <p class="px-4 py-6 text-sm text-graphite-400">No test cells yet.</p>
            @else
                <ul class="grid gap-px bg-graphite-700">
                    @foreach ($cells as $cell)
                        @php
                            $positionCount = $cell->breakCreatives->unique('break_position')->count();
                            $differs = $expectedPositions !== null && $positionCount !== $expectedPositions;
                            $isSelected = $selectedCell?->is($cell);
                        @endphp
                        <li>
                            <a
                                href="{{ route('dev.test-cells.index', ['cell' => $cell->id]) }}"
                                @if ($isSelected) aria-current="page" @endif
                                @class([
                                    'flex flex-col gap-0.5 px-4 py-3 transition-colors duration-150',
                                    'bg-graphite-800 shadow-[inset_2px_0_0_var(--color-playhead)]' => $isSelected,
                                    'bg-graphite-950 hover:bg-graphite-900' => ! $isSelected,
                                ])
                            >
                                <span class="flex items-baseline justify-between gap-3">
                                    <span class="font-medium text-graphite-100">{{ $cell->key }}</span>
                                    <span @class(['text-xs tabular-nums', 'text-caution' => $differs, 'text-graphite-400' => ! $differs])>
                                        {{ $positionCount === 1 ? '1 position' : "{$positionCount} positions" }}{{ $differs ? ' · differs' : '' }}
                                    </span>
                                </span>
                                <span class="truncate text-sm text-graphite-400">{{ $cell->label }}</span>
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
                    Choose a test cell to edit its lineup, or
                    <a href="{{ route('dev.test-cells.index', ['cell' => 'new']) }}" class="text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">add a new one</a>.
                </p>
            @else
                <div class="flex flex-wrap items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                    <h2 id="editor-heading" class="font-medium text-graphite-100">{{ $selectedCell ? $selectedCell->key : 'New test cell' }}</h2>
                    @if ($expectedPositions !== null)
                        <p class="text-sm text-graphite-400 tabular-nums">Study Content has {{ $expectedPositions === 1 ? '1 break' : "{$expectedPositions} breaks" }}</p>
                    @endif
                </div>

                @if ($pauses->isEmpty())
                    <p class="m-4 rounded border border-caution/60 bg-graphite-900 px-4 py-3 text-sm text-caution" role="alert">
                        Every test cell needs a pause Creative.
                        <a href="{{ route('dev.pause-creatives.index') }}" class="underline underline-offset-4 hover:text-graphite-50">Add one first</a>.
                    </p>
                @endif

                <form
                    method="POST"
                    action="{{ $selectedCell ? route('dev.test-cells.update', $selectedCell) : route('dev.test-cells.store') }}"
                    data-creative-lineup-editor
                    data-expected-positions="{{ $expectedPositions }}"
                    class="flex flex-col"
                >
                    @csrf
                    @if ($selectedCell)
                        @method('PUT')
                    @endif

                    <div class="grid items-start gap-4 border-b border-graphite-700 px-4 py-4 md:grid-cols-[12rem_minmax(0,1fr)_minmax(0,1fr)]">
                        <div class="flex flex-col gap-1.5">
                            @if ($selectedCell)
                                <span class="text-sm font-medium text-graphite-100">Key</span>
                                <span class="flex min-h-10 items-center text-graphite-100">{{ $selectedCell->key }}</span>
                                <p class="text-xs text-graphite-400">The survey sends this key. It cannot change.</p>
                            @else
                                <label for="cell-key" class="text-sm font-medium text-graphite-100">Key</label>
                                <input
                                    id="cell-key"
                                    name="key"
                                    value="{{ old('key') }}"
                                    required
                                    maxlength="32"
                                    autocomplete="off"
                                    spellcheck="false"
                                    aria-describedby="cell-key-hint{{ $errors->has('key') ? ' cell-key-error' : '' }}"
                                    @if ($errors->has('key')) aria-invalid="true" @endif
                                    @class([$fieldClass, 'border-caution' => $errors->has('key'), 'border-graphite-700' => ! $errors->has('key')])
                                >
                                <p id="cell-key-hint" class="text-xs text-graphite-400">The value the survey sends. {{ ucfirst(\App\Support\SetupKey::Rule) }}.</p>
                                @if ($errors->has('key'))
                                    <p id="cell-key-error" class="text-xs text-caution">{{ $errors->first('key') }}</p>
                                @endif
                            @endif
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="cell-label" class="text-sm font-medium text-graphite-100">Label</label>
                            <input
                                id="cell-label"
                                name="label"
                                value="{{ old('label', $selectedCell?->label) }}"
                                required
                                maxlength="255"
                                @if ($errors->has('label')) aria-invalid="true" aria-describedby="cell-label-error" @endif
                                @class([$fieldClass, 'border-caution' => $errors->has('label'), 'border-graphite-700' => ! $errors->has('label')])
                            >
                            @if ($errors->has('label'))
                                <p id="cell-label-error" class="text-xs text-caution">{{ $errors->first('label') }}</p>
                            @endif
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="cell-pause" class="text-sm font-medium text-graphite-100">Pause Creative</label>
                            <select
                                id="cell-pause"
                                name="pause_creative_id"
                                required
                                @if ($errors->has('pause_creative_id')) aria-invalid="true" aria-describedby="cell-pause-error" @endif
                                @class([$fieldClass, 'border-caution' => $errors->has('pause_creative_id'), 'border-graphite-700' => ! $errors->has('pause_creative_id')])
                            >
                                <option value="">Choose a pause Creative</option>
                                @foreach ($pauses as $pause)
                                    <option value="{{ $pause->id }}" @selected((string) old('pause_creative_id', $selectedCell?->pause_creative_id) === (string) $pause->id)>{{ $pause->label }} · {{ $pause->key }}</option>
                                @endforeach
                            </select>
                            @if ($errors->has('pause_creative_id'))
                                <p id="cell-pause-error" class="text-xs text-caution">{{ $errors->first('pause_creative_id') }}</p>
                            @endif
                        </div>
                    </div>

                    <p data-position-warning @if ($expectedPositions === null || count($lineup) === $expectedPositions) hidden @endif class="mx-4 mt-4 rounded border border-caution/60 bg-graphite-900 px-4 py-3 text-sm text-caution" role="status">
                        This cell has <span data-position-count>{{ count($lineup) }}</span> positions, but study Content has {{ $expectedPositions }} breaks. Positions without a break in the Content never play.
                    </p>

                    @if ($errors->has('breaks'))
                        <p class="mx-4 mt-4 text-sm text-caution" role="alert">{{ $errors->first('breaks') }}</p>
                    @endif

                    @if ($creatives->isEmpty())
                        <p class="m-4 text-sm text-caution" role="alert">
                            The catalog has no Creatives. <a href="{{ route('dev.catalog.index') }}" class="underline underline-offset-4 hover:text-graphite-50">Sync the catalog</a> first.
                        </p>
                    @endif

                    <ol data-positions class="flex flex-col gap-px bg-graphite-700 mt-4 border-t border-graphite-700">
                        @foreach ([...$lineup, []] as $position => $creativeIds)
                            @php
                                $isSparePosition = $position === count($lineup);
                                $positionError = $errors->first("breaks.{$position}") ?: $errors->first("breaks.{$position}.*");
                            @endphp
                            <li data-position @if ($isSparePosition) data-spare @endif class="bg-graphite-950 px-4 py-3">
                                <div role="group" aria-labelledby="break-{{ $position }}-label" data-position-group class="flex flex-col gap-2">
                                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                                        <span id="break-{{ $position }}-label" data-position-label class="font-medium text-graphite-100">{{ $isSparePosition ? 'Add position '.($position + 1) : 'Position '.($position + 1) }}</span>
                                        <span class="flex items-baseline gap-3">
                                            <span data-position-summary class="text-sm text-graphite-400 tabular-nums">{{ $isSparePosition ? '' : $positionSummary($creativeIds) }}</span>
                                            <button type="button" data-remove-position hidden class="min-h-9 rounded px-2.5 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution">Remove position</button>
                                        </span>
                                    </div>
                                    <ol data-rows class="flex flex-col gap-2">
                                        @foreach ($creativeIds as $order => $creativeId)
                                            <x-dev.creative-lineup-row :creatives="$creatives" :position="$position" :order="$order" :selected="$creativeId" />
                                        @endforeach
                                        <x-dev.creative-lineup-row :creatives="$creatives" :position="$position" :order="count($creativeIds)" spare />
                                    </ol>
                                    <button type="button" data-add-row hidden class="{{ $secondaryButton }} self-start">Add Creative</button>
                                    @if ($positionError)
                                        <p class="text-sm text-caution" role="alert">{{ $positionError }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>

                    <template data-row-template>
                        <x-dev.creative-lineup-row :creatives="$creatives" />
                    </template>

                    <div class="flex flex-wrap items-center gap-3 border-t border-graphite-700 bg-graphite-900 px-4 py-3">
                        <button type="button" data-add-position hidden class="{{ $secondaryButton }}">Add position</button>
                        <button type="submit" class="{{ $primaryButton }} ml-auto">{{ $selectedCell ? 'Save test cell' : 'Add test cell' }}</button>
                    </div>
                </form>

                @if ($selectedCell)
                    <form method="POST" action="{{ route('dev.test-cells.destroy', $selectedCell) }}" data-confirm="Delete test cell {{ $selectedCell->key }}? Participants assigned to it could no longer play." class="flex justify-end border-t border-graphite-700 px-4 py-3">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="min-h-9 rounded px-3 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution">Delete test cell</button>
                    </form>
                @endif
            @endif
        </section>
    </div>
</x-dev.layout>
