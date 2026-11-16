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
        Schema::table('pause_creatives', function (Blueprint $table) {
            $table->string('fill_color', 7)->default('#000000')->after('image_file');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pause_creatives', function (Blueprint $table) {
            $table->dropColumn('fill_color');
        });
    }
};
