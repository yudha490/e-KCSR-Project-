{{--
    Operating conditions, per treatment program.

    An open tower has 41 fields, a closed loop 15, a boiler 11 and an RO train
    one. The groups are the mockup's own — the production screen prints one long
    column and the reader loses the split between the tower, the chiller and the
    blowers, so the split is what this panel restores.

    Windage / leakage are computed from the circulation rate rather than typed:
    0.05% in every production row that carries both numbers. The drawer's script
    fills them, and the field is still readable if nothing is entered.
--}}
@php
    use App\Support\SystemConfig;
    $groups = SystemConfig::operating($program);
    $reqKeys = SystemConfig::requiredOperating($program);
    /* a make-up system has no operating figures to step, so nothing on this
       tab is demanded of it — the mockup skips the same check (master.html:3624) */
    $isMakeUp = (bool) old('is_make_up', $record->is_make_up ?? false);
    /* the label of every field, so a derived field's note can name the field
       it is computed from instead of printing a column name */
    $labelOf = [];
    foreach ($groups as $items) {
        foreach ($items as $f) { $labelOf[$f[0]] = strtolower($f[1]); }
    }
@endphp

@if (empty($groups))
    <p class="fnote">No operating conditions for this program.</p>
@else
    {{-- ONE grid, groups inside it — the mockup's own shape
         (`paintOps`, master.html:3609): `.sysed-group` is a `grid-column:1/-1`
         heading with a rule above it, and the fields follow in the same grid.
         The app wrapped each group in its own `<section>` + its own
         `.sysed-grid`, which doubled every border and restarted the 14px row
         rhythm at each heading. --}}
    <div class="sysed-grid">
        @foreach ($groups as $groupName => $items)
            @if ($groupName !== '')
                <div class="sysed-group">{{ $groupName }}</div>
            @endif
            @foreach ($items as $field)
                @php
                    [$key, $label, $unit, $kind] = $field;
                    $options = $field[4] ?? null;
                    $derived = $field[5] ?? null;
                    $name = "operating[$key]";
                    $id = 'op-' . $key;
                    $v = $derived ? null : ($operating[$key] ?? null);
                    /* the mockup stars what its Save refuses without, and skips
                       the whole check on a make-up system — a box it has just
                       greyed out cannot be filled, so it cannot be demanded */
                    $req = in_array($key, $reqKeys, true) && ! $isMakeUp;
                @endphp
                {{-- `div.f`, never `label`: a `label` wrapping the control hands
                     its own `font-weight:600` (the caption's) down to the input,
                     and the mockup keeps those two separate so the value stays
                     regular while its caption is bold. It also nests a control
                     inside a caption, which is what made every value in this
                     panel read bold. --}}
                <div class="f {{ $derived ? 'is-derived' : '' }}">
                    <label for="{{ $id }}">{{ $label }}@if ($req) <span class="rq" aria-hidden="true">*</span>@endif</label>

                    @if ($derived)
                        {{-- computed, and said so: a locked box with no
                             explanation reads as a permission problem. The
                             value is a RESULT, printed as `.ro-val` text; a
                             hidden input carries it into the save, exactly as
                             the mockup does (master.html:3654). --}}
                        <span class="unit-input">
                            <span id="{{ $id }}" class="ro-val tabular-nums"
                                  data-derived-of="{{ $derived['of'] }}"
                                  data-derived-program="{{ $program }}"
                                  data-derived-factor="{{ $derived['factor'] }}">—</span>
                            <input type="hidden" name="{{ $name }}" value="{{ $v }}"
                                   data-derived-out="{{ $id }}">
                            @if ($unit)<span class="unit-chip">{{ $unit }}</span>@endif
                        </span>
                        {{-- a box that refuses typing without saying why is the
                             complaint this note answers (master.html:3585) --}}
                        <span class="fnote">Calculated as
                            {{ (float) ($derived['factor'] * 100) }}% of
                            {{ $labelOf[$derived['of']] ?? $derived['of'] }}.</span>
                    @elseif ($kind === 'sel')
                        {{-- a starred field is one Save refuses without
                             (MasterController, requiredOperating), so the alarm
                             is carried by the CONTROL too, not only by the
                             asterisk: `required` puts the browser on it and
                             `aria-required` says the same to a screen reader.
                             The echo-underline comment above claimed this
                             already happened; it did not. --}}
                        <select id="{{ $id }}" name="{{ $name }}"
                                @if ($req) required aria-required="true" @endif>
                            <option value="">Select {{ strtolower($label) }}</option>
                            @foreach ($options as $o)
                                <option value="{{ $o }}" @selected((string) $v === $o)>{{ $o }}</option>
                            @endforeach
                        </select>
                    @elseif ($kind === 'bool')
                        {{-- `.sysed-check` is a span holding the switch; nesting
                             a second `<label>` inside the field's own label is
                             invalid HTML and made label lookups ambiguous --}}
                        <span class="sysed-check">
                            <input type="hidden" name="{{ $name }}" value="0">
                            <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="1" @checked((bool) $v)>
                            <span class="sw" aria-hidden="true"></span>
                            <span class="sc-word">{{ $v ? 'Yes' : 'No' }}</span>
                        </span>
                    @elseif ($kind === 'txt')
                        <input id="{{ $id }}" type="text" name="{{ $name }}" value="{{ $v }}" placeholder="—" autocomplete="off"
                               @if ($req) required aria-required="true" @endif>
                    @else
                        <span class="unit-input">
                            <input id="{{ $id }}" type="number" placeholder="—" step="any" name="{{ $name }}" value="{{ $v }}"
                                   @if ($req) required aria-required="true" @endif
                                   @if ($key === 'circulation_rate') data-derived-source @endif>
                            @if ($unit)<span class="unit-chip">{{ $unit }}</span>@endif
                        </span>
                    @endif
                </div>
            @endforeach
        @endforeach
    </div>
@endif
