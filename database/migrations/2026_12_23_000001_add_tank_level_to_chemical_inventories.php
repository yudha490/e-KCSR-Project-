<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The tank level a stock figure is measured against. The live database carries
 * `tank_level` on the inventory row (see `database backup eskcr/ekcsr_struktur.sql`),
 * and without it `current_stock` cannot be read back: the live app stores
 * stock = warehouse stock + (tank% / 100) × tank capacity, so a number with no
 * level beside it looks like a typing error. Nullable — a row nobody reported
 * yet has no level, and 0% would claim an empty tank.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chemical_inventories', function (Blueprint $table) {
            $table->decimal('tank_level', 5, 2)->nullable()->after('strength');
        });
    }

    public function down(): void
    {
        Schema::table('chemical_inventories', function (Blueprint $table) {
            $table->dropColumn('tank_level');
        });
    }
};
