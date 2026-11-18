@php
    use App\Http\Requests\Dev\SavePauseCreativeRequest;
    use App\Support\SetupKey;

    $fieldClass = 'min-h-10 w-full rounded border bg-graphite-950 px-3 text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $colorClass = 'h-10 w-full cursor-pointer rounded border bg-graphite-950 p-1 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $fileClass = 'w-full py-0.5 text-sm text-graphite-400 file:mr-3 file:min-h-9 file:rounded file:border file:border-graphite-700 file:bg-graphite-900 file:px-3 file:text-sm file:text-graphite-100 hover:file:border-graphite-400 hover:file:bg-graphite-800';
    $primaryButton = 'min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 focus:outline-none focus:ring-2 focus:ring-playhead/50 focus:ring-offset-2 focus:ring-offset-graphite-950';
    $secondaryButton = 'min-h-9 rounded border border-graphite-700 px-3 text-sm text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800';
    $maxImage = (SavePauseCreativeRequest::MaxImageKilobytes / 1024).' MB';
    $addErrors = $errors->getBag('add');
@endphp

<x-dev.layout title="Pause Creatives">
    <p class="max-w-[72ch] text-graphite-400">
        The 6:5 artwork a participant sees at full height on the right of the frame when they pause; the fill colour fills the frame to its left
        and the artwork's left edge fades into it. Each test cell shows one. Every save updates the database,
        <code class="text-graphite-100">030_pause_creatives.csv</code>, and the image in
        <code class="text-graphite-100">resources/images/pause-creatives</code>; commit them to keep the change.
        New images are available immediately. If Vite is not running, rebuild the assets to see replacements saved under the same filename.
    </p>
    <p class="mt-2 text-sm text-graphite-400">
        Previews use the playback fade and fill colour without the Content box. Open a preview to see the original image.
    </p>

    @if (session('status'))
        <p class="mt-4 text-graphite-100" role="status">{{ session('status') }}</p>
    @endif

    <div class="mt-6 grid max-w-6xl gap-px overflow-hidden rounded-md border border-graphite-700 bg-graphite-700">
        <section aria-labelledby="add-heading" class="bg-graphite-900 px-4 py-4">
            <h2 id="add-heading" class="font-medium text-graphite-100">Add a pause Creative</h2>
            <form method="POST" action="{{ route('dev.pause-creatives.store') }}" enctype="multipart/form-data" class="mt-3 grid items-start gap-4 md:grid-cols-[12rem_minmax(0,1fr)_7rem_minmax(0,1fr)_auto]">
                @csrf
                <div class="flex flex-col gap-1.5">
                    <label for="add-key" class="text-sm font-medium text-graphite-100">Key</label>
                    <input
                        id="add-key"
                        name="key"
                        value="{{ old('key') }}"
                        required
                        maxlength="32"
                        autocomplete="off"
                        spellcheck="false"
                        aria-describedby="add-key-hint{{ $addErrors->has('key') ? ' add-key-error' : '' }}"
                        @if ($addErrors->has('key')) aria-invalid="true" @endif
                        @class([$fieldClass, 'border-caution' => $addErrors->has('key'), 'border-graphite-700' => ! $addErrors->has('key')])
                    >
                    <p id="add-key-hint" class="text-xs text-graphite-400">Names the image file. {{ ucfirst(SetupKey::Rule) }}. It cannot change later.</p>
                    @if ($addErrors->has('key'))
                        <p id="add-key-error" class="text-xs text-caution">{{ $addErrors->first('key') }}</p>
                    @endif
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="add-label" class="text-sm font-medium text-graphite-100">Label</label>
                    <input
                        id="add-label"
                        name="label"
                        value="{{ old('label') }}"
                        required
                        maxlength="255"
                        @if ($addErrors->has('label')) aria-invalid="true" aria-describedby="add-label-error" @endif
                        @class([$fieldClass, 'border-caution' => $addErrors->has('label'), 'border-graphite-700' => ! $addErrors->has('label')])
                    >
                    @if ($addErrors->has('label'))
                        <p id="add-label-error" class="text-xs text-caution">{{ $addErrors->first('label') }}</p>
                    @endif
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="add-fill-color" class="text-sm font-medium text-graphite-100">Fill colour</label>
                    <input
                        id="add-fill-color"
                        name="fill_color"
                        type="color"
                        value="{{ old('fill_color', '#000000') }}"
                        required
                        @if ($addErrors->has('fill_color')) aria-invalid="true" aria-describedby="add-fill-color-error" @endif
                        @class([$colorClass, 'border-caution' => $addErrors->has('fill_color'), 'border-graphite-700' => ! $addErrors->has('fill_color')])
                    >
                    @if ($addErrors->has('fill_color'))
                        <p id="add-fill-color-error" class="text-xs text-caution">{{ $addErrors->first('fill_color') }}</p>
                    @endif
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="add-image" class="text-sm font-medium text-graphite-100">Image</label>
                    <input
                        id="add-image"
                        name="image"
                        type="file"
                        required
                        accept="image/jpeg,image/png,image/webp"
                        aria-describedby="add-image-hint{{ $addErrors->has('image') ? ' add-image-error' : '' }}"
                        @if ($addErrors->has('image')) aria-invalid="true" @endif
                        class="{{ $fileClass }}"
                    >
                    <p id="add-image-hint" class="text-xs text-graphite-400">JPEG, PNG, or WebP, up to {{ $maxImage }}.</p>
                    @if ($addErrors->has('image'))
                        <p id="add-image-error" class="text-xs text-caution">{{ $addErrors->first('image') }}</p>
                    @endif
                </div>
                <button type="submit" class="{{ $primaryButton }} md:mt-7">Add</button>
            </form>
        </section>

        @if ($pauses->isEmpty())
            <p class="bg-graphite-950 px-4 py-8 text-graphite-400">No pause Creatives yet. Every test cell needs one, including a filler for control cells.</p>
        @else
            <ul class="grid gap-px bg-graphite-700" aria-label="Pause Creatives">
                @foreach ($pauses as $pause)
                    @php
                        $rowErrors = $errors->getBag(SavePauseCreativeRequest::errorBagFor($pause));
                        $formId = "pause-{$pause->id}";
                        $isUsed = $pause->test_cells_count > 0;
                        $imageUrl = $pause->imageUrl();
                    @endphp
                    <li class="grid items-start gap-4 bg-graphite-950 px-4 py-4 md:grid-cols-[16rem_minmax(0,1fr)]">
                        <a href="{{ $imageUrl }}" target="_blank" rel="noopener" class="block rounded border border-graphite-700 transition-colors duration-150 hover:border-graphite-400">
                            <div class="pause-creative-frame" style="--pause-creative-fill: {{ $pause->fill_color }}">
                                <img src="{{ $imageUrl }}" alt="{{ $pause->label }}" loading="lazy" class="pause-creative-artwork">
                            </div>
                            <span class="sr-only">(opens the full image in a new tab)</span>
                        </a>

                        <div class="flex min-w-0 flex-col gap-3">
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span class="text-sm font-medium text-graphite-100">{{ $pause->key }}</span>
                                <span class="text-sm text-graphite-400">{{ $pause->image_file }}</span>
                                <span class="text-sm text-graphite-400 tabular-nums">{{ $pause->fill_color }}</span>
                                <span class="ml-auto text-sm text-graphite-400 tabular-nums">
                                    {{ $isUsed ? 'Used by '.($pause->test_cells_count === 1 ? '1 test cell' : "{$pause->test_cells_count} test cells") : 'Not used by a test cell' }}
                                </span>
                            </div>

                            <form method="POST" action="{{ route('dev.pause-creatives.update', $pause) }}" enctype="multipart/form-data" class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_7rem_minmax(0,1fr)_auto]">
                                @csrf
                                @method('PATCH')
                                <div class="flex flex-col gap-1.5">
                                    <label for="{{ $formId }}-label" class="text-sm font-medium text-graphite-100">Label</label>
                                    <input
                                        id="{{ $formId }}-label"
                                        name="label"
                                        value="{{ $rowErrors->any() ? old('label', $pause->label) : $pause->label }}"
                                        required
                                        maxlength="255"
                                        @if ($rowErrors->has('label')) aria-invalid="true" aria-describedby="{{ $formId }}-label-error" @endif
                                        @class([$fieldClass, 'border-caution' => $rowErrors->has('label'), 'border-graphite-700' => ! $rowErrors->has('label')])
                                    >
                                    @if ($rowErrors->has('label'))
                                        <p id="{{ $formId }}-label-error" class="text-xs text-caution">{{ $rowErrors->first('label') }}</p>
                                    @endif
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="{{ $formId }}-fill-color" class="text-sm font-medium text-graphite-100">Fill colour</label>
                                    <input
                                        id="{{ $formId }}-fill-color"
                                        name="fill_color"
                                        type="color"
                                        value="{{ $rowErrors->any() ? old('fill_color', $pause->fill_color) : $pause->fill_color }}"
                                        required
                                        @if ($rowErrors->has('fill_color')) aria-invalid="true" aria-describedby="{{ $formId }}-fill-color-error" @endif
                                        @class([$colorClass, 'border-caution' => $rowErrors->has('fill_color'), 'border-graphite-700' => ! $rowErrors->has('fill_color')])
                                    >
                                    @if ($rowErrors->has('fill_color'))
                                        <p id="{{ $formId }}-fill-color-error" class="text-xs text-caution">{{ $rowErrors->first('fill_color') }}</p>
                                    @endif
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="{{ $formId }}-image" class="text-sm font-medium text-graphite-100">Replace image</label>
                                    <input
                                        id="{{ $formId }}-image"
                                        name="image"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        @if ($rowErrors->has('image')) aria-invalid="true" aria-describedby="{{ $formId }}-image-error" @endif
                                        class="{{ $fileClass }}"
                                    >
                                    @if ($rowErrors->has('image'))
                                        <p id="{{ $formId }}-image-error" class="text-xs text-caution">{{ $rowErrors->first('image') }}</p>
                                    @endif
                                </div>
                                <button type="submit" class="{{ $secondaryButton }} lg:mt-7">Save<span class="sr-only"> {{ $pause->label }}</span></button>
                            </form>

                            <form method="POST" action="{{ route('dev.pause-creatives.destroy', $pause) }}" class="flex flex-wrap items-center gap-3">
                                @csrf
                                @method('DELETE')
                                <button
                                    type="submit"
                                    @disabled($isUsed)
                                    @if ($isUsed) aria-describedby="{{ $formId }}-delete-hint" @endif
                                    class="min-h-9 rounded px-3 text-sm text-graphite-400 transition-colors duration-150 hover:bg-graphite-800 hover:text-caution disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:text-graphite-400"
                                >Delete<span class="sr-only"> {{ $pause->label }}</span></button>
                                @if ($isUsed)
                                    <p id="{{ $formId }}-delete-hint" class="text-xs text-graphite-400">Choose another pause Creative for its test cells before deleting.</p>
                                @endif
                                @if ($rowErrors->has('pause'))
                                    <p class="text-sm text-caution" role="alert">{{ $rowErrors->first('pause') }}</p>
                                @endif
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-dev.layout>
