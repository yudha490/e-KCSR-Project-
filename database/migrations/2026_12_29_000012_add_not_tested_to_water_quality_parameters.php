<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which parameters this visit did NOT test.
 *
 * "Not tested" is not the same as "recorded blank": a parameter the engineer
 * unticked is deliberately left out of the report and the validator skips it,
 * while a blank reading is an omission someone has to fill. A nullable reading
 * could carry neither meaning, so the choice is stored beside it.
 *
 * JSON, not a table: the list is per report system, read as a whole, never
 * queried by member.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('water_quality_parameters', function (Blueprint $table) {
            $table->json('not_tested')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('water_quality_parameters', function (Blueprint $table) {
            $table->dropColumn('not_tested');
        });
    }
};
