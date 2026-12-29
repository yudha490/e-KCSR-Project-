<?php

namespace Database\Seeders;

use App\Models\Plant;
use App\Models\PlantSystem;
use Illuminate\Database\Seeder;

/**
 * One plant carrying ALL FIVE kinds of water system, so the ten-tab editor can
 * be exercised where it matters: a report that covers several systems at once.
 *
 * Every other seeded plant has one or two systems, which never showed what the
 * capsule row looks like when it has to wrap, or how `+ Add` behaves when there
 * is more than one system left to add.
 *
 * The systems are CLONED from the existing fixture rows, not written fresh:
 * `settings` (operating + water + KPI + chemical + monitoring units) is the
 * part that takes the longest to get right, and a second copy of it here would
 * drift the moment the master form changes.
 *
 * Idempotent — `firstOrCreate` per name, so running it twice adds nothing.
 *   php artisan db:seed --class=TrialPlantSeeder
 */
class TrialPlantSeeder extends Seeder
{
    /** name => [program, make_up, coc_benchmark, source system name]
     *
     *  A report carries ONE program (K-27), so five systems a report can
     *  actually show means five of the same program: three towers and two
     *  make-up streams is the case that makes the capsule row wrap and makes
     *  the reference band face more than one candidate. */
    private const WANTED = [
        'Cooling tower A'                    => ['OCWS', false, false, 'Cooling water — open recirculating'],
        'Cooling tower B'                    => ['OCWS', false, false, 'Cooling water — open recirculating'],
        'Cooling tower C'                    => ['OCWS', false, false, 'Cooling water — open recirculating'],
        'Make-up water — filtration'         => ['OCWS', true,  true,  'Make-up water'],
        'Make-up water — softener'           => ['OCWS', true,  false, 'Make-up water'],
        /* one of each remaining program, so the program picker still has all
           four to switch between */
        'Cooling water — closed loop'        => ['CCWS', false, false, 'Cooling water — closed loop'],
        'Boiler water'                       => ['BWS',  false, false, 'Boiler water'],
        'Reverse osmosis train 1'            => ['RO',   false, false, 'Reverse osmosis train 1'],
    ];

    public function run(): void
    {
        /* the plant the fixture leaves deliberately empty — "a plant with no
           system at all" was a data-quality state worth having, and it is
           exactly the plant a trial report should fill */
        $plant = Plant::query()->where('plant_name', 'Semarang Keramik Plant')->first();

        if ($plant === null) {
            $this->command?->error('Semarang Keramik Plant not found — run MasterDataSeeder first.');

            return;
        }

        foreach (self::WANTED as $name => [$program, $makeUp, $coc, $sourceName]) {
            $source = PlantSystem::query()
                ->where('name', $sourceName)
                ->where('system_type', $program)
                ->where('plant_id', '!=', $plant->id)
                ->first();

            $plant->systems()->firstOrCreate(
                ['name' => $name],
                [
                    'system_type' => $program,
                    'is_active' => true,
                    'is_make_up' => $makeUp,
                    'is_coc_benchmark' => $coc,
                    /* a copy, not the same array by reference: editing the
                       trial system must not rewrite the one it was cloned from */
                    'settings' => $source?->settings ?? [],
                    'monitoring_units' => $source?->monitoring_units ?? [],
                ]
            );

            $this->command?->info(sprintf('  %-38s %s%s', $name, $program, $source ? '' : '  (no source settings)'));
        }

        $this->command?->info($plant->systems()->count().' systems on '.$plant->plant_name.' (plant #'.$plant->id.')');
    }
}
