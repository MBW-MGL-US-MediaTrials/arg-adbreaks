@props(['creatives' => null, 'pods' => null, 'position' => 0, 'order' => 0, 'selected' => null, 'spare' => false, 'field' => null, 'unavailableTitle' => null])

@php
    use App\Support\Timecode;

    // A row lists Creatives, or Creative pods when pods are given (a Content's break positions).
    if ($pods !== null) {
        $noun = 'pod';
        $positionNoun = 'break';
        $options = $pods->map(fn ($pod) => [
            'value' => $pod->id,
            'duration' => $pod->durationSeconds(),
            'label' => $pod->description.' · '.($pod->podCreatives->count() === 1 ? '1 Creative' : $pod->podCreatives->count().' Creatives').' · '.Timecode::format(Timecode::fromSeconds($pod->durationSeconds())),
        ]);
    } else {
        $noun = 'Creative';
        $positionNoun = 'position';
        $options = $creatives->map(fn ($creative) => [
            'value' => $creative->id,
            'duration' => $creative->duration_seconds,
            'label' => $creative->title.' · '.($creative->duration_seconds !== null ? Timecode::format(Timecode::fromSeconds($creative->duration_seconds)) : 'no duration').($creative->frame_rate !== null ? ' · '.rtrim(rtrim($creative->frame_rate, '0'), '.').' fps' : '').($creative->is_active ? '' : ' · inactive'),
        ]);
    }

    // With a field, the row belongs to one ordered list (a Creative pod); without one, to a break position.
    if ($field !== null) {
        $selectId = "{$field}-{$order}";
        $selectName = "{$field}[]";
        $label = $spare ? "Add a {$noun}" : ucfirst($noun).' '.($order + 1);
    } else {
        $selectId = "break-{$position}-".strtolower($noun)."-{$order}";
        $selectName = "breaks[{$position}][]";
        $label = $spare ? "Add a {$noun} to {$positionNoun} ".($position + 1) : ucfirst($noun).' '.($order + 1)." in {$positionNoun} ".($position + 1);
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
        <option value="">{{ $spare ? "Add a {$noun}…" : "Choose a {$noun}" }}</option>
        @if ($unavailableTitle !== null)
            <option value="{{ $selected }}" selected>{{ $unavailableTitle }} · unavailable (replace or remove)</option>
        @endif
        @foreach ($options as $option)
            <option value="{{ $option['value'] }}" data-duration="{{ $option['duration'] }}" @selected((string) $selected === (string) $option['value'])>{{ $option['label'] }}</option>
        @endforeach
    </select>
    <div data-row-controls hidden class="flex shrink-0 items-center gap-1">
        <button type="button" data-move="-1" class="min-h-9 min-w-9 rounded border border-graphite-700 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 disabled:cursor-not-allowed disabled:opacity-40"><span aria-hidden="true">↑</span><span class="sr-only">Play earlier</span></button>
        <button type="button" data-move="1" class="min-h-9 min-w-9 rounded border border-graphite-700 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 disabled:cursor-not-allowed disabled:opacity-40"><span aria-hidden="true">↓</span><span class="sr-only">Play later</span></button>
        <button type="button" data-remove-row class="min-h-9 rounded px-2.5 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution">Remove</button>
    </div>
</li>
