<?php

namespace App\Http\Controllers\Dev;

use App\Actions\ReplaceCreativePods;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveCreativePodRequest;
use App\MediaAssetKind;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Models\MediaSource;
use App\Support\ContentPodCounts;
use App\Support\Timecode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CreativePodController extends Controller
{
    public function index(Request $request): View
    {
        $contents = MediaAsset::query()
            ->where('kind', MediaAssetKind::Content->value)
            ->with('sources')
            ->withCount('creativePods')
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
            $selectedAsset->load('creativePods');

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

        $startAt = $request->query('at');

        return view('dev.creative-pods.index', [
            'contents' => $contents,
            'selectedAsset' => $selectedAsset,
            'selectedSource' => $selectedSource,
            'podCounts' => ContentPodCounts::forActiveContent(),
            'startAt' => is_string($startAt) && is_numeric($startAt) && (float) $startAt >= 0 ? Timecode::toSeconds(Timecode::fromSeconds($startAt)) : null,
        ]);
    }

    public function store(SaveCreativePodRequest $request, MediaAsset $mediaAsset, ReplaceCreativePods $replacePods): RedirectResponse
    {
        $this->ensureContent($mediaAsset);
        $marked = $request->milliseconds();

        $saved = $replacePods->handle($mediaAsset, fn (Collection $pods): array => [...$this->times($pods), $marked]);
        $pod = $this->podAt($saved, $marked);

        return $this->backToContent($request, $mediaAsset, $marked)
            ->with('status', "Saved pod {$pod->position} at ".Timecode::format($marked).". {$this->podCount($saved)} saved.");
    }

    public function update(SaveCreativePodRequest $request, MediaAsset $mediaAsset, CreativePod $creativePod, ReplaceCreativePods $replacePods): RedirectResponse
    {
        $this->ensureContent($mediaAsset);
        $moved = $request->milliseconds();

        $saved = $replacePods->handle($mediaAsset, fn (Collection $pods): array => [...$this->timesWithout($pods, $creativePod), $moved]);
        $pod = $this->podAt($saved, $moved);

        return $this->backToContent($request, $mediaAsset, $moved)
            ->with('status', "Saved pod {$pod->position} at ".Timecode::format($moved).". {$this->podCount($saved)} saved.");
    }

    public function destroy(Request $request, MediaAsset $mediaAsset, CreativePod $creativePod, ReplaceCreativePods $replacePods): RedirectResponse
    {
        $this->ensureContent($mediaAsset);
        $removed = Timecode::fromSeconds($creativePod->at_seconds);

        $saved = $replacePods->handle($mediaAsset, fn (Collection $pods): array => $this->timesWithout($pods, $creativePod));

        return $this->backToContent($request, $mediaAsset, $removed)
            ->with('status', 'Deleted the pod at '.Timecode::format($removed).". {$this->podCount($saved)} saved.");
    }

    private function ensureContent(MediaAsset $mediaAsset): void
    {
        abort_unless($mediaAsset->kind === MediaAssetKind::Content, 404);
    }

    /**
     * @param  Collection<int, CreativePod>  $pods
     * @return list<int>
     */
    private function times(Collection $pods): array
    {
        return $pods->map(fn (CreativePod $pod): int => Timecode::fromSeconds($pod->at_seconds))->values()->all();
    }

    /**
     * Every save renumbers the pods, so a pod missing from the locked set was changed by another save after this page loaded.
     *
     * @param  Collection<int, CreativePod>  $pods
     * @return list<int>
     *
     * @throws ValidationException When the pod is no longer saved.
     */
    private function timesWithout(Collection $pods, CreativePod $creativePod): array
    {
        if (! $pods->contains($creativePod)) {
            throw ValidationException::withMessages([
                'time' => 'That pod was changed in another window, so nothing was saved. Check the pods below and try again.',
            ])->errorBag('mark');
        }

        return $this->times($pods->reject(fn (CreativePod $pod): bool => $pod->is($creativePod)));
    }

    /**
     * @param  Collection<int, CreativePod>  $pods
     */
    private function podAt(Collection $pods, int $milliseconds): CreativePod
    {
        return $pods->sole(fn (CreativePod $pod): bool => Timecode::fromSeconds($pod->at_seconds) === $milliseconds);
    }

    /**
     * @param  Collection<int, CreativePod>  $pods
     */
    private function podCount(Collection $pods): string
    {
        return $pods->count() === 1 ? '1 pod' : "{$pods->count()} pods";
    }

    private function backToContent(Request $request, MediaAsset $mediaAsset, int $atMilliseconds): RedirectResponse
    {
        $source = $request->input('source');

        return redirect()->route('dev.creative-pods.index', array_filter([
            'asset' => $mediaAsset->id,
            'source' => is_string($source) && $source !== '' ? $source : null,
            'at' => Timecode::toSeconds($atMilliseconds),
        ], fn (mixed $value): bool => $value !== null));
    }
}
