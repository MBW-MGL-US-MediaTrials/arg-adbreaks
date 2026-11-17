<?php

namespace App\Http\Controllers\Dev;

use App\Actions\ReplaceBreakPods;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveBreakPodsRequest;
use App\MediaAssetKind;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\ContentBreakCounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BreakPodController extends Controller
{
    /**
     * Lists every Content with its break and pod counts, and edits the pods for the Content chosen with ?asset={id}.
     */
    public function index(Request $request): View
    {
        $contents = MediaAsset::query()
            ->where('kind', MediaAssetKind::Content->value)
            ->with(['creativeBreaks', 'breakPods'])
            ->orderBy('title')
            ->orderBy('id')
            ->get();

        $selectedAsset = null;

        if ($request->query->has('asset')) {
            $assetId = $request->query('asset');
            abort_unless(is_string($assetId) && ctype_digit($assetId), 404);

            $selectedAsset = $contents->firstWhere('id', (int) $assetId);
            abort_if($selectedAsset === null, 404);
            $selectedAsset->load('breakPods.creativePod');
        }

        return view('dev.break-pods.index', [
            'contents' => $contents,
            'selectedAsset' => $selectedAsset,
            'breakCounts' => ContentBreakCounts::forActiveContent(),
            'pods' => CreativePod::query()
                ->with('podCreatives.creative')
                ->orderBy('key')
                ->get(),
        ]);
    }

    public function update(SaveBreakPodsRequest $request, MediaAsset $mediaAsset, ReplaceBreakPods $replaceBreakPods): RedirectResponse
    {
        abort_unless($mediaAsset->kind === MediaAssetKind::Content, 404);

        $replaceBreakPods->handle($mediaAsset, $request->podIdsByPosition());

        return to_route('dev.break-pods.index', ['asset' => $mediaAsset->id])->with('status', "Saved the pods for {$mediaAsset->title}.");
    }
}
