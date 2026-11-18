@props(['creatives', 'position' => 0, 'order' => 0, 'selected' => null, 'spare' => false, 'field' => null, 'unavailableTitle' => null])

@php
    use App\Support\Timecode;

    // With a field, the row belongs to one ordered list (a Creative pod); without one, to a test cell's break position.
    if ($field !== null) {
        $selectId = "{$field}-{$order}";
        $selectName = "{$field}[]";
        $label = $spare ? 'Add a Creative' : 'Creative '.($order + 1);
    } else {
        $selectId = "break-{$position}-creative-{$order}";
        $selectName = "breaks[{$position}][]";
        $label = $spare ? 'Add a Creative to position '.($position + 1) : 'Creative '.($order + 1).' in position '.($position + 1);
    }
@endphp

<li data-lineup-row @if ($spare) data-spare @endif class="flex items-center gap-2">
    <span data-row-number class="w-6 shrink-0 text-right text-sm text-graphite-400 tabular-nums">{{ $spare ? '+' : $order + 1 }}</span>
    <label for="{{ $selectId }}" data-row-label class="sr-only">{{ $label }}</label>
    <select
        id="{{ $selectId }}"
        name="{{ $selectName }}"
        data-row-select
        class="min-h-10 min-w-0 flex-1 rounded border border-graphite-700 bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40"
    >
        <option value="">{{ $spare ? 'Add a Creative…' : 'Choose a Creative' }}</option>
        @if ($unavailableTitle !== null)
            <option value="{{ $selected }}" selected>{{ $unavailableTitle }} · unavailable (replace or remove)</option>
        @endif
        @foreach ($creatives as $creative)
            <option value="{{ $creative->id }}" data-duration="{{ $creative->duration_seconds }}" @selected((string) $selected === (string) $creative->id)>{{ $creative->title }} · {{ $creative->duration_seconds !== null ? Timecode::format(Timecode::fromSeconds($creative->duration_seconds)) : 'no duration' }}{{ $creative->frame_rate !== null ? ' · '.rtrim(rtrim($creative->frame_rate, '0'), '.').' fps' : '' }}{{ $creative->is_active ? '' : ' · inactive' }}</option>
        @endforeach
    </select>
    <div data-row-controls hidden class="flex shrink-0 items-center gap-1">
        <button type="button" data-move="-1" class="min-h-9 min-w-9 rounded border border-graphite-700 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 disabled:cursor-not-allowed disabled:opacity-40"><span aria-hidden="true">↑</span><span class="sr-only">Play earlier</span></button>
        <button type="button" data-move="1" class="min-h-9 min-w-9 rounded border border-graphite-700 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 disabled:cursor-not-allowed disabled:opacity-40"><span aria-hidden="true">↓</span><span class="sr-only">Play later</span></button>
        <button type="button" data-remove-row class="min-h-9 rounded px-2.5 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution">Remove</button>
    </div>
</li>
