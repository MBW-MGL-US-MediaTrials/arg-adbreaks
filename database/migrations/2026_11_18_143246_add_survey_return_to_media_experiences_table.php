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
        Schema::table('media_experiences', function (Blueprint $table) {
            $table->dropIndex(['survey_id', 'id']);
        });

        Schema::table('media_experiences', function (Blueprint $table) {
            $table->renameColumn('survey_id', 'respondent_id');
        });

        Schema::table('media_experiences', function (Blueprint $table) {
            $table->index(['respondent_id', 'id']);
            $table->text('state')->nullable()->after('test_cell_key');
            $table->timestamp('returned_at')->nullable()->after('completed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('media_experiences', function (Blueprint $table) {
            $table->dropIndex(['respondent_id', 'id']);
            $table->dropColumn(['state', 'returned_at']);
        });

        Schema::table('media_experiences', function (Blueprint $table) {
            $table->renameColumn('respondent_id', 'survey_id');
        });

        Schema::table('media_experiences', function (Blueprint $table) {
            $table->index(['survey_id', 'id']);
        });
    }
};
