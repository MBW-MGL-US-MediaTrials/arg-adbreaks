<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nullable so existing test cells migrate; the test cell editor and its seed file require a lineup, and playback reports a cell without one.
     */
    public function up(): void
    {
        Schema::table('test_cells', function (Blueprint $table) {
            $table->foreignId('creative_pod_lineup_id')->nullable()->after('pause_creative_id')->constrained()->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('test_cells', function (Blueprint $table) {
            $table->dropConstrainedForeignId('creative_pod_lineup_id');
        });
    }
};
