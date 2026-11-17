<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\TestCell;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RespondentController extends Controller
{
    public function index(): View
    {
        return view('dev.respondents.index', [
            'contents' => MediaAsset::query()
                ->where('kind', MediaAssetKind::Content)
                ->where('is_active', true)
                ->whereNotNull('content_id')
                ->orderBy('title')
                ->orderBy('id')
                ->get(['id', 'content_id', 'title']),
            'cells' => TestCell::query()->orderBy('key')->get(['id', 'key', 'label']),
            'surveyId' => 'synthetic-'.Str::ulid(),
        ]);
    }
}
