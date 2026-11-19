<?php

namespace App\Http\Controllers\Dev;

use App\ApprovedContent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\UpdateMediaAssetRequest;
use App\MediaAssetKind;
use App\Models\ContentThumbnail;
use App\Models\MediaAsset;
use App\Models\MediaSyncRun;
use App\Support\ContentBreakCounts;
use App\Support\MediaAssetCatalogCsv;
use App\Support\SeedFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    /**
     * Sortable columns, keyed by the value used in the query string.
     */
    public const array SortColumns = [
        'title' => 'title',
        'content_id' => 'content_id',
        'kind' => 'kind',
        'duration' => 'duration_seconds',
        'breaks' => 'creative_breaks_count',
        'status' => 'vimeo_status',
        'folder' => 'vimeo_folder_path',
        'vimeo_id' => 'vimeo_video_id',
        'active' => 'is_active',
        'missing' => 'is_missing_from_vimeo',
        'synced' => 'synced_at',
    ];

    public function index(Request $request): View
    {
        $sort = array_key_exists((string) $request->query('sort'), self::SortColumns) ? (string) $request->query('sort') : 'content_id';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $kind = MediaAssetKind::tryFrom((string) $request->query('kind'));

        $assets = MediaAsset::query()
            ->when($kind, fn ($query) => $query->where('kind', $kind))
            ->withCount('creativeBreaks')
            ->with('assignedThumbnail')
            ->when($sort === 'content_id', fn ($query) => $query->orderByRaw('content_id IS NULL'))
            ->orderBy(self::SortColumns[$sort], $direction)
            ->when($sort === 'content_id', fn ($query) => $query->orderBy('kind'))
            ->when($sort !== 'title', fn ($query) => $query->orderBy('title'))
            ->orderBy('id')
            ->get();

        return view('dev.catalog.index', [
            'assets' => $assets,
            'sort' => $sort,
            'direction' => $direction,
            'kind' => $kind,
            'kindCounts' => MediaAsset::query()->toBase()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind'),
            'latestRun' => MediaSyncRun::query()->latest('id')->first(),
            'breakCounts' => ContentBreakCounts::forActiveContent(),
            'thumbnailCandidates' => ContentThumbnail::query()->get()->sortBy('file')->groupBy(fn (ContentThumbnail $thumbnail): string => $thumbnail->content_id->value),
            'mappedContent' => MediaAsset::query()->where('kind', MediaAssetKind::Content)->whereNotNull('content_id')
                ->get()->keyBy(fn (MediaAsset $asset): string => $asset->content_id->value),
            'unmappedContentIds' => array_values(array_diff(
                array_column(ApprovedContent::cases(), 'value'),
                MediaAsset::query()->where('kind', MediaAssetKind::Content)->where('is_active', true)
                    ->whereNotNull('content_id')->pluck('content_id')->map->value->all(),
            )),
        ]);
    }

    public function update(UpdateMediaAssetRequest $request, MediaAsset $mediaAsset, MediaAssetCatalogCsv $catalogCsv): RedirectResponse
    {
        SeedFiles::transaction([$catalogCsv->path()], function () use ($request, $mediaAsset, $catalogCsv): void {
            // A Vimeo sync can move the video into the Creative folder after the request was validated.
            if ($request->validated('content_id') !== null && $mediaAsset->refresh()->kind !== MediaAssetKind::Content) {
                throw ValidationException::withMessages([
                    'content_id' => "{$mediaAsset->title} is no longer Content, so nothing was saved. Reload the catalog and try again.",
                ])->errorBag(UpdateMediaAssetRequest::errorBagFor($mediaAsset));
            }

            $mediaAsset->update($request->safe()->only(['title', 'is_active', 'content_id']));
            $catalogCsv->write();
        });

        return back()->with('status', "Saved {$mediaAsset->title}.");
    }
}
