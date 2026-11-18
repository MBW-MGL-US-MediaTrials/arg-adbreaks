@props(['id', 'number', 'title', 'endpoint', 'open' => false])

<li class="relative ps-10">
    <span aria-hidden="true" class="absolute start-0 top-4 z-10 grid size-6 place-items-center rounded-full border border-playhead bg-graphite-950 text-xs font-semibold text-playhead">{{ $number }}</span>
    <details id="{{ $id }}" @if ($open) open @endif class="group overflow-hidden rounded-md border border-playhead/35 open:border-playhead">
        <summary class="journey-node grid cursor-pointer list-none grid-cols-[minmax(0,1fr)_auto] items-center gap-3 p-4 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-playhead [&::-webkit-details-marker]:hidden">
            <span class="min-w-0">
                <span class="sr-only">Step {{ $number }}: </span>
                <span class="block text-lg font-semibold text-graphite-50">{{ $title }}</span>
                <code class="mt-1 block text-sm wrap-anywhere text-playhead">{{ $endpoint }}</code>
            </span>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="size-5 text-playhead group-open:rotate-180">
                <path d="m6 9 6 6 6-6" />
            </svg>
        </summary>
        <div class="journey-detail border-t border-playhead/25 bg-graphite-900 p-4 sm:px-5">
            {{ $slot }}
        </div>
    </details>
</li>
