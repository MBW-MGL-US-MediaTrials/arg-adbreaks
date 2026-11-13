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
        Schema::create('test_cell_pod_creatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_cell_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('pod_position');
            $table->unsignedSmallInteger('sort_order');
            $table->foreignId('creative_id')->constrained('media_assets')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['test_cell_id', 'pod_position', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('test_cell_pod_creatives');
    }
};
