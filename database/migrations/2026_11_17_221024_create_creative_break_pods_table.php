<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pods are assigned to a Content's break position rather than a break row, because every break save renumbers and recreates the breaks.
     */
    public function up(): void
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

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('creative_break_pods');
    }
};
