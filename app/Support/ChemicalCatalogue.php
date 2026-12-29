<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The chemical names each treatment program's picker offers.
 *
 * These were 376 names in three `const` arrays until 29 Dec 2026, read
 * straight into the pickers. That broke the build rule the user set on
 * 10 Dec 2026 — a dropdown's options come from an endpoint, never a literal
 * array in a component — so the names now live in `chemical_catalogue`, one
 * row per (name, program), and the `SEEDED` list below is the verbatim
 * production copy kept ONLY so the table can be rebuilt from nothing
 * (`CatalogueSeed::run()`). Nothing reads `SEEDED` at request time.
 *
 * The lists overlap but are not the same: OCWS offers 211 names, BWS 123,
 * RO 48. CCWS offers exactly what OCWS does — production writes
 * `CCWS:[...A]` — so `for('CCWS')` returns the same rows rather than a copy
 * that drifts.
 *
 * Spelling and casing are the app's own (KURIZET vs KURITA) — a name is an
 * identifier a report is matched against, not prose.
 */
class ChemicalCatalogue
{
    /** Programs in the order the pickers and this class have always used. */
    public const PROGRAMS = ['OCWS', 'CCWS', 'BWS', 'RO'];

    /** program => names, memoised per request. */
    private static array $memo = [];

    /** Forget the memo — the seeder calls this after writing. */
    public static function flush(): void
    {
        self::$memo = [];
    }

