<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The four rows the Systems grid shows that had no column to land in.
 *
 * `system_operational_conditions` was shaped from the ERD, and the ERD lists
 * what the production *settings* screens store — the report grid records a
 * slightly different set (`mockup/new-report.html:2499`, `REPORT_OPS`). Three
 * of these are calculated rows the printed report must still carry a value for,
 * and `windage_loss` is read back from an approved report, so none of them can
 * live only in the browser.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_operational_conditions', function (Blueprint $table) {
            $table->string('cycle_of_concentration', 50)->nullable()->after('supply_cw_temperature');
            $table->double('windage_loss')->nullable()->after('holding_water_volume');
            $table->double('est_mu_water_rate')->nullable()->after('windage_loss');
            $table->double('leakage_rate')->nullable()->after('estimated_total_blowdown');
        });
    }

    public function down(): void
    {
        Schema::table('system_operational_conditions', function (Blueprint $table) {
            $table->dropColumn(['cycle_of_concentration', 'windage_loss', 'est_mu_water_rate', 'leakage_rate']);
        });
    }
};
