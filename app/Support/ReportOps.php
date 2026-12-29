<?php

namespace App\Support;

/**
 * The Systems tab's readings grid: one row per figure a visit records for a
 * system, plus the rows the app computes instead of asking.
 *
 * This is NOT `SystemConfig::operating()` — that is the master-data form, with
 * 41 fields on an open tower because it configures the plant. A visit records
 * nine. The mockup keeps the two lists apart for the same reason
 * (`REPORT_OPS` vs `OPS` in `mockup/_data.js`), and keys the report rows by the
 * report's own vocabulary rather than the settings form's.
 *
 * Row shape: [key, label, unit, kind] — key is the DB column on
 * `system_operational_conditions` where one exists, so a saved reading maps
 * without a translation table.
 */
class ReportOps
{
    /** @return list<array{0:string,1:string,2:string,3:string}> */
    public static function rows(string $program): array
    {
        return match ($program) {
            'OCWS' => [
                ['estimated_circulation_rate', 'Circulation rate', 'm³/hr', 'num'],
                ['return_cw_temperature', 'Return temp CW', '°C', 'num'],
                ['supply_cw_temperature', 'Supply temp CW', '°C', 'num'],
                ['cycle_of_concentration', 'Cycle of concentration', '', 'calc',
                    'Calculated from this system\'s water quality against the COC benchmark system.'],
                ['estimated_evaporation_loss', 'Est Evaporation loss', 'm³/hr', 'calc',
                    'Calculated as circulation rate × the CW temperature drop ÷ 580.'],
                ['estimated_total_blowdown', 'Est.Total blowdown', 'm³/hr', 'calc',
                    'Calculated as evaporation loss ÷ (cycle of concentration − 1).'],
                ['forced_blowdown_status', 'Forced blowdown', '', 'sel', ['Continuous', 'Intermittent']],
                ['est_mu_water_rate', 'Est. MU water rate', 'm³/hr', 'calc',
                    'Calculated as evaporation loss + total blowdown.'],
                ['windage_loss', 'Windage loss', 'm³/hr', 'calc',
                    'Calculated as 0.05% of circulation rate.'],
            ],
            'CCWS' => [
                ['estimated_circulation_rate', 'Circulation rate', 'm³/hr', 'num'],
                ['supply_cw_temperature', 'Supply temp CW', '°C', 'num'],
                ['return_cw_temperature', 'CCW return temp', '°C', 'num'],
                ['leakage_rate', 'Leakage rate', '', 'calc',
                    'Calculated as 0.05% of circulation rate.'],
            ],
            'BWS' => [
                ['boiler_operating_pressure', 'Boiler operating pressure', 'bar', 'num'],
                ['steam_rate', 'Steam rate', 'ton/hr', 'num'],
                ['condensate_recovery', 'Condensate recovery', 'ton/hr', 'calc',
                    'Calculated from the condensate recovery this system is configured with and its steam rate.'],
                ['boiler_feed_water_rate', 'Boiler feed water rate', 'm³/hr', 'num'],
                ['cycle_of_concentration', 'Cycle of concentration', '', 'calc',
                    'Calculated for a demineralised-boiler-feed system, from feed water and steam.'],
                ['estimated_total_blowdown', 'Est blowdown rate', 'ton/hr', 'calc',
                    'Calculated as steam rate − boiler feed water rate.'],
                ['blowdown_setting', 'Blowdown setting', '', 'txt'],
            ],
            'RO' => [
                ['ro_feed_pressure', 'RO feed pressure', 'bar', 'num'],
                ['ro_feed_rate', 'RO feed rate', 'm³/hr', 'num'],
                ['second_stage_ro_feed_pressure', '2nd stage RO feed pressure', 'bar', 'num'],
                ['permeate_flow_rate', 'Permeate flow rate', 'm³/hr', 'num'],
                ['reject_rate', 'Reject rate', 'm³/hr', 'num'],
                ['recovery_rate', 'Recovery rate', '%', 'calc',
                    'Calculated as permeate flow ÷ RO feed rate.'],
                ['gadjet_stamp_date', 'Gadjet stamp date', '', 'date'],
                ['last_cip_date', 'Last CIP date', '', 'date'],
                ['operation_journey', 'Operation journey', 'days', 'calc',
                    'Calculated as the days between the last CIP and the gadget stamp date.'],
                ['cip_tank_capacity', 'CIP tank capacity', '', 'num'],
                ['cip_pump_capacity', 'CIP pump capacity', '', 'num'],
                ['electric_consumption', 'Electric consumption', '', 'num'],
            ],
            default => [],
        };
    }

