@props(['options', 'overrides' => null])

@php
    $preview = $overrides !== null;
    $fields = [
        'skip' => ['Skip button'],
        'skip_after' => ['Skip after (s)', 0, 60, 1],
        'pause_delay' => ['Pause delay (s)', 0, 120, 'any'],
        'pause_creative_limit' => ['Pause Creative limit', 0, \App\Support\PlaybackOptions::MaxPauseCreativeLimit, 1],
        'prompt' => ['Pause prompt'],
        'prompt_at' => ['Prompt at (s)', 0, 14400, 'any'],
        'pause_creative_window_seconds' => ['Pause Creative window (s)', 1, 14400, 1],
        'continue_after' => ['Continue after (s)', 0, 14400, 1],
    ];
    $controlClass = 'min-h-10 w-full rounded border border-graphite-700 bg-graphite-950 px-3 text-sm tabular-nums placeholder:text-graphite-400 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
@endphp

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($fields as $key => $field)
        @php
            $value = $preview ? ($overrides[$key] ?? null) : old($key, $options[$key]);
            $id = ($preview ? 'preview-' : 'default-').str_replace('_', '-', $key);
        @endphp
        <div class="flex min-w-0 flex-col gap-1.5">
            <label for="{{ $id }}" class="text-sm font-medium">{{ $field[0] }}</label>
            @if (count($field) === 1)
                <select id="{{ $id }}" name="{{ $key }}" class="{{ $controlClass }} text-graphite-100 has-[option[value='']:checked]:text-graphite-400">
                    @if ($preview)
                        <option value="" class="text-graphite-400" @selected($value === null)>Default: {{ $options[$key] ? 'On' : 'Off' }}</option>
                    @endif
                    <option value="1" class="text-graphite-100" @selected((string) $value === '1')>On</option>
                    <option value="0" class="text-graphite-100" @selected((string) $value === '0')>Off</option>
                </select>
            @else
                <input id="{{ $id }}" name="{{ $key }}" type="number" min="{{ $field[1] }}" max="{{ $field[2] }}" step="{{ $field[3] }}" value="{{ $value }}" @if ($preview) placeholder="{{ $options[$key] }}" @else required @endif @if ($key === 'pause_creative_limit') aria-describedby="{{ $id }}-help" @endif class="{{ $controlClass }}">
                @if ($key === 'pause_creative_limit')
                    <p id="{{ $id }}-help" class="text-xs text-graphite-400">Maximum appearances per run. Set to 0 to turn off.</p>
                @endif
            @endif
            @unless ($preview)
                @error($key)
                    <p class="text-xs text-caution" role="alert">{{ $message }}</p>
                @enderror
            @endunless
        </div>
    @endforeach
</div>
