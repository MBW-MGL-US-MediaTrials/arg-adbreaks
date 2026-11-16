@props(['podCounts'])

@if (! $podCounts->isConsistent())
    <div {{ $attributes->class('rounded-md border border-caution/60 bg-graphite-900 px-4 py-3 text-sm') }} role="alert">
        <p class="font-medium text-caution">Active Content does not share one pod count, so test cells cannot apply to all of it.</p>
        <ul class="mt-1 text-graphite-100 tabular-nums">
            @foreach ($podCounts->tally() as $podCount => $contentCount)
                <li>{{ $podCount === 1 ? '1 pod' : "{$podCount} pods" }}: {{ $contentCount === 1 ? '1 Content' : "{$contentCount} Content" }}</li>
            @endforeach
        </ul>
        <p class="mt-1 text-graphite-400">
            @if ($podCounts->expected() !== null)
                Most Content has {{ $podCounts->expected() }}; Content flagged “differs” needs pods marked or removed.
            @else
                No count is most common yet. Mark the same number of pods on every active Content, or deactivate Content that is not in the study.
            @endif
        </p>
    </div>
@endif
