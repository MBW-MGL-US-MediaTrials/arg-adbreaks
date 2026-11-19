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
            ...PlaybackOptions::rules('nullable'),
        ]);

        $contents = MediaAsset::query()
            ->where('kind', MediaAssetKind::Content->value)
            ->withCount('creativeBreaks')
            ->orderBy('title')
            ->orderBy('id')
            ->get();
        $cells = TestCell::query()->with('lineup')->orderBy('test_cell_id')->get();

        $selectedContent = isset($options['content']) ? $contents->firstWhere('id', (int) $options['content']) : null;
        $selectedCell = isset($options['cell']) ? $cells->firstWhere('id', (int) $options['cell']) : null;
        abort_if(isset($options['content']) && $selectedContent === null, 404);
        abort_if(isset($options['cell']) && $selectedCell === null, 404);

        $defaults = $defaults->values();
        $overrides = PlaybackOptions::normalize(array_filter(
            array_intersect_key($options, $defaults),
            fn (mixed $value): bool => $value !== null,
        ));
        $effective = array_replace($defaults, $overrides);

        return view('dev.schedule-preview.index', [
            'contents' => $contents,
            'cells' => $cells,
            'selectedContent' => $selectedContent,
            'selectedCell' => $selectedCell,
            'schedule' => $selectedContent && $selectedCell ? $resolveSchedule->handle($selectedContent, $selectedCell) : null,
            'skipEnabled' => (bool) $effective['skip'],
            'skipAfterSeconds' => $effective['skip_after'],
            'pauseDelaySeconds' => $effective['pause_delay'],
            'pauseCreativeLimit' => $effective['pause_creative_limit'],
            'pausePromptEnabled' => (bool) $effective['prompt'] && $effective['pause_creative_limit'] > 0,
            'pausePromptAtSeconds' => $effective['prompt_at'],
            'continueAfterMs' => $effective['continue_after'] * 1000,
            'defaults' => $defaults,
            'overrides' => $overrides,
            'pauseCreativeWindowSeconds' => $effective['pause_creative_window_seconds'],
        ]);
    }
}
