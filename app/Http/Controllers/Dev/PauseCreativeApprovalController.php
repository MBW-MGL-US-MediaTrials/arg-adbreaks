<?php

namespace App\Http\Controllers\Dev;

use App\Actions\ApplyPauseCreativeOption;
use App\Http\Controllers\Controller;
use App\Models\PauseCreative;
use App\Support\PauseCreativeCsv;
use App\Support\PauseCreativeOption;
use App\Support\PauseCreativeOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class PauseCreativeApprovalController extends Controller
{
    public function index(PauseCreativeOptions $options, PauseCreativeCsv $pauseCsv): View
    {
        $pauses = PauseCreative::query()
            ->whereIn('key', $options->all()->pluck('pauseCreativeKey')->unique())
            ->get()
            ->keyBy('key');

        $groups = $options->all()
            ->groupBy('pauseCreativeKey')
            ->map(function ($group, string $key) use ($pauses, $options, $pauseCsv): array {
                $pause = $pauses->get($key);

                return [
                    'key' => $key,
                    'pause' => $pause,
                    'live' => $pause === null ? null : $options->liveOption($pause, $pauseCsv->imagePath($pause->image_file)),
                    'options' => $group->values(),
                ];
            })
            ->values();

        return view('dev.pause-creative-approval.index', [
            'groups' => $groups,
            'options' => $options,
        ]);
    }

    public function apply(string $option, PauseCreativeOptions $options, ApplyPauseCreativeOption $applyOption): RedirectResponse
    {
        $chosen = $options->find($option);
        abort_if(! $chosen instanceof PauseCreativeOption, 404);

        try {
            $pause = $applyOption->handle($chosen);
        } catch (RuntimeException $exception) {
            return to_route('dev.pause-creative-approval.index')->withFragment($chosen->pauseCreativeKey)
                ->withErrors(['option' => $exception->getMessage()]);
        }

        return to_route('dev.pause-creative-approval.index')->withFragment($pause->key)
            ->with('status', "{$chosen->id} is now live for {$pause->label}.");
    }
}
