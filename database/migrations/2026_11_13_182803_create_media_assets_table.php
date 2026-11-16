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
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vimeo_video_id')->unique();
            $table->string('kind', 20);
            $table->string('title');
            $table->string('vimeo_name');
            $table->string('vimeo_folder_path');
            $table->decimal('duration_seconds', 12, 3)->nullable();
            $table->string('vimeo_status', 50);
            $table->timestamp('vimeo_modified_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_missing_from_vimeo')->default(false);
            $table->timestamps();

            $table->index(['kind', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
