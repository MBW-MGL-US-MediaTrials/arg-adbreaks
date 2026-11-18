@php
    $tools = config('dev.tools');
    $issuesUrl = config('dev.issues_url');
@endphp

<x-dev.layout title="Dev tools">
    <p class="mb-6 max-w-[65ch] text-graphite-400">
        Setup tools for the study, in the order the work happens. A tool joins the navigation bar when it ships;
        until then, its issue tracks the work.
    </p>

    <section id="defaults" aria-labelledby="defaults-title" class="mb-8 rounded-md border border-graphite-700 bg-graphite-900 p-5">
        <h2 id="defaults-title" class="text-lg font-medium">Experience defaults</h2>
        <p id="default-window-help" class="mt-1 max-w-[72ch] text-sm text-graphite-400">
            The pause Creative window counts active Content playback, not pauses, buffering or Creative breaks.
            Changes apply to new respondent experiences. A <a href="{{ route('dev.schedule-preview.index') }}" class="text-playhead underline underline-offset-4">preview</a> can override this value without changing the default.
        </p>
        <form method="POST" action="{{ route('dev.experience-defaults.update') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            @method('PATCH')
            <div class="flex flex-col gap-1.5">
                <label for="default-window" class="text-sm font-medium">Pause Creative window (seconds)</label>
                <input id="default-window" name="pause_creative_window_seconds" type="number" min="1" max="{{ \App\Support\ExperienceDefaultsCsv::MaxSeconds }}" step="1" value="{{ old('pause_creative_window_seconds', $pauseCreativeWindowSeconds) }}" required aria-describedby="default-window-help" class="min-h-10 w-32 rounded border border-graphite-700 bg-graphite-950 px-3 tabular-nums focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40">
            </div>
            <button type="submit" class="min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 hover:bg-graphite-50">Save defaults</button>
        </form>
        @error('pause_creative_window_seconds')
            <p class="mt-2 text-sm text-caution" role="alert">{{ $message }}</p>
        @enderror
        @if (session('status'))
            <p class="mt-2 text-sm text-graphite-100" role="status">{{ session('status') }}</p>
        @endif
    </section>

    <div class="overflow-x-auto rounded-md border border-graphite-700">
        <table class="w-full min-w-[40rem] text-left text-sm">
            <thead class="bg-graphite-900 text-graphite-400">
                <tr>
                    <th scope="col" class="px-4 py-2.5 font-medium">Tool</th>
                    <th scope="col" class="px-4 py-2.5 font-medium">Purpose</th>
                    <th scope="col" class="px-4 py-2.5 font-medium">Status</th>
                    <th scope="col" class="px-4 py-2.5 font-medium">Issue</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-graphite-700">
                @foreach ($tools as $tool)
                    <tr class="transition-colors duration-150 hover:bg-graphite-900">
                        <th scope="row" class="px-4 py-3 font-medium whitespace-nowrap">
                            @if (filled($tool['route']))
                                <a href="{{ route($tool['route']) }}" class="text-playhead underline-offset-4 hover:underline">{{ $tool['label'] }}</a>
                            @else
                                <span class="text-graphite-100">{{ $tool['label'] }}</span>
                            @endif
                        </th>
                        <td class="px-4 py-3 text-graphite-400">{{ $tool['description'] }}</td>
                        <td @class([
                            'px-4 py-3 whitespace-nowrap',
                            'text-playhead' => filled($tool['route']),
                            'text-graphite-400' => blank($tool['route']),
                        ])>{{ filled($tool['route']) ? 'Available' : 'Planned' }}</td>
                        <td class="px-4 py-3 tabular-nums">
                            @if (filled($tool['issue']))
                                <a
                                    href="{{ $issuesUrl }}/{{ $tool['issue'] }}"
                                    class="text-graphite-400 underline-offset-4 hover:text-graphite-100 hover:underline"
                                >#{{ $tool['issue'] }}</a>
                            @else
                                <span class="text-graphite-400">None</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-dev.layout>