    /** The rows a visit has to fill — every `num`/`sel`/`txt`/`date` row. A
     *  calculated row is never blank by the reader's fault, so it is not owed. */    public static function typedKeys(string $program): array
    {
        return array_values(array_map(
            fn ($f) => $f[0],
            array_filter(self::rows($program), fn ($f) => $f[3] !== 'calc')
        ));
    }

    /**
     * The figure the app computes for a calculated row, or null when a source
     * is still blank. Null is printed as `—`, never as 0: a division by a
     * missing cycle of concentration is not "no blowdown".
     *
     * @param  array  $v  the readings on this grid, keyed by row key
     * @param  array  $sys  ['program' => ?string, 'percent_condensate_recovery' => ?float,
     *                      'is_demineralized' => bool, 'water_coc' => ?float]
     */
    public static function derived(string $key, array $v, array $sys = []): ?float
    {
        $n = fn ($k) => isset($v[$k]) && is_numeric($v[$k]) ? (float) $v[$k] : null;
        $circ = $n('estimated_circulation_rate');
        $ret = $n('return_cw_temperature');
        $sup = $n('supply_cw_temperature');
        $evap = ($circ === null || $ret === null || $sup === null) ? null : $circ * ($ret - $sup) / 580;

        return match ($key) {
            'windage_loss', 'leakage_rate' => $circ === null ? null : $circ * 5e-4,
            'estimated_evaporation_loss' => $evap,
            /* Cycle of concentration is itself a computed row on this grid: it has
               no stored reading, so the blowdown below cannot look it up in `$v`.
               It is the same rule as the CoC row, called rather than read. */
            'estimated_total_blowdown' => ($sys['program'] ?? null) === 'BWS'
                ? self::blowdownBws($v)
                /* a CoC the report stored wins: it is what the printed Water tab
                   shows. Only when there is none does the row compute its own — the
                   cooling loop's ratio against the reference make-up. */
                : self::blowdown($evap, $n('cycle_of_concentration') ?? self::coc($v, $sys)),
            'est_mu_water_rate' => (function () use ($evap, $v, $sys, $n) {
                $b = self::blowdown($evap, $n('cycle_of_concentration') ?? self::coc($v, $sys));

                return ($evap === null || $b === null) ? null : $evap + $b;
            })(),
            /* The Water tab STORES a CoC, and that is the figure the report
               prints — a stored value is the record of what was shown, the same
               rule every other reported figure follows. The ratio is only the
               fallback for a system whose water readings never produced one. */
            'cycle_of_concentration' => $n('cycle_of_concentration') ?? self::coc($v, $sys),
            'condensate_recovery' => self::condensate($v, $sys),
            'recovery_rate' => ($n('permeate_flow_rate') === null || ! $n('ro_feed_rate'))
                ? null : $n('permeate_flow_rate') / $n('ro_feed_rate') * 100,
            'operation_journey' => self::journey($v),
            /* The Water tab's two indices (mockup new-report.html:2602,2607).
               Both read calcium hardness, M alkalinity, pH and the return
               temperature, so they live here where the grid's own derived
               figures live — one rule, not a browser copy that can drift. */
            'langelier_saturation_index' => self::lsi($v),
            'ryznar_corrosion_index' => self::ryznar($v),
            default => null,
        };
    }

    /**
     * LSI's four inputs and its temperature factor. Null when any is blank or
     * when a log10 input is not positive: a zero calcium hardness has no index,
     * it does not have index 0.
     *
     * @return array{ca:float,alk:float,ph:float,t:float,fT:float}|null
     */
    private static function lsiInputs(array $v): ?array
    {
        $n = fn ($k) => isset($v[$k]) && is_numeric($v[$k]) ? (float) $v[$k] : null;
        $ca = $n('calcium_hardness');
        $alk = $n('m_alkalinity');
        $ph = $n('ph');
        $t = $n('return_cw_temperature');
        if ($ca === null || $alk === null || $ph === null || $t === null || $ca <= 0 || $alk <= 0) {
            return null;
        }

        return ['ca' => $ca, 'alk' => $alk, 'ph' => $ph, 't' => $t, 'fT' => $t >= 350 ? 0.2 : 0.1];
    }

