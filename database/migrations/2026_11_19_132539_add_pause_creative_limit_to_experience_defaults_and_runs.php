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
                $table->unsignedSmallInteger('pause_creative_limit')->default(1);
            });
        }

        Schema::table('media_experiences', function (Blueprint $table) {
            $table->unsignedSmallInteger('pause_creatives_shown')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('media_experiences', function (Blueprint $table) {
            $table->dropColumn('pause_creatives_shown');
        });

        foreach (['experience_defaults', 'media_experiences'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('pause_creative_limit');
            });
        }
    }
};
