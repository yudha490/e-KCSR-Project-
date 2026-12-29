<?php

namespace Tests\Feature;

use App\Support\ReportOps;
use Tests\TestCase;

/**
 * The Systems grid's computed rows are printed twice: the server stores them
 * (`ReportOps::derived()`) and the browser repaints them as the engineer types
 * (`resources/js/grid-calc.js`). Two copies of a formula is a bug waiting to
 * happen, and the mockup's own copy (`new-report.html` `DERIVED`) is a third.
 *
 * This test is the guard: it runs the browser's file through Node on a fixture
 * and compares every number to the server's rule. Change one side alone and this
 * goes red — which is the whole point, so nobody has to trust a comment.
 */
class GridCalcParityTest extends TestCase
{
    /** One fixture, chosen so every branch is exercised. */
    private const FIXTURE = [
        'circulationRate' => 4000,
        'returnTemp' => 36.5,
        'supplyTemp' => 28.25,
        'cocStored' => 3,
        'ownEc' => 2400, 'ownSi' => 30, 'ownCa' => 175,
        'benchEc' => 800, 'benchSi' => 10, 'benchCa' => 60,
        'program' => 'OCWS',
        'feedRate' => null, 'steamRate' => null,
        'permeateFlow' => null, 'roFeed' => null,
        'condensatePct' => 0,
        'cipDate' => null, 'gadjetDate' => null,
    ];

    /** The keys both sides must agree on. A key one side does not produce is a
     *  drift in itself, so the check is "same set, same numbers". */
    private const KEYS = [
        'cycle_of_concentration', 'estimated_evaporation_loss', 'estimated_total_blowdown',
        'est_mu_water_rate', 'windage_loss', 'leakage_rate', 'condensate_recovery',
        'recovery_rate', 'operation_journey',
    ];

    public function test_the_browser_and_the_server_compute_the_same_numbers(): void
    {
        $js = $this->runGridCalc(self::FIXTURE);
        $server = $this->serverCalc(self::FIXTURE);

        $this->assertSame(self::KEYS, array_keys($js), 'grid-calc.js changed its key set');

        foreach (self::KEYS as $k) {
            $this->assertSame(
                $this->shape($server[$k]),
                $this->shape($js[$k]),
                "`{$k}` disagrees: server {$this->show($server[$k])}, browser {$this->show($js[$k])}"
            );
        }
    }

    /** And a blank source is blank on both sides — never a zero, never a NaN. */
    public function test_a_missing_source_is_null_on_both_sides(): void
    {
        $empty = array_map(fn ($v) => is_numeric($v) ? null : $v, self::FIXTURE);
        $empty['program'] = 'OCWS';

        $js = $this->runGridCalc($empty);
        $server = $this->serverCalc($empty);

        foreach (self::KEYS as $k) {
            $this->assertNull($js[$k], "browser invented a value for `{$k}`");
            $this->assertNull($server[$k], "server invented a value for `{$k}`");
        }
    }

    /** A boiler divides feed by what it loses as steam on both sides. */
    public function test_the_boiler_branch_agrees(): void
    {
        $bws = self::FIXTURE + ['program' => 'BWS', 'feedRate' => 120, 'steamRate' => 100];

        $js = $this->runGridCalc($bws);
        $server = $this->serverCalc($bws);

        foreach (['cycle_of_concentration', 'estimated_total_blowdown'] as $k) {
            $this->assertSame($this->shape($server[$k]), $this->shape($js[$k]),
                "`{$k}` disagrees for BWS: server {$this->show($server[$k])}, browser {$this->show($js[$k])}");
        }
    }

    /** Server side: the same map `ReportController::save()` feeds `ReportOps`. */
    private function serverCalc(array $i): array
    {
        $readings = [
            'estimated_circulation_rate' => $i['circulationRate'],
            'return_cw_temperature' => $i['returnTemp'],
            'supply_cw_temperature' => $i['supplyTemp'],
            'cycle_of_concentration' => $i['cocStored'],
            'electrical_conductivity' => $i['ownEc'],
            'reactive_silica' => $i['ownSi'],
            'calcium_hardness' => $i['ownCa'],
            'boiler_feed_water_rate' => $i['feedRate'],
            'steam_rate' => $i['steamRate'],
            'permeate_flow_rate' => $i['permeateFlow'],
            'ro_feed_rate' => $i['roFeed'],
        ];
        $sys = [
            'program' => $i['program'],
            'percent_condensate_recovery' => $i['condensatePct'] ?: null,
            'coc_bench' => [
                'electrical_conductivity' => $i['benchEc'],
                'reactive_silica' => $i['benchSi'],
                'calcium_hardness' => $i['benchCa'],
            ],
        ];

        $out = [];
        foreach (self::KEYS as $k) {
            $out[$k] = ReportOps::derived($k, $readings, $sys);
        }

        return $out;
    }

