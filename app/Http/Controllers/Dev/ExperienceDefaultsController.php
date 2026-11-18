<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Support\ExperienceDefaultsCsv;
use App\Support\PlaybackOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExperienceDefaultsController extends Controller
{
    public function index(ExperienceDefaultsCsv $defaults): View
    {
        return view('dev.index', ['options' => $defaults->values()]);
    }

    public function update(Request $request, ExperienceDefaultsCsv $defaults): RedirectResponse
    {
        $defaults->save($request->validate(PlaybackOptions::rules('sometimes')));

        return redirect(route('dev.index').'#defaults')->with('status', 'Experience defaults saved.');
    }
}
