{{--
    Water quality: two cards, as the mockup has them.

    The standard card is the program's own list — a closed loop has nitrite and
    no silica, a boiler has both — so it is never one shared set of parameters.
    A ticked row keeps its own limits; an unticked one is not saved at all,
    which is how the report knows it does not apply.

    The search is a filter over the standard rows only. The additional card is
    what the engineer typed, and hiding a row they just added while looking for
    something else would read as losing it.
--}}
@php
    use App\Support\SystemConfig;

    /* The parameter's own label, unit and the key the production data uses.
       Written out rather than derived from the slug: "M alkalinity mg caco3 i"
       is what a replace-underscores humaniser produces, and a reader matching
       this screen against a lab sheet needs the name the lab sheet uses. The
       key is the production app's own (`_data.js` WQ_STD slugs) — it is what a
       stored reading names itself with, so it cannot be tidied either. */
    /* The 46-parameter catalogue, in the production screen's own order. Which
       CARD a row starts in changes per program (`standardWater`), but both
       lists are always offered: a closed loop that also measures silica must
       be able to record it, and the mockup never hides the Additional card. */
    $programKeys = array_flip($standardWater);

    $params = $water['params'] ?? [];

    $rows = [];
    $addRows = [];
    foreach (SystemConfig::waterMaster() as $raw) {
        $key = SystemConfig::waterKey($raw);
        $saved = $params[$key] ?? null;
        $entry = [$key, $saved, SystemConfig::waterName($raw), SystemConfig::waterUnit($raw)];
        if (isset($programKeys[$key])) {
            $rows[] = $entry;
        } else {
            $addRows[] = $entry;
        }
    }
    /* a saved key whose raw name the catalogue does not carry still has to be
       reachable, or a stored reading would have no row to sit in */
    foreach ($params as $key => $saved) {
        if (isset($programKeys[$key])) continue;
        $known = array_column($rows, 0);
        if (in_array($key, $known, true)) continue;
        $raw = null;
        foreach (SystemConfig::waterMaster() as $m) {
            if (SystemConfig::waterKey($m) === $key) { $raw = $m; break; }
        }
        if ($raw === null) $addRows[] = [$key, $saved, ucfirst(str_replace('_', ' ', $key)), ''];
    }
@endphp

@php
    $stdCount = count($rows);
    $addCount = count($addRows);

    /* A NEW system starts with the program's Standard set already ticked; that
       is what the production form does (master.html:3998) and it saves ticking
       eleven rows by hand. A row already on the record keeps whatever it was
       filed as — opening an edit must never re-decide a saved set. The key
       list is `SystemConfig::standardWater()`, the same one that decides the
       card split, so there is no second table to drift. */
    $pre = ($mode ?? 'add') === 'add';
@endphp

{{-- `.wq-pre` — the one-line convenience bar, shown only while ADDING.
     The mockup's own note (master.html:3785): a Preselect is not a setting of
     the system, so it is not styled as one. --}}
@if ($pre)
<div class="wq-pre">
    <div>
        <div class="wq-pre-t">Preselect standard parameters</div>
        <p class="wq-pre-s">Turn this off to clear every predefined selection and choose the required checks manually.</p>
    </div>
    <label class="wq-pre-sw">
        <input type="checkbox" checked data-wq-preselect>
        <span class="sw" aria-hidden="true"></span>
    </label>
</div>
@endif

