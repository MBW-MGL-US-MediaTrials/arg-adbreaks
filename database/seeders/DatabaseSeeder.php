<?php

namespace Database\Seeders;

use App\Actions\RefreshVimeoPlayback;
use App\Support\ExperienceDefaultsCsv;
use App\Support\MediaAssetCatalogCsv;
use App\Support\SurveyReturnSettingsCsv;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(ExperienceDefaultsCsv $defaults, MediaAssetCatalogCsv $catalog, RefreshVimeoPlayback $refresh, SurveyReturnSettingsCsv $surveyReturn): void
    {
        $this->call([
            AdminUserSeeder::class,
            MediaAssetSeeder::class,
            ContentThumbnailSeeder::class,
            CreativeBreakSeeder::class,
        ]);

        DB::transaction(function () use ($defaults, $surveyReturn): void {
            $this->callWith(CreativePodSeeder::class, ['restoreLineups' => true]);
            $this->call([CreativePodLineupSeeder::class, TestCellSeeder::class]);
            $defaults->restore();
            $surveyReturn->restore();
        });

        if (blank(config('services.vimeo.access_token'))) {
            $this->command?->warn('Skipped Vimeo playback refresh: VIMEO_ACCESS_TOKEN is not set.');

            return;
        }

        $count = $refresh(array_column($catalog->read(), 'vimeo_video_id'));
        $this->command?->info("Refreshed playback links for {$count} seeded Vimeo videos.");
    }
}
