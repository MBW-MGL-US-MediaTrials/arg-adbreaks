<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A marked time in a Content is a Creative break; "Creative pod" now names a reusable sequence of Creatives.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::rename('creative_pods', 'creative_breaks');
        Schema::rename('test_cell_pod_creatives', 'test_cell_break_creatives');

        Schema::table('test_cell_break_creatives', function (Blueprint $table) {
            $table->renameColumn('pod_position', 'break_position');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('test_cell_break_creatives', function (Blueprint $table) {
            $table->renameColumn('break_position', 'pod_position');
        });

        Schema::rename('test_cell_break_creatives', 'test_cell_pod_creatives');
        Schema::rename('creative_breaks', 'creative_pods');
    }
};
