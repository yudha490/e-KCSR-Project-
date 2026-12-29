<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The chemical picker's list, moved out of a PHP constant and into a table.
 *
 * Build rule (user, 10 Dec 2026): every dropdown's options come from an
 * endpoint, never from a literal array in a component. `ChemicalCatalogue`
 * was the last list still breaking it — 376 names in three `const` arrays,
 * read straight into the pickers.
 *
 * `program` is part of the key because a name is filed PER PROGRAM, not
 * globally: `NaOH-48%` is offered under four pickers, `KURITA S-206` under
 * two. Storing one row per name with a JSON `programs` column would make
 * "which picker offers this" a client-side filter; one row per (name,
 * program) keeps it a `where`.
 *
 * `sort_order` is the index in the source list, so the picker reads in the
 * order production prints and a re-seed cannot reshuffle it.
 *
 * NOT a foreign key anywhere. Production stores `chemical_name` as a plain
 * varchar on `chemical_inventories`, so a retired name stays readable on the
 * rows that already carry it — that is what `is_active` is for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chemical_catalogue', function (Blueprint $table) {
            $table->id();
            $table->string('program', 10);
            $table->string('name', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            /* one row per name per picker */
            $table->unique(['program', 'name']);
            $table->index(['program', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chemical_catalogue');
    }
};
