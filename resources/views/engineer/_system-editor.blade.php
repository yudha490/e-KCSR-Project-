{{--
    The system editor: a drawer, not a dialog.

    The mockup slides this panel in from the right because a water system has
    more to configure than a centered box can hold comfortably — the header is
    four fields across, then two flags, then five tabs of its own. One form,
    five panels, one Save.

    $record is a PlantSystem (a new one when adding), $mode is add|edit,
    $plants and $systemTypes come from the controller.

    Panels are separate partials so a tab can be read on its own:
      _sys-tab-operating / -chemical / -water / -monitoring / -kpi
    They all read App\Support\SystemConfig, never a literal list.
--}}
@php
    use App\Support\SystemConfig;

    /* the program can arrive in the URL, because changing it re-renders this
       drawer without saving — see the picker's blur handler below */
    $type = old('system_type', request('system_type') ?: ($record->system_type ?: 'OCWS'));
    $isMakeUp = (bool) old('is_make_up', $record->is_make_up);
    /* View is the SAME panel, locked — not a six-field summary box. The mockup
       opens a record read-only inside this five-tab editor (`.mbox.viewing`,
       master.html:263), because "show me the system" means show the settings a
       report will read back, not the three columns the table already prints.
       Everything the summary had is in the header fields here anyway, so the
       locked editor is strictly more information at no extra cost. */
    $readOnly = $mode === 'view';
    /* ALL five tabs are rendered, and the two dosed-loop ones are hidden rather
       than left out: hiding them with a round trip would throw away everything
       the reader had already typed when they ticked the box. The server still
       decides what a make-up system may keep — see MasterController::payload(). */
    $tabs = SystemConfig::TABS;
    $makeUpTabs = SystemConfig::MAKE_UP_TABS;
    /* a make-up system has no operating or chemical figures, so the reader
       lands on Water quality — the first tab it still has */
    $active = old('tab_active') ?: ($isMakeUp ? 'water' : array_key_first($tabs));
    $settings = $record->settings ?? [];
    $water = old('water', $settings['water'] ?? []);
    $operating = old('operating', $settings['operating'] ?? []);
    $kpi = old('kpi', $settings['kpi_data'] ?? []);
    $chemSets = old('chem_sets', $settings['chemical_information'] ?? []);
    $monitoring = old('monitoring_units', $record->monitoring_units ?? []);
    $val = fn ($arr, $key) => $arr[$key] ?? null;
@endphp

