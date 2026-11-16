<?php

namespace Database\Seeders;

use App\Models\MediaAsset;
use App\Support\MediaAssetCatalogCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Restores the approved catalog from the committed CSV (decision 0006). Never calls Vimeo.
 */
class MediaAssetSeeder extends Seeder
{
    public function run(MediaAssetCatalogCsv $catalogCsv): void
    {
        $rows = $catalogCsv->read();

        if ($rows === []) {
            $this->command?->warn('No catalog rows in '.MediaAssetCatalogCsv::FileName.'; run a catalog sync from /dev/catalog.');

            return;
        }

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                MediaAsset::query()->updateOrCreate(
                    ['vimeo_video_id' => $row['vimeo_video_id']],
                    $row,
                );
            }
        });

        $this->command?->info('Restored '.count($rows).' catalog rows from '.MediaAssetCatalogCsv::FileName.'.');
    }
}
