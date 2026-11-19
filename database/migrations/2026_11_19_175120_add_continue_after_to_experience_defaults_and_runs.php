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
                $table->unsignedSmallInteger('continue_after')->default(5);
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
                $table->dropColumn('continue_after');
            });
        }
    }
};