{{-- The mockup wraps this panel in `.sysed-card` (master.html:1093):
     `padding:16px 18px` of surface around the two cards. Without it the rows
     ran 38px wider than the panel they copy, because the card padding is what
     the mockup's row grid is measured against. --}}
<div class="sysed-card">
<div class="wq-group">
    <div class="wq-hd">
        <span>Standard water quality parameter</span>
        <span class="wq-n">{{ $stdCount }}</span>
        <span class="wq-cols"><span></span><span>Lower limit</span><span>Upper limit</span>
            <span class="wq-trc">Trace
                <span class="flagnote-wrap">
                    <span class="flagnote-btn" tabindex="0" role="button"
                          aria-describedby="traceNote" aria-label="What Trace does">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6"/><path d="M12 7.6v.8"/></svg>
                    </span>
                    <span class="flagnote-pop" id="traceNote" role="tooltip">Trace marks the upper limit as watched rather than strict: a reading above it is flagged for attention instead of counted as a breach. Lower limit has no Trace.</span>
                </span>
            </span>
        </span>
    </div>

    @foreach ($rows as [$key, $saved, $nm, $un])
        @php
            $id = 'wq-' . $key;
            /* ADD ticks the program's whole Standard set; EDIT keeps exactly
               what was filed. `$pre` is false in every other mode, so a saved
               system is never re-decided by opening it. */
            $on = $saved !== null || $pre;
        @endphp
        <div class="sysed-param {{ $on ? '' : 'off' }}" data-wq-row data-wq-name="{{ strtolower($nm) }}" data-wq-std>
            <label class="pn" for="{{ $id }}">
                <input type="hidden" name="water[params][{{ $key }}][on]" value="0">
                <input id="{{ $id }}" type="checkbox" name="water[params][{{ $key }}][on]" value="1"
                       @checked($on)>
                <span class="sw" aria-hidden="true"></span>
                <span class="pn-t">{{ $nm }}@if ($un) <span class="hint">({{ $un }})</span>@endif</span>
            </label>
            <input type="text" inputmode="decimal" placeholder="Lower limit"
                   name="water[params][{{ $key }}][lo]" value="{{ $saved['lo'] ?? '' }}"
                   aria-label="{{ $nm }} lower limit">
            <input type="text" inputmode="decimal" placeholder="Upper limit"
                   name="water[params][{{ $key }}][hi]" value="{{ $saved['hi'] ?? '' }}"
                   aria-label="{{ $nm }} upper limit">
            <label class="tr">
                <input type="hidden" name="water[params][{{ $key }}][trace]" value="0">
                <input type="checkbox" name="water[params][{{ $key }}][trace]" value="1"
                       aria-label="Trace for {{ $nm }}"
                       @checked((bool) ($saved['trace'] ?? false))>
                <span class="tr-b">Trace</span>
            </label>
        </div>
    @endforeach
</div>

{{-- The rows a make-up system cannot carry, kept as data on the panel: the
     toggle lives in the drawer above, and the handler there reads this list
     rather than hard-coding three slugs in a script. --}}
<span hidden data-wq-makeup-excluded
      data-keys="{{ implode(',', SystemConfig::makeUpExcludedWater()) }}"></span>

<div class="wq-group">
    <div class="wq-hd">
        <span>Additional parameter</span>
        {{-- No "+ Add" here. The mockup has none (`wq-add` appears ZERO times
             in master.html), and the card is not a place to invent a parameter:
             it holds the catalogue's own rows that fall outside this program's
             Standard set, exactly as `paintWater()` renders
             `D.wqFor(type, isMakeUp)` in two cards (master.html:3846). Adding a
             name the catalogue does not carry would store a parameter no report
             and no formula knows. The count is the card's only header figure. --}}
        <span class="wq-n">{{ count($addRows) }}</span>
        <span class="wq-cols"><span></span><span>Lower limit</span><span>Upper limit</span>
            <span class="wq-trc">Trace</span>
        </span>
    </div>

    <div data-extra-table>
        @foreach ($addRows as [$key, $saved, $nm, $un])
            @php $id = 'wq-add-' . $key; @endphp
            <div class="sysed-param {{ $saved !== null ? '' : 'off' }}" data-wq-row data-wq-name="{{ strtolower($nm) }}">
                <label class="pn" for="{{ $id }}">
                    <input type="hidden" name="water[params][{{ $key }}][on]" value="0">
                    <input id="{{ $id }}" type="checkbox" name="water[params][{{ $key }}][on]" value="1"
                           @checked($saved !== null)>
                    <span class="sw" aria-hidden="true"></span>
                    <span class="pn-t">{{ $nm }}@if ($un) <span class="hint">({{ $un }})</span>@endif</span>
                </label>
                <input type="text" inputmode="decimal" placeholder="Lower limit"
                       name="water[params][{{ $key }}][lo]" value="{{ $saved['lo'] ?? '' }}"
                       aria-label="{{ $nm }} lower limit">
                <input type="text" inputmode="decimal" placeholder="Upper limit"
                       name="water[params][{{ $key }}][hi]" value="{{ $saved['hi'] ?? '' }}"
                       aria-label="{{ $nm }} upper limit">
                <label class="tr">
                    <input type="hidden" name="water[params][{{ $key }}][trace]" value="0">
                    <input type="checkbox" name="water[params][{{ $key }}][trace]" value="1"
                           aria-label="Trace for {{ $nm }}" @checked((bool) ($saved['trace'] ?? false))>
                    <span class="tr-b">Trace</span>
                </label>
            </div>
        @endforeach
        {{-- No `water[extra]` block. The mockup has no "add a parameter"
             control at all: `paintWater()` draws the 46 catalogued parameters
             into two cards and nothing else (`grep -c "wq-add"` on master.html
             is 0). The block here let an engineer invent a parameter the
             catalogue and the report formulas do not know about. --}}
    </div>

</div>
</div>

<script>
    (function () {
        /* Preselect is a convenience, not a setting of the system: turning it
           ON re-ticks the program's Standard set and clears anything else,
           OFF clears every tick and leaves a blank sheet. Either way the
           figures already typed stay, so looking at the blank sheet loses
           nothing (master.html:4319). A record being EDITED never shows this
           bar, so its filed set is untouched. */
        var pre = document.querySelector('[data-wq-preselect]');
        if (pre) {
            pre.addEventListener('change', function () {
                var on = pre.checked;
                /* A make-up system cannot carry a cycle-of-concentration figure:
                   incoming water is not a recirculating loop. The mockup asks
                   `wqFor(type, isMakeUp)` for exactly this reason
                   (master.html:4326), so ticking Preselect here must skip the
                   three excluded parameters instead of switching them back on. */
                var mk = document.getElementById('seMakeUp');
                var excl = document.querySelector('[data-wq-makeup-excluded]');
                var drop = (mk && mk.checked && excl && excl.dataset.keys)
                    ? excl.dataset.keys.split(',')
                    : [];
                [].forEach.call(document.querySelectorAll('[data-wq-row]'), function (row) {
                    var cb = row.querySelector('input[type=checkbox][name$="[on]"]');
                    if (!cb) return;
                    var key = (/water\[params\]\[([^\]]+)\]/.exec(cb.name) || [])[1];
                    var allowed = row.hasAttribute('data-wq-std') && drop.indexOf(key) === -1;
                    cb.checked = on && allowed;
                    row.classList.toggle('off', !cb.checked);
                });
            });
        }

        /* the tick decides whether the report lists the parameter at all, so
           the row dims immediately instead of waiting for a save — the same
           handler the mockup attaches (master.html:3846) */
        [].forEach.call(document.querySelectorAll('[data-wq-row] input[type=checkbox][name$="[on]"]'), function (cb) {
            cb.addEventListener('change', function () {
                cb.closest('.sysed-param').classList.toggle('off', !cb.checked);
            });
        });
    })();
</script>
