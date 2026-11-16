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
        Schema::create('media_experiences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('survey_id', 200);
            $table->string('list', 200)->nullable();
            $table->string('content_vimeo_id', 20);
            $table->string('test_cell_key', 100);
            $table->ulid('active_page_id')->nullable();
            $table->unsignedInteger('last_sequence')->default(0);
            $table->unsignedBigInteger('page_elapsed_ms')->default(0);
            $table->unsignedBigInteger('page_content_ms')->default(0);
            $table->unsignedBigInteger('page_pause_visible_ms')->default(0);
            $table->unsignedBigInteger('content_watched_ms')->default(0);
            $table->unsignedBigInteger('pause_creative_visible_ms')->default(0);
            $table->boolean('pause_creative_appeared')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['survey_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_experiences');
    }
};
