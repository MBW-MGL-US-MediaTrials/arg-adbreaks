@props(['breakCounts'])

@if (! $breakCounts->isConsistent())
    <div {{ $attributes->class('rounded-md border border-caution/60 bg-graphite-900 px-4 py-3 text-sm') }} role="alert">
        <p class="font-medium text-caution">Active Content does not share one break count, so participants see a different Creative rotation on some of it.</p>
        <ul class="mt-1 text-graphite-100 tabular-nums">
            @foreach ($breakCounts->tally() as $breakCount => $contentCount)
                <li>{{ $breakCount === 1 ? '1 break' : "{$breakCount} breaks" }}: {{ $contentCount === 1 ? '1 Content' : "{$contentCount} Content" }}</li>
            @endforeach
        </ul>
        <p class="mt-1 text-graphite-400">
            @if ($breakCounts->expected() !== null)
                Most Content has {{ $breakCounts->expected() }}; Content flagged “differs” needs breaks marked or removed.
            @else
                No count is most common yet. Mark the same number of breaks on every active Content, or deactivate Content that is not in the study.
            @endif
        </p>
    </div>
@endif
