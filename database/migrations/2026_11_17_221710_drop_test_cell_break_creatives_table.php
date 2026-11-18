<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A test cell's breaks now play the Creative pods in its Creative pod lineup rather than Creatives listed per cell
 * (DEC-20261117T224401Z-pine-frame).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('test_cell_break_creatives');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('test_cell_break_creatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_cell_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('break_position');
            $table->unsignedSmallInteger('sort_order');
            $table->foreignId('creative_id')->constrained('media_assets')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['test_cell_id', 'break_position', 'sort_order']);
        });
    }
};
