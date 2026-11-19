<?php

namespace App\Http\Controllers\Dev;

use App\Actions\DeleteTestCell;
use App\Actions\SaveTestCell;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveTestCellRequest;
use App\Models\CreativePodLineup;
use App\Models\PauseCreative;
use App\Models\TestCell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TestCellController extends Controller
{
    /**
     * Lists every test cell and edits the one chosen with ?cell={id}, or a new one with ?cell=new.
     */
    public function index(Request $request): View
    {
        $cells = TestCell::query()
            ->with(['pauseCreative', 'lineup'])
            ->orderBy('test_cell_id')
            ->get();

        $selectedCell = null;
        $isNew = $request->query('cell') === 'new';

        if (! $isNew && $request->query->has('cell')) {
            $cellId = $request->query('cell');
            abort_unless(is_string($cellId) && ctype_digit($cellId), 404);

            $selectedCell = $cells->firstWhere('id', (int) $cellId);
            abort_if($selectedCell === null, 404);
        }

        return view('dev.test-cells.index', [
            'cells' => $cells,
            'selectedCell' => $selectedCell,
            'isEditing' => $isNew || $selectedCell !== null,
            'pauses' => PauseCreative::query()->orderBy('label')->orderBy('key')->get(),
            'lineups' => CreativePodLineup::query()->orderBy('description')->get(),
        ]);
    }

    public function store(SaveTestCellRequest $request, SaveTestCell $saveCell): RedirectResponse
    {
        $cell = $saveCell->handle(new TestCell, $request->safe()->only(['test_cell_id', 'pause_creative_id', 'creative_pod_lineup_id']));

        return to_route('dev.test-cells.index', ['cell' => $cell->id])->with('status', "Added test cell {$cell->test_cell_id}.");
    }

    public function update(SaveTestCellRequest $request, TestCell $testCell, SaveTestCell $saveCell): RedirectResponse
    {
        $saveCell->handle($testCell, $request->safe()->only(['test_cell_id', 'pause_creative_id', 'creative_pod_lineup_id']));

        return to_route('dev.test-cells.index', ['cell' => $testCell->id])->with('status', "Saved test cell {$testCell->test_cell_id}.");
    }

    public function destroy(TestCell $testCell, DeleteTestCell $deleteCell): RedirectResponse
    {
        $deleteCell->handle($testCell);

        return to_route('dev.test-cells.index')->with('status', "Deleted test cell {$testCell->test_cell_id}.");
    }
}
