<?php

namespace App\Http\Controllers\Api;

use App\Actions\ResolveCreativeSchedule;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMediaExperienceRequest;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\MediaExperience;
use App\Models\TestCell;
use App\Support\ExperienceDefaultsCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MediaExperienceController extends Controller
{
    public function store(StoreMediaExperienceRequest $request, ResolveCreativeSchedule $resolveSchedule, ExperienceDefaultsCsv $defaults): JsonResponse
    {
        $data = $request->validated();
        $content = MediaAsset::query()->where('content_id', $data['content_id'])
            ->where('kind', MediaAssetKind::Content)->where('is_active', true)->first();

        if ($content === null) {
            throw ValidationException::withMessages(['content_id' => "{$data['content_id']} is approved but not yet mapped to an active Vimeo Content video."]);
        }

        $cell = TestCell::query()->where('test_cell_id', $data['test_cell_id'])->first();
        if ($cell === null) {
            throw ValidationException::withMessages(['test_cell_id' => 'Choose a test_cell_id from the configured Test Cell IDs.']);
        }
        $schedule = $resolveSchedule->handle($content, $cell);

        if (! $schedule->isPlayable()) {
            throw ValidationException::withMessages(['test_cell_id' => $schedule->problems]);
        }

        $experience = MediaExperience::query()->create([
            'respondent_id' => $data['respondent_id'],
            'list' => $data['list'] ?? null,
            'content_vimeo_id' => (string) $content->vimeo_video_id,
            'test_cell_key' => $cell->test_cell_id,
            ...$defaults->values(),
        ]);

        return response()->json(['respondent_id' => $experience->refresh()->respondent_id], 201)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'respondent_id' => ['required', 'string', 'max:200'],
            'experience_id' => ['missing'],
        ]);

        $experience = MediaExperience::query()->where('respondent_id', $data['respondent_id'])->orderByDesc('id')->first();
        abort_if($experience === null, 404, 'No media experience was found for this respondent ID.');

        return response()->json($experience->pauseCreativeStats())->header('Cache-Control', 'no-store');
    }
}
