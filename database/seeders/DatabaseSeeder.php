<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            MediaAssetSeeder::class,
            ContentThumbnailSeeder::class,
            CreativeBreakSeeder::class,
        ]);

        DB::transaction(function (): void {
            $this->callWith(CreativePodSeeder::class, ['restoreLineups' => true]);
            $this->call([CreativePodLineupSeeder::class, TestCellSeeder::class]);
        });
    }
}