<div id="systemDrawer"
     class="mdlg on"
     role="dialog" aria-modal="true" aria-labelledby="systemDrawerTitle" data-program="{{ $type }}" data-makeup="{{ $isMakeUp ? '1' : '0' }}">
    {{-- The mockup's own shell: `.mdlg > .mbox(.wide) > .mhead/.mbody/.mfoot`
         (master.html:217-267), ported to app.css rather than rebuilt in
         Tailwind utilities. The 22px body padding is load-bearing — it is what
         makes the Operating grid's two columns 602.7px wide, the width the
         mockup measures, instead of the 630px a zero-padded box gave it. --}}
    <form method="POST"
          action="{{ $mode === 'add'
              ? route('engineer.master.store', ['entity' => 'systems'])
              : route('engineer.master.update', ['entity' => 'systems', 'id' => $record->id]) }}"
          class="mbox wide"
          @if ($readOnly) data-readonly="1" @endif>
        @csrf
        @if ($mode !== 'add') @method('PUT') @endif

        {{-- ── the dialog head: title only ─────────────────────────────────
             The mockup's `.mhead` holds the title and the close button and
             NOTHING else (master.html:1012 shows `.mbody` as an empty div the
             panel is painted into). The four identity fields, the flags and
             the tab row all live inside `.mbody` — which is why the mockup's
             `.mhead p` is styled for a subtitle, and why the panels scroll
             with the identity row instead of under it. --}}
        <div class="mhead">
            <div>
                <h2 id="systemDrawerTitle">
                    {{ $mode === 'add' ? 'Add water system' : ($mode === 'view' ? 'Water system' : 'Edit water system') }}
                </h2>
                <p>
                    {{ $mode === 'view'
                        ? 'View only. Nothing here can be changed — open Edit on the same row to change a setting.'
                        : ($mode === 'add'
                            ? 'A system is configured in up to five tabs. The report reads every one of them back.'
                            : 'Changing a setting here changes what the next report asks for.') }}
                </p>
            </div>
            <a href="{{ $base() }}" class="mclose grid place-items-center no-underline" aria-label="Close">
                <x-icon name="x" class="h-4 w-4" />
            </a>
        </div>

        {{-- ── the panel: identity, flags, tabs and their content, all inside
             the scrolling body ─────────────────────────────────────────────── --}}
        <div class="mbody">
          <div class="sysed">
            @if ($errors->any())
                <div class="alert-error">{{ $errors->first() }}</div>
            @endif

            <div class="sysed-ctx">
                <div class="f">
                    <label for="seCustomer">Customer <span class="rq" aria-hidden="true">*</span></label>
                    <select id="seCustomer" class="field" aria-label="Customer">
                        <option value="">Select customer</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}"
                                @selected((string) ($record->plant?->customer_id ?? '') === (string) $c->id)>{{ $c->customer_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="f">
                    <label for="f-plant_id">Plant <span class="rq" aria-hidden="true">*</span></label>
                    {{-- every plant, not filtered by the customer above: the mockup
                         lists them all, and a customer with no plant of its own
                         must still be able to name one of its sites --}}
                    <select id="f-plant_id" name="plant_id" class="field" required>
                        <option value="">Select a plant</option>
                        @foreach ($plants as $p)
                            <option value="{{ $p->id }}" data-customer="{{ $p->customer_id }}"
                                @selected((string) old('plant_id', $record->plant_id) === (string) $p->id)>{{ $p->plant_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="f">
                    <label for="f-name">System name <span class="rq" aria-hidden="true">*</span></label>
                    <input id="f-name" type="text" name="name" value="{{ old('name', $record->name) }}"
                           class="field" placeholder="Example 007" required>
                </div>

                <div class="f">
                    <label for="f-system_type">Treatment program <span class="rq" aria-hidden="true">*</span></label>
                    {{-- The option text is the mockup's OWN (master.html:1050):
                         "OCWS — Open Cooling Water System", the short code and the
                         full name in one string, so the closed control reads as a
                         sentence. The app used to print the bare code and spell
                         the full name on a SECOND line underneath — that extra
                         line made this row 78.2px tall where the mockup's is
                         56.5, and the mockup has no such line at all. --}}
                    <select id="f-system_type" name="system_type" class="field" required data-program>
                        <option value="">Select a program</option>
                        @foreach ($systemTypes as $key => $text)
                            <option value="{{ $key }}" data-full="{{ $text }}" @selected($type === $key)>{{ $key }} — {{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- the two flags: COC is meaningless without make-up, so the author
                 of the mockup greys it until the first box is ticked --}}
            <div class="sysed-flags mt-3">
                <label class="sysed-flag">
                    <input type="hidden" name="is_make_up" value="0">
                    <input id="seMakeUp" type="checkbox" name="is_make_up" value="1"
                           @checked($isMakeUp) data-makeup-toggle>
                    <span class="sw"></span>
                    <span>Make-up / boiler feed / permeate system</span>
                </label>
                <label id="cocFlag" class="sysed-flag {{ $isMakeUp ? '' : 'is-off' }}">
                    <input type="hidden" name="is_coc_benchmark" value="0">
                    <input id="seCoc" type="checkbox" name="is_coc_benchmark" value="1"
                           @checked((bool) old('is_coc_benchmark', $record->is_coc_benchmark))
                           @disabled(! $isMakeUp)>
                    <span class="sw"></span>
                    <span>COC benchmark</span>
                </label>
                {{-- the explanation sits behind an ⓘ, as the mockup has it
                     (master.html:1058 `.flagnote-wrap`): a paragraph taking a
                     third of the row to say the same thing on every open is
                     reference, not instruction --}}
                <span class="flagnote-wrap">
                    <span class="flagnote-btn" tabindex="0" role="button"
                          aria-describedby="cocNote" aria-label="What make-up and COC do">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6"/><path d="M12 7.6v.8"/></svg>
                    </span>
                    <span class="flagnote-pop" id="cocNote" role="tooltip">A make-up system is configured from its water onward, so Operating conditions and Chemical information step out of the tab row. COC benchmark stays locked until make-up is ticked.</span>
                </span>
                {{-- There is NO Active switch. The mockup's flag band holds
                     exactly two (master.html:1058-1059): Make-up and COC
                     benchmark. An `Active` toggle was invented here — it
                     appears in no mockup and in no production form, and it
                     read as a third decision a reader had to make before
                     saving. The is_active column still exists and still
                     defaults to on; the form only carries its stored value
                     through, so a save can never flip it by accident.

                     A bare input, not a `label hidden` wrapper: `hidden` only
                     supplies `display:none` at the bottom of the cascade, and
                     `.sysed-flag{display:inline-flex}` outranks it — so the
                     "hidden" label stayed in the flex row and pushed the ⓘ
                     18px off the right edge it was supposed to sit on. --}}
                <input type="hidden" name="is_active"
                       value="{{ old('is_active', $record->exists ? (int) $record->is_active : 1) }}">
            </div>

            {{-- ── the tab row ────────────────────────────────────────────── --}}
            <div class="sysed-tabs" role="tablist" aria-label="System sections">
                @foreach ($tabs as $key => $label)
                    <button type="button" role="tab" data-se="{{ $key }}"
                            data-makeup-hides="{{ in_array($key, $makeUpTabs, true) ? '' : '1' }}"
                            aria-selected="{{ $active === $key ? 'true' : 'false' }}"
                            aria-controls="panel-{{ $key }}"
                            class="se-tab {{ $active === $key ? 'on' : '' }}">{{ $label }}</button>
                @endforeach
            </div>

            @foreach ($tabs as $key => $label)
                <div id="panel-{{ $key }}" role="tabpanel" data-se-panel="{{ $key }}"
                     class="sysed-panel {{ $active === $key ? 'on' : 'hidden' }}">
                    @include('engineer._sys-tab-' . $key, [
                        'program' => $type,
                        'mode' => $mode,
                        'record' => $record,
                        'operating' => $operating,
                        'water' => $water,
                        'kpi' => $kpi,
                        'chemSets' => $chemSets,
                        'monitoring' => $monitoring,
                        'chemicals' => $chemicalsByProgram[$type] ?? [],
                        'chemicalsByProgram' => $chemicalsByProgram,
                        'standardWater' => SystemConfig::standardWater($type),
                    ])
                </div>
            @endforeach

            {{-- said outright rather than left as two tabs the reader wonders
                 about. Always in the DOM and toggled by the flag, so it appears
                 the moment the box is ticked without a round trip. --}}
            <p data-makeup-note
               class="fnote {{ $isMakeUp ? '' : 'hidden' }}">
                This is a make-up / boiler feed / permeate system, so it has no operating figures to step
                and no chemicals to dose. Water quality, monitoring units and KPI still apply.
            </p>
          </div>
        </div>

        {{-- ── footer: no Save at all when viewing. A button that is present and
             greyed invites a click that cannot be answered, and one that is
             present and live would be a lie. ────────────────────────────── --}}
        <div class="mfoot">
            @if ($mode === 'view')
                <a href="{{ $base() }}" class="btn btn-primary h-[38px] px-[15px] text-[13px]">Close</a>
            @else
                <a href="{{ $base() }}" class="btn h-[38px] px-[15px] text-[13px]">Cancel</a>
                <button type="submit" class="btn btn-primary h-[38px] px-[15px] text-[13px]">
                    {{ $mode === 'add' ? 'Save system' : 'Save changes' }}
                </button>
            @endif
        </div>
    </form>
</div>

<script>
    (function () {
        var drawer = document.getElementById('systemDrawer');
        if (!drawer) return;

        /* tabs: one at a time, and the URL's own word is what the server reads
           back when a save fails, so the reader returns to the panel they were on */
        var tabs = [].slice.call(drawer.querySelectorAll('[data-se]'));
        var panels = [].slice.call(drawer.querySelectorAll('[data-se-panel]'));
        var activeField = document.createElement('input');
        activeField.type = 'hidden';
        activeField.name = 'tab_active';
        drawer.querySelector('form').appendChild(activeField);

        function show(key) {
            tabs.forEach(function (t) {
                var on = t.dataset.se === key;
                t.classList.toggle('on', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            /* `.sysed-panel` is `display:none` and only `.on` shows it — the
               mockup's own pair (master.html:626). Toggling Tailwind's `hidden`
               here left every panel invisible after the first click, because
               nothing ever put `.on` back. */
            panels.forEach(function (p) { p.classList.toggle('on', p.dataset.sePanel === key); });
            activeField.value = key;
            /* The chemical panel decides a field's star and its `required`
               from whether its own panel is open — a box the reader cannot see
               must not be demanded, or the browser blocks Save with a tooltip
               on nothing. That decision is made when `applyMethod` runs, and
               `applyMethod` only ran on a `change`, so a value filled in while
               the tab was closed kept whichever state the closed panel had
               left behind. Re-ask on every open. */
            if (key === 'chemical') {
                [].forEach.call(drawer.querySelectorAll('[data-set-panel]'), function (p) {
                    if (window.__chemApply) window.__chemApply(p);
                });
            }
        }
        tabs.forEach(function (t) {
            t.addEventListener('click', function () { show(t.dataset.se); });
            /* left/right arrows move along the row, as a tablist should */
            t.addEventListener('keydown', function (e) {
                var i = tabs.indexOf(t);
                if (e.key === 'ArrowRight') { e.preventDefault(); tabs[(i + 1) % tabs.length].focus(); tabs[(i + 1) % tabs.length].click(); }
                if (e.key === 'ArrowLeft') { e.preventDefault(); var j = (i - 1 + tabs.length) % tabs.length; tabs[j].focus(); tabs[j].click(); }
            });
        });
        if (tabs.length) show(tabs.filter(function (t) { return t.classList.contains('on'); })[0]?.dataset.se || tabs[0].dataset.se);

        /* the make-up flag steps two tabs out of the row WITHOUT a round trip:
           a submit here would throw away everything already typed. The server
           still refuses those blocks from a make-up system on save, so this is
           the reader's convenience, not the rule. */
        var makeUp = drawer.querySelector('[data-makeup-toggle]');
        function syncMakeUp() {
            var up = makeUp.checked;
            drawer.dataset.makeup = up ? '1' : '0';
            var coc = drawer.querySelector('#seCoc');
            var cocFlag = drawer.querySelector('#cocFlag');
            if (coc) {
                coc.disabled = !up;
                /* a benchmark nobody can check is not a benchmark: the value goes
                   with the disable, or the next save would keep a stale tick */
                if (!up) coc.checked = false;
            }
            if (cocFlag) {
                /* `.is-off` is the mockup's own class (master.html:611): it
                   fades the flag's word and turns the cursor into "not
                   allowed", so a locked COC reads as unavailable before it is
                   tried. Two Tailwind ink colours could only say the first
                   half. */
                cocFlag.classList.toggle('is-off', !up);
            }

            tabs.forEach(function (t) {
                var off = up && t.dataset.makeupHides === '1';
                t.hidden = off;
                if (off) t.setAttribute('tabindex', '-1');
                else t.removeAttribute('tabindex');
            });
            /* standing on a tab that just stepped out would leave a blank
               panel, so the reader is moved to the first one still there */
            var current = tabs.filter(function (t) { return t.classList.contains('on'); })[0];
            if (!current || current.hidden) {
                var next = tabs.filter(function (t) { return !t.hidden; })[0];
                if (next) show(next.dataset.se);
            }

            var note = drawer.querySelector('[data-makeup-note]');
            if (note) note.classList.toggle('hidden', !up);

            /* Water quality follows the flag — but only for the three "cycles
               of concentration" parameters, never the whole set. A make-up /
               boiler-feed / permeate system is incoming water, so how many
               times round the loop says nothing; a parameter the reader ticked
               by hand (silica, iron, whatever the lab measures on the feed)
               stays ticked, because re-deciding the set wholesale is how a
               hand-picked reading silently disappears (master.html:4303).

               The key list is the server's (`makeUpExcludedWater`), printed on
               the panel, so there is no second copy of the rule in this file. */
            var excl = drawer.querySelector('[data-wq-makeup-excluded]');
            if (excl && excl.dataset.keys) {
                var drop = excl.dataset.keys.split(',');
                [].forEach.call(drawer.querySelectorAll('[data-se-panel="water"] [data-wq-row]'), function (row) {
                    var cb = row.querySelector('input[type=checkbox][name$="[on]"]');
                    if (!cb) return;
                    var key = (/water\[params\]\[([^\]]+)\]/.exec(cb.name) || [])[1];
                    if (drop.indexOf(key) === -1) return;
                    /* ticking make-up clears it; unticking puts it back only
                       when the program's own Standard set carries it — the
                       production helper recomputes `want = isStandard` on the
                       way out, so a closed loop (whose Standard set has no
                       cycles row) does not gain one just by un-ticking. */
                    cb.checked = up ? false : row.hasAttribute('data-wq-std');
                    row.classList.toggle('off', !cb.checked);
                });
            }
        }
        if (makeUp) {
            makeUp.addEventListener('change', syncMakeUp);
            syncMakeUp();
        }

        /* ── customer → plant ───────────────────────────────────────────────
           The order of decisions the production form has: a plant belongs to a
           customer, so a plant cannot be named until the customer is. The list
           is narrowed to that customer's own sites, a plant that no longer
           belongs to the chosen customer is CLEARED rather than saved as a
           mismatch, and the picker stays locked while no customer is chosen.

           Locking it matters beyond tidiness: the plant list used to offer
           every site in the database next to an empty "Select customer", so a
           system could be filed under a plant whose customer was never asked
           for — and two of the six customers have a site with the SAME name
           ("Cibitung Plant"), which is exactly the pair a reader cannot tell
           apart without the customer first.

           A record opened for EDIT already has both, so the lock is applied
           from the stored customer and the reader never meets a disabled
           control on a system that is already filed. */
        var cust = document.getElementById('seCustomer');
        var plant = document.getElementById('f-plant_id');
        if (cust && plant) {
            var syncPlants = function (keepStored) {
                var mine = cust.value;
                /* ORDER IS THE WHOLE BUG HERE. An `<option disabled>` cannot be
                   SELECTED and is excluded from submission, and a `<select>`
                   whose selected option is disabled serialises as NOTHING at
                   all. So:
                     1. re-enable every option first,
                     2. choose the plant that belongs to this customer,
                     3. only then hide/disable the rest.
                   Any other order leaves the chosen option disabled, and Save
                   answers "The plant id field is required" with a plant visibly
                   selected on screen. Measured on the real drawer: after
                   `plant.selectedIndex = 1`, `options[1].disabled === true` and
                   `new FormData(form).get('plant_id') === null`.

                   On a customer CHANGE the previously stored plant is not kept:
                   it belongs to a site the new customer does not own. */
                var wanted = plant.value;
                [].forEach.call(plant.options, function (o) {
                    o.disabled = false;
                    o.hidden = false;
                });
                /* keep the reader's own choice when it is this customer's */
                if (keepStored && wanted) {
                    var hit = null;
                    [].forEach.call(plant.options, function (o) {
                        if (o.value === wanted && o.dataset.customer === mine) hit = o;
                    });
                    plant.value = hit ? wanted : '';
                } else {
                    plant.value = '';
                }
                /* "Select a plant" must stay ENABLED. An earlier version hid and
                   disabled every option that did not belong to the customer —
                   including this placeholder — so when the customer changed,
                   `plant.value = ''` found only a disabled option to land on,
                   the old plant stayed selected and disabled, and the form
                   serialised no `plant_id` at all. Measured: placeholder
                   `13:D` (disabled) after choosing a customer, `FormData` null. */
                [].forEach.call(plant.options, function (o) {
                    var ok = !o.value || o.dataset.customer === mine;
                    o.hidden = !o.value ? false : !ok;
                    o.disabled = !o.value ? false : !ok;
                });
                plant.disabled = mine === '';
                var wrap = plant.closest('.native-choice');
                if (wrap) {
                    wrap.classList.toggle('is-disabled', mine === '');
                    var btn = wrap.querySelector('.field-control');
                    if (btn) {
                        btn.disabled = mine === '';
                        btn.setAttribute('aria-disabled', mine === '' ? 'true' : 'false');
                    }
                }
            };

            cust.addEventListener('change', function () { syncPlants(false); });

            /* `.native-choice` mirrors the select's `disabled` through its own
               property setter (select.js), so setting `plant.disabled` above is
               enough — the visible control locks with it. */
            syncPlants(true);
        }

        /* The program picker decides EVERY field in ALL FIVE tabs: an open
           tower has 41 operating columns, a closed loop 15, a boiler 11, an RO
           train 1, and its Standard water card, monitoring units and KPI fields
           change with it. The server is what knows the per-program lists
           (SystemConfig), so the change is carried as a GET and the drawer is
           re-rendered — never a submit, which would SAVE the system, and
           switching a program to read its tabs is not an intention to save.

           This used to listen on `blur`, and that handler NEVER RAN. The
           visible control is a painted `.field-control` button; clicking a row
           in its menu sets `select.value` and fires `change`, but focus never
           lands on the hidden `<select>`, so it never blurs. Measured in the
           drawer: `{change:1, blur:0}` — pick CCWS and the drawer keeps OCWS's
           41 columns, its 8 monitoring units and its 11 standard parameters.
           `change` is the event the picker actually emits. */
        var typePicker = document.getElementById('f-system_type');
        if (typePicker) {
            /* What the reader has already decided about WHICH system this is
               is not part of what changes with the program: the customer, the
               plant and the name they typed survive the re-render. Losing a
               typed name to a program switch is the reload's own fault, not a
               consequence of the choice. */
            var KEEP = ['seCustomer', 'plant_id', 'name'];
            var stash = 'ekcsr:sysdraft';
            var readDraft = function () {
                try { return JSON.parse(sessionStorage.getItem(stash) || '{}'); } catch (e) { return {}; }
            };
            var keepFields = function () {
                var got = readDraft();
                KEEP.forEach(function (n) {
                    /* `seCustomer` carries no `name`: it is a UI-only control,
                       the record's link is plant_id. Select by id, name second. */
                    var el = drawer.querySelector('[id="' + n + '"]') || drawer.querySelector('[name="' + n + '"]');
                    if (el && el.value) got[n] = el.value;
                });
                /* A chemical name shared by both programs is KEPT across the
                   switch — the user's own decision (2B): switching the program
                   to read its tabs is not an instruction to forget a name both
                   catalogues carry. The re-render cannot keep it by itself (the
                   new panel is painted from the empty record), so each set's
                   name travels with the draft and is put back below when the
                   new program's picker offers it. A name the new program does
                   NOT carry is deliberately dropped. */
                got.chem = [].map.call(
                    drawer.querySelectorAll('[data-se-panel="chemical"] [data-chem-name]'),
                    function (s) { return s.value; });
                /* The WATER side survives a program switch the way the mockup
                   keeps it (master.html:4265-4273): the ticks, the limits and
                   the trace flags are the reader's work, and only the CARD a
                   row falls in changes with the program. The switch re-renders
                   the drawer from the empty record, so without this every limit
                   typed and every hand-picked tick was lost. `preselect` travels
                   too: with it OFF the checked set is whatever the reader chose,
                   kept only where the parameter exists in the new program. */
                var pre = document.querySelector('[data-wq-preselect]');
                got.pre = pre ? !!pre.checked : null;
                got.water = {};
                [].forEach.call(
                    drawer.querySelectorAll('[data-se-panel="water"] [data-wq-row]'),
                    function (row) {
                        var cb = row.querySelector('input[type=checkbox][name$="[on]"]');
                        if (!cb) return;
                        var key = (/water\[params\]\[([^\]]+)\]/.exec(cb.name) || [])[1];
                        if (!key) return;
                        var lo = row.querySelector('input[name$="[lo]"]');
                        var hi = row.querySelector('input[name$="[hi]"]');
                        var tr = row.querySelector('input[type=checkbox][name$="[trace]"]');
                        got.water[key] = {
                            on: cb.checked,
                            lo: lo ? lo.value : '',
                            hi: hi ? hi.value : '',
                            trace: tr ? tr.checked : false,
                        };
                    });
                try { sessionStorage.setItem(stash, JSON.stringify(got)); } catch (e) {}
            };
            var restoreChemNames = function (got) {
                if (!got || !got.chem) return;
                [].forEach.call(
                    drawer.querySelectorAll('[data-se-panel="chemical"] [data-chem-name]'),
                    function (s, i) {
                        var want = got.chem[i];
                        if (!want || s.value) return;
                        var has = [].some.call(s.options, function (o) { return o.value === want; });
                        if (!has) return;
                        s.value = want;
                        s.dispatchEvent(new Event('change', { bubbles: true }));
                    });
            };
            var restoreFields = function () {
                var got = readDraft();
                KEEP.forEach(function (n) {
                    var el = drawer.querySelector('[id="' + n + '"]') || drawer.querySelector('[name="' + n + '"]');
                    if (!el || el.value || !got[n]) return;
                    el.value = got[n];
                    /* the plant list is narrowed by the customer, and the
                       painted mirror reads the select's value — both have to
                       be told, or the drawer shows "Select a plant" over a
                       plant that is in fact chosen */
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                });
                restoreChemNames(got);
                restoreWater(got);
            };

            /* Put the reader's water work back onto the new program's rows.
               The rows themselves are the NEW program's (the server painted
               them), so a parameter the program does not carry simply has no
               row and is dropped — which is the mockup's rule too. */
            var restoreWater = function (got) {
                if (!got || !got.water) return;
                var pre = document.querySelector('[data-wq-preselect]');
                if (pre && got.pre === false) {
                    /* Preselect OFF: the reader's own choices win, so clear the
                       seeded Standard tick before re-applying them */
                    pre.checked = false;
                    [].forEach.call(
                        drawer.querySelectorAll('[data-se-panel="water"] [data-wq-row]'),
                        function (row) {
                            var cb = row.querySelector('input[type=checkbox][name$="[on]"]');
                            if (cb) { cb.checked = false; row.classList.add('off'); }
                        });
                }
                [].forEach.call(
                    drawer.querySelectorAll('[data-se-panel="water"] [data-wq-row]'),
                    function (row) {
                        var cb = row.querySelector('input[type=checkbox][name$="[on]"]');
                        if (!cb) return;
                        var key = (/water\[params\]\[([^\]]+)\]/.exec(cb.name) || [])[1];
                        var want = got.water[key];
                        if (!want) return;
                        /* Preselect ON: the new program's Standard set is the
                           tick, and a kept "off" must not undo it */
                        if (!(pre && got.pre !== false && row.hasAttribute('data-wq-std'))) {
                            cb.checked = !!want.on;
                        }
                        row.classList.toggle('off', !cb.checked);
                        var lo = row.querySelector('input[name$="[lo]"]');
                        var hi = row.querySelector('input[name$="[hi]"]');
                        var tr = row.querySelector('input[type=checkbox][name$="[trace]"]');
                        if (lo && want.lo) lo.value = want.lo;
                        if (hi && want.hi) hi.value = want.hi;
                        if (tr) tr.checked = !!want.trace;
                    });
            };

            var startType = typePicker.value;
            typePicker.addEventListener('change', function () {
                var next = this.value;
                if (!next || next === startType) return;
                startType = next;
                keepFields();
                /* tell the unload handler this departure is the switch, so it
                   does not clear the draft we just wrote */
                window.__sysSwitch = true;
                var url = new URL(location.href);
                url.searchParams.set('system_type', next);
                location.href = url.toString();
            });
            restoreFields();

            /* The draft is for ONE program switch, not for the next visit.
               Left behind, it survived the drawer being closed, so a fresh
               "Add system" came up already holding the last customer, plant and
               name — the form the reader expects to be blank. Cleared here, and
               again whenever the drawer is dismissed, so nothing outlives the
               session it belongs to. */
            try { sessionStorage.removeItem(stash); } catch (e) {}
            var clearDraft = function () {
                try { sessionStorage.removeItem(stash); } catch (e) {}
            };
            /* the drawer's own two controls: Save (a submit) and Cancel */
            var cancelBtn = drawer.querySelector('[data-se-cancel], .mfoot .btn:not(.primary)');
            if (cancelBtn) cancelBtn.addEventListener('click', clearDraft);
            window.addEventListener('beforeunload', function () {
                /* a program switch sets a flag first; anything else is leaving */
                if (!window.__sysSwitch) clearDraft();
            });
        }

        /* ── View: the same panel, locked ────────────────────────────────────
           The mockup's `.mbox.viewing` hides the three controls that ADD rows
           (`Add Set`, `Add parameter`) and greys every value, because a reader
           pressing View means "show me the system", not "let me retype it".
           The lock goes on LAST — after the make-up toggle has enabled or
           disabled COC and after every panel has painted — otherwise a later
           paint re-enables a control on a page that says nothing can change.
           A `fieldset[disabled]` would be shorter, but it would also disable
           the two flag toggles the reader may want to READ. */
        var form = drawer.querySelector('form');        if (form && form.dataset.readonly === '1') {
            [].forEach.call(
                drawer.querySelectorAll('[data-set-add], [data-water-add], [data-add-row]'),
                function (el) { el.hidden = true; }
            );
            [].forEach.call(
                drawer.querySelectorAll('input:not([type=hidden]), select, textarea'),
                function (el) { el.disabled = true; }
            );
            /* `.viewing` is the mockup's own class: `.mdlg .mbox.viewing input,
               .mdlg .mbox.viewing .field-control { color: var(--muted) }` — a
               disabled input alone still reads at full strength, which looks
               enabled. The rule lives in app.css next to the editor's fields. */
            form.classList.add('viewing');
        }

        /* Escape and a backdrop click both leave without saving.
           The drawer also TAKES and HOLDS the keyboard: measured before this,
           opening it left focus on <body>, so the first Tab went to the shell
           behind the overlay and a keyboard reader had to walk the whole page
           to reach the system they had just opened. */
        var drawerItems = function () {
            return [].slice.call(drawer.querySelectorAll(
                'a[href], button:not(:disabled), input:not([type=hidden]):not(:disabled),' +
                ' select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'
            )).filter(function (el) { return el.offsetParent !== null; });
        };
        var drawerFirst = drawer.querySelector('#seName')
                        || drawer.querySelector('#f-name')
                        || drawerItems()[0];
        if (drawerFirst) drawerFirst.focus();

        /* Close, ✕, Escape, backdrop: the shared helper hides the drawer
           instead of navigating. `.cdlg.on` is the delete confirmation drawn
           on top, and while it is up Escape belongs to IT — the helper checks
           `defaultPrevented`, and the confirm dialog calls preventDefault, so
           the drawer is not closed out from under it. See dialog.js. */
        document.addEventListener('DOMContentLoaded', function () {
            if (!window.ekcsrDialog) return;
            window.ekcsrDialog.init({ dialog: drawer, closeSel: 'a[aria-label="Close"]' });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab' || document.querySelector('.cdlg.on')) return;
            var list = drawerItems();
            if (!list.length) return;
            var i = list.indexOf(document.activeElement);
            if (e.shiftKey && i <= 0) { e.preventDefault(); list[list.length - 1].focus(); }
            else if (!e.shiftKey && (i === -1 || i === list.length - 1)) { e.preventDefault(); list[0].focus(); }
        });

        /* windage / leakage are computed, not typed: 0.05% of circulation in
           every row of the production data that carries both numbers.
           The source is found by NAME, not by a CSS attribute selector — the
           name carries square brackets, which a bare selector would parse as
           the attribute's own syntax and throw on. */
        function derive() {
            [].forEach.call(drawer.querySelectorAll('[data-derived-of]'), function (el) {
                var want = 'operating[' + el.dataset.derivedOf + ']';
                var src = [].filter.call(drawer.querySelectorAll('input'), function (i) { return i.name === want; })[0];
                var n = src ? parseFloat(src.value) : NaN;
                var shown = isFinite(n)
                    ? String(Math.round(n * parseFloat(el.dataset.derivedFactor) * 1000) / 1000)
                    : '—';
                el.textContent = shown;
                /* the paper is not the record: the hidden input beside it is
                   what Save posts, so it has to follow the figure on screen */
                var out = drawer.querySelector('[data-derived-out="' + el.id + '"]');
                if (out) out.value = shown === '—' ? '' : shown;
            });
        }
        drawer.addEventListener('input', function (e) {
            if (e.target.hasAttribute('data-derived-source')) derive();
        });
        derive();
    })();
</script>
