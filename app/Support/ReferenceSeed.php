<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The five migration seeders below, in one place, so a fresh checkout and a
 * test both fill the catalogues from the same list.
 *
 * These are the values the app carried as PHP constants until 27 Dec 2026 —
 * which were themselves read off production (`ekcsr_full_data.sql` stores
 * `outright` / `contract`; the form's own list is `Outright` / `Contract`).
 * Nothing here is invented: the industry names are the eighteen the live form
 * prints, the four program codes are the ones every record is keyed by.
 *
 * `sort_order` is the index in the source array, so the picker reads in the
 * same order it always did.
 */
class ReferenceSeed
{
    public const SECTIONS = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

    public const BUSINESS_TYPES = ['Outright', 'Contract'];

    public const INDUSTRIES = [
        'Textile', 'Petrochemical', 'Steel', 'Chemical', 'F&B',
        'Wood', 'FMCG', 'Pulp & Paper', 'Corrugator', 'Fertilizer',
        'Gas', 'Oil & Gas', 'Power Plant', 'Buildings', 'Mining',
        'Automotive', 'Electronic', 'Other',
    ];

    public const UNITS = ['kg', 'liter', 'm3', 'pcs'];

    public const PROGRAMS = [
        'OCWS' => 'Open Cooling Water System',
        'CCWS' => 'Closed Cooling Water System',
        'BWS' => 'Boiler Water System',
        'RO' => 'Reverse Osmosis',
    ];

    /** Write all five catalogues. Idempotent: re-running refreshes the order. */
    public static function run(): void
    {
        foreach (self::TABLES as $catalogue => $rows) {
            self::write(Reference::TABLES[$catalogue], $rows);
        }

        Reference::flush();
    }

    private const TABLES = [
        'sections' => self::SECTIONS,
        'business_types' => self::BUSINESS_TYPES,
        'industries' => self::INDUSTRIES,
        'units' => self::UNITS,
        'programs' => self::PROGRAMS,
    ];

    private static function write(string $table, array $rows): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $order = 0;
        foreach ($rows as $value => $label) {
            /* `PROGRAMS` is value => label; the other four are a plain list
               whose value and label are the same word. */
            $isMap = ! is_int($value);
            DB::table($table)->updateOrInsert(
                ['value' => $isMap ? $value : $label],
                [
                    'label' => $isMap ? $label : null,
                    'sort_order' => $order++,
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }
}
