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

        $cell = TestCell::query()->where('key', $data['test_cell'])->firstOrFail();
        $schedule = $resolveSchedule->handle($content, $cell);

        if (! $schedule->isPlayable()) {
            throw ValidationException::withMessages(['test_cell' => $schedule->problems]);
        }

        $experience = MediaExperience::query()->create([
            'respondent_id' => $data['respondent_id'],
            'list' => $data['list'] ?? null,
            'content_vimeo_id' => (string) $content->vimeo_video_id,
            'test_cell_key' => $cell->key,
            'pause_creative_window_seconds' => $defaults->seconds(),
        ])->refresh();

        return response()->json(['experience_id' => $experience->id], 201)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'respondent_id' => ['required_without:experience_id', 'prohibits:experience_id', 'string', 'max:200'],
            'experience_id' => ['required_without:respondent_id', 'prohibits:respondent_id', 'ulid'],
        ]);

        $experience = isset($data['respondent_id'])
            ? MediaExperience::query()->where('respondent_id', $data['respondent_id'])->orderByDesc('id')->firstOrFail()
            : MediaExperience::query()->findOrFail($data['experience_id']);

        return response()->json($experience->pauseCreativeStats())->header('Cache-Control', 'no-store');
    }
}
