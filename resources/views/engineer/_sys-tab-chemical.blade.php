{{--
    Chemical information: dosing sets.

    A system does not dose one chemical, it doses a set — a corrosion inhibitor,
    a biocide, a scale control — and each has its own pump, tank and method. So
    the tab is a list of sets, not a list of fields, and the reader steps through
    them with the buttons above the grid.

    Which fields a set shows depends on its injection method: a Slugdose is
    dumped in batch and has no continuous pump reading, a Continue has no
    frequency. The hiding is done twice on purpose — a `data-chem-hide`
    attribute paints the first frame correctly without waiting for script, and
    the listener keeps it right when the method picker changes.
--}}
@php
    use App\Support\SystemConfig;

    $fields = SystemConfig::chemicalFields();
    $methods = SystemConfig::INJECTION_METHODS;
    $optional = SystemConfig::CHEMICAL_OPTIONAL;

    /* a system that has never been configured opens on an empty set rather than
       on nothing at all: the reader is here to dose something */
    $sets = array_values($chemSets ?: [[]]);
    if (empty($sets)) $sets = [[]];
@endphp

{{-- the mockup's `.sysed-sets` (master.html:175): a set is ONE capsule —
     the name and the × that removes it share the outline, so "which set does
     this × belong to" never has to be guessed. The app drew them as two
     separate chips with a 6px gap, which read as a name and a delete button
     for something else. --}}
<div class="sysed-sets">
    @foreach ($sets as $i => $set)
        <span class="setcap {{ $i === 0 ? 'on' : '' }}">
            <button type="button" data-set-button="{{ $i }}" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}"
                    class="chem-set">Set {{ $i + 1 }}</button>
            @if (count($sets) > 1)
                <span class="x" role="button" tabindex="0" data-set-remove="{{ $i }}"
                      aria-label="Remove set {{ $i + 1 }}">
                    <x-icon name="x" />
                </span>
            @endif
        </span>
    @endforeach
    {{-- plain text, not an <x-icon>: the mockup writes the button as
         `'+ Add Set'` (master.html:3712) and lets the text sit on one line. An
         inline SVG is a flex item of its own, so with `.sysed-sets button` not
         declaring `display:inline-flex` the icon wrapped above the label and
         the button grew two lines tall. --}}
    <button type="button" data-set-add class="add">+ Add Set</button>
</div>

