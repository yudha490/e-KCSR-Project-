<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The report's CoC reference — ONE stream this report divides every Cycle of
 * Concentration by (mockup `state.cocId`). It is the report's own choice, so
 * it lands on `reports`, not on the plant's `is_coc_benchmark` flag: picking a
 * different stream must not rewrite master data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('coc_reference_system_id')->nullable()
                ->constrained('plant_systems')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coc_reference_system_id');
        });
    }
};
