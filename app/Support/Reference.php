<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * The five dropdown catalogues, read from the database.
 *
 * Until 27 Dec 2026 these were PHP constants inside MasterController and
 * PlantSystem: `SECTIONS`, `BIZ_TYPES`, `INDUSTRIES`, `UNITS`, `TYPES`. The
 * build rule the user set on 10 Dec 2026 is that a dropdown's options come from
 * an endpoint, never from a literal array in a component — so the lists moved
 * into five tables:
 *
 *   sales_sections · business_types · industries · units · treatment_programs
 *
 * The shape is the same in all five: `value` is what a record stores, `label`
 * is what a reader sees (they differ only for treatment programs), `sort_order`
 * is the order the picker shows, and `is_active` is how a list retires an entry
 * WITHOUT breaking the records that already carry it. Nothing here deletes:
 * a retired value stays readable on the row it was saved into, it just stops
 * being offered.
 *
 * One request reads each list at most once (memoised per instance-of-call in
 * the static cache below), because a single page render asks for the same list
 * from the filter bar, the form and the validator.
 */
class Reference
{
    /** table => true once loaded, so a page asks the database one time each */
    private static array $memo = [];

    /** The five catalogues, by the name the rest of the app uses. */
    public const TABLES = [
        'sections' => 'sales_sections',
        'business_types' => 'business_types',
        'industries' => 'industries',
        'units' => 'units',
        'programs' => 'treatment_programs',
    ];

    /**
     * Every active row of one catalogue, in the order the picker shows it.
     *
     * @return array<int, array{value:string, label:string}>
     */
    public static function rows(string $catalogue): array
    {
        if (isset(self::$memo[$catalogue])) {
            return self::$memo[$catalogue];
        }

        $table = self::TABLES[$catalogue] ?? null;
        if ($table === null) {
            return self::$memo[$catalogue] = [];
        }

        /* A fresh checkout can render a page before `migrate` has run. Answering
           with an empty list would silently empty every dropdown on that page,
           so the guard is explicit: no table, no options, and the form says
           "not set" rather than pretending a value exists. */
        if (! Schema::hasTable($table)) {
            return self::$memo[$catalogue] = [];
        }

        return self::$memo[$catalogue] = DB::table($table)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('value')
            ->get(['value', 'label'])
            ->map(fn ($r) => [
                'value' => (string) $r->value,
                'label' => (string) ($r->label ?? $r->value),
            ])
            ->all();
    }

    /** Just the values, in picker order — what a `Rule::in()` wants. */
    public static function values(string $catalogue): array
    {
        return array_column(self::rows($catalogue), 'value');
    }

    /** value => label, what a `<select>` wants. */
    public static function options(string $catalogue): array
    {
        $out = [];
        foreach (self::rows($catalogue) as $row) {
            $out[$row['value']] = $row['label'];
        }

        return $out;
    }

    /** Forget the memo — used by tests and by the seeder after writing. */
    public static function flush(): void
    {
        self::$memo = [];
    }
}
