<?php

namespace App\Http\Controllers\Dev;

use App\ApprovedContent;
use App\Http\Controllers\Controller;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\TestCell;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RespondentController extends Controller
{
    /**
     * Acts as the survey: sends an assignment, opens the entry link and, outside production, receives the return.
     */
    public function index(Request $request): View
    {
        $returnedState = $request->query('state');

        return view('dev.respondents.index', [
            'approvedContentIds' => ApprovedContent::cases(),
            'contents' => MediaAsset::query()
                ->where('kind', MediaAssetKind::Content)
                ->where('is_active', true)
                ->whereNotNull('content_id')
                ->orderBy('title')
                ->orderBy('id')
                ->get(['id', 'content_id', 'title']),
            'cells' => TestCell::query()->orderBy('test_cell_id')->get(['id', 'test_cell_id']),
            'respondentId' => 'synthetic-'.Str::ulid(),
            'state' => 'synthetic-state-'.Str::ulid(),
            'returnedState' => is_string($returnedState) && mb_strlen($returnedState) <= 2048 ? $returnedState : null,
        ]);
    }
}
