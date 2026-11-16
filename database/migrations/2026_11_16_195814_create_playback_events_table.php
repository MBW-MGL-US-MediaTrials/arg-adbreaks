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
        Schema::create('playback_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('media_experience_id')->constrained()->cascadeOnDelete();
            $table->ulid('page_id');
            $table->unsignedInteger('sequence');
            $table->string('event', 60);
            $table->json('properties');
            $table->timestamps();
            $table->unique(['media_experience_id', 'page_id', 'sequence'], 'playback_event_sequence');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('playback_events');
    }
};
