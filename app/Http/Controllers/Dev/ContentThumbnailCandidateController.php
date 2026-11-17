<?php

namespace App\Http\Controllers\Dev;

use App\Actions\SaveContentThumbnailCandidate;
use App\ApprovedContent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dev\SaveContentThumbnailCandidateRequest;
use App\Models\ContentThumbnail;
use Illuminate\Http\RedirectResponse;

class ContentThumbnailCandidateController extends Controller
{
    public function store(SaveContentThumbnailCandidateRequest $request, ApprovedContent $content, SaveContentThumbnailCandidate $candidates): RedirectResponse
    {
        $candidates->upload($content, $request->file('thumbnail'));

        return $this->backTo($content, "Saved and assigned a new thumbnail for {$content->title()}.");
    }

    public function assign(ContentThumbnail $contentThumbnail, SaveContentThumbnailCandidate $candidates): RedirectResponse
    {
        $candidates->assign($contentThumbnail);

        return $this->backTo($contentThumbnail->content_id, "Assigned the selected thumbnail to {$contentThumbnail->content_id->title()}.");
    }

    public function destroy(ContentThumbnail $contentThumbnail, SaveContentThumbnailCandidate $candidates): RedirectResponse
    {
        if ($contentThumbnail->is_assigned) {
            return redirect()->to(SaveContentThumbnailCandidateRequest::returnUrlFor($contentThumbnail->content_id))->withErrors(
                ['thumbnail' => 'The assigned thumbnail cannot be removed. Assign another one first.'],
                SaveContentThumbnailCandidateRequest::errorBagFor($contentThumbnail->content_id),
            );
        }

        $candidates->remove($contentThumbnail);

        return $this->backTo($contentThumbnail->content_id, "Removed a thumbnail candidate for {$contentThumbnail->content_id->title()}.");
    }

    /**
     * Returns to the Content's candidates and shows the confirmation there, since the page is long.
     */
    private function backTo(ApprovedContent $content, string $status): RedirectResponse
    {
        return redirect()->to(SaveContentThumbnailCandidateRequest::returnUrlFor($content))
            ->with('contentThumbnailStatus', ['content_id' => $content->value, 'message' => $status]);
    }
}
