<x-dev.layout title="Standard Pause Creatives for Approval">
    <p class="max-w-[72ch] text-graphite-400">
        Proposed designs for the standard pause Creatives. Making one live replaces that pause Creative's image and fill colour, exactly as a
        save on the <a href="{{ route('dev.pause-creatives.index') }}" class="text-graphite-100 underline underline-offset-4 hover:text-playhead">Pause Creatives</a>
        tab does, so every test cell that shows it changes too. Commit <code class="text-graphite-100">030_pause_creatives.csv</code> and the
        image in <code class="text-graphite-100">resources/images/pause-creatives</code> to keep the choice.
    </p>
    <p class="mt-2 text-sm text-graphite-400">
        Previews show a sample thumbnail where the viewer's Content will appear. Open a preview to see the original artwork.
        Light-background options are for review only: Netflix's pause specifications do not allow light gradients.
    </p>

    @if (session('status'))
        <p class="mt-4 text-graphite-100" role="status">{{ session('status') }}</p>
    @endif
    @error('option')
        <p class="mt-4 text-caution" role="alert">{{ $message }}</p>
    @enderror

    @foreach ($groups as $group)
        @php
            $pause = $group['pause'];
            $live = $group['live'];
            $title = $pause?->label ?? $group['key'];
        @endphp
        <section id="{{ $group['key'] }}" aria-labelledby="{{ $group['key'] }}-heading" class="mt-10 scroll-mt-16">
            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                <h2 id="{{ $group['key'] }}-heading" class="text-lg font-medium text-graphite-50">{{ $title }}</h2>
                <code class="text-xs text-graphite-400">{{ $group['key'] }}</code>
                <p @class(['text-sm', 'text-caution' => $pause === null || $live === null, 'text-graphite-400' => $pause !== null && $live !== null])>
                    @if ($pause === null)
                        Not in the database yet. Seed it or add it on the Pause Creatives tab first.
                    @elseif ($live === null)
                        The live image is not one of these options.
                    @else
                        Live: {{ $live->id }}, {{ $live->palette }}, {{ $live->layout }}
                        @if ($pause->fill_color !== $live->fillColor)
                            · fill colour changed to <span class="tabular-nums">{{ $pause->fill_color }}</span>
                        @endif
                    @endif
                </p>
            </div>

            <ul class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(15rem,1fr))] gap-x-4 gap-y-6" aria-label="Options for {{ $title }}">
                @foreach ($group['options'] as $option)
                    @php
                        $isLive = $live?->id === $option->id;
                        $imageUrl = $options->imageUrl($option);
                        $optionName = "{$option->id}, {$option->palette}, {$option->layout}";
                    @endphp
                    <li id="option-{{ $option->id }}" class="flex flex-col gap-2">
                        <a
                            href="{{ $imageUrl }}"
                            target="_blank"
                            rel="noopener"
                            @class([
                                'block rounded border transition-colors duration-150',
                                'border-playhead outline-2 outline-offset-2 outline-playhead' => $isLive,
                                'border-graphite-700 hover:border-graphite-400' => ! $isLive,
                            ])
                        >
                            <x-dev.pause-creative-preview :image-url="$imageUrl" :label="$optionName" :fill-color="$option->fillColor" />
                            <span class="sr-only">{{ $isLive ? ', live' : '' }} (opens the full image in a new tab)</span>
                        </a>
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 flex-col text-sm">
                                <span class="font-medium text-graphite-100">{{ $option->id }} · {{ $option->palette }}</span>
                                <span class="text-graphite-400">{{ $option->layout }}</span>
                                <span class="text-xs text-graphite-400 tabular-nums">Fill {{ $option->fillColor }}</span>
                                @if ($option->isLightBackground)
                                    <span class="text-xs text-caution">Light background, review only</span>
                                @endif
                            </div>
                            @if ($isLive)
                                <span class="flex min-h-9 shrink-0 items-center text-sm font-medium text-playhead">Live</span>
                            @else
                                <form method="POST" action="{{ route('dev.pause-creative-approval.apply', $option->id) }}" class="shrink-0">
                                    @csrf
                                    @method('PATCH')
                                    <button
                                        type="submit"
                                        @disabled($pause === null)
                                        class="min-h-9 rounded border border-graphite-700 px-3 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                                    >Make live<span class="sr-only"> {{ $optionName }}</span></button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</x-dev.layout>
