<?php

namespace Database\Seeders;

use App\Models\ContentThumbnail;
use App\Support\ContentThumbnailCsv;
use App\Support\SeedFiles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Makes the Content thumbnail candidates match the committed CSV (decisions 0006 and 0011). Never calls Vimeo.
 */
class ContentThumbnailSeeder extends Seeder
{
    public function run(ContentThumbnailCsv $thumbnailCsv): void
    {
        if (! is_file($thumbnailCsv->path())) {
            $this->command?->warn('No '.ContentThumbnailCsv::FileName.' found; Content thumbnails were left unchanged.');

            return;
        }

        $restored = SeedFiles::exclusively(function () use ($thumbnailCsv): int {
            $rows = $thumbnailCsv->read();

            DB::transaction(function () use ($rows): void {
                ContentThumbnail::query()->delete();

                foreach ($rows as $row) {
                    ContentThumbnail::query()->create([
                        'content_id' => $row['content_id'],
                        'file' => $row['file'],
                        'source_url' => $row['source_url'],
                        'is_assigned' => $row['is_assigned'],
                    ]);
                }
            });

            return count($rows);
        });

        $this->command?->info('Restored '.$restored.' Content thumbnails from '.ContentThumbnailCsv::FileName.'.');
    }
}
