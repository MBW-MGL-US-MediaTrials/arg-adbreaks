@php
    use App\ApprovedContent;
    use App\Http\Requests\Dev\SaveContentThumbnailCandidateRequest;
    use App\Http\Requests\Dev\SaveContentThumbnailRequest;
    use App\Http\Requests\Dev\UpdateMediaAssetRequest;
    use App\MediaAssetKind;
    use App\MediaSyncRunStatus;

    $formatDuration = function (?string $seconds): string {
        if ($seconds === null) {
            return '—';
        }

        $total = (int) floor((float) $seconds);

        return $total >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($total, 3600), intdiv($total % 3600, 60), $total % 60)
            : sprintf('%d:%02d', intdiv($total, 60), $total % 60);
    };

    $filters = [
        ['label' => 'All', 'kind' => null, 'count' => $kindCounts->sum()],
        ...array_map(fn (MediaAssetKind $case): array => [
            'label' => ucfirst($case->value),
            'kind' => $case,
            'count' => (int) ($kindCounts[$case->value] ?? 0),
        ], MediaAssetKind::cases()),
    ];

    $syncInProgress = $latestRun?->isInProgress() ?? false;
@endphp

<x-dev.layout title="Content catalog">
    <x-slot:actions>
        <p class="text-sm text-graphite-400" role="status" aria-live="polite">
            @if ($syncInProgress)
                <span class="text-graphite-100">{{ $latestRun->status->label() }}…</span>
                <span>started {{ $latestRun->created_at->diffForHumans() }}</span>
            @elseif ($latestRun?->status === MediaSyncRunStatus::Succeeded)
                Last synced
                <time datetime="{{ $latestRun->finished_at->toIso8601String() }}" title="{{ $latestRun->finished_at->toDayDateTimeString() }}">{{ $latestRun->finished_at->diffForHumans() }}</time>
            @elseif ($latestRun === null)
                Never synced
            @endif
        </p>

        <form method="POST" action="{{ route('dev.catalog.sync-runs.store') }}">
            @csrf
            <button
                type="submit"
                @disabled($syncInProgress)
                class="rounded bg-playhead px-3 py-1.5 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 disabled:cursor-not-allowed disabled:bg-graphite-700 disabled:text-graphite-400"
            >{{ $syncInProgress ? 'Syncing…' : 'Sync with Vimeo' }}</button>
        </form>
    </x-slot:actions>

    @if ($syncInProgress)
        <div hidden data-sync-run-url="{{ route('dev.catalog.sync-runs.show', $latestRun) }}"></div>
    @endif

    <div class="mb-6 flex max-w-[75ch] flex-col gap-3">
        <p class="text-graphite-400">
            Content and Creative from the Vimeo folders set in <code class="text-graphite-100">VIMEO_CONTENT_FOLDER_URI</code>
            and <code class="text-graphite-100">VIMEO_CREATIVE_FOLDER_URI</code>. Kind comes from the folder.
            Saving a title, Content ID, thumbnail or active state also updates the committed seed file.
            The survey API accepts only the approved Content IDs, and each one must be mapped to an active Content here.
        </p>
        <p class="text-graphite-400">
            Each Content needs a thumbnail for its composed pause Creative: a 2:3 portrait image, ideally 1200 × 1800 px or larger
            (JPEG, PNG, or WebP, up to {{ SaveContentThumbnailRequest::MaxImageKilobytes / 1024 }} MB). It is saved in
            <code class="text-graphite-100">resources/images/content-thumbnails</code>; run Vite while uploading, or rebuild the assets before viewing it.
            Approved Content chooses among <a href="#content-thumbnails" class="text-playhead underline-offset-4 hover:underline">thumbnail candidates</a>;
            an upload becomes the assigned thumbnail.
        </p>

        @if ($unmappedContentIds !== [])
            <p class="text-caution">
                Not mapped to an active Content yet ({{ count($unmappedContentIds) }} of {{ count(ApprovedContent::cases()) }}):
                {{ implode(', ', $unmappedContentIds) }}. The survey API rejects these until they are mapped.
            </p>
        @endif

        @if (session('status'))
            <p class="text-graphite-100" role="status">{{ session('status') }}</p>
        @endif

        @if ($latestRun?->status === MediaSyncRunStatus::Failed)
            <div class="rounded-md border border-caution/60 bg-graphite-900 px-4 py-3 text-sm" role="alert">
                <p class="font-medium text-caution">
                    The last sync failed
                    <time datetime="{{ $latestRun->finished_at?->toIso8601String() }}">{{ $latestRun->finished_at?->diffForHumans() }}</time>.
                    Nothing in the catalog changed.
                </p>
                <p class="mt-1 text-graphite-100">{{ $latestRun->error_message }}</p>
                <p class="mt-1 text-graphite-400">Fix the cause, then sync again.</p>
            </div>
        @elseif ($latestRun?->status === MediaSyncRunStatus::Succeeded)
            <p class="text-sm text-graphite-400 tabular-nums">
                Last sync scanned {{ $latestRun->scanned_count }}:
                {{ $latestRun->created_count }} new,
                {{ $latestRun->updated_count }} updated,
                {{ $latestRun->unchanged_count }} unchanged,
                <span @class(['text-caution' => $latestRun->missing_count > 0])>{{ $latestRun->missing_count }} missing from Vimeo</span>.
            </p>
        @endif
    </div>

    <x-dev.break-count-warning :break-counts="$breakCounts" class="mb-6 max-w-[75ch]" />

    <nav aria-label="Filter by kind" class="mb-4">
        <ul class="inline-flex rounded-md border border-graphite-700 bg-graphite-900 p-0.5 text-sm">
            @foreach ($filters as $filter)
                @php
                    $isCurrent = $kind === $filter['kind'];
                    $href = $filter['kind'] ? request()->fullUrlWithQuery(['kind' => $filter['kind']->value]) : request()->fullUrlWithoutQuery(['kind']);
                @endphp
                <li>
                    <a
                        href="{{ $href }}"
                        @if ($isCurrent) aria-current="page" @endif
                        @class([
                            'flex items-center gap-2 rounded px-3 py-1 transition-colors duration-150',
                            'bg-graphite-700 text-graphite-50' => $isCurrent,
                            'text-graphite-400 hover:text-graphite-100' => ! $isCurrent,
                        ])
                    >
                        {{ $filter['label'] }}
                        <span class="tabular-nums text-graphite-400">{{ $filter['count'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    @if ($assets->isEmpty())
        <div class="rounded-md border border-graphite-700 bg-graphite-900 px-6 py-10">
            @if ($kindCounts->sum() === 0)
                <p class="font-medium text-graphite-100">The catalog is empty.</p>
                <p class="mt-1 max-w-[65ch] text-graphite-400">
                    Sync with Vimeo to import the videos in the Content and Creative folders. Approved changes are saved to
                    <code class="text-graphite-100">database/seeders/data</code>, so later setups restore them with
                    <code class="text-graphite-100">php artisan migrate:fresh --seed</code>.
                </p>
            @else
                <p class="font-medium text-graphite-100">No {{ $kind?->value }} in the catalog.</p>
                <p class="mt-1 text-graphite-400">
                    <a href="{{ request()->fullUrlWithoutQuery(['kind']) }}" class="text-playhead underline-offset-4 hover:underline">Show all kinds</a>
                </p>
            @endif
        </div>
    @else
        <div class="overflow-x-auto rounded-md border border-graphite-700">
            <table class="w-full min-w-[88rem] text-left text-sm">
                <thead class="bg-graphite-900 text-graphite-400">
                    <tr>
                        <x-dev.sort-header column="title" label="Title" :$sort :$direction />
                        <x-dev.sort-header column="content_id" label="Content ID" :$sort :$direction />
                        <th scope="col" class="px-4 py-2.5 font-normal">Thumbnail</th>
                        <x-dev.sort-header column="kind" label="Kind" :$sort :$direction />
                        <x-dev.sort-header column="duration" label="Duration" align="right" :$sort :$direction />
                        <x-dev.sort-header column="breaks" label="Breaks" align="right" :$sort :$direction />
                        <x-dev.sort-header column="status" label="Vimeo status" :$sort :$direction />
                        <x-dev.sort-header column="folder" label="Folder" :$sort :$direction />
                        <x-dev.sort-header column="vimeo_id" label="Vimeo ID" align="right" :$sort :$direction />
                        <x-dev.sort-header column="missing" label="In Vimeo" :$sort :$direction />
                        <x-dev.sort-header column="synced" label="Last synced" :$sort :$direction />
                        <x-dev.sort-header column="active" label="Active" :$sort :$direction />
                        <th scope="col" class="px-4 py-2.5"><span class="sr-only">Save</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-graphite-700">
                    @foreach ($assets as $asset)
                        @php
                            $formId = "asset-{$asset->id}";
                            $rowErrors = $errors->getBag(UpdateMediaAssetRequest::errorBagFor($asset));
                            $titleError = $rowErrors->first('title');
                            $titleValue = $rowErrors->any() ? old('title', $asset->title) : $asset->title;
                            $activeValue = $rowErrors->any() ? (bool) old('is_active', $asset->is_active) : $asset->is_active;
                            $contentIdError = $rowErrors->first('content_id');
                            $contentIdValue = $rowErrors->any() ? old('content_id', $asset->content_id?->value) : $asset->content_id?->value;
                        @endphp
                        <tr class="align-top transition-colors duration-150 hover:bg-graphite-900">
                            <th scope="row" class="px-4 py-2 font-normal">
                                <label for="{{ $formId }}-title" class="sr-only">Title for {{ $asset->vimeo_name }}</label>
                                <input
                                    id="{{ $formId }}-title"
                                    form="{{ $formId }}"
                                    name="title"
                                    type="text"
                                    required
                                    maxlength="255"
                                    value="{{ $titleValue }}"
                                    @if ($titleError) aria-invalid="true" aria-describedby="{{ $formId }}-title-error" @endif
                                    @class([
                                        'w-full min-w-56 rounded border bg-graphite-950 px-2 py-1 text-graphite-100 transition-colors duration-150 hover:border-graphite-400 focus:border-playhead',
                                        'border-caution' => $titleError,
                                        'border-graphite-700' => ! $titleError,
                                    ])
                                >
                                @if ($asset->title !== $asset->vimeo_name)
                                    <p class="mt-1 truncate text-xs text-graphite-400" title="{{ $asset->vimeo_name }}">Vimeo: {{ $asset->vimeo_name }}</p>
                                @endif
                                @if ($titleError)
                                    <p id="{{ $formId }}-title-error" class="mt-1 text-xs text-caution">{{ $titleError }}</p>
                                @endif
                            </th>
                            <td class="px-4 py-2">
                                @if ($asset->kind === MediaAssetKind::Content)
                                    <label for="{{ $formId }}-content-id" class="sr-only">Content ID for {{ $asset->title }}</label>
                                    <select
                                        id="{{ $formId }}-content-id"
                                        form="{{ $formId }}"
                                        name="content_id"
                                        @if ($contentIdError) aria-invalid="true" aria-describedby="{{ $formId }}-content-id-error" @endif
                                        @class([
                                            'w-full min-w-56 rounded border bg-graphite-950 px-2 py-1 text-graphite-100 transition-colors duration-150 hover:border-graphite-400 focus:border-playhead',
                                            'border-caution' => $contentIdError,
                                            'border-graphite-700' => ! $contentIdError,
                                        ])
                                    >
                                        <option value="">Not mapped</option>
                                        @foreach (ApprovedContent::cases() as $approvedContent)
                                            <option value="{{ $approvedContent->value }}" @selected($contentIdValue === $approvedContent->value)>{{ $approvedContent->value }}</option>
                                        @endforeach
                                    </select>
                                    @if ($contentIdError)
                                        <p id="{{ $formId }}-content-id-error" class="mt-1 max-w-56 text-xs text-caution">{{ $contentIdError }}</p>
                                    @endif
                                @else
                                    <span class="text-graphite-400">—</span>
                                @endif
                            </td>
                            <td class="min-w-60 px-4 py-2">
                                @if ($asset->kind === MediaAssetKind::Content)
                                    @php
                                        // Approved Content uploads a new assigned candidate (decision 0011); other Content keeps its own file.
                                        $hasCandidates = $asset->content_id !== null;
                                        $thumbnailErrors = $errors->getBag($hasCandidates
                                            ? SaveContentThumbnailCandidateRequest::errorBagFor($asset->content_id)
                                            : SaveContentThumbnailRequest::errorBagFor($asset));
                                        $thumbnailUrl = $asset->thumbnailUrl();
                                        $thumbnailAction = $thumbnailUrl ? 'Replace' : 'Upload';
                                        $thumbnailUploadUrl = $hasCandidates
                                            ? route('dev.catalog.content-thumbnails.store', $asset->content_id)
                                            : route('dev.catalog.thumbnail.store', $asset);
                                    @endphp
                                    <div class="flex items-start gap-3">
                                        @if ($thumbnailUrl)
                                            <a href="{{ $thumbnailUrl }}" target="_blank" rel="noopener" class="shrink-0 overflow-hidden rounded-sm border border-graphite-700 transition-colors duration-150 hover:border-graphite-400">
                                                <img src="{{ $thumbnailUrl }}" alt="Thumbnail for {{ $asset->title }}" loading="lazy" class="aspect-[2/3] w-12 object-cover">
                                                <span class="sr-only">(opens the full image in a new tab)</span>
                                            </a>
                                        @else
                                            <span class="flex aspect-[2/3] w-12 shrink-0 items-center justify-center rounded-sm border border-dashed border-caution/70 text-center text-xs text-caution">None</span>
                                        @endif
                                        <div class="flex min-w-0 flex-col items-start gap-1.5">
                                            <form method="POST" action="{{ $thumbnailUploadUrl }}" enctype="multipart/form-data">
                                                @csrf
                                                <label class="inline-flex cursor-pointer items-center whitespace-nowrap rounded border border-graphite-700 px-2.5 py-1 text-xs text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-playhead">
                                                    {{ $thumbnailAction }} image…
                                                    <input
                                                        name="thumbnail"
                                                        type="file"
                                                        required
                                                        accept="image/jpeg,image/png,image/webp"
                                                        aria-label="{{ $thumbnailAction }} the thumbnail for {{ $asset->title }}"
                                                        data-submit-on-choose
                                                        @if ($thumbnailErrors->has('thumbnail')) aria-invalid="true" aria-describedby="{{ $formId }}-thumbnail-error" @endif
                                                        class="sr-only"
                                                    >
                                                </label>
                                            </form>
                                            @if ($hasCandidates)
                                                <a href="#thumbnails-{{ $asset->content_id->value }}" class="text-xs text-graphite-400 underline-offset-4 transition-colors duration-150 hover:text-graphite-100 hover:underline">
                                                    Choose another<span class="sr-only"> thumbnail for {{ $asset->title }}</span>
                                                </a>
                                            @elseif ($thumbnailUrl)
                                                <form method="POST" action="{{ route('dev.catalog.thumbnail.destroy', $asset) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-xs text-graphite-400 underline-offset-4 transition-colors duration-150 hover:text-caution hover:underline">Remove<span class="sr-only"> the thumbnail for {{ $asset->title }}</span></button>
                                                </form>
                                            @endif
                                            @if ($thumbnailErrors->has('thumbnail'))
                                                <p id="{{ $formId }}-thumbnail-error" class="max-w-48 text-xs text-caution">{{ $thumbnailErrors->first('thumbnail') }}</p>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <span class="text-graphite-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ ucfirst($asset->kind->value) }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                @if ($asset->duration_seconds !== null)
                                    <span title="{{ $asset->duration_seconds }} seconds">{{ $formatDuration($asset->duration_seconds) }}</span>
                                @else
                                    <span class="text-graphite-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                @if ($asset->kind === MediaAssetKind::Content)
                                    @php
                                        $breaksDiffer = $breakCounts->isMismatched($asset, $asset->creative_breaks_count);
                                    @endphp
                                    <a
                                        href="{{ route('dev.creative-breaks.index', ['asset' => $asset->id]) }}"
                                        @class(['underline-offset-4 hover:underline', 'text-caution' => $breaksDiffer, 'text-graphite-100' => ! $breaksDiffer])
                                    >{{ $asset->creative_breaks_count }}{{ $breaksDiffer ? ' · differs' : '' }}<span class="sr-only"> breaks: mark breaks for {{ $asset->title }}</span></a>
                                @else
                                    <span class="text-graphite-400">—</span>
                                @endif
                            </td>
                            <td @class([
                                'px-4 py-3 whitespace-nowrap',
                                'text-caution' => $asset->vimeo_status !== 'available',
                            ])>{{ $asset->vimeo_status }}</td>
                            <td class="max-w-64 truncate px-4 py-3 text-graphite-400" title="{{ $asset->vimeo_folder_path }}">{{ $asset->vimeo_folder_path }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                <a
                                    href="https://vimeo.com/{{ $asset->vimeo_video_id }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-graphite-400 underline-offset-4 hover:text-graphite-100 hover:underline"
                                >{{ $asset->vimeo_video_id }}<span class="sr-only"> (opens Vimeo in a new tab)</span></a>
                            </td>
                            <td @class([
                                'px-4 py-3 whitespace-nowrap',
                                'text-caution' => $asset->is_missing_from_vimeo,
                                'text-graphite-400' => ! $asset->is_missing_from_vimeo,
                            ])>{{ $asset->is_missing_from_vimeo ? 'Missing' : 'Present' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-graphite-400">
                                @if ($asset->synced_at)
                                    <time datetime="{{ $asset->synced_at->toIso8601String() }}" title="{{ $asset->synced_at->toDayDateTimeString() }}">{{ $asset->synced_at->diffForHumans() }}</time>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-2.5">
                                <input type="hidden" form="{{ $formId }}" name="is_active" value="0">
                                <label class="inline-flex items-center gap-2 py-0.5 whitespace-nowrap">
                                    <input
                                        type="checkbox"
                                        form="{{ $formId }}"
                                        name="is_active"
                                        value="1"
                                        @checked($activeValue)
                                        class="size-4 accent-playhead"
                                    >
                                    <span class="sr-only">Active: {{ $asset->title }}</span>
                                    <span aria-hidden="true" @class(['text-graphite-400' => ! $activeValue])>{{ $activeValue ? 'Active' : 'Inactive' }}</span>
                                </label>
                            </td>
                            <td class="px-4 py-2 text-right">
                                <form id="{{ $formId }}" method="POST" action="{{ route('dev.catalog.update', $asset) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button
                                        type="submit"
                                        class="rounded border border-graphite-700 px-2.5 py-1 text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800"
                                    >Save<span class="sr-only"> {{ $asset->title }}</span></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <section id="content-thumbnails" aria-labelledby="content-thumbnails-heading" class="mt-10 scroll-mt-16">
        <h2 id="content-thumbnails-heading" class="text-lg font-medium text-graphite-50">Content thumbnails</h2>
        <p class="mt-1 max-w-[75ch] text-graphite-400">
            Candidate 2:3 thumbnails for each approved Content. The assigned one appears in the pause Creative; the latest upload or
            selection is assigned. Avoid artwork with text near the bottom, where the pause Creative draws its play button and progress bar.
        </p>

        <ul class="mt-4 divide-y divide-graphite-700 rounded-md border border-graphite-700">
            @foreach (ApprovedContent::cases() as $approved)
                @php
                    $candidates = $thumbnailCandidates->get($approved->value, collect());
                    $mapped = $mappedContent->get($approved->value);
                    $candidateErrors = $errors->getBag(SaveContentThumbnailCandidateRequest::errorBagFor($approved));
                    $hasAssigned = $candidates->contains('is_assigned', true);
                @endphp
                <li id="thumbnails-{{ $approved->value }}" class="grid scroll-mt-16 gap-4 px-4 py-4 md:grid-cols-[14rem_1fr]">
                    <div class="flex flex-col gap-1 text-sm">
                        <h3 class="font-medium text-graphite-50">{{ $approved->title() }}</h3>
                        <code class="text-xs text-graphite-400">{{ $approved->value }}</code>
                        @if ($mapped)
                            <span class="text-graphite-400">{{ $mapped->title }}</span>
                        @else
                            <span class="text-graphite-400">Not on Vimeo yet</span>
                        @endif
                        <span @class(['tabular-nums', 'text-caution' => ! $hasAssigned, 'text-graphite-400' => $hasAssigned])>
                            {{ $candidates->count() }} {{ Str::plural('candidate', $candidates->count()) }}{{ $hasAssigned ? '' : ' · none assigned' }}
                        </span>
                        @if ($candidateErrors->has('thumbnail'))
                            <p id="thumbnails-{{ $approved->value }}-error" class="text-xs text-caution" role="alert">{{ $candidateErrors->first('thumbnail') }}</p>
                        @elseif (session('contentThumbnailStatus.content_id') === $approved->value)
                            <p class="text-xs text-graphite-100" role="status">{{ session('contentThumbnailStatus.message') }}</p>
                        @endif
                    </div>

                    <ul class="flex flex-wrap items-start gap-3" aria-label="Thumbnail candidates for {{ $approved->title() }}">
                        @foreach ($candidates as $candidate)
                            @php
                                $candidateName = "{$approved->title()} candidate {$loop->iteration} of {$loop->count} (".basename($candidate->file).')';
                            @endphp
                            <li class="flex w-28 flex-col gap-1.5">
                                <a
                                    href="{{ $candidate->url() }}"
                                    target="_blank"
                                    rel="noopener"
                                    @class([
                                        'block overflow-hidden rounded-sm border transition-colors duration-150',
                                        'border-playhead outline-2 outline-offset-1 outline-playhead' => $candidate->is_assigned,
                                        'border-graphite-700 hover:border-graphite-400' => ! $candidate->is_assigned,
                                    ])
                                >
                                    <img src="{{ $candidate->url() }}" alt="{{ $candidateName }}" loading="lazy" class="aspect-[2/3] w-full object-cover">
                                    <span class="sr-only">{{ $candidate->is_assigned ? ', assigned' : '' }} (opens the full image in a new tab)</span>
                                </a>
                                @if ($candidate->is_assigned)
                                    <span class="flex h-6 items-center text-xs font-medium text-playhead">Assigned</span>
                                @else
                                    <div class="flex h-6 items-center justify-between gap-2">
                                        <form method="POST" action="{{ route('dev.catalog.content-thumbnails.assign', $candidate) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="rounded border border-graphite-700 px-2 py-0.5 text-xs text-graphite-100 transition-colors duration-150 hover:border-graphite-400 hover:bg-graphite-800">
                                                Assign<span class="sr-only"> {{ $candidateName }}</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('dev.catalog.content-thumbnails.destroy', $candidate) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs text-graphite-400 underline-offset-4 transition-colors duration-150 hover:text-caution hover:underline">
                                                Remove<span class="sr-only"> {{ $candidateName }}</span>
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                        <li class="w-28">
                            <form method="POST" action="{{ route('dev.catalog.content-thumbnails.store', $approved) }}" enctype="multipart/form-data">
                                @csrf
                                <label class="flex aspect-[2/3] w-full cursor-pointer items-center justify-center rounded-sm border border-dashed border-graphite-700 px-2 text-center text-xs text-graphite-400 transition-colors duration-150 hover:border-graphite-400 hover:text-graphite-100 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-playhead">
                                    Upload and assign…
                                    <input
                                        name="thumbnail"
                                        type="file"
                                        required
                                        accept="image/jpeg,image/png,image/webp"
                                        aria-label="Upload and assign a thumbnail for {{ $approved->title() }}"
                                        data-submit-on-choose
                                        @if ($candidateErrors->has('thumbnail')) aria-invalid="true" aria-describedby="thumbnails-{{ $approved->value }}-error" @endif
                                        class="sr-only"
                                    >
                                </label>
                            </form>
                        </li>
                    </ul>
                </li>
            @endforeach
        </ul>
    </section>
</x-dev.layout>
