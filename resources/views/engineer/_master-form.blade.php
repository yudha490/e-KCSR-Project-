@php
    /* Value readers for the four kinds that are not a straight column read. */
    $value = function (string $col) use ($record, $tab) {
        return match ($col) {
            /* ONE section per customer (the mockup's own rule, master.html:1281).
               The column is still a list; a settled record is the list with
               nought or one entry, and the picker edits that one entry. */
            'sales_sections' => implode(', ', (array) ($record->sales_sections ?? [])),
            'programs' => $record->programs ?? [],
            /* A plant's province and city have no column: they sit in the
               `settings` JSON block, which is where this tab's Location cell
               already reads them from (see _row-plants.blade.php). A CUSTOMER
               has real `province`/`city` columns, and reading those off
               `settings` instead left both boxes blank on every Edit — measured,
               the Save then refused with "Please fill out this field" on two
               fields the record already held. */
            'province', 'city' => $tab === 'plants'
                ? (($record->settings ?? [])[$col] ?? null)
                : $record->{$col},
            default => $record->{$col},
        };
    };
    $old = fn (string $col) => old($col, $value($col));
    /* The autofill switch copies the customer's address, province and city
       into the three boxes below it — the same promise the live Add Plant
       makes (mockup/master.html:2535). It is disabled until a customer is
       picked, because there is nothing to copy from until then. The values
       come off the customer records this page already loads. */
    $plantCustomers = $customers->mapWithKeys(fn ($c) => [$c->id => [
        'addr' => (string) $c->hq_address,
        'prov' => (string) $c->province,
        'city' => (string) $c->city,
    ]]);
    /* The year picker runs from the floor the live form accepts to this one,
       newest first: choosing a customer's start year means picking from the
       recent end far more often than scrolling back a century. */
    $years = range((int) date('Y'), 1900);

    /* GROUP THE FIELDS. The mockup's customer dialog is not one flat grid: it
       is `fsec()` blocks — Customer, Commercial, Sales Team, PICs, Additional
       fields — and the group names are what let the eye stop every few fields
       instead of running the whole dialog in one breath (master.html:2361).
       The layout travels in the field list itself: a field whose hint starts
       `section:` opens a new group, so the spec and the screen cannot drift.

       Fields before the first marker land in a group with no name, which is
       exactly what a one-group form (plants) should look like. */
    $groups = [];
    foreach ($fields as $f) {
        $hint = $f[6] ?? null;
        if (is_string($hint) && str_starts_with($hint, 'section:')) {
            $groups[] = ['title' => substr($hint, 8), 'fields' => []];
            $f[6] = null;
        } elseif (! $groups) {
            $groups[] = ['title' => null, 'fields' => []];
        }
        $groups[count($groups) - 1]['fields'][] = $f;
    }
@endphp

@foreach ($groups as $group)
    <div class="{{ $loop->first ? '' : 'mt-5 border-t border-rule pt-[18px]' }}">
        @if ($group['title'])
            <h3 class="mb-3 text-[11px] font-bold uppercase tracking-[.11em] text-ink">{{ $group['title'] }}</h3>
        @endif
