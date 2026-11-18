<?php

namespace App\Http\Controllers\Dev;

use App\Actions\ResolveCreativeSchedule;
use App\Http\Controllers\Controller;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\TestCell;
use App\Support\ExperienceDefaultsCsv;
use App\Support\PlaybackOptions;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchedulePreviewController extends Controller
{
    /**
     * Plays a Content with its break pods and a test cell's pause Creative and pause prompt. Every choice is a query parameter, so a preview link reproduces it.
     */
    public function index(Request $request, ResolveCreativeSchedule $resolveSchedule, ExperienceDefaultsCsv $defaults): View
    {
        $options = $request->validate([
            'content' => ['nullable', 'integer'],
            'cell' => ['nullable', 'integer'],
            'skip' => ['nullable', 'boolean'],
            'skip_after' => ['nullable', 'integer', 'min:0', 'max:60'],
            'pause_delay' => ['nullable', 'numeric', 'min:0', 'max:120'],
            'prompt' => ['nullable', 'boolean'],
            'prompt_at' => ['nullable', 'numeric', 'min:0', 'max:14400'],
            'pause_creative_window_seconds' => ['nullable', 'integer', 'min:1', 'max:'.ExperienceDefaultsCsv::MaxSeconds],
        ]);

        $contents = MediaAsset::query()
            ->where('kind', MediaAssetKind::Content->value)
            ->withCount('creativeBreaks')
            ->orderBy('title')
            ->orderBy('id')
            ->get();
        $cells = TestCell::query()->with('lineup')->orderBy('key')->get();

        $selectedContent = isset($options['content']) ? $contents->firstWhere('id', (int) $options['content']) : null;
        $selectedCell = isset($options['cell']) ? $cells->firstWhere('id', (int) $options['cell']) : null;
        abort_if(isset($options['content']) && $selectedContent === null, 404);
        abort_if(isset($options['cell']) && $selectedCell === null, 404);

        $defaultWindowSeconds = $defaults->seconds();

        return view('dev.schedule-preview.index', [
            'contents' => $contents,
            'cells' => $cells,
            'selectedContent' => $selectedContent,
            'selectedCell' => $selectedCell,
            'schedule' => $selectedContent && $selectedCell ? $resolveSchedule->handle($selectedContent, $selectedCell) : null,
            'skipEnabled' => (bool) ($options['skip'] ?? true),
            'skipAfterSeconds' => (int) ($options['skip_after'] ?? 1),
            'pauseDelaySeconds' => (float) ($options['pause_delay'] ?? 3),
            'pausePromptEnabled' => (bool) ($options['prompt'] ?? true),
            'pausePromptAtSeconds' => (float) ($options['prompt_at'] ?? 10),
            'continueAfterMs' => PlaybackOptions::ContinueAfterMs,
            'defaultWindowSeconds' => $defaultWindowSeconds,
            'windowOverrideSeconds' => $options['pause_creative_window_seconds'] ?? null,
            'pauseCreativeWindowSeconds' => (int) ($options['pause_creative_window_seconds'] ?? $defaultWindowSeconds),
        ]);
    }
}
