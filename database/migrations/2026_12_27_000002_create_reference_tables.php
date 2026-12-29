<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The five lists that were PHP constants until now:
 * sales sections, business types, industries, units, treatment programs.
 *
 * They are NOT foreign keys from the records that use them. Production stores
 * these as plain `varchar` on `customers` / `chemical_inventories` and keeps
 * the list in the form, so a reference row here is that same rule moved into
 * the database — the stored value stays a word, and a record carrying a word
 * this table no longer lists is still readable (that is what the migrated
 * seed rows preserve).
 *
 * `value` is what a record stores; `label` is what a reader sees. They differ
 * only for treatment programs ("OCWS" / "Open Cooling Water System"), which is
 * why one shape serves all five.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_sections', function (Blueprint $table) {
            $table->id();
            $table->string('value', 20)->unique();
            $table->string('label')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('business_types', function (Blueprint $table) {
            $table->id();
            /* `varchar(255)` to match `customers.business_type`, which is what
               a value from here is copied into. */
            $table->string('value', 255)->unique();
            $table->string('label')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('industries', function (Blueprint $table) {
            $table->id();
            $table->string('value', 255)->unique();
            $table->string('label')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('value', 255)->unique();
            $table->string('label')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('treatment_programs', function (Blueprint $table) {
            $table->id();
            /* `OCWS` / `CCWS` / `BWS` / `RO`: the code is what every record and
               every settings block is keyed by, so it is the value. */
            $table->string('value', 20)->unique();
            $table->string('label');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treatment_programs');
        Schema::dropIfExists('units');
        Schema::dropIfExists('industries');
        Schema::dropIfExists('business_types');
        Schema::dropIfExists('sales_sections');
    }
};