<div class="grid {{ $tab === 'chemicals' ? 'grid-cols-3' : 'grid-cols-2' }} gap-x-[18px] gap-y-4">
    @foreach ($group['fields'] as $f)
        @php
            /* An extra slot past `hint` carries the box's own placeholder. It
               cannot share `hint`'s slot: that one already holds the block
               marker (`section:Customer`), and a field that opened a group
               would lose its hint the moment the two tried to live together. */
            [$col, $label, $kind, $req, $span, $options, $hint, $ph] = $f + [null, null, 'text', false, '', null, null, null];
            $id = 'f-' . $col;
            /* The mockup prints a hint in every empty box (`ph`, CUSTOMER_SPEC
               master.html:2369-2387, PLANT_SPEC :2506-2523) — "PT Example
               Company" on a name, "Banten" on a province, "Street, city,
               province" on an address. */
            $ph = is_string($ph) ? $ph : null;
            /* A brand-new record has no stored name to print beside its file
               button — the mockup prints "No file chosen" there. */
            $existing = $col === 'banner_image' && ! empty($record->banner_path ?? null)
                ? basename((string) $record->banner_path) : null;
        @endphp

        <label for="{{ $id }}" class="block {{ $span }}">
            <span class="field-label">{{ $label }}@if ($req) <span class="text-bad" aria-hidden="true">*</span>@endif</span>

            @switch($kind)
                @case('programs')
                    {{-- Chips, not tick boxes: the tick box only said "off", the
                         chip says "on" with the accent fill and a check, so a
                         glance tells which catalogues this name sits in without
                         reading the boxes. The <input> stays a real checkbox —
                         the label is the chip, which keeps keyboard focus and
                         Space working for free. --}}
                    <span class="flex flex-wrap items-center gap-2">
                        @foreach ($systemTypes as $key => $text)
                            <label class="chip">
                                <input type="checkbox" name="{{ $col }}[]" value="{{ $key }}"
                                       class="sr-only" @checked(in_array($key, (array) $old($col), true))>
                                <span class="chip-box" aria-hidden="true">
                                    <span class="chip-plus">+</span>
                                    <span class="chip-tick">✓</span>
                                </span>
                                {{ $key }}
                            </label>
                        @endforeach
                    </span>
                    @break

                @case('select')
                    <select id="{{ $id }}" name="{{ $col }}" class="field" @required($req)>
                        <option value="">Not set</option>
                        @foreach ($options as $o)
                            <option value="{{ $o }}" @selected((string) $old($col) === $o)>{{ $o }}</option>
                        @endforeach
                    </select>
                    @break

                @case('year')
                    {{-- A picker, not a number box. The live form's floor is
                         1900 and the years on a customer run from there to
                         this one; a list is one control and no keyboard. --}}
                    <select id="{{ $id }}" name="{{ $col }}" class="field" @required($req)>
                        <option value="">Not set</option>
                        @foreach ($years as $y)
                            <option value="{{ $y }}" @selected((string) $old($col) === (string) $y)>{{ $y }}</option>
                        @endforeach
                    </select>
                    @break

                @case('section')
                    {{-- ONE, not a set: the mockup says a cell of tags would
                         promise a list the form cannot save. `1`–`9` is the
                         catalogue the access rules are built on. The empty row
                         says "Choose a section", the mockup's own words
                         (fieldHtml, master.html:2048) — "Not set" is the
                         placeholder for the optional pickers, and on a required
                         one it invited the very save that is now refused. --}}
                    <select id="{{ $id }}" name="{{ $col }}" class="field" @required($req)>
                        <option value="">Choose a section</option>
                        @foreach (\App\Support\Reference::values('sections') as $s)
                            <option value="{{ $s }}" @selected((string) $old($col) === $s)>{{ $s }}</option>
                        @endforeach
                    </select>
                    @break

                @case('type')
                    <select id="{{ $id }}" name="{{ $col }}" class="field" @required($req) data-program>
                        <option value="">Not set</option>
                        @foreach ($systemTypes as $key => $text)
                            <option value="{{ $key }}" @selected((string) $old($col) === $key)>{{ $key }} — {{ $text }}</option>
                        @endforeach
                    </select>
                    @break

                @case('customer')
                    <select id="{{ $id }}" name="{{ $col }}" class="field" @required($req)>
                        {{-- A blank first row on Add. Without it the browser
                             settles on the first customer alphabetically, so a
                             plant saved without touching this picker is filed
                             under PT Ajinomoto — a choice nobody made. --}}
                        @if (! $old($col))
                            <option value="">{{ $req ? 'Choose a customer' : 'Not set' }}</option>
                        @endif
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected((string) $old($col) === (string) $c->id)>{{ $c->customer_name }}</option>
                        @endforeach
                    </select>
                    @break

                @case('plant')
                    <select id="{{ $id }}" name="{{ $col }}" class="field" @required($req)>
                        <option value="">Not assigned</option>
                        @foreach ($plants as $p)
                            <option value="{{ $p->id }}" @selected((string) $old($col) === (string) $p->id)>{{ $p->plant_name }}</option>
                        @endforeach
                    </select>
                    @break

                @case('unit')
                    {{-- a picker, not free text: "kgs"/"Kg"/"kilogram" are one
                         quantity spelled three ways in the column stock is read
                         from. The list is production's (_data.js CHEM_UNITS). --}}
                    <select id="{{ $id }}" name="{{ $col }}" class="field" @required($req)>
                        @foreach ($units as $u)
                            <option value="{{ $u }}" @selected((string) $old($col) === $u)>{{ $u }}</option>
                        @endforeach
                    </select>
                    @break

                @case('chem')
                    {{-- A saved name is not retyped: the catalogue IS the list the
                         production pickers offer, so a different spelling is either
                         unknown to the API or a second row for a name that exists.
                         A NEW name is typed once, here, then becomes read-only. --}}
                    <input id="{{ $id }}" type="text" name="{{ $col }}" value="{{ $old($col) }}"
                           class="field {{ $record->exists ? 'bg-surface text-muted' : '' }}"
                           placeholder="{{ $ph ?: 'Example: KURITA S-206' }}" autocomplete="off"
                           @readonly($record->exists) @required($req)>
                    @break

                @case('textarea')
                    {{-- `.field-area`, not `h-auto py-2`: those Tailwind utilities
                         lose to `.field`'s own 38px height and `0 10px` padding
                         (same specificity, source order decides), so the box
                         rendered 38px tall with the browser's resize grip
                         hanging off it. The class carries the mockup's
                         `.addform textarea` measurements. --}}
                    <textarea id="{{ $id }}" name="{{ $col }}" rows="3" class="field field-area" @if($ph) placeholder="{{ $ph }}" @endif>{{ $old($col) }}</textarea>
                    @break

                @case('check')
                    <span class="flex h-10 items-center gap-2.5">
                        <input type="hidden" name="{{ $col }}" value="0">
                        <input id="{{ $id }}" type="checkbox" name="{{ $col }}" value="1"
                               class="h-4 w-4 rounded border-rule text-brand accent-[var(--blue)]"
                               @checked((bool) $old($col))>
                        <span class="text-[12.5px] text-muted">Yes</span>
                    </span>
                    @break

                @case('autofill')
                    {{-- Not a value of its own: it copies the customer's three
                         boxes, so it posts nothing the controller reads and
                         there is no column behind it. Drawn as a 36×20 track
                         like every other boolean (mockup `fieldHtml` renders a
                         `check` as `.sw`; this row is PLANT_SPEC's
                         `kind:'check'` at master.html:2512-2514). The label
                         above already says what it does, so only the note
                         rides under the track. --}}
                    <span class="flex min-h-[38px] items-center">
                        <span class="relative flex-none">
                            <input id="{{ $id }}" type="checkbox" value="1"
                                   data-autofill-from="#f-customer_id"
                                   data-autofill-targets="[name=plant_address],[name=province],[name=city]"
                                   class="absolute left-0 top-0 z-10 m-0 h-5 w-9 cursor-pointer opacity-0"
                                   disabled>
                            <span class="sw" aria-hidden="true"></span>
                        </span>
                    </span>
                    @if ($hint)
                        <span class="mt-1 block text-[11.5px] leading-snug text-faint" data-autofill-note>{{ $hint }}</span>
                    @endif
                    @break

                @case('file')
                    {{-- A banner is chosen, not typed: the mockup's own file
                         control (master.html:548-558, 2066-2067) — a label-shaped
                         box with a quiet button and the chosen name beside it,
                         so it never reads as a text box to fill. --}}
                    <label class="filpick">
                        <input id="{{ $id }}" type="file" name="{{ $col }}" accept="image/*">
                        <span class="filbtn">Choose image</span>
                        <span class="filname">{{ $existing ? $existing : 'No file chosen' }}</span>
                    </label>
                    @break
                @default
                    <input id="{{ $id }}" type="{{ $kind }}" name="{{ $col }}" value="{{ $old($col) }}"
                           class="field" @required($req) @if($ph) placeholder="{{ $ph }}" @endif>
            @endswitch

            {{-- The autofill row prints its own note inside its case, because
                 that note is a LIVE element (its text follows the switch). A
                 second copy here printed the static hint beside it, so the form
                 showed two notes with contradicting advice — "honouring what is
                 typed" and "pick a customer first" — under one switch. --}}
            @if ($hint && $kind !== 'autofill')
                <span class="mt-1 block text-[11.5px] leading-snug text-faint">{{ $hint }}</span>
            @endif
        </label>
    @endforeach
</div>
    </div>
@endforeach

@if ($tab === 'customers' || $tab === 'plants')
    @php
        /* The two blocks the mockup appends after the field grid, shared by the
           customer and plant dialogs because they are the same address book
           (master.html:2398-2401, `picSection`): the PIC list, and — on a
           customer only — the sales roster and the extra fields. */
        $pics = $record->exists
            ? ($tab === 'plants' ? $record->contactRows() : $record->pics)
            : collect();
        $roster = $tab === 'customers' && $record->exists ? $record->salesTeams : collect();
        /* A plant's PICs are its own list (plant_pics); the customer's contacts
           are not the site's, and reading them here would print every customer
           contact on every plant of that customer. */
        $picIndex = 0;
    @endphp

    {{-- PICs. A list, not a form: name, title · department and mail on a card,
         with Edit and Remove on each row. Add and Edit open a SMALL DIALOG over
         this one (master.html:2110-2205) — the mockup keeps the record dialog
         short and the list scannable however many contacts a site has, where a
         full-width form per contact buries the second one.

         The rows' inputs live INSIDE the popup, not on the card: a hidden
         second copy on every row is what made the old build read as a form
         inside a form. The list itself posts one `pics[i][primary]` value per
         row from the popup, and remove marks the row for deletion. --}}
    <div class="mt-5 border-t border-rule pt-[18px]" data-pic-block
         @unless ($pics->isNotEmpty()) data-empty="No PIC yet — add the person this record is reached through." @endunless>
        <div class="mb-3 flex items-center justify-between gap-3">
            <h3 class="m-0 text-[11px] font-bold uppercase tracking-[.11em] text-ink">PICs</h3>
            <button type="button" class="cf-add" data-pic-add>+ Add PIC</button>
        </div>

        <ul class="pic-list" data-pic-list>
            @forelse ($pics as $i => $p)
                <li class="pic-row" data-pic-row
                    data-name="{{ $p->name }}" data-email="{{ $p->email }}"
                    data-phone="{{ $p->phone_number }}" data-dept="{{ $p->department_name }}"
                    data-title="{{ $p->title }}" data-primary="{{ $p->is_primary ? 1 : 0 }}"
                    data-index="{{ $i }}">
                    <span class="pic-av" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($p->name ?: '?'), 0, 1)) }}</span>
                    <div class="pic-info">
                        <span class="pic-name"><span class="pic-name-text">{{ $p->name ?: 'Unnamed' }}</span>
                            <span class="pic-tag" @unless ($p->is_primary) hidden @endunless>Primary</span>
                        </span>
                        <span class="pic-sub">{{ collect([$p->title, $p->department_name])->filter()->implode(' · ') ?: '—' }}</span>
                        <span class="pic-mail">{{ $p->email }}</span>
                    </div>
                    <div class="pic-act">
                        <button type="button" class="btn h-[30px] px-2.5 text-[12px]" data-pic-edit>Edit</button>
                        <button type="button" class="pic-remove" data-pic-remove aria-label="Remove PIC">
                            <x-icon name="x" class="h-3.5 w-3.5" />
                        </button>
                    </div>

                    {{-- the row's real inputs; the popup writes them --}}
                    <input type="hidden" name="pics[{{ $i }}][name]" value="{{ $p->name }}">
                    <input type="hidden" name="pics[{{ $i }}][email]" value="{{ $p->email }}">
                    <input type="hidden" name="pics[{{ $i }}][phone_number]" value="{{ $p->phone_number }}">
                    <input type="hidden" name="pics[{{ $i }}][department_name]" value="{{ $p->department_name }}">
                    <input type="hidden" name="pics[{{ $i }}][title]" value="{{ $p->title }}">
                    <input type="hidden" name="pics[{{ $i }}][is_primary]" value="{{ $p->is_primary ? 1 : 0 }}" data-pic-primary>
                </li>
            @empty
                <li class="pic-empty" data-pic-empty>No PIC yet — add the person this record is reached through.</li>
            @endforelse
        </ul>
    </div>

    @if ($tab === 'customers')
        @php
            $section = (string) old('sales_sections', implode(',', (array) ($record->sales_sections ?? [])));
            $section = trim(explode(',', $section)[0] ?? '');
            $team = $teamBySection[$section] ?? [];
            $ticked = $roster->pluck('user_id')->filter()->map(fn ($v) => (int) $v)->all();
        @endphp
        {{-- Sales Team. NOT a list somebody types: the section decides who can
             be emailed, so the block is that section's own people with a tick
             each (mockup/master.html:2229-2247, `stmRows`). A customer with no
             section has nobody to send it to, and the block says so rather than
             drawing an empty box. --}}
        <div class="mt-5 border-t border-rule pt-[18px]">
            <h3 class="mb-3 text-[11px] font-bold uppercase tracking-[.11em] text-ink">Sales team</h3>

            <div class="stm" data-stm data-team='@json($teamBySection)' data-ticked='@json($ticked)'>
                @if ($section === '')
                    <p class="stm-empty">Select a sales section to choose sales team members.</p>
                @elseif (! count($team))
                    <p class="stm-empty">No one carries this section yet.</p>
                @else
                    <div class="stm-box">
                        <div class="stm-head">
                            <span class="stm-count">{{ count($team) }} {{ count($team) === 1 ? 'person' : 'people' }} &middot; {{ count(array_intersect($ticked, array_column($team, 'id'))) }} selected</span>
                            <button type="button" class="stm-all" data-stm-all>Select all</button>
                        </div>
                        <ul class="stm-list">
                            @foreach ($team as $u)
                                <li>
                                    <label class="stm-row">
                                        <input type="checkbox" name="roster[{{ $loop->index }}][user_id]" value="{{ $u['id'] }}"
                                               @checked(in_array($u['id'], $ticked, true)) aria-label="Email report to {{ $u['name'] }}">
                                        <span class="stm-who"><b>{{ $u['name'] }}</b>
                                            <span class="stm-mail">{{ $u['email'] }}</span></span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>

        {{-- Additional fields: free-form name/value pairs the standard set does
             not cover (master.html:2459). Stored as `custom_fields` JSON. --}}
        <div class="mt-5 border-t border-rule pt-[18px]">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 class="m-0 text-[11px] font-bold uppercase tracking-[.11em] text-ink">Additional fields</h3>
                <button type="button" class="cf-add" data-cf-add>+ Add field</button>
            </div>

            <div data-cf-list data-next="{{ count((array) ($record->custom_fields ?? [])) }}">
                @forelse ((array) ($record->custom_fields ?? []) as $i => $cf)
                    <div class="custom-row mb-2" data-cf-row>
                        <label class="block"><span class="field-label">Field</span>
                            <input type="text" name="custom[{{ $i }}][field]" value="{{ $cf['field'] ?? '' }}" class="field"></label>
                        <label class="block"><span class="field-label">Value</span>
                            <input type="text" name="custom[{{ $i }}][value]" value="{{ $cf['value'] ?? '' }}" class="field"></label>
                        <button type="button" class="remove-field" data-cf-remove aria-label="Remove field">×</button>
                    </div>
                @empty
                    <p class="stm-empty">No extra field yet — add one for anything this record needs and the standard set does not cover.</p>
                @endforelse
            </div>
        </div>
    @endif
@endif

@if ($tab === 'plants')
    {{-- The customer's address, province and city, keyed by id, for the
         autofill switch to copy (mockup/master.html:2535). Rendered as data so
         the form needs no request of its own; the values are the record's own,
         never a default written down here. --}}
    <script type="application/json" id="plantCustomers">@json($plantCustomers)</script>
    <script>
        (function () {
            var box = document.querySelector('[data-autofill-from]');
            var cust = document.querySelector('#f-customer_id');
            var data = document.getElementById('plantCustomers');
            if (!box || !cust || !data) return;

            var map = JSON.parse(data.textContent || '{}');
            var targets = {
                addr: document.querySelector('[name=plant_address]'),
                prov: document.querySelector('[name=province]'),
                city: document.querySelector('[name=city]')
            };

            /* The switch owns the three boxes: on, it writes them; off, it takes
               its own writing back, so the form never keeps a value whose
               explanation has been switched off. Typed-over values go with it —
               the label above says exactly that before the tick. */
            function ready() {
                var has = !!map[cust.value];
                box.disabled = !has;
                box.title = has ? 'Copy the customer address' : 'Pick a customer first';
                if (!has) { box.checked = false; clear(); }
                syncNote();
            }
            /* The note is the switch's own state written out
               (mockup/master.html:2546-2547): locked before a customer is
               chosen, "fills from the customer" while the switch is on, and
               "honouring what is typed" while it is off. `ready()` used to run
               on load with a customer already selected and leave the note
               saying "Pick a customer first" under an enabled switch. */
            function syncNote() {
                var note = document.querySelector('[data-autofill-note]');
                if (!note) return;
                if (!cust.value) {
                    note.textContent = 'Pick a customer first — the address is copied from that record.';
                } else if (box.checked) {
                    note.textContent = 'Fills from the customer record — anything typed here is replaced, and unticking clears them.';
                } else {
                    note.textContent = 'Honouring what is typed here. Ticking it replaces the address with the customer\u2019s.';
                }
            }
            function clear() {
                Object.keys(targets).forEach(function (k) {
                    var el = targets[k];
                    if (el) { el.value = ''; el.classList.remove('autofilled'); }
                });
            }
            function fill() {
                var v = map[cust.value] || {};
                Object.keys(targets).forEach(function (k) {
                    var el = targets[k];
                    if (!el || !v[k]) return;
                    el.value = v[k];
                    el.classList.remove('autofilled');
                    void el.offsetWidth;
                    el.classList.add('autofilled');
                });
            }

            cust.addEventListener('change', ready);
            box.addEventListener('change', function () { box.checked ? fill() : clear(); syncNote(); });
            ready();
        })();

        /* The chosen banner's own name, beside its button. The file input is out
           of flow, so nothing else would say WHAT was chosen. */
        (function () {
            var input = document.querySelector('.filpick input[type=file]');
            if (!input) return;
            input.addEventListener('change', function () {
                var name = document.querySelector('.filname');
                if (!name) return;
                name.textContent = input.files && input.files.length
                    ? input.files[0].name : 'No file chosen';
            });
        })();
    </script>
@endif

@if ($tab === 'customers' || $tab === 'plants')
<script>
    /* The three repeatable blocks. Each list keeps its own counter in
       `data-next` so a row added after a removal cannot collide with one the
       server rendered — the indices only have to be unique within one save,
       and the controller rebuilds the whole list anyway. */
    (function () {
        function next(el) { return parseInt(el.dataset.next || '0', 10); }
        function bump(el) { el.dataset.next = String(next(el) + 1); }

        /* A PIC is edited in its OWN SMALL DIALOG over the record dialog
           (master.html:2110-2160, `openPicDlg`). The list stays a list; the
           boxes live in the popup, so the record dialog never turns into a form
           inside a form. Add opens it empty, Edit opens it on a row. */
        var picDlg = document.getElementById('picDlg');
        var picEdit = null;   /* {row} — null while adding */

        function picField(k) { return picDlg.querySelector('[data-pf="' + k + '"]'); }
        function picWord() {
            var w = picDlg.querySelector('.pf-word');
            var c = picField('primary');
            if (w && c) w.textContent = c.checked ? 'Yes' : 'No';
        }
        function picMsg(t) { picDlg.querySelector('[data-pic-msg]').textContent = t || ''; }

        function picOpen(row) {
            picEdit = row ? { row: row } : { row: null };
            var d = row ? row.dataset : {};
            picField('name').value = d.name || '';
            picField('email').value = d.email || '';
            picField('phone').value = d.phone || '';
            picField('dept').value = d.dept || '';
            picField('title').value = d.title || '';
            picField('primary').checked = row ? d.primary === '1' : !document.querySelector('[data-pic-row]');
            picDlg.querySelector('#picTitle').textContent = row ? 'Edit PIC' : 'Add PIC';
            picDlg.querySelector('#picSub').textContent = row
                ? 'Change this contact. The record keeps the rest.'
                : 'The contact this site is reached through.';
            picMsg('');
            picWord();
            picDlg.classList.add('on');
            picField('name').focus();
        }
        function picClose() { picEdit = null; picDlg.classList.remove('on'); }

        function picSave() {
            if (!picEdit) return;
            var v = {
                name: picField('name').value.trim(),
                email: picField('email').value.trim(),
                phone: picField('phone').value.trim(),
                dept: picField('dept').value.trim(),
                title: picField('title').value.trim(),
                primary: picField('primary').checked,
            };
            /* the mockup's own check, in its own order (master.html:2311-2316) */
            var bad = [];
            if (!v.name) bad.push('name');
            if (!v.email) bad.push('email');
            if (!v.dept) bad.push('department');
            if (!v.phone) bad.push('contact number');
            if (bad.length) { picMsg('Required: ' + bad.join(', ') + '.'); return; }

            var list = document.querySelector('[data-pic-list]');
            var empty = list.querySelector('[data-pic-empty]');
            var row = picEdit.row;

            if (!row) {
                if (empty) empty.remove();
                row = document.createElement('li');
                row.className = 'pic-row';
                row.setAttribute('data-pic-row', '');
                row.innerHTML = '<span class="pic-av" aria-hidden="true"></span>'
                    + '<div class="pic-info"><span class="pic-name"><span class="pic-name-text"></span>'
                    + '<span class="pic-tag" hidden>Primary</span></span>'
                    + '<span class="pic-sub"></span><span class="pic-mail"></span></div>'
                    + '<div class="pic-act"><button type="button" class="btn h-[30px] px-2.5 text-[12px]" data-pic-edit>Edit</button>'
                    + '<button type="button" class="pic-remove" data-pic-remove aria-label="Remove PIC">'
                    + '<svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button></div>'
                    + '<input type="hidden" name="pics[0][name]">'
                    + '<input type="hidden" name="pics[0][email]">'
                    + '<input type="hidden" name="pics[0][phone_number]">'
                    + '<input type="hidden" name="pics[0][department_name]">'
                    + '<input type="hidden" name="pics[0][title]">'
                    + '<input type="hidden" name="pics[0][is_primary]" data-pic-primary>';
                list.appendChild(row);
                /* the site always keeps one primary contact (master.html:2200-2202):
                   the first person added to an empty list is it, unless the reader
                   ticked that box on someone already */
                var others = list.querySelectorAll('[data-pic-row]');
                if (!Array.prototype.some.call(others, function (r) { return r.dataset.primary === '1'; })) {
                    v.primary = true;
                }
            }

            /* the row's data and the inputs its save reads are written together,
               so what the card shows and what posts can never disagree */
            row.dataset.name = v.name;
            row.dataset.email = v.email;
            row.dataset.phone = v.phone;
            row.dataset.dept = v.dept;
            row.dataset.title = v.title;
            row.dataset.primary = v.primary ? '1' : '0';

            /* ONE primary — turning it on for a second moves it off the first
               (master.html:2319-2321), so the marker is cleared on the others */
            if (v.primary) {
                Array.prototype.forEach.call(list.querySelectorAll('[data-pic-row]'), function (r) {
                    if (r === row) return;
                    r.dataset.primary = '0';
                    var h = r.querySelector('[data-pic-primary]'); if (h) h.value = '0';
                    var tag = r.querySelector('.pic-tag'); if (tag) tag.hidden = true;
                });
            }

            row.querySelector('.pic-av').textContent = v.name.trim().charAt(0).toUpperCase() || '?';
            var nt = row.querySelector('.pic-name-text');
            if (nt) nt.textContent = v.name || 'Unnamed';
            row.querySelector('.pic-tag').hidden = !v.primary;
            row.querySelector('.pic-sub').textContent = [v.title, v.dept].filter(Boolean).join(' · ') || '—';
            row.querySelector('.pic-mail').textContent = v.email;

            /* the row's inputs are named by its index; the values are written
               now and renumbered after, so what posts is what the card shows */
            var setHidden = function (k, val) {
                var el = row.querySelector('input[name$="[' + k + ']"]');
                if (el) el.value = val;
            };
            setHidden('name', v.name);
            setHidden('email', v.email);
            setHidden('phone_number', v.phone);
            setHidden('department_name', v.dept);
            setHidden('title', v.title);
            var pri = row.querySelector('[data-pic-primary]');
            if (pri) pri.value = v.primary ? '1' : '0';

            picRenumber();
            picClose();
        }

        function picRenumber() {
            Array.prototype.forEach.call(document.querySelectorAll('[data-pic-row]'), function (r, i) {
                r.dataset.index = String(i);
                Array.prototype.forEach.call(r.querySelectorAll('input[type=hidden]'), function (input) {
                    var key = input.name.replace(/^pics\[\d+\]\[/, '').replace(/\]$/, '');
                    input.name = 'pics[' + i + '][' + key + ']';
                });
                var pri = r.querySelector('[data-pic-primary]');
                if (pri) { pri.name = 'pics[' + i + '][is_primary]'; pri.value = r.dataset.primary || '0'; }
            });
        }

        /* the box's word follows the box (master.html:2333-2335) */
        picDlg.addEventListener('change', function (e) {
            if (e.target.matches('[data-pf="primary"]')) picWord();
        });
        picDlg.querySelector('[data-pic-save]').addEventListener('click', picSave);
        picDlg.querySelector('[data-pic-cancel]').addEventListener('click', picClose);
        picDlg.querySelector('[data-pic-close]').addEventListener('click', picClose);
        picDlg.addEventListener('mousedown', function (e) { if (e.target === picDlg) picClose(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && picDlg.classList.contains('on')) { e.stopPropagation(); picClose(); }
        }, true);

        document.addEventListener('click', function (e) {
            var t = e.target.closest && e.target.closest('[data-pic-add],[data-pic-edit],[data-pic-remove],[data-cf-add],[data-cf-remove]');
            if (!t) return;

            if (t.matches('[data-pic-add]')) { picOpen(null); return; }
            if (t.matches('[data-pic-edit]')) { picOpen(t.closest('[data-pic-row]')); return; }

            if (t.matches('[data-pic-remove]')) {
                t.closest('[data-pic-row]').remove();
                var l = document.querySelector('[data-pic-list]');
                if (l && !l.querySelector('[data-pic-row]')) {
                    l.innerHTML = '<li class="pic-empty" data-pic-empty>No PIC yet — add the person this record is reached through.</li>';
                } else {
                    /* removing the primary hands it to the first contact left:
                       the site always keeps one (master.html:2200-2202) */
                    var left = document.querySelectorAll('[data-pic-row]');
                    var anyPrimary = Array.prototype.some.call(left, function (r) { return r.dataset.primary === '1'; });
                    if (left.length && !anyPrimary) { left[0].dataset.primary = '1'; }
                }
                picRenumber();
                return;
            }

            /* Additional fields are plain rows: no collapsed state, because
               both boxes on a row are part of what the row IS. The sales
               roster is not a row builder at all — the section decides who is
               on it (see the roster script below). */
            var specs = [
                ['[data-cf-add]', '[data-cf-list]', 'data-cf-row', 'custom', 'field',
                    [['field', 'Field'], ['value', 'Value']]],
            ];
            for (var s = 0; s < specs.length; s++) {
                var spec = specs[s];
                if (!t.matches(spec[0])) continue;
                var host = document.querySelector(spec[1]);
                var idx = next(host); bump(host);
                var e2 = host.querySelector('.stm-empty');
                if (e2) e2.remove();
                var cols = spec[5].map(function (p) {
                    return '<label class="block"><span class="field-label">' + p[1] + '</span>'
                        + '<input type="text" name="' + spec[3] + '[' + idx + '][' + p[0] + ']" class="field"></label>';
                }).join('');
                var r2 = document.createElement('div');
                r2.className = 'custom-row mb-2';
                r2.setAttribute(spec[2], '');
                r2.innerHTML = cols + '<button type="button" class="remove-field" '
                    + (spec[3] === 'roster' ? 'data-st-remove' : 'data-cf-remove')
                    + ' aria-label="Remove ' + spec[4] + '">×</button>';
                host.appendChild(r2);
                var first = r2.querySelector('input');
                if (first) first.focus();
                return;
            }

            if (t.matches('[data-cf-remove]')) {
                var rowEl = t.closest('[data-cf-row]');
                var hostEl = rowEl.parentElement;
                rowEl.remove();
                /* The mockup SPLICES the list and renumbers what is left
                   (master.html:2437-2445): the rows are one sequence, not
                   independent boxes, so a gap in the indices is a gap in the
                   data the controller reads back. */
                Array.prototype.forEach.call(hostEl.querySelectorAll('[data-cf-row]'), function (r, i) {
                    Array.prototype.forEach.call(r.querySelectorAll('input'), function (input) {
                        var key = input.name.replace(/^custom\[\d+\]\[/, '').replace(/\]$/, '');
                        input.name = 'custom[' + i + '][' + key + ']';
                    });
                });
                if (!hostEl.querySelector('[data-cf-row]')) {
                    hostEl.innerHTML = '<p class="stm-empty">No extra field yet — add one for anything this record needs and the standard set does not cover.</p>';
                }
            }
        });
    })();

    /* The Sales Team roster. Picking a section re-draws the list from that
       section's own people and CLEARS the ticks (mockup/master.html:2286): the
       old ticks belong to a section nobody chose any more, and keeping them
       would email a report to somebody the new section never named. The count
       and the one Select all / Clear all button are repainted together so the
       two can never disagree. */
    (function () {
        var sec = document.querySelector('[name=sales_sections]');
        var host = document.querySelector('[data-stm]');
        if (!sec || !host) return;

        var team;
        try { team = JSON.parse(host.dataset.team || '{}'); } catch (e) { team = {}; }

        function meta() {
            var rows = host.querySelectorAll('.stm-row input[type=checkbox]');
            var on = host.querySelectorAll('.stm-row input[type=checkbox]:checked').length;
            var c = host.querySelector('.stm-count');
            var b = host.querySelector('[data-stm-all]');
            if (c) {
                c.innerHTML = rows.length + ' ' + (rows.length === 1 ? 'person' : 'people')
                    + ' &middot; ' + (on ? on + ' selected' : 'none selected');
            }
            if (b) b.textContent = (rows.length && on === rows.length) ? 'Clear all' : 'Select all';
        }

        function paint() {
            var list = team[sec.value] || [];
            var empty = !sec.value
                ? 'Select a sales section to choose sales team members.'
                : 'No one carries this section yet.';

            if (!list.length) {
                host.innerHTML = '<p class="stm-empty">' + empty + '</p>';
                return;
            }

            /* Rebuilt in one string so a section change cannot leave a stale
               input behind; indices restart at 0 because the controller
               rebuilds the roster from the ids it receives. */
            host.innerHTML = '<div class="stm-box"><div class="stm-head">'
                + '<span class="stm-count">' + list.length + ' '
                + (list.length === 1 ? 'person' : 'people') + ' &middot; none selected</span>'
                + '<button type="button" class="stm-all" data-stm-all>Select all</button>'
                + '</div><ul class="stm-list">'
                + list.map(function (u, i) {
                    return '<li><label class="stm-row">'
                        + '<input type="checkbox" name="roster[' + i + '][user_id]" value="' + u.id + '"'
                        + ' aria-label="Email report to ' + (u.name || '') + '">'
                        + '<span class="stm-who"><b>' + (u.name || '') + '</b>'
                        + '<span class="stm-mail">' + (u.email || '') + '</span></span>'
                        + '</label></li>';
                }).join('') + '</ul></div>';
        }

        sec.addEventListener('change', paint);

        host.addEventListener('change', function (e) {
            if (e.target.type === 'checkbox') meta();
        });

        host.addEventListener('click', function (e) {
            var all = e.target.closest && e.target.closest('[data-stm-all]');
            if (!all) return;
            var box = [].slice.call(host.querySelectorAll('.stm-row input[type=checkbox]'));
            /* one control, two jobs: fill the set when it is short, empty it
               when it is full (mockup/master.html:2296-2301) */
            var want = host.querySelectorAll('.stm-row input[type=checkbox]:checked').length !== box.length;
            box.forEach(function (x) { x.checked = want; });
            meta();
        });
    })();
</script>
@endif