@foreach ($sets as $i => $set)
    @php $method = $set['method'] ?? ''; $setEmpty = blank($method) && blank($set['name'] ?? null); @endphp
    {{-- A set the reader never filled is not a question: it is the empty
         "Set 1" the form starts with. Its `name` was still painted `required`,
         and because the panel is `hidden` the browser refused Save with a
         "Please select an item in the list" tooltip on a control nobody could
         see — measured: clicking Save did nothing at all, no message on screen,
         no request in the log. Demanding nothing of an untouched set is what
         makes Save work on a system that has no chemical to dose. --}}
    <div data-set-panel="{{ $i }}" class="{{ $i === 0 ? '' : 'hidden' }}" @if ($setEmpty) data-set-empty="1" @endif>
        <div class="sysed-grid">
            @foreach ($fields as $field)
                @php
                    [$key, $label, $unit] = $field;
                    $id = "chem-$i-$key";
                    $v = $set[$key] ?? '';
                    /* `chemShown` / `chemRequired`, copied from the mockup
                       (master.html:3462-3476). Before a method is picked only
                       the TWO questions that decide the rest are on screen —
                       the production form's disabled eleven-field preamble has
                       no function, because nothing in it can be filled. */
                    $isHidden = ! SystemConfig::chemicalShown($key, $method);
                    $required = SystemConfig::chemicalRequired($key, $method);
                @endphp
                {{-- `div.f`, never `label`: a wrapping `label` hands its own
                     `font-weight:600` to the control inside it, which made every
                     value in this panel bold while the mockup keeps the caption
                     bold and the value regular. It also nests a control in a
                     caption, which is invalid HTML. --}}
                <div class="f {{ $isHidden ? 'hidden' : '' }}" data-chem-field="{{ $key }}">
                    <label for="{{ $id }}">
                        {{ $label }}<span class="rq" aria-hidden="true" hidden>*</span>
                    </label>

                    @if ($key === 'name')
                        {{-- The picker is the catalogue FOR THIS PROGRAM, not the
                             whole inventory. A name offered under OCWS is not the
                             same list as the one under BWS — handing every set
                             all 376 names is how a BWS system came to be dosed
                             with a cooling-water product. `data-chem-name` and
                             the option data let the program picker at the top of
                             this editor swap the list when the program changes. --}}
                        <select id="{{ $id }}" name="chem_sets[{{ $i }}][name]" class="field"
                                data-required-on data-chem-name>
                            {{-- `data-row`: the mockup's `opts()` (master.html:3509)
                                 writes the prompt as value="Select chemical name",
                                 so its `value === ''` test misses it and the row
                                 paints like any other option — 34px, 12.5px, no
                                 uppercase band. Keeping value="" here (so the
                                 field still posts empty) while telling the picker
                                 this is a row reproduces that: same look, same
                                 reset. --}}
                            <option value="" data-row>Select chemical name</option>
                            @foreach ($chemicals as $name)
                                <option value="{{ $name }}" @selected((string) $v === $name)>{{ $name }}</option>
                            @endforeach
                        </select>
                    @elseif ($key === 'method')
                        {{-- the method is locked until a chemical is named, as the
                             production form has it: the list of methods does not
                             depend on the chemical, but the ORDER of decisions
                             does — what, then how (master.html:3732) --}}
                        <select id="{{ $id }}" name="chem_sets[{{ $i }}][method]" class="field"
                                data-chem-method data-chem-set="{{ $i }}"
                                @disabled(($set['name'] ?? '') === '')>
                            <option value="" data-row>Select injection method</option>
                            @foreach ($methods as $m)
                                <option value="{{ $m }}" @selected((string) $v === $m)>{{ $m }}</option>
                            @endforeach
                        </select>
                    @elseif (in_array($key, ['freq'], true))
                        {{-- A picker, not a text box: the live form's Slugdose
                             frequency is one of five fixed intervals
                             (`SystemConfig::INJECTION_FREQUENCIES`), and a free
                             box let a set be saved with "monthly" or "3x/day"
                             that no report can match. The list is only offered
                             under Slugdose — under any other method the field
                             is hidden anyway, but a stored value from a method
                             the reader moved away from must still show, so it
                             is kept as an option when it is not in the
                             catalogue. --}}
                        @php
                            $freqs = SystemConfig::INJECTION_FREQUENCIES;
                            $extraFreq = ($v !== '' && ! in_array($v, $freqs, true)) ? $v : null;
                        @endphp
                        <select id="{{ $id }}" name="chem_sets[{{ $i }}][{{ $key }}]" class="field"
                                data-chem-freq>
                            <option value="" data-row>Select injection frequency</option>
                            @foreach ($freqs as $fq)
                                <option value="{{ $fq }}" @selected((string) $v === $fq)>{{ $fq }}</option>
                            @endforeach
                            @if ($extraFreq)
                                <option value="{{ $extraFreq }}" selected>{{ $extraFreq }}</option>
                            @endif
                        </select>
                    @else
                        <span class="unit-input">
                            <input id="{{ $id }}" type="number" step="any" name="chem_sets[{{ $i }}][{{ $key }}]"
                                   value="{{ $v }}" class="field" data-required-on @if ($required) required @endif>
                            @if ($unit)<span class="unit-chip">{{ $unit }}</span>@endif
                        </span>
                    @endif
                </div>
            @endforeach

            {{-- which question is still open, said instead of standing a
                 screenful of boxes nobody can fill — the mockup's `#chemHint`
                 (master.html:3752).

                 INSIDE the grid, spanning one column, exactly as the mockup
                 paints it: `paintChem()` appends `.fnote.chem-hint` to
                 `#seChem`, which IS the grid, so the note is one column wide
                 under the name field rather than a full-width band. --}}
            <p class="fnote chem-hint" data-chem-hint></p>
        </div>
    </div>
@endforeach

