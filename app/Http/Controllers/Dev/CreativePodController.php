<?php

namespace App\Http\Controllers\Dev;

use App\Actions\DeleteCreativePod;
use App\Actions\SaveCreativePod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveCreativePodRequest;
use App\MediaAssetKind;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CreativePodController extends Controller
{
    /**
     * Lists every Creative pod and edits the one chosen with ?pod={key}, or a new one with ?pod=new.
     */
    public function index(Request $request): View
    {
        $pods = CreativePod::query()
            ->with('podCreatives.creative')
            ->orderBy('key')
            ->get();

        $selectedPod = null;
        $isNew = $request->query('pod') === 'new';

        if (! $isNew && $request->query->has('pod')) {
            $podKey = $request->query('pod');
            abort_unless(is_string($podKey), 404);

            $selectedPod = $pods->firstWhere('key', strtolower($podKey));
            abort_if($selectedPod === null, 404);
        }

        return view('dev.creative-pods.index', [
            'pods' => $pods,
            'selectedPod' => $selectedPod,
            'isEditing' => $isNew || $selectedPod !== null,
            'creatives' => MediaAsset::query()
                ->where('kind', MediaAssetKind::Creative->value)
                ->orderBy('title')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function store(SaveCreativePodRequest $request, SaveCreativePod $savePod): RedirectResponse
    {
        $pod = $savePod->handle(new CreativePod, $request->validated('description'), $request->creativeIds());

        return to_route('dev.creative-pods.index', ['pod' => $pod->key])->with('status', "Added {$pod->description}.");
    }

    public function update(SaveCreativePodRequest $request, CreativePod $creativePod, SaveCreativePod $savePod): RedirectResponse
    {
        $pod = $savePod->handle($creativePod, $request->validated('description'), $request->creativeIds());

        return to_route('dev.creative-pods.index', ['pod' => $pod->key])->with('status', "Saved {$pod->description}.");
    }

    public function destroy(CreativePod $creativePod, DeleteCreativePod $deletePod): RedirectResponse
    {
        $contentCount = $creativePod->breakAssignments()->distinct()->count('media_asset_id');

        if ($contentCount > 0) {
            return to_route('dev.creative-pods.index', ['pod' => $creativePod->key])->withErrors([
                'delete' => "{$creativePod->description} plays in breaks on ".($contentCount === 1 ? '1 Content' : "{$contentCount} Content").'. Remove it on the Break pods page first.',
            ]);
        }

        $deletePod->handle($creativePod);

        return to_route('dev.creative-pods.index')->with('status', "Deleted {$creativePod->description}.");
    }
}
