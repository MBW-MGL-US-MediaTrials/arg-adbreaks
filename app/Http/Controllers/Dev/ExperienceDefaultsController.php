<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Support\ExperienceDefaultsCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExperienceDefaultsController extends Controller
{
    public function index(ExperienceDefaultsCsv $defaults): View
    {
        return view('dev.index', ['pauseCreativeWindowSeconds' => $defaults->seconds()]);
    }

    public function update(Request $request, ExperienceDefaultsCsv $defaults): RedirectResponse
    {
        $data = $request->validate([
            'pause_creative_window_seconds' => ['required', 'integer', 'min:1', 'max:'.ExperienceDefaultsCsv::MaxSeconds],
        ]);
        $defaults->save((int) $data['pause_creative_window_seconds']);

        return redirect(route('dev.index').'#defaults')->with('status', 'Experience defaults saved.');
    }
}
