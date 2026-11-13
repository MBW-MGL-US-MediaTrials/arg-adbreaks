@props(['column', 'label', 'sort', 'direction', 'align' => 'left'])

@php
    $isSorted = $sort === $column;
    $nextDirection = $isSorted && $direction === 'asc' ? 'desc' : 'asc';
    $href = request()->fullUrlWithQuery(['sort' => $column, 'direction' => $nextDirection]);
@endphp

<th
    scope="col"
    @if ($isSorted) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif
    @class(['px-4 py-2.5 font-medium whitespace-nowrap', 'text-right' => $align === 'right'])
>
    <a
        href="{{ $href }}"
        @class([
            'inline-flex items-center gap-1 underline-offset-4 transition-colors duration-150 hover:text-graphite-100',
            'text-graphite-100' => $isSorted,
            'flex-row-reverse' => $align === 'right',
        ])
    >
        {{ $label }}
        <svg
            aria-hidden="true"
            viewBox="0 0 12 12"
            @class(['size-3', 'opacity-0' => ! $isSorted, 'rotate-180' => $isSorted && $direction === 'desc'])
        >
            <path d="M3 7.5 6 4.5 9 7.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </a>
</th>
