<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\MediaSource;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlayerController extends Controller
{
    public function index(Request $request): View
    {
        $contents = MediaAsset::query()
            ->where('kind', MediaAssetKind::Content->value)
            ->with('sources')
            ->orderBy('title')
            ->orderBy('id')
            ->get();

        $selectedAsset = null;
        $selectedSource = null;

        if ($request->query->has('asset')) {
            $assetId = $request->query('asset');
            abort_unless(is_string($assetId) && ctype_digit($assetId), 404);

            $selectedAsset = $contents->firstWhere('id', (int) $assetId);
            abort_if($selectedAsset === null, 404);

            if ($request->query->has('source')) {
                $sourceKey = $request->query('source');
                abort_unless(is_string($sourceKey), 404);

                $selectedSource = $selectedAsset->sources->firstWhere('source_key', $sourceKey);
                abort_if($selectedSource === null, 404);
            } else {
                $selectedSource = $selectedAsset->sources->first(
                    fn (MediaSource $source): bool => $source->is_default,
                ) ?? $selectedAsset->sources->first();
            }
        } else {
            abort_if($request->query->has('source'), 404);
        }

        return view('dev.player.index', [
            'contents' => $contents,
            'selectedAsset' => $selectedAsset,
            'selectedSource' => $selectedSource,
        ]);
    }
}
