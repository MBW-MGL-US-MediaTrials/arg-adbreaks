<?php

declare(strict_types=1);

namespace App\Actions;

use App\ApprovedContent;
use App\Models\ContentThumbnail;
use App\Support\ContentThumbnailCsv;
use App\Support\SeedFiles;
use App\Support\SeedImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Adds, assigns and removes an approved Content's thumbnail candidates together with their committed images and CSV
 * (decision 0011). The most recent upload or selection is the assigned thumbnail.
 */
class SaveContentThumbnailCandidate
{
    public function __construct(private ContentThumbnailCsv $thumbnailCsv) {}

    /**
     * Saves the image as a new candidate and assigns it, because whoever uploads it has chosen it.
     *
     * @throws RuntimeException When the image or the CSV cannot be written, or does not read back as saved.
     */
    public function upload(ApprovedContent $content, UploadedFile $image, ?string $sourceUrl = null): ContentThumbnail
    {
        $thumbnail = new ContentThumbnail([
            'content_id' => $content,
            'file' => $content->value.'/upload-'.now()->utc()->format('Ymd\THis\Z').'-'.bin2hex(random_bytes(3)).'.'.SeedImage::extension($image),
            'source_url' => $sourceUrl,
            'is_assigned' => true,
        ]);

        SeedImage::save(
            $image,
            $this->thumbnailCsv->imagePath($thumbnail->file),
            null,
            [$this->thumbnailCsv->path()],
            function () use ($thumbnail): void {
                $this->unassignOthers($thumbnail);
                $thumbnail->save();
                $this->thumbnailCsv->write();
            },
            fn () => $this->verify($thumbnail->content_id),
        );

        return $thumbnail;
    }

    /**
     * @throws RuntimeException When the CSV cannot be written or does not read back as saved.
     */
    public function assign(ContentThumbnail $thumbnail): void
    {
        SeedFiles::transaction([$this->thumbnailCsv->path()], function () use ($thumbnail): void {
            $thumbnail->refresh();
            $this->unassignOthers($thumbnail);
            $thumbnail->update(['is_assigned' => true]);
            $this->thumbnailCsv->write();
            $this->verify($thumbnail->content_id);
        });
    }

    /**
     * Removes a candidate that is not assigned, so a Content never loses its assigned thumbnail this way.
     *
     * @throws RuntimeException When the candidate is assigned, or the CSV cannot be written or does not read back as saved.
     */
    public function remove(ContentThumbnail $thumbnail): void
    {
        SeedFiles::exclusively(function () use ($thumbnail): void {
            if (! $thumbnail->exists || $thumbnail->newQuery()->whereKey($thumbnail->getKey())->doesntExist()) {
                return;
            }

            $thumbnail->refresh();

            if ($thumbnail->is_assigned) {
                throw new RuntimeException('The assigned thumbnail cannot be removed. Assign another one first.');
            }

            SeedFiles::transaction([$this->thumbnailCsv->path()], function () use ($thumbnail): void {
                $thumbnail->delete();
                $this->thumbnailCsv->write();
                $this->verify($thumbnail->content_id);
            });

            File::delete($this->thumbnailCsv->imagePath($thumbnail->file));
        });
    }

    private function unassignOthers(ContentThumbnail $thumbnail): void
    {
        ContentThumbnail::query()
            ->where('content_id', $thumbnail->content_id)
            ->when($thumbnail->exists, fn ($query) => $query->whereKeyNot($thumbnail->getKey()))
            ->where('is_assigned', true)
            ->update(['is_assigned' => false]);
    }

    /**
     * @throws RuntimeException
     */
    private function verify(ApprovedContent $content): void
    {
        $inDatabase = ContentThumbnail::query()
            ->where('content_id', $content)
            ->get()
            ->sortBy('file')
            ->values()
            ->map(fn (ContentThumbnail $thumbnail): array => [$thumbnail->file, $thumbnail->source_url, $thumbnail->is_assigned])
            ->all();

        if (count(array_filter($inDatabase, fn (array $row): bool => $row[2])) > 1) {
            throw new RuntimeException("{$content->title()} has more than one assigned thumbnail in the database.");
        }

        $inFile = collect($this->thumbnailCsv->read())
            ->filter(fn (array $row): bool => $row['content_id'] === $content)
            ->sortBy('file')
            ->map(fn (array $row): array => [$row['file'], $row['source_url'], $row['is_assigned']])
            ->values()
            ->all();

        if ($inFile !== $inDatabase) {
            throw new RuntimeException("The thumbnails for {$content->title()} did not read back from ".ContentThumbnailCsv::FileName.' as saved.');
        }
    }
}
