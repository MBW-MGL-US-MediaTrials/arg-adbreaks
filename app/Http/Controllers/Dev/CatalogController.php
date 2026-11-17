<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\UpdateMediaAssetRequest;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\MediaSyncRun;
use App\Support\ContentBreakCounts;
use App\Support\MediaAssetCatalogCsv;
use App\Support\SeedFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    /**
     * Sortable columns, keyed by the value used in the query string.
     */
    public const array SortColumns = [
        'title' => 'title',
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
        $sort = array_key_exists((string) $request->query('sort'), self::SortColumns) ? (string) $request->query('sort') : 'kind';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $kind = MediaAssetKind::tryFrom((string) $request->query('kind'));

        $assets = MediaAsset::query()
            ->when($kind, fn ($query) => $query->where('kind', $kind))
            ->withCount('creativeBreaks')
            ->orderBy(self::SortColumns[$sort], $direction)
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
        ]);
    }

    public function update(UpdateMediaAssetRequest $request, MediaAsset $mediaAsset, MediaAssetCatalogCsv $catalogCsv): RedirectResponse
    {
        SeedFiles::transaction([$catalogCsv->path()], function () use ($request, $mediaAsset, $catalogCsv): void {
            $mediaAsset->update($request->safe()->only(['title', 'is_active']));
            $catalogCsv->write();
        });

        return back()->with('status', "Saved {$mediaAsset->title}.");
    }
}
