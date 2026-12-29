/**
 * The Systems grid's computed rows, as one function.
 *
 * This file is the SINGLE definition. The browser imports it (`import { gridCalc }
 * from './grid-calc'`) and a PHP test reads the same file and runs it through Node
 * against `App\Support\ReportOps::derived()` on a shared fixture — so the two can
 * never drift apart silently, and nobody has to trust a comment saying "same rule".
 *
 * Inputs are already-parsed numbers or null; parsing belongs to the caller, because
 * the grid reads some from inputs and some from server-rendered data attributes.
 *
 * @param {Object} i
 * @param {?number} i.circulationRate   estimated circulation rate
 * @param {?number} i.returnTemp        CW return temperature
 * @param {?number} i.supplyTemp        CW supply temperature
 * @param {?number} i.cocStored         Cycle of Concentration as the Water tab stored it
 * @param {?number} i.ownEc             this system's conductivity   } the ratio's two
 * @param {?number} i.ownSi             this system's silica        } sides, straight
 * @param {?number} i.ownCa             this system's Ca hardness   } from the Water tab
 * @param {?number} i.benchEc           reference make-up's conductivity
 * @param {?number} i.benchSi           reference make-up's silica
 * @param {?number} i.benchCa           reference make-up's Ca hardness
 * @param {string}  i.program           'OCWS' | 'CCWS' | 'BWS' | 'RO'
 * @param {?number} i.feedRate          boiler feed water rate (BWS)
 * @param {?number} i.steamRate         steam rate (BWS)
 * @param {?number} i.permeateFlow      RO permeate flow
 * @param {?number} i.roFeed            RO feed rate
 * @param {?number} i.condensatePct     system setting, percent condensate recovery
 * @param {?string} i.cipDate           last CIP date (ISO)
 * @param {?string} i.gadjetDate        gadjet stamp date (ISO)
 * @returns {Object} key → number|null, one entry per computed row
 */
export function gridCalc(i) {    var has = function (v) { return v !== null && v !== undefined && v !== '' && isFinite(v); };
    var num = function (v) { return has(v) ? Number(v) : null; };

    var circ = num(i.circulationRate);
    var ret = num(i.returnTemp);
    var sup = num(i.supplyTemp);

    /* Cycle of Concentration: the Water tab's stored figure wins, because that is
       what the report prints. Only a system whose water readings never produced
       one falls back to the ratio — max of conductivity, silica and Ca hardness
       over the reference make-up's (`ReportOps::coc()`). */
    var ratios = [];
    [[i.ownEc, i.benchEc], [i.ownSi, i.benchSi], [i.ownCa, i.benchCa]].forEach(function (pair) {
        var mine = num(pair[0]), theirs = num(pair[1]);
        if (mine !== null && theirs !== null && theirs > 0) ratios.push(mine / theirs);
    });
    var coc = num(i.cocStored);
    if (coc === null && ratios.length) coc = Math.max.apply(null, ratios);

    /* a boiler divides feed by what it loses as steam, once the feed is
       demineralised — the caller passes `isDemineralized` through `demin` */
    var feed = num(i.feedRate);
    var steam = num(i.steamRate);

    var evap = (circ === null || ret === null || sup === null) ? null : circ * (ret - sup) / 580;
    var blow = (evap === null || coc === null || coc <= 1) ? null : evap / (coc - 1);
    var bwsBlow = (feed === null || steam === null) ? null : steam - feed;
    var bwsCoc = (feed === null || steam === null || feed - steam <= 0) ? null : feed / (feed - steam);

    var cip = i.cipDate ? Date.parse(i.cipDate) : NaN;
    var gadjet = i.gadjetDate ? Date.parse(i.gadjetDate) : NaN;

    return {
        cycle_of_concentration: (i.program === 'BWS' && bwsCoc !== null) ? bwsCoc : coc,
        estimated_evaporation_loss: evap,
        estimated_total_blowdown: i.program === 'BWS' ? bwsBlow : blow,
        est_mu_water_rate: (evap === null || blow === null) ? null : evap + blow,
        windage_loss: circ === null ? null : circ * 5e-4,
        leakage_rate: circ === null ? null : circ * 5e-4,
        condensate_recovery: (steam === null || !i.condensatePct) ? null : i.condensatePct / 100 * steam,
        recovery_rate: (i.permeateFlow === null || i.permeateFlow === undefined || !i.roFeed)
            ? null : i.permeateFlow / i.roFeed * 100,
        operation_journey: (isFinite(cip) && isFinite(gadjet)) ? Math.floor((gadjet - cip) / 864e5) : null,
    };
}

/**
 * The Water tab's three computed rows, same contract as `gridCalc`.
 *
 * The mockup repaints these on every keystroke (`repaintWaterCalc()`), reading the
 * readings typed on this page and the reference make-up's stash. Ours rendered them
 * once from the database — and since a draft is not saved until the Reports page
 * exists, the database was always empty and all three printed `—` however much the
 * engineer typed (user, 29 Dec 2026: "kok di mockup bisa sih").
 *
 * @param {Object} i
 * @param {?number} i.ownEc  this system's conductivity
 * @param {?number} i.ownSi  this system's silica
 * @param {?number} i.ownCa  this system's Ca hardness
 * @param {?number} i.benchEc  reference make-up's conductivity
 * @param {?number} i.benchSi  reference make-up's silica
 * @param {?number} i.benchCa  reference make-up's Ca hardness
 * @param {?number} i.alkalinity  M-alkalinity
 * @param {?number} i.ph
 * @param {?number} i.returnTemp  CW return temperature, read from the Systems grid
 * @returns {Object} key → number|null
 */
export function waterCalc(i) {
    var has = function (v) { return v !== null && v !== undefined && v !== '' && isFinite(v); };
    var num = function (v) { return has(v) ? Number(v) : null; };

    var ratios = [];
    [[i.ownEc, i.benchEc], [i.ownSi, i.benchSi], [i.ownCa, i.benchCa]].forEach(function (pair) {
        var mine = num(pair[0]), theirs = num(pair[1]);
        if (mine !== null && theirs !== null && theirs > 0) ratios.push(mine / theirs);
    });

    var ca = num(i.ownCa), alk = num(i.alkalinity), ph = num(i.ph), t = num(i.returnTemp);
    var fT = t === null ? null : (t >= 350 ? 0.2 : 0.1);
    var ok = ca !== null && alk !== null && ph !== null && t !== null && ca > 0 && alk > 0;

    var satTerm = ok
        ? 9.3 - fT + (2.617 * Math.pow(10, -0.0044515 * (t + 10))
            - (1.026 * Math.log10(ca) - 0.4478) - (1.0239 * Math.log10(alk) - 0.046))
        : null;
    var ryzTerm = ok
        ? 9.3 - fT + (1.9242377153805807
            - (1.026 * Math.log10(ca) - 0.4478) - (1.0239 * Math.log10(alk) - 0.046))
        : null;

    return {
        cycle_of_concentration: ratios.length ? Math.max.apply(null, ratios) : null,
        langelier_saturation_index: satTerm === null ? null : ph - satTerm,
        ryznar_corrosion_index: ryzTerm === null ? null : 2 * ryzTerm - ph,
    };
}
