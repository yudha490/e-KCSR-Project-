<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The two catalogues that were PHP constants until 29 Dec 2026, written to
 * their tables in one place so a fresh checkout, a test and the live database
 * all fill from the same list.
 *
 * Nothing here is invented. `ChemicalCatalogue::SEEDED` and
 * `SystemConfig::waterMasterSeeded()` are the verbatim production lists that
 * used to BE the source; they moved here so the tables can be rebuilt from
 * nothing, and the readers (`Reference`, `ChemicalCatalogue::all()` and
 * friends, `SystemConfig::waterMaster()`) read the database.
 *
 * `Reference::flush()` and `ChemicalCatalogue::flush()` are called at the end:
 * the readers memoise per request, and a seeder that writes without flushing
 * leaves the caller holding the pre-seed answer.
 */
class CatalogueSeed
{
    public static function run(): void
    {
        self::chemicals();
        self::waterParameters();

        ChemicalCatalogue::flush();
        SystemConfig::flushWater();
    }

    private static function chemicals(): void
    {
        if (! Schema::hasTable('chemical_catalogue')) {
            return;
        }

        /* A NAME is filed per program, so NaOH-48% is four rows and KURITA
           S-206 is two. CCWS reads the same list as OCWS in production
           (`CCWS:[...A]`), so it is written as its own rows rather than left
           as an alias — the table has no way to point at another program. */
        foreach (['OCWS', 'CCWS', 'BWS', 'RO'] as $program) {
            $order = 0;
            foreach (self::uniqueIn(ChemicalCatalogue::SEEDED[$program] ?? []) as $name) {
                DB::table('chemical_catalogue')->updateOrInsert(
                    ['program' => $program, 'name' => $name],
                    ['sort_order' => $order++, 'is_active' => true,
                        'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }

    private static function waterParameters(): void
    {
        if (! Schema::hasTable('water_quality_parameter_catalogue')) {
            return;
        }

        $order = 0;
        foreach (SystemConfig::waterMasterSeeded() as $raw) {
            DB::table('water_quality_parameter_catalogue')->updateOrInsert(
                ['raw' => $raw],
                [
                    'label' => SystemConfig::waterName($raw),
                    'unit' => SystemConfig::waterUnit($raw) ?: null,
                    'sort_order' => $order++,
                    'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]
            );
        }
    }

    /** One row per name, first occurrence wins — the catalogue's own order. */
    private static function uniqueIn(array $names): array
    {
        return array_values(array_unique($names));
    }
}