    /**
     * The names one program's picker offers, in the order production prints.
     *
     * Answers an empty list when the table is missing, the same way
     * `Reference::rows()` does: a fresh checkout can render a page before
     * `migrate` has run, and an invented list would put names in front of the
     * engineer that no row was ever seeded from.
     *
     * @return list<string>
     */
    public static function for(string $program): array
    {
        if (array_key_exists($program, self::$memo)) {
            return self::$memo[$program];
        }

        /* production files the same list under both codes — the table carries
           the rows twice rather than an alias column, so this is a plain read */
        if (! in_array($program, self::PROGRAMS, true)
            || ! Schema::hasTable('chemical_catalogue')) {
            return self::$memo[$program] = [];
        }

        return self::$memo[$program] = DB::table('chemical_catalogue')
            ->where('program', $program)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($n) => (string) $n)
            ->all();
    }

    /**
     * Every name once, in program order — for a list that is not scoped.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_values(array_unique(array_merge(
            self::for('OCWS'), self::for('BWS'), self::for('RO')
        )));
    }

    /**
     * The dialogs' four yes/no lists, over names the API/DB actually holds.
     *
     * NAMES always come from the caller (`$names`, out of
     * `chemical_inventories`); this adds the PROGRAM each one is filed under.
     * A name the catalogue does not carry still goes in the program that is
     * real — something dosing it — because refusing to show it would make the
     * record uneditable. A name filed under several programs stays in all of
     * them, because that is what the reader is choosing between.
     *
     * ORDER IS THE CATALOGUE'S, not the database's: walking the catalogue and
     * asking the database whether it still holds each name keeps both the
     * order the picker was designed with and the rule that no row is offered
     * that the database does not have. A name outside the catalogue has no
     * place in that order, so it follows at the end in the caller's order.
     *
     * @param  list<string>  $names
     * @return array<string, list<string>>
     */
    public static function byProgram(array $names): array
    {
        $held = array_flip($names);
        $known = array_flip(self::all());
        $out = [];

        foreach (self::PROGRAMS as $program) {
            $list = [];
            foreach (self::for($program) as $name) {
                if (isset($held[$name])) {
                    $list[] = $name;
                }
            }
            foreach ($names as $name) {
                if (! isset($known[$name])) {
                    $list[] = $name;
                }
            }
            $out[$program] = array_values(array_unique($list));
        }

        return $out;
    }

    /**
     * Which pickers offer this name, in program order.
     *
     * Read off the table, not the constant: a name retired from one program
     * must stop being listed for it on the row that names the others.
     *
     * @return list<string>
     */
    public static function programsOf(string $name): array
    {
        $out = [];
        foreach (self::PROGRAMS as $program) {
            if (in_array($name, self::for($program), true)) {
                $out[] = $program;
            }
        }

        return $out;
    }

    /* ==================================================================
       The seed. NOT read at request time — `CatalogueSeed::run()` writes
       these into `chemical_catalogue`. Kept verbatim from the production
       bundle so the table can be rebuilt from nothing.
       ================================================================== */

    public const SEEDED = [
        'OCWS' => self::OCWS_SEED,
        'CCWS' => self::OCWS_SEED,
        'BWS' => self::BWS_SEED,
        'RO' => self::RO_SEED,
    ];

    private const OCWS_SEED = [
        'KURIZET S-112',
        'KURIZET S-113',
        'KURIZET S-117 S (CAN)',
        'KURIZET S-117S (CONTAINER)',
        'KURIZET S-206',
        'KURITA S-206',
        'KURIZET S-228',
        'KURITA S-206 (CONTAINER)',
        'KURITA S-206* (CONTAINER)',
        'KURITA S-206*',
        'KURITA S-2061 H (CONTAINER)',
        'KURILEX L-302',
        'KURIZET S-336',
        'POLYCRIN T-212L',
        'KURITA P-3700 ( DRUM )',
        'KURITA P-3700',
        'KURITA P-3700 ( CONTAINER)',
        'KURITA P-4200',
        'KURITA S-4000',
        'KURITA S-4000 H',
        'KURITA S-4000 P',
        'KURITA S-6000',
        'KURITA S-6000 ( DRUM )',
        'KURITA S-1000',
        'KURITA S-1030 IKJ',
        'KURITA S-7117 (DRUM)',
        'KURIZET S-7117',
        'KURITA S-1039',
        'KURITA S-3200 ( CONTAINER )',
        'KURITA S-3200 ( 200 KGS / DRUM )',
        'KURITA S-3400',
        'KURITA S-3400 (CONTAINER)',
        'KURITA S-3400 I (CONTAINER)',
        'KURIZET S-6100',
        'KURIZET S-6100 (CONTAINER)',
        'KURIZET S-6100 A',
        'KURITA S-6100',
        'KURITA S-7650',
        'KURITA S-6500',
        'KURITA S-7659',
        'KURITA S-7130',
        'KURITA S-7620',
        'KURIZET T-225S',
        'KURITA T-229',
        'KURITA T-2800',
        'KURITA T-2800 (CONTAINER)',
        'KURIZET T-225',
        'KURIZET T-235P',
        'POLYCRIN T-235L (CONTAINER)',
        'KURITA S-7618',
        'KURITA S-7616 (CAN)',
        'KURITA S-7616 (CONTAINER)',
        'KURITA S-7618 ( CONTAINER )',
        'KURITA ST-1601',
        'KURITA ST-1601 (CONTAINER)',
        'KURITA ST-1601 A',
        'KURITA S-7130* (CAN)',
        'KURITA S-7130* (CONTAINER)',
        'KURITA ST-1601 S (CONTAINER)',
        'KURITA ST-1601 S',
        'KURITA ST-1601 L (DRUM)',
        'KURITA ST-1601 P',
        'KURITA ST-8601 (CAN)',
        'KURITA S-6520 T',
        'KURITA ST-1620',
        'KURITA ST-8690',
        'KURIZET S-180',
        'KURIZET S-180 J',
        'KURITA S-1805',
        'KURIZET S-190',
        'KURITA T-6700',
        'KURITA T-7680 (CAN)',
        'KURITA T-7680 (CONTAINER)',
        'KURITA T-7681',
        'KURITA T-7685',
        'KURITA S-7800',
        'KURITA S-7805 OS',
        'KURITA ST-8154',
        'KURITA T-7690',
        'KURITA SP-951',
        'KURITA SP-981',
        'KURITA SP-981 A (DRUM)',
        'KURITA SP-981 A (CAN)',
        'KURITA SP-981 DC (DRUM)',
        'POLYCRIN A-401',
        'POLYCRIN R-213',
        'KURITA F-4490',
        'KURITA F-2000',
        'POLYCRIN A-491',
        'POLYCRIN A-491 S',
        'POLYCRIN A-496',
        'KURITA F-4900',
        'KURITA F-4905 (CONTAINER)',
        'POLYCRIN A-499',
        'POLYCRIN A-496S',
        'KURITA F-5490',
        'KURITA F-4600',
        'POLYCRIN A-511',
        'KURITA F-5100 (JC)',
        'KURITA F-5100 (CONTAINER)',
        'KURITA F-5100 A',
        'KURITA F-5100 P (JC)',
        'KURITA F-5100 P (CONTAINER)',
        'KURITA F-5100 KO',
        'KURITA F-5710 (JC)',
        'KURITA F-5710 (CONTAINER)',
        'KURITA F-5110',
        'KURITA F-5171 A',
        'KURITA F-5100HN',
        'KURITA F-5200',
        'KURITA F-7425',
        'KURILEX L-109',
        'KURILEX L-111',
        'KURILEX L-111 HN',
        'KURILEX L-111 P',
        'KURITA VC-1110',
        'KURILEX MP-803 (CONTAINER)',
        'KURILEX MP-803 (DRUM)',
        'TOWERCLEAN S-512',
        'TOWERCLEAN NT-673',
        'TOWERCLEAN NT-63',
        'TOWERCLEAN NT-63 A',
        'TOWERCLEAN NT-63 (CONTAINER)',
        'TOWERCLEAN NT-63 (DRUM)',
        'TOWERCLEAN NT-63 IKJ',
        'TOWERCLEAN NT-72 (CAN)',
        'TOWERCLEAN NT-72 (CONTAINER)',
        'TOWERCLEAN NT-72 L (CONTAINER)',
        'TOWERCLEAN NT-72 A (DRUM)',
        'TOWERCLEAN NT-72 P',
        'TOWERCLEAN NT-722',
        'TOWERCLEAN NT-630 (CONTAINER)',
        'TOWERCLEAN NT-2763',
        'KURITA NT-81 (CAN)',
        'KURITA NT-81 (CONTAINER)',
        'KURITA DO-4100',
        'TOWERCLEAN NT-81',
        'TOWERCLEAN NT-81 (DRUM)',
        'TOWERCLEAN NT-81 (CONTAINER)',
        'TOWERCLEAN NT-773',
        'TOWERCLEAN S-570',
        'TOWERCLEAN LE-510',
        'TOWERCLEAN LE-520',
        'TOWERCLEAN R NT-412',
        'TOWERCLEAN CS/T',
        'KURITA LE-510',
        'KURITA LE-520',
        'KURITA LE-5100 P',
        'KURITA LE-5100',
        'KURITA LE-577',
        'KURITA S-6300',
        'KURITA S-6399',
        'KURITA SC-7640',
        'KURITA SC-7660',
        'KURITA S-6262',
        'KURITA B-4990',
        'KURITA S-6610',
        'KURITA F-5229',
        'KURITA F-5229 P',
        'KURITA F-5229 S',
        'KURILEX B-210',
        'KURITA F-5220',
        'KURITA SC-7130',
        'KURITA SP-991',
        'KURITA TC-7680',
        'KURITA NT-7434',
        'KURITA S-8860 NP*',
        'POLYCRIN A-421',
        'KURITA PA-6300',
        'KURITA WIC-3000',
        'KURITA F-5000 A',
        'KURITA F-4271',
        'KURITA F-4721',
        'KURITA F-7272',
        'KURITA T-7800',
        'KURITA T-7800 ( DRUM )',
        'KURITA T-7800 (CONTAINER)',
        'POLYCRIN A-412',
        'POLYCRIN A-412 A',
        'POLYCRIN A-412 P',
        'KURITA F-4725',
        'KURITA F-3000',
        'KURITA T-8811',
        'KURITA T-8800',
        'KURITA T-8800 A',
        'KURITA F-4635',
        'KURITA PJ-4809',
        'KURITA B-2050',
        'KURIZET S-204',
        'KURITA S-209',
        'KURIZET S-204S',
        'KURILEX L-104',
        'KURILEX L-107',
        'KURILEX L-107S',
        'KURITA S-4500',
        'KURITA F-4130 ( 50 KGS / DRUM )',
        'KURITA F-4130 S ( 50 KGS / DRUM )',
        'KURITA F-4130 S ( 20 KGS / BOX )',
        'KURITA F-4131',
        'POLYCRIN A-411C',
        'POLYCRIN A-411 (BOX)',
        'POLYCRIN A-411 (DRUM)',
        'POLYCRIN A-411S (20 KGS/BOX)',
        'KURITA F-4130 ( 20 KGS / BOX )',
        'KURITA F-4130 (15 KGS / BOX )',
        'NaOH-48%',
        'NaOCl-10%Cl2',
        'Na2CO3-20%',
        'CaCl2-38%',
        'KURIVERTER IK-110',
        'KURIVERTER BP-201',
    ];

    private const BWS_SEED = [
        'NaOH-48%',
        'KURITA H-122 K',
        'KURITA H-122 C',
        'KURITA H-127 C',
        'KURITA H-122K-RE',
        'KURITA AZ-1010',
        'KURITA AX-404E',
        'KURITA AX-730P',
        'KURITA AX-734P',
        'KURITA AX-734P IKJ',
        'DICLEAN B-355 T',
        'KURITA AX-115C',
        'DREEM POLYMER',
        'KURITA AX-421 E',
        'KALGEN 352 C',
        'KURITA B-352',
        'HIKALGEN 361',
        'HIKALGEN 363',
        'HIKALGEN 364',
        'OXYNON H-101',
        'KURITA H-1010',
        'OXYNON H-102',
        'OXYNON H-104',
        'KURITA H-1400',
        'OXYNON H-105',
        'OXYNON H-108',
        'OXYNON H-109',
        'KURITA H-1090',
        'OXYNON H-171',
        'OXYNON A-701',
        'OXYNON H-104 S',
        'DICLEAN F-601',
        'DICLEAN F-601 (CONTAINER)',
        'DICLEAN FA-641',
        'KURITA H-6060',
        'OXYNON H-6060',
        'KURITA H-6070',
        'KURITA B H-371',
        'OXYNON M-201',
        'OXYNON M-201 S',
        'OXYNON M-207',
        'OXYNON M-271 A',
        'OXYNON M-301',
        'OXYNON M-301 C',
        'OXYNON M-601',
        'OXYNON M-601 L',
        'OXYNON M-603',
        'OXYNON M-603 B',
        'OXYNON 901 TC',
        'OXYNON M-757',
        'OXYNON M-757 (CONTAINER)',
        'KURITA M-357',
        'DICLEAN C-207',
        'DICLEAN C-203',
        'DICLEAN BH-327',
        'KURINPOWER 302',
        'KURINPOWER 303',
        'KURINPOWER 303 S',
        'KURINPOWER 311',
        'KURINPOWER 331',
        'KURINPOWER 502',
        'KURINPOWER 509',
        'KURINPOWER 533',
        'MINICLEAN A-101',
        'MINICLEAN H-306',
        'KURINPOWER 901',
        'DICLEAN B-901',
        'KURINPOWER 932',
        'KURINPOWER 951',
        'CLEANSCALE I-131',
        'KURITHERM 4440',
        'KURITHERM 4441',
        'KURITA H-1221',
        'KURITA AX-1000',
        'KURITA AX-1000 IKJ',
        'OXYNON M-801',
        'OXYNON M-801 RE',
        'OXYNON M-803 OS',
        'OXYNON M-908 (CAN)',
        'OXYNON M-908 (DRUM)',
        'DICLEAN B-801',
        'DICLEAN B-802',
        'OXYNON I-315',
        'KURITA CE-217 V',
        'KURITA CE-217*',
        'KURITA CE-0430 FB',
        'KURITA CE-0430 FB*',
        'KURITA CE-210 V',
        'KURITA CE-211 V',
        'KURITA CE-810',
        'KURITA CE-811 G',
        'KURITA CE-900 G',
        'KURITA DW',
        'KURITA DW-3004',
        'KURITA DW-5108',
        'KURITA DROPWISE CE-851',
        'KALGEN 351',
        'KALGEN 351 C',
        'KALGEN 358',
        'KALGEN 358 SL',
        'KALGEN 359',
        'KALGEN 359 RE',
        'ALCON 143',
        'ALCON 146',
        'ALCON 146 S',
        'DICLEAN B-564',
        'ALCON 147',
        'DICLEAN B-561',
        'DICLEAN B-561 N',
        'DICLEAN B-566',
        'KALGEN 456',
        'OXYNON S-554',
        'DICLEAN F-504',
        'KURITA H-504',
        'KURITA AP-3221',
        'KURITA GL-0851',
        'KURITA GL-0901',
        'ALCON 132',
        'KALGEN 121',
        'KALGEN 314',
        'KALGEN 312',
        'KURITA C-1610',
        'ALCON 131',
    ];

    private const RO_SEED = [
        'NaOH-48%',
        'Na2CO3-20%',
        'NaOCl-10%Cl2',
        'H2SO4-98%',
        'H2SO4-60%',
        'KURIVERTER AC-427',
        'KURITA KV C-460',
        'ROQUEST 3000',
        'KURIVERTER EC-503',
        'KURIFLOAT CA L-40',
        'KURIFLOAT CA L-50',
        'KURIFLOAT SBL',
        'KURIFLOAT SBL (CONTAINER)',
        'KURIFLOAT SBL-38 (CONTAINER)',
        'KURIFLOAT SBL-38 (DRUM)',
        'KURIVERTER IK-110 (CONTAINER)',
        'KURIVERTER IK-110',
        'KURIVERTER IK-110 P',
        'KURIVERTER IK-220',
        'KURIVERTER IK-220 (DRUM)',
        'KURIVERTER IK-220 (CONTAINER)',
        'KURIVERTER IK-250',
        'KURIVERTER N-5005',
        'KURIVERTER N-5005 IKJ',
        'KURIVERTER N-195',
        'KURIFLOAT SW',
        'KURIVERTER N-300',
        'KURIVERTER N-300 RE',
        'KURIVERTER N-300 (CONTAINER)',
        'KURIFLOAT M-305',
        'KURIFLOAT MF-1000',
        'KURIDINE M-280',
        'KURITA KD P-280',
        'KURIDINE M-310',
        'KURIDINE M-301',
        'KURIDINE M-303',
        'KURIDINE M-401',
        'KURITA KV N-198',
        'KURITA KV EC-504',
        'AVISTA VT-4000 (CONTAINER)',
        'AVISTA VT-4000',
        'AVISTA VT-1600',
        'OSMOTECH 2691',
        'KURIVERTER NH-480',
        'KURIFLOAT MF-603',
        'KURIVERTER N-001',
        'KURIVERTER BP-201',
        'KURIVERTER BP-202',
    ];
}
