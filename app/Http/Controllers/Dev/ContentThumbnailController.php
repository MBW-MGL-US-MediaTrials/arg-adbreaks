<?php

namespace App\Http\Controllers\Dev;

use App\Actions\SaveContentThumbnail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveContentThumbnailRequest;
use App\Models\MediaAsset;
use Illuminate\Http\RedirectResponse;

class ContentThumbnailController extends Controller
{
    public function store(SaveContentThumbnailRequest $request, MediaAsset $mediaAsset, SaveContentThumbnail $saveThumbnail): RedirectResponse
    {
        $saveThumbnail->handle($mediaAsset, $request->file('thumbnail'));

        return back()->with('status', "Saved the thumbnail for {$mediaAsset->title}.");
    }

    public function destroy(MediaAsset $mediaAsset, SaveContentThumbnail $saveThumbnail): RedirectResponse
    {
        $saveThumbnail->remove($mediaAsset);

        return back()->with('status', "Removed the thumbnail for {$mediaAsset->title}.");
    }
}
