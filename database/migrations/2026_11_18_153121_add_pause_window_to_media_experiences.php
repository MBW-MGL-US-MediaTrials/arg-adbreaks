<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('media_experiences', function (Blueprint $table) {
            $table->unsignedSmallInteger('pause_creative_window_seconds')->default(600);
            $table->unsignedBigInteger('first_pause_creative_content_ms')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('media_experiences', function (Blueprint $table) {
            $table->dropColumn(['pause_creative_window_seconds', 'first_pause_creative_content_ms']);
        });
    }
};
