<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('media_experiences')
            ->where('pause_creative_appeared', true)
            ->where('pause_creatives_shown', 0)
            ->update(['pause_creatives_shown' => 1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // A backfilled appearance cannot be distinguished from a later reservation.
    }
};