    /** Langelier saturation index — positive scales, negative corrodes. */
    private static function lsi(array $v): ?float
    {
        $i = self::lsiInputs($v);
        if ($i === null) {
            return null;
        }

        return $i['ph'] - (9.3 - $i['fT'] + (2.617 * 10 ** (-0.0044515 * ($i['t'] + 10))
            - (1.026 * log10($i['ca']) - 0.4478) - (1.0239 * log10($i['alk']) - 0.046)));
    }

    /** Ryznar stability index — 2× the same saturation term minus pH. */
    private static function ryznar(array $v): ?float
    {
        $i = self::lsiInputs($v);
        if ($i === null) {
            return null;
        }

        return 2 * (9.3 - $i['fT'] + (1.9242377153805807
            - (1.026 * log10($i['ca']) - 0.4478) - (1.0239 * log10($i['alk']) - 0.046))) - $i['ph'];
    }

    private static function blowdown(?float $evap, ?float $coc): ?float
    {
        return ($evap === null || $coc === null || $coc <= 1) ? null : $evap / ($coc - 1);
    }

    /** The boiler's own rule (mockup `blowdownBws`): steam rate − feed water
     *  rate. The cooling formula divides by evaporation, which a boiler grid
     *  has no column for. */
    private static function blowdownBws(array $v): ?float
    {
        $n = fn ($k) => isset($v[$k]) && is_numeric($v[$k]) ? (float) $v[$k] : null;
        $s = $n('steam_rate');
        $f = $n('boiler_feed_water_rate');

        return ($s === null || $f === null) ? null : $s - $f;
    }

    /**
     * Cycle of concentration.
     *
     * A boiler divides feed by (feed − steam), once the feed is demineralised.
     * A cooling loop has no such column: it is the make-up stream's reading
     * over this system's own, taking the largest of conductivity, silica and
     * calcium hardness — the mockup's `cocRatio` (new-report.html:2638), where
     * the system's figures arrive as `$v` and the reference make-up's as
     * `$sys['coc_bench']['<key>']`. Both are read from this report's stored
     * water readings, so the Water tab and this grid cannot disagree.
     */
    private static function coc(array $v, array $sys): ?float
    {
        $bench = (array) ($sys['coc_bench'] ?? []);
        if ($bench !== []) {
            $ratios = [];
            foreach (['electrical_conductivity', 'reactive_silica', 'calcium_hardness'] as $k) {
                $mine = isset($v[$k]) && is_numeric($v[$k]) ? (float) $v[$k] : null;
                $theirs = isset($bench[$k]) && is_numeric($bench[$k]) ? (float) $bench[$k] : null;
                if ($mine !== null && $theirs !== null && $theirs > 0) {
                    $ratios[] = $mine / $theirs;
                }
            }

            return $ratios === [] ? null : max($ratios);
        }

        $f = isset($v['boiler_feed_water_rate']) && is_numeric($v['boiler_feed_water_rate'])
            ? (float) $v['boiler_feed_water_rate'] : null;
        $s = isset($v['steam_rate']) && is_numeric($v['steam_rate']) ? (float) $v['steam_rate'] : null;
        if (($sys['is_demineralized'] ?? false) && $f !== null && $s !== null && $f - $s > 0) {
            return $f / ($f - $s);
        }
        /* no make-up reference chosen for this report: nothing to divide by,
           so the row stays `—` rather than inventing a ratio */
        return isset($sys['water_coc']) && is_numeric($sys['water_coc']) ? (float) $sys['water_coc'] : null;
    }

    private static function condensate(array $v, array $sys): ?float
    {
        $p = $sys['percent_condensate_recovery'] ?? null;
        $s = isset($v['steam_rate']) && is_numeric($v['steam_rate']) ? (float) $v['steam_rate'] : null;

        return ($p === null || ! is_numeric($p) || $s === null) ? null : (float) $p / 100 * $s;
    }

    private static function journey(array $v): ?float
    {
        foreach (['gadjet_stamp_date', 'last_cip_date'] as $k) {
            if (empty($v[$k]) || ! strtotime((string) $v[$k])) {
                return null;
            }
        }

        return (float) abs((strtotime((string) $v['gadjet_stamp_date']) - strtotime((string) $v['last_cip_date'])) / 86400);
    }
}
