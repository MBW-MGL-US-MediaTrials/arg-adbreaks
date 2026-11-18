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
        foreach (['experience_defaults', 'media_experiences'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('skip')->default(true);
                $table->unsignedSmallInteger('skip_after')->default(1);
                $table->double('pause_delay')->default(3);
                $table->boolean('prompt')->default(true);
                $table->double('prompt_at')->default(10);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['experience_defaults', 'media_experiences'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['skip', 'skip_after', 'pause_delay', 'prompt', 'prompt_at']);
            });
        }
    }
};
