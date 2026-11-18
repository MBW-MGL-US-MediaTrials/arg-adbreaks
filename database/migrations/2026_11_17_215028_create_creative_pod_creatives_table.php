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
        Schema::create('creative_pod_creatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creative_pod_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->foreignId('creative_id')->constrained('media_assets')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['creative_pod_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('creative_pod_creatives');
    }
};
