<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A test cell's Creative pod lineup now places pods by break number for every Content, so pods are no longer assigned per Content
 * (DEC-20261117T224401Z-pine-frame).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('creative_break_pods');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('creative_break_pods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_asset_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('break_position');
            $table->unsignedSmallInteger('sort_order');
            $table->foreignId('creative_pod_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['media_asset_id', 'break_position', 'sort_order']);
        });
    }
};