<script>
    (function () {
        /* which method hides which fields — the production `L` map, read the
           right way round. Sent from PHP so the two can never disagree. */
        var HIDDEN = @json(collect(App\Support\SystemConfig::INJECTION_METHODS)
            ->mapWithKeys(fn ($m) => [$m => App\Support\SystemConfig::chemicalHidden($m)]));
        var FIELDS = @json(App\Support\SystemConfig::chemicalFields());
        /* the four program lists, keyed by the treatment program the reader
           picked at the top of the editor — the mockup's `chemNamesFor(type)` */
        var NAMES = @json($chemicalsByProgram ?? []);

        /* `applyMethod` mirrors the mockup's `paintChem` (master.html:3718) in
           the two rules that decide what the tab is even asking:
             1. before a method is chosen only `name` and `method` are on screen
             2. after it, the method's own set decides
           Hiding with a class was not enough once rule 1 exists: the input has
           to stop posting as well, or a set saved as Slugdose keeps the pump
           reading of the Continue it used to be. */
        /* `chemRequired`, ported verbatim (master.html:3474):
             1. a field the method does not ask for        → never required
             2. `on`                                       → only Intermittent
             3. `dosage`                                   → only Slugdose
             4. gravity / concentration are asked, never refused
             5. under Slugdose, tank + gravity + concentration ride along free
           With no method chosen nothing is required — the two questions on
           screen are the only ones the reader can answer. */
        var OPTIONAL = ['grav', 'conc'];
        var EE = ['tank', 'grav', 'conc'];
        /* no `if (!method) return false` here: the mockup's `chemRequired`
           (master.html:3467) has none, so Chemical name and Injection method
           carry their star before anything is chosen. Adding that guard made
           both of the tab's first two questions look optional. */
        function required(key, method) {
            if (key === 'on') return method === 'Intermittent';
            if (key === 'dosage') return method === 'Slugdose';
            if (OPTIONAL.indexOf(key) > -1) return false;
            if (method === 'Slugdose' && EE.indexOf(key) > -1) return false;
            return true;
        }

        /* published so the drawer's tab switch can re-ask when the Chemical
           panel is opened — the star and `required` of a field depend on the
           panel being visible, and a value typed while the tab was closed must
           not keep the state the closed panel decided */
        window.__chemApply = applyMethod;

        function applyMethod(scope) {
            var sel = scope.querySelector('[data-chem-method]');
            if (!sel) return;
            var method = sel.value;
            var hide = HIDDEN[method] || [];
            var nothing = method === '';

            [].forEach.call(scope.querySelectorAll('[data-chem-field]'), function (el) {
                var key = el.dataset.chemField;
                var off = nothing ? (key !== 'name' && key !== 'method')
                    : hide.indexOf(key) !== -1;
                el.classList.toggle('hidden', off);
                [].forEach.call(el.querySelectorAll('input,select'), function (f) { f.disabled = off; });
                /* The star marks what the form will refuse without, and the
                   rule for that depends on the METHOD — which is only known
                   after a click. The mockup recomputes it inside `paintChem`
                   (chemRequired, master.html:3474); Blade cannot, because it
                   paints the open panel once with no method yet. Rendering it
                   server-side is why the mockup showed "Dosing pump-1
                   capacity *" and the app showed the same label bare. */
                var star = el.querySelector('.rq');
                if (star) star.hidden = off || !required(key, method);
                /* a field that is off is also not required — otherwise the
                   browser blocks Save on a box the reader cannot reach */
                [].forEach.call(el.querySelectorAll('[data-required-on]'), function (f) {
                    f.required = !off && required(key, method);
                });
            });

            /* A control the reader cannot see must never be required.
               Two cases reach this line: a set nobody has touched (the empty
               "Set 1" the form opens with) and any set whose tab is currently
               closed. A required control inside `hidden` makes the browser
               refuse Save with its tooltip printed on a box that is not on
               screen — measured as a Save that did nothing: no message, no
               request in the log, no row in the table. Requirement follows
               visibility.

               "Untouched" is read from the CONTROLS, not from a marker that
               has to be cleared: it used to be an attribute written at render
               and removed by the `else` branch below, so a set that was empty
               when painted stayed marked for as long as the attribute was
               there — and a name picked afterwards still left every star dark
               and every box non-required. Measured after choosing a name and
               Continue: 13 fields, all 13 `rq` hidden, all 13 `required:false`,
               where the mockup stars four. Asking the controls cannot drift. */
            /* Is this set's tab on screen? The answer is `on`, NOT `hidden`:
               the drawer toggles `.on` on `.sysed-panel` and leaves the
               `hidden` class that Blade painted there for good, so
               `.sysed-panel.hidden.on` is what an OPEN panel carries — and
               reading `hidden` called every open tab closed. Measured on the
               Chemical tab: the panel was `.sysed-panel hidden on`, its nine
               fields visible on screen, and every star and every `required`
               still switched off because this line said "closed". CSS settles
               it: `.sysed-panel{display:none}` and `.sysed-panel.on{display:flex}`. */
            /* Read the name picker FIRST. It used to be declared further down
               (`var nameSel = …` next to "lock the method until a name is
               picked"), and `var` hoists the NAME but not the VALUE — so the
               `untouched` test below ran against `undefined` on every call,
               decided "nobody has filled this set", and cleared the star and
               `required` from all thirteen fields. Measured on the Chemical
               tab with a name and Continue chosen: every field `-/-/-`, where
               the same rule outside the function stars four. One declaration,
               at the top, is the whole fix. */
            var nameSel = scope.querySelector('[name$="[name]"]');

            /* Is this set's tab on screen? The answer is `on`, NOT `hidden`:
               the drawer toggles `.on` on `.sysed-panel` and leaves the
               `hidden` class that Blade painted there for good, so
               `.sysed-panel.hidden.on` is what an OPEN panel carries — and
               reading `hidden` called every open tab closed. CSS settles it:
               `.sysed-panel{display:none}` and `.sysed-panel.on{display:flex}`. */
            var tabEl = scope.closest('[data-se-panel]');
            var closed = !tabEl || !tabEl.classList.contains('on');
            var untouched = !nameSel || nameSel.value === '';
            if (closed || untouched) {
                [].forEach.call(scope.querySelectorAll('[data-required-on]'), function (f) { f.required = false; });
                [].forEach.call(scope.querySelectorAll('.rq'), function (s) { s.hidden = true; });
            }

            /* the method picker is locked until a chemical is named, the
               production form's order of decisions (master.html:3732) */
            sel.disabled = !nameSel || nameSel.value === '';

            /* The frequency is a picker built from a fixed catalogue
               (`INJECTION_FREQUENCIES`), so it is a separate node from the two
               text boxes — its list was painted by Blade for the method the
               server last saw, and the panel is not re-rendered when the reader
               picks another. Repaint the painted mirror from the live <select>
               so the open menu agrees with it, the same way the program picker's
               chemical-name list is refreshed. */
            scope.querySelectorAll('[data-chem-freq]').forEach(function (s) {
                if (window.refreshSelect) window.refreshSelect(s);
            });

            /* the tab says which question is still open instead of standing a
               screenful of boxes nobody can fill (master.html:3752) */
            var note = scope.querySelector('[data-chem-hint]');
            if (note) {
                var msg = '';
                if (!nameSel || nameSel.value === '') {
                    msg = 'Choose a chemical name first — the injection method opens once it is known.';
                } else if (nothing) {
                    msg = 'Choose an injection method — the fields it needs follow from it.';
                }
                note.textContent = msg;
                note.classList.toggle('hidden', msg === '');
            }
        }

        document.querySelectorAll('[data-set-panel]').forEach(function (panel) {
            applyMethod(panel);
            panel.addEventListener('change', function (e) {
                if (e.target.matches('[data-chem-method]')
                    || e.target.matches('[name$="[name]"]')) applyMethod(panel);
            });
        });

        /* Changing the treatment program re-files every name picker. The list is
           the program's own, and a name the new program does NOT carry is
           RESET: KURIZET S-112 belongs to the cooling catalogue, so offering it
           on a boiler system is a name that system cannot dose and the API
           would reject. A name both programs carry (KURITA S-206, NaOH-48%,
           NaOCl-10%Cl2 — see ChemicalCatalogue) is kept, because switching the
           program to read its other tabs is not an instruction to forget it. */
        function refileNames(program) {
            var list = NAMES[program];
            if (!list) return;
            document.querySelectorAll('[data-chem-name]').forEach(function (sel) {
                var keep = list.indexOf(sel.value) > -1 ? sel.value : '';
                var html = '<option value="" data-row>Select chemical name</option>';
                list.forEach(function (n) {
                    html += '<option value="' + n.replace(/"/g, '&quot;') + '"'
                        + (n === keep ? ' selected' : '') + '>' + n.replace(/</g, '&lt;') + '</option>';
                });
                sel.innerHTML = html;
                if (keep === '') sel.value = '';
                /* The painted control is a SEPARATE node built from these
                   options — rewriting `innerHTML` leaves it holding the old
                   list, so the open menu kept offering OCWS names on a BWS
                   system. Rebuild it from the new options. */
                if (window.refreshSelect) window.refreshSelect(sel);
            });
        }
        /* The program picker is the SELECT ITSELF, found by its own id.
           `document.querySelector('[data-program]')` matched the drawer first —
           the wrong node — and the select is `position:absolute; opacity:0`
           behind a display button, so its `change` never reached a listener
           bound to the element the reader actually clicks. Delegation on the
           drawer catches the event wherever it is finally fired from. */
        var drawerEl = document.querySelector('#systemDrawer') || document;
        function refileAll() {
            var sel = document.getElementById('f-system_type')
                || drawerEl.querySelector('select[name="system_type"]');
            if (sel && NAMES[sel.value]) refileNames(sel.value);
        }
        drawerEl.addEventListener('change', function (e) {
            if (e.target && e.target.name === 'system_type') refileNames(e.target.value);
        });
        refileAll();

        var buttons = [].slice.call(document.querySelectorAll('[data-set-button]'));
        var panels = [].slice.call(document.querySelectorAll('[data-set-panel]'));
        function show(i) {
            buttons.forEach(function (b) {
                var on = Number(b.dataset.setButton) === i;
                /* the blue lives on the CAPSULE, not on its name button: the
                   mockup's `.setcap.on` turns the whole outline blue so the ×
                   and the name read as one control */
                b.closest('.setcap').classList.toggle('on', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            panels.forEach(function (p) { p.classList.toggle('hidden', Number(p.dataset.setPanel) !== i); });
        }
        buttons.forEach(function (b) {
            b.addEventListener('click', function () { show(Number(b.dataset.setButton)); });
        });

        /* Adding a set clones the first set's markup, which carries index 0's
           names. The clone is re-indexed so the two do not overwrite each other
           on save. */
        /* Removing a set leaves a GAP in the numbering: the capsules are
           painted from an index, so dropping "Set 2" left the row reading
           "Set 1, Set 3" and the surviving panels posting as `[0]` and
           `[2]`. The stored block was still correct — `settingsPayload`
           collects the sets into a list — but the screen claimed a set was
           missing. Renumbering after every removal keeps what the reader
           reads and what the form posts the same thing. */
        var renumber = function () {
            var caps = [].slice.call(document.querySelectorAll('[data-se-panel="chemical"] .setcap'));
            caps.forEach(function (cap, n) {
                var b = cap.querySelector('[data-set-button]');
                var xr = cap.querySelector('[data-set-remove]');
                if (b) {
                    b.textContent = 'Set ' + (n + 1);
                    b.dataset.setButton = n;
                }
                if (xr) {
                    xr.dataset.setRemove = n;
                    xr.setAttribute('aria-label', 'Remove set ' + (n + 1));
                }
            });
            var ps = [].slice.call(document.querySelectorAll('[data-se-panel="chemical"] [data-set-panel]'));
            ps.forEach(function (panel, n) {
                panel.dataset.setPanel = n;
                [].forEach.call(panel.querySelectorAll('[name]'), function (el) {
                    el.name = el.name.replace(/^chem_sets\[\d+\]/, 'chem_sets[' + n + ']');
                });
                [].forEach.call(panel.querySelectorAll('[id^="chem-"]'), function (el) {
                    el.id = el.id.replace(/^chem-\d+-/, 'chem-' + n + '-');
                });
                [].forEach.call(panel.querySelectorAll('label[for^="chem-"]'), function (l) {
                    l.setAttribute('for', l.getAttribute('for').replace(/^chem-\d+-/, 'chem-' + n + '-'));
                });
                var m = panel.querySelector('[data-chem-method]');
                if (m) m.dataset.chemSet = n;
            });
        };

        var addBtn = document.querySelector('[data-set-add]');
        if (addBtn) addBtn.addEventListener('click', function () {
            var first = document.querySelector('[data-set-panel]');
            if (!first) return;
            var i = document.querySelectorAll('[data-set-panel]').length;
            var clone = first.cloneNode(true);
            clone.dataset.setPanel = i;
            clone.classList.add('hidden');
            [].forEach.call(clone.querySelectorAll('[name]'), function (el) {
                el.name = el.name.replace(/^chem_sets\[\d+\]/, 'chem_sets[' + i + ']');
                el.value = '';
                if (el.type === 'checkbox') el.checked = false;
            });
            first.parentNode.appendChild(clone);
            /* every label's `for` must follow the new ids, or the second set's
               fields point at the first set's controls */
            [].forEach.call(clone.querySelectorAll('label[for]'), function (l) {
                var f = l.getAttribute('for');
                l.setAttribute('for', f.replace(/^chem-0-/, 'chem-' + i + '-'));
            });
            [].forEach.call(clone.querySelectorAll('[id^="chem-0-"]'), function (el) {
                el.id = el.id.replace(/^chem-0-/, 'chem-' + i + '-');
            });
            var method = clone.querySelector('[data-chem-method]');
            if (method) method.dataset.chemSet = i;
            /* The `change` listener that re-decides what the tab asks for was
               bound at startup, over the panels that existed then — and this
               clone is not one of them. Its name picker therefore never
               unlocked its method picker: measured on a second set, the method
               stayed `disabled:true` after a name was chosen, so the control
               could not be filled, posted nothing, and the set reached the
               server holding a name and no method. Bind it per panel here. */
            clone.addEventListener('change', function (e) {
                if (e.target.matches('[data-chem-method]')
                    || e.target.matches('[name$="[name]"]')) applyMethod(clone);
            });
            applyMethod(clone);

            /* a new set is a new CAPSULE: name + its own ×, sharing one
               outline (the mockup's `.setcap`, master.html:185) */
            var cap = document.createElement('span');
            cap.className = 'setcap';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'chem-set';
            btn.dataset.setButton = i;
            btn.setAttribute('aria-pressed', 'false');
            btn.textContent = 'Set ' + (i + 1);
            btn.addEventListener('click', function () { show(i); });
            var x = document.createElement('span');
            x.className = 'x';
            x.setAttribute('role', 'button');
            x.tabIndex = 0;
            x.dataset.setRemove = i;
            x.setAttribute('aria-label', 'Remove set ' + (i + 1));
            x.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
            /* The × belongs on the FIRST set as well once a second exists — the
               server-side markup hides it only while there is a single set
               (see the count(sets) > 1 test above), and a set added here is a
               second set. Without this the first capsule kept its `on` styling
               and no ×, so once two sets were open the reader could remove only
               the newer one, and could never get back to one. */
            var firstCap = document.querySelector('.setcap');
            if (firstCap && !firstCap.querySelector('[data-set-remove]')) {
                var x0 = document.createElement('span');
                x0.className = 'x';
                x0.setAttribute('role', 'button');
                x0.tabIndex = 0;
                x0.dataset.setRemove = 0;
                x0.setAttribute('aria-label', 'Remove set 1');
                x0.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
                x0.addEventListener('click', function () {
                    var p0 = document.querySelector('[data-set-panel]');
                    var c0 = x0.closest('.setcap');
                    if (c0) c0.remove();
                    if (p0) p0.remove();
                    buttons = buttons.filter(function (b) { return b !== firstCap.querySelector('[data-set-button]'); });
                    panels = panels.filter(function (p) { return p !== p0; });
                    if (panels.length) { renumber(); show(0); } else addBtn.click();
                });

                firstCap.appendChild(x0);
            }
            cap.appendChild(btn);
            cap.appendChild(x);
            addBtn.before(cap);
            buttons.push(btn);
            panels.push(clone);
            /* × removes the SET, which is a capsule AND its panel. Removing
               only the capsule left the panel — and every input in it — in the
               DOM, so the set was still posted and still saved: the reader saw
               "Set 2" disappear while its chemical kept being filed. Measured
               before the fix: `chem_sets[1][name]` still present after ×. */
            x.addEventListener('click', function () {
                var panel = clone;
                var host = x.closest('.setcap');
                if (host) host.remove();
                if (panel && panel.parentNode) panel.remove();
                buttons = buttons.filter(function (b) { return b !== btn; });
                panels = panels.filter(function (p) { return p !== panel; });
                /* nothing left to show means the tab would be blank; fall back
                   to the first surviving set, or re-seed one from the template */
                if (panels.length) { renumber(); show(0); }
                else addBtn.click();
            });
            show(i);
        });
    })();
</script>
