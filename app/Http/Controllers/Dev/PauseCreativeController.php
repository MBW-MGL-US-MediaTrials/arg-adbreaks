<?php

namespace App\Http\Controllers\Dev;

use App\Actions\DeletePauseCreative;
use App\Actions\SavePauseCreative;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SavePauseCreativeRequest;
use App\Models\PauseCreative;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PauseCreativeController extends Controller
{
    public function index(): View
    {
        return view('dev.pause-creatives.index', [
            'pauses' => PauseCreative::query()->withCount('testCells')->orderBy('label')->orderBy('key')->get(),
        ]);
    }

    public function store(SavePauseCreativeRequest $request, SavePauseCreative $savePause): RedirectResponse
    {
        $pause = $savePause->handle(new PauseCreative, $request->safe()->only(['key', 'label', 'fill_color']), $request->file('image'));

        return to_route('dev.pause-creatives.index')->with('status', "Added {$pause->label}.");
    }

    public function update(SavePauseCreativeRequest $request, PauseCreative $pauseCreative, SavePauseCreative $savePause): RedirectResponse
    {
        $pause = $savePause->handle($pauseCreative, $request->safe()->only(['label', 'fill_color']), $request->file('image'));

        return to_route('dev.pause-creatives.index')->with('status', "Saved {$pause->label}.");
    }

    public function destroy(PauseCreative $pauseCreative, DeletePauseCreative $deletePause): RedirectResponse
    {
        if ($pauseCreative->testCells()->exists()) {
            return to_route('dev.pause-creatives.index')->withErrors(
                ['pause' => "{$pauseCreative->label} is used by a test cell. Choose another pause Creative for that cell first."],
                SavePauseCreativeRequest::errorBagFor($pauseCreative),
            );
        }

        $deletePause->handle($pauseCreative);

        return to_route('dev.pause-creatives.index')->with('status', "Deleted {$pauseCreative->label}.");
    }
}
