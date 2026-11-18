@php
    use App\Support\Timecode;

    $fieldClass = 'min-h-10 w-full rounded border bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $primaryButton = 'min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950';
    $secondaryButton = 'min-h-9 rounded border border-graphite-700 px-3 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800';

    if ($errors->any() && is_array(old('creatives'))) {
        $creativeIds = array_values(array_filter(old('creatives'), fn ($id) => $id !== null && $id !== ''));
    } else {
        $creativeIds = $selectedPod?->podCreatives->pluck('creative_id')->all() ?? [];
    }

    $durations = $creatives->pluck('duration_seconds', 'id');
    $unavailableTitles = $selectedPod?->podCreatives->pluck('creative.title', 'creative_id')->diffKeys($durations);
    $summary = function (array $ids) use ($durations): string {
        $count = count($ids);
        $seconds = collect($ids)->sum(fn ($id) => (float) ($durations[$id] ?? 0));

        return ($count === 1 ? '1 Creative' : "{$count} Creatives").' · '.Timecode::format(Timecode::fromSeconds($seconds));
    };
@endphp

<x-dev.layout title="Creative pods">
    <p class="max-w-[72ch] text-graphite-400">
        A Creative pod is a run of Creatives that play together, in order, at a Creative break. Creative pod lineups place pods at each break.
        Every save updates the database, <code class="text-graphite-100">060_creative_pods.csv</code>, and
        <code class="text-graphite-100">070_creative_pod_creatives.csv</code>; commit them to keep the change.
    </p>

    @if (session('status'))
        <p class="mt-4 text-graphite-100" role="status">{{ session('status') }}</p>
    @endif

    <div class="mt-6 grid max-w-6xl overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 gap-px lg:grid-cols-[20rem_minmax(0,1fr)]">
        <nav aria-labelledby="pods-heading" class="flex min-w-0 flex-col bg-graphite-950">
            <div class="flex items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                <h2 id="pods-heading" class="font-medium text-graphite-100">Creative pods</h2>
                <a href="{{ route('dev.creative-pods.index', ['pod' => 'new']) }}" class="text-sm text-playhead hover:text-graphite-50" @if ($isEditing && ! $selectedPod) aria-current="page" @endif>New pod</a>
            </div>

            @if ($pods->isEmpty())
                <p class="px-4 py-6 text-sm text-graphite-400">No Creative pods yet.</p>
            @else
                <ul class="grid gap-px bg-graphite-700">
                    @foreach ($pods as $pod)
                        @php
                            $isSelected = $selectedPod?->is($pod);
                        @endphp
                        <li>
                            <a
                                href="{{ route('dev.creative-pods.index', ['pod' => $pod->key]) }}"
                                @if ($isSelected) aria-current="page" @endif
                                @class([
                                    'flex flex-col gap-0.5 px-4 py-3 transition-colors duration-150',
                                    'bg-graphite-800 shadow-[inset_2px_0_0_var(--color-playhead)]' => $isSelected,
                                    'bg-graphite-950 hover:bg-graphite-900' => ! $isSelected,
                                ])
                            >
                                <span class="flex items-baseline justify-between gap-3">
                                    <span class="truncate font-medium text-graphite-100">{{ $pod->description }}</span>
                                    <span class="shrink-0 text-xs text-graphite-400 tabular-nums">{{ $summary($pod->podCreatives->pluck('creative_id')->all()) }}</span>
                                </span>
                                <span class="truncate text-sm text-graphite-400">{{ $pod->podCreatives->map(fn ($row) => $row->creative->title)->join(', ') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </nav>

        <section aria-labelledby="editor-heading" class="flex min-w-0 flex-col bg-graphite-950">
            @if (! $isEditing)
                <div class="bg-graphite-900 px-4 py-2.5">
                    <h2 id="editor-heading" class="font-medium text-graphite-100">Pod</h2>
                </div>
                <p class="px-4 py-6 text-graphite-400">
                    Choose a pod to edit its Creatives, or
                    <a href="{{ route('dev.creative-pods.index', ['pod' => 'new']) }}" class="text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">add a new one</a>.
                </p>
            @else
                <div class="flex flex-wrap items-baseline justify-between gap-2 bg-graphite-900 px-4 py-2.5">
                    <h2 id="editor-heading" class="font-medium text-graphite-100">{{ $selectedPod ? $selectedPod->description : 'New Creative pod' }}</h2>
                    @if ($selectedPod)
                        <p class="text-xs text-graphite-400 tabular-nums">Key {{ $selectedPod->key }}</p>
                    @endif
                </div>

                <form
                    method="POST"
                    action="{{ $selectedPod ? route('dev.creative-pods.update', $selectedPod) : route('dev.creative-pods.store') }}"
                    data-creative-lineup-editor
                    data-lineup-field="creatives"
                    class="flex flex-col"
                >
                    @csrf
                    @if ($selectedPod)
                        @method('PUT')
                    @endif

                    <div class="flex max-w-xl flex-col gap-1.5 border-b border-graphite-700 px-4 py-4">
                        <label for="pod-description" class="text-sm font-medium text-graphite-100">Description</label>
                        <input
                            id="pod-description"
                            name="description"
                            value="{{ old('description', $selectedPod?->description) }}"
                            required
                            maxlength="255"
                            autocomplete="off"
                            aria-describedby="pod-description-hint{{ $errors->has('description') ? ' pod-description-error' : '' }}"
                            @if ($errors->has('description')) aria-invalid="true" @endif
                            @class([$fieldClass, 'border-caution' => $errors->has('description'), 'border-graphite-700' => ! $errors->has('description')])
                        >
                        <p id="pod-description-hint" class="text-xs text-graphite-400">A name the team recognises, such as Pre-roll. Each pod also gets a generated key that never changes.</p>
                        @if ($errors->has('description'))
                            <p id="pod-description-error" class="text-xs text-caution">{{ $errors->first('description') }}</p>
                        @endif
                    </div>

                    @if ($creatives->isEmpty())
                        <p class="m-4 text-sm text-caution" role="alert">
                            The catalog has no Creatives. <a href="{{ route('dev.catalog.index') }}" class="underline underline-offset-4 hover:text-graphite-50">Sync the catalog</a> first.
                        </p>
                    @endif

                    <ol data-positions class="flex flex-col">
                        <li data-position class="bg-graphite-950 px-4 py-3">
                            <div role="group" aria-labelledby="pod-creatives-label" data-position-group class="flex flex-col gap-2">
                                <div class="flex flex-wrap items-baseline justify-between gap-2">
                                    <span id="pod-creatives-label" data-position-label class="font-medium text-graphite-100">Creatives in play order</span>
                                    <span data-position-summary class="text-sm text-graphite-400 tabular-nums">{{ $summary($creativeIds) }}</span>
                                </div>
                                <ol data-rows class="flex flex-col gap-2">
                                    @foreach ($creativeIds as $order => $creativeId)
                                        <x-dev.creative-lineup-row :creatives="$creatives" field="creatives" :order="$order" :selected="$creativeId" :unavailable-title="$unavailableTitles[$creativeId] ?? null" />
                                    @endforeach
                                    <x-dev.creative-lineup-row :creatives="$creatives" field="creatives" :order="count($creativeIds)" spare />
                                </ol>
                                <button type="button" data-add-row hidden class="{{ $secondaryButton }} self-start">Add Creative</button>
                                @if ($errors->has('creatives') || $errors->has('creatives.*'))
                                    <p class="text-sm text-caution" role="alert">{{ $errors->first('creatives') ?: $errors->first('creatives.*') }}</p>
                                @endif
                            </div>
                        </li>
                    </ol>

                    <template data-row-template>
                        <x-dev.creative-lineup-row :creatives="$creatives" field="creatives" />
                    </template>

                    <div class="flex flex-wrap items-center gap-3 border-t border-graphite-700 bg-graphite-900 px-4 py-3">
                        <button type="submit" class="{{ $primaryButton }} ml-auto">{{ $selectedPod ? 'Save pod' : 'Add pod' }}</button>
                    </div>
                </form>

                @if ($selectedPod)
                    <form method="POST" action="{{ route('dev.creative-pods.destroy', $selectedPod) }}" data-confirm="Delete Creative pod {{ $selectedPod->description }}?" class="flex flex-wrap items-center justify-end gap-3 border-t border-graphite-700 px-4 py-3">
                        @csrf
                        @method('DELETE')
                        @error('delete')
                            <p class="text-sm text-caution" role="alert">{{ $message }} <a href="{{ route('dev.creative-pod-lineups.index') }}" class="text-playhead underline-offset-4 hover:text-graphite-50 hover:underline">Open Creative pod lineups</a></p>
                        @enderror
                        <button type="submit" class="min-h-9 rounded px-3 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution">Delete pod</button>
                    </form>
                @endif
            @endif
        </section>
    </div>
</x-dev.layout>
