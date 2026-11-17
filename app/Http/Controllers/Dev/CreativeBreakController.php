<?php

namespace App\Http\Controllers\Dev;

use App\Actions\ReplaceCreativeBreaks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveCreativeBreakRequest;
use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Models\MediaSource;
use App\Support\ContentBreakCounts;
use App\Support\Timecode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CreativeBreakController extends Controller
{
    public function index(Request $request): View
    {
        $contents = MediaAsset::query()
            ->where('kind', MediaAssetKind::Content->value)
            ->with('sources')
            ->withCount('creativeBreaks')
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
            $selectedAsset->load('creativeBreaks');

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

        return view('dev.creative-breaks.index', [
            'contents' => $contents,
            'selectedAsset' => $selectedAsset,
            'selectedSource' => $selectedSource,
            'breakCounts' => ContentBreakCounts::forActiveContent(),
            'startAt' => is_string($startAt) && is_numeric($startAt) && (float) $startAt >= 0 ? Timecode::toSeconds(Timecode::fromSeconds($startAt)) : null,
        ]);
    }

    public function store(SaveCreativeBreakRequest $request, MediaAsset $mediaAsset, ReplaceCreativeBreaks $replaceBreaks): RedirectResponse
    {
        $this->ensureContent($mediaAsset);
        $marked = $request->milliseconds();

        $saved = $replaceBreaks->handle($mediaAsset, fn (Collection $creativeBreaks): array => [...$this->times($creativeBreaks), $marked]);
        $creativeBreak = $this->breakAt($saved, $marked);

        return $this->backToContent($request, $mediaAsset, $marked)
            ->with('status', "Saved break {$creativeBreak->position} at ".Timecode::format($marked).". {$this->breakCount($saved)} saved.");
    }

    public function update(SaveCreativeBreakRequest $request, MediaAsset $mediaAsset, CreativeBreak $creativeBreak, ReplaceCreativeBreaks $replaceBreaks): RedirectResponse
    {
        $this->ensureContent($mediaAsset);
        $moved = $request->milliseconds();

        $saved = $replaceBreaks->handle($mediaAsset, fn (Collection $creativeBreaks): array => [...$this->timesWithout($creativeBreaks, $creativeBreak), $moved]);
        $creativeBreak = $this->breakAt($saved, $moved);

        return $this->backToContent($request, $mediaAsset, $moved)
            ->with('status', "Saved break {$creativeBreak->position} at ".Timecode::format($moved).". {$this->breakCount($saved)} saved.");
    }

    public function destroy(Request $request, MediaAsset $mediaAsset, CreativeBreak $creativeBreak, ReplaceCreativeBreaks $replaceBreaks): RedirectResponse
    {
        $this->ensureContent($mediaAsset);
        $removed = Timecode::fromSeconds($creativeBreak->at_seconds);

        $saved = $replaceBreaks->handle($mediaAsset, fn (Collection $creativeBreaks): array => $this->timesWithout($creativeBreaks, $creativeBreak));

        return $this->backToContent($request, $mediaAsset, $removed)
            ->with('status', 'Deleted the break at '.Timecode::format($removed).". {$this->breakCount($saved)} saved.");
    }

    private function ensureContent(MediaAsset $mediaAsset): void
    {
        abort_unless($mediaAsset->kind === MediaAssetKind::Content, 404);
    }

    /**
     * @param  Collection<int, CreativeBreak>  $creativeBreaks
     * @return list<int>
     */
    private function times(Collection $creativeBreaks): array
    {
        return $creativeBreaks->map(fn (CreativeBreak $creativeBreak): int => Timecode::fromSeconds($creativeBreak->at_seconds))->values()->all();
    }

    /**
     * Every save renumbers the breaks, so a break missing from the locked set was changed by another save after this page loaded.
     *
     * @param  Collection<int, CreativeBreak>  $creativeBreaks
     * @return list<int>
     *
     * @throws ValidationException When the break is no longer saved.
     */
    private function timesWithout(Collection $creativeBreaks, CreativeBreak $creativeBreak): array
    {
        if (! $creativeBreaks->contains($creativeBreak)) {
            throw ValidationException::withMessages([
                'time' => 'That break was changed in another window, so nothing was saved. Check the breaks below and try again.',
            ])->errorBag('mark');
        }

        return $this->times($creativeBreaks->reject(fn (CreativeBreak $savedBreak): bool => $savedBreak->is($creativeBreak)));
    }

    /**
     * @param  Collection<int, CreativeBreak>  $creativeBreaks
     */
    private function breakAt(Collection $creativeBreaks, int $milliseconds): CreativeBreak
    {
        return $creativeBreaks->sole(fn (CreativeBreak $creativeBreak): bool => Timecode::fromSeconds($creativeBreak->at_seconds) === $milliseconds);
    }

    /**
     * @param  Collection<int, CreativeBreak>  $creativeBreaks
     */
    private function breakCount(Collection $creativeBreaks): string
    {
        return $creativeBreaks->count() === 1 ? '1 break' : "{$creativeBreaks->count()} breaks";
    }

    private function backToContent(Request $request, MediaAsset $mediaAsset, int $atMilliseconds): RedirectResponse
    {
        $source = $request->input('source');

        return redirect()->route('dev.creative-breaks.index', array_filter([
            'asset' => $mediaAsset->id,
            'source' => is_string($source) && $source !== '' ? $source : null,
            'at' => Timecode::toSeconds($atMilliseconds),
        ], fn (mixed $value): bool => $value !== null));
    }
}
