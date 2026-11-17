<?php

namespace App\Http\Controllers\Dev;

use App\Actions\DeleteTestCell;
use App\Actions\SaveTestCell;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveTestCellRequest;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\ContentBreakCounts;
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
            ->with(['pauseCreative', 'breakCreatives'])
            ->orderBy('key')
            ->get();

        $selectedCell = null;
        $isNew = $request->query('cell') === 'new';

        if (! $isNew && $request->query->has('cell')) {
            $cellId = $request->query('cell');
            abort_unless(is_string($cellId) && ctype_digit($cellId), 404);

            $selectedCell = $cells->firstWhere('id', (int) $cellId);
            abort_if($selectedCell === null, 404);
        }

        $breakCounts = ContentBreakCounts::forActiveContent();

        return view('dev.test-cells.index', [
            'cells' => $cells,
            'selectedCell' => $selectedCell,
            'isEditing' => $isNew || $selectedCell !== null,
            'expectedPositions' => $breakCounts->expected(),
            'creatives' => MediaAsset::query()
                ->where('kind', MediaAssetKind::Creative->value)
                ->orderBy('title')
                ->orderBy('id')
                ->get(),
            'pauses' => PauseCreative::query()->orderBy('label')->orderBy('key')->get(),
        ]);
    }

    public function store(SaveTestCellRequest $request, SaveTestCell $saveCell): RedirectResponse
    {
        $cell = $saveCell->handle(new TestCell, $request->safe()->only(['key', 'label', 'pause_creative_id']), $request->lineup());

        return to_route('dev.test-cells.index', ['cell' => $cell->id])->with('status', "Added {$cell->key}.");
    }

    public function update(SaveTestCellRequest $request, TestCell $testCell, SaveTestCell $saveCell): RedirectResponse
    {
        $saveCell->handle($testCell, $request->safe()->only(['label', 'pause_creative_id']), $request->lineup());

        return to_route('dev.test-cells.index', ['cell' => $testCell->id])->with('status', "Saved {$testCell->key}.");
    }

    public function destroy(TestCell $testCell, DeleteTestCell $deleteCell): RedirectResponse
    {
        $deleteCell->handle($testCell);

        return to_route('dev.test-cells.index')->with('status', "Deleted {$testCell->key}.");
    }
}
