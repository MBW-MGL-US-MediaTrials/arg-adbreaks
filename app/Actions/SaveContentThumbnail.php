<?php

declare(strict_types=1);

namespace App\Actions;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Support\MediaAssetCatalogCsv;
use App\Support\SeedFiles;
use App\Support\SeedImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Saves or removes a Content's thumbnail, its committed image, and the committed catalog CSV together (decision 0010).
 */
class SaveContentThumbnail
{
    public function __construct(private MediaAssetCatalogCsv $catalogCsv) {}

    /**
     * @throws RuntimeException When the image or the CSV cannot be written, or does not read back as saved.
     */
    public function handle(MediaAsset $content, UploadedFile $image): MediaAsset
    {
        // The row is re-read under the seed-file lock, so overlapping saves never derive filenames from a stale thumbnail.
        SeedFiles::exclusively(function () use ($content, $image): void {
            $content->refresh();
            $this->ensureContent($content);

            $previous = $content->thumbnail_file;
            $content->thumbnail_file = "{$content->vimeo_video_id}.".SeedImage::extension($image);
            // A same-named replacement must still update the asset's modification time.
            $content->updated_at = $content->freshTimestamp();

            SeedImage::save(
                $image,
                $this->catalogCsv->thumbnailPath($content->thumbnail_file),
                $previous === null ? null : $this->catalogCsv->thumbnailPath($previous),
                [$this->catalogCsv->path()],
                function () use ($content): void {
                    $content->save();
                    $this->catalogCsv->write();
                },
                fn () => $this->verify($content),
            );
        });

        return $content;
    }

    /**
     * @throws RuntimeException When the CSV cannot be written or does not read back as saved.
     */
    public function remove(MediaAsset $content): void
    {
        SeedFiles::exclusively(function () use ($content): void {
            $previous = $content->refresh()->thumbnail_file;

            if ($previous === null) {
                return;
            }

            SeedFiles::transaction([$this->catalogCsv->path()], function () use ($content): void {
                $content->update(['thumbnail_file' => null]);
                $this->catalogCsv->write();
                $this->verify($content);
            });

            File::delete($this->catalogCsv->thumbnailPath($previous));
        });
    }

    /**
     * A Vimeo sync or another catalog save can change the asset after the request was validated.
     *
     * @throws RuntimeException
     */
    private function ensureContent(MediaAsset $content): void
    {
        if ($content->kind !== MediaAssetKind::Content) {
            throw new RuntimeException("{$content->title} is no longer Content, so it cannot have a thumbnail.");
        }

        // Approved Content shows its assigned candidate, so a file saved here would never appear (decision 0011).
        if ($content->content_id !== null) {
            throw new RuntimeException("{$content->title} is now mapped to {$content->content_id->value}, so it uses its thumbnail candidates.");
        }
    }

    /**
     * @throws RuntimeException
     */
    private function verify(MediaAsset $content): void
    {
        $saved = $content->newQuery()->whereKey($content->getKey())->value('thumbnail_file');

        if ($saved !== $content->thumbnail_file) {
            throw new RuntimeException("The thumbnail for {$content->title} did not read back from the database as saved.");
        }

        $inFile = collect($this->catalogCsv->read())->firstWhere('vimeo_video_id', $content->vimeo_video_id);

        if (($inFile['thumbnail_file'] ?? null) !== $content->thumbnail_file) {
            throw new RuntimeException("The thumbnail for {$content->title} did not read back from ".MediaAssetCatalogCsv::FileName.' as saved.');
        }
    }
}
