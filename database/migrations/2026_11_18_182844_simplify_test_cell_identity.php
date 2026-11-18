<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('test_cells', function (Blueprint $table) {
            $table->renameColumn('key', 'test_cell_id');
            $table->dropColumn('label');
        });

        Schema::table('test_cells', function (Blueprint $table) {
            $table->string('test_cell_id', 100)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('test_cells', function (Blueprint $table) {
            $table->string('test_cell_id', 32)->change();
        });

        Schema::table('test_cells', function (Blueprint $table) {
            $table->renameColumn('test_cell_id', 'key');
            $table->string('label')->default('');
        });

        DB::table('test_cells')->update(['label' => DB::raw(Schema::getConnection()->getQueryGrammar()->wrap('key'))]);
    }
};
