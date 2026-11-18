<?php

namespace App\Http\Controllers\Dev;

use App\Actions\DeleteCreativePodLineup;
use App\Actions\SaveCreativePodLineup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveCreativePodLineupRequest;
use App\Models\CreativePod;
use App\Models\CreativePodLineup;
use App\Support\ContentBreakCounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CreativePodLineupController extends Controller
{
    /**
     * Lists every Creative pod lineup and edits the one chosen with ?lineup={key}, or a new one with ?lineup=new.
     */
    public function index(Request $request): View
    {
        $lineups = CreativePodLineup::query()
            ->with('lineupPods.creativePod')
            ->withCount('testCells')
            ->orderBy('description')
            ->get();

        $selectedLineup = null;
        $isNew = $request->query('lineup') === 'new';

        if (! $isNew && $request->query->has('lineup')) {
            $lineupKey = $request->query('lineup');
            abort_unless(is_string($lineupKey), 404);

            $selectedLineup = $lineups->firstWhere('key', strtolower($lineupKey));
            abort_if($selectedLineup === null, 404);
        }

        return view('dev.creative-pod-lineups.index', [
            'lineups' => $lineups,
            'selectedLineup' => $selectedLineup,
            'isEditing' => $isNew || $selectedLineup !== null,
            'breakCounts' => ContentBreakCounts::forActiveContent(),
            'pods' => CreativePod::query()
                ->with('podCreatives.creative')
                ->orderBy('key')
                ->get(),
        ]);
    }

    public function store(SaveCreativePodLineupRequest $request, SaveCreativePodLineup $saveLineup): RedirectResponse
    {
        $lineup = $saveLineup->handle(new CreativePodLineup, $request->validated('description'), $request->podIdsByPosition());

        return to_route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key])->with('status', "Added {$lineup->description}.");
    }

    public function update(SaveCreativePodLineupRequest $request, CreativePodLineup $creativePodLineup, SaveCreativePodLineup $saveLineup): RedirectResponse
    {
        $lineup = $saveLineup->handle($creativePodLineup, $request->validated('description'), $request->podIdsByPosition());

        return to_route('dev.creative-pod-lineups.index', ['lineup' => $lineup->key])->with('status', "Saved {$lineup->description}.");
    }

    public function destroy(CreativePodLineup $creativePodLineup, DeleteCreativePodLineup $deleteLineup): RedirectResponse
    {
        $cellCount = $creativePodLineup->testCells()->count();

        if ($cellCount > 0) {
            return to_route('dev.creative-pod-lineups.index', ['lineup' => $creativePodLineup->key])->withErrors([
                'delete' => "{$creativePodLineup->description} is used by ".($cellCount === 1 ? '1 test cell' : "{$cellCount} test cells").'. Choose another lineup on Test cells first.',
            ]);
        }

        $deleteLineup->handle($creativePodLineup);

        return to_route('dev.creative-pod-lineups.index')->with('status', "Deleted {$creativePodLineup->description}.");
    }
}
