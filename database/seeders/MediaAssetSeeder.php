<?php

namespace Database\Seeders;

use App\Actions\SyncVimeoCatalog;
use Illuminate\Database\Seeder;

class MediaAssetSeeder extends Seeder
{
    public function run(SyncVimeoCatalog $syncVimeoCatalog): void
    {
        $syncVimeoCatalog();
    }
}
