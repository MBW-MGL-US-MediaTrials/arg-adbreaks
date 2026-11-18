<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pods are placed by break number, not by a Content's break row, so one lineup serves every Content.
     */
    public function up(): void
    {
        Schema::create('creative_pod_lineup_pods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creative_pod_lineup_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('break_position');
            $table->unsignedSmallInteger('sort_order');
            $table->foreignId('creative_pod_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['creative_pod_lineup_id', 'break_position', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('creative_pod_lineup_pods');
    }
};
