<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The 47 water-quality parameter definitions, moved out of
 * `SystemConfig::waterMaster()`.
 *
 * NOT `water_quality_parameters` — the ERD already spends that name on the
 * readings a report stores (one row per sample: turbidity, pH, and so on).
 * This table is the catalogue those readings are named against, which is why
 * it is `_catalogue` and why it has no foreign key from anywhere.
 *
 * Same shape as the five reference tables: `raw` is the identifier verbatim —
 * spelled exactly as production does, oddities included (`mg CaCO3/I` with a
 * capital I, `Langelier Inder`, `Ratio P-Alkalinity/SiO2)` with an unclosed
 * parenthesis). Those are not typos to tidy: a saved reading matches its
 * parameter by the slug of `raw`, so correcting the spelling would orphan
 * every stored limit under that name.
 *
 * The slug itself is NOT a column. `SystemConfig::waterKey()` derives it from
 * `raw`, and a stored copy would be a second definition free to drift.
 *
 * Two rows are genuinely different parameters and must never be merged:
 * `Silica (mg SiO2/l)` lower-case L (161 rows in production) and
 * `Silica (mg SiO2/I)` capital I. Different slugs, so a system configured
 * under one keeps its limits only if both are offered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('water_quality_parameter_catalogue', function (Blueprint $table) {
            $table->id();
            $table->string('raw', 255)->unique();
            $table->string('label', 255);
            $table->string('unit', 40)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('water_quality_parameter_catalogue');
    }
};