    /** Run the browser's own file through Node and read its answer back.
     *
     *  A temp driver FILE, not `-e`: the module path and the JSON both contain
     *  quotes, spaces and backslashes, and passing them through a shell mangled
     *  every one of them (measured). The driver is deleted afterwards. */
    private function runGridCalc(array $input): array
    {
        return $this->runModule('gridCalc', $input);
    }

    private function runModule(string $fn, array $input): array
    {
        $module = 'file:///'.str_replace('\\', '/', base_path('resources/js/grid-calc.js'));
        $driver = "import { {$fn} } from " . json_encode($module) . ";\n"
            . "const out = {$fn}(" . json_encode($input) . ");\n"
            . "process.stdout.write(JSON.stringify(out));\n";

        $tmp = tempnam(sys_get_temp_dir(), 'gridcalc') . '.mjs';
        file_put_contents($tmp, $driver);

        $lines = [];
        exec('node ' . escapeshellarg($tmp) . ' 2>&1', $lines, $code);
        @unlink($tmp);
        $raw = implode("\n", $lines);

        $this->assertSame(0, $code, "node could not run grid-calc.js: {$raw}");
        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded, "grid-calc.js did not answer JSON: {$raw}");

        return $decoded;
    }

    /** Numbers compared at the precision the screen prints, so a 2-dp display
     *  difference is not a failure but a 0.1 change is. */
    private function shape(?float $v): ?float
    {
        return $v === null ? null : round($v, 6);
    }

    private function show(?float $v): string
    {
        return $v === null ? 'null' : (string) round($v, 6);
    }

    /** The Water tab's three computed rows are the same kind of duplicated
     *  rule as the grid's, and they too must answer identically on both sides:
     *  the screen repaints them per keystroke from `waterCalc()`, while the
     *  save stores what `ReportOps::derived()` says. */
    public function test_water_calc_matches_the_server(): void
    {
        $cases = [
            'all readings present' => [
                'ownEc' => 600, 'ownSi' => 50, 'ownCa' => 200,
                'benchEc' => 300, 'benchSi' => 25, 'benchCa' => 150,
                'alkalinity' => 120, 'ph' => 7.8, 'returnTemp' => 32,
            ],
            'no benchmark, so no CoC but the indices still answer' => [
                'ownEc' => 600, 'ownSi' => 50, 'ownCa' => 200,
                'benchEc' => null, 'benchSi' => null, 'benchCa' => null,
                'alkalinity' => 120, 'ph' => 7.8, 'returnTemp' => 32,
            ],
            'nothing typed' => [
                'ownEc' => null, 'ownSi' => null, 'ownCa' => null,
                'benchEc' => null, 'benchSi' => null, 'benchCa' => null,
                'alkalinity' => null, 'ph' => null, 'returnTemp' => null,
            ],
        ];

        foreach ($cases as $label => $c) {
            $browser = $this->runModule('waterCalc', $c);

            $readings = [
                'electrical_conductivity' => $c['ownEc'],
                'reactive_silica' => $c['ownSi'],
                'calcium_hardness' => $c['ownCa'],
                'm_alkalinity' => $c['alkalinity'],
                'ph' => $c['ph'],
                'return_cw_temperature' => $c['returnTemp'],
            ];
            $sys = ['program' => 'OCWS', 'coc_bench' => array_filter([
                'electrical_conductivity' => $c['benchEc'],
                'reactive_silica' => $c['benchSi'],
                'calcium_hardness' => $c['benchCa'],
            ], fn ($v) => $v !== null)];

            foreach (['cycle_of_concentration', 'langelier_saturation_index', 'ryznar_corrosion_index'] as $k) {
                $server = $this->shape(ReportOps::derived($k, $readings, $sys));
                $js = $browser[$k] ?? null;
                $js = $js === null ? null : $this->shape((float) $js);
                $this->assertSame(
                    $server === null ? null : round($server, 4),
                    $js === null ? null : round($js, 4),
                    "{$k} disagrees for '{$label}': server {$this->show($server)}, browser "
                    .($js === null ? 'null' : (string) round($js, 6)),
                );
            }
        }
    }
}
