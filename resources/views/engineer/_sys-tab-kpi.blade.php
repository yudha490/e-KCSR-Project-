{{--
    KPI, per program.

    One shared set of three would be wrong three times over: a closed loop has
    no mpy corrosion coupon table, a boiler has a single figure, and an RO
    train's two are pick-lists rather than numbers. The catalogue is the
    production form's, typos included.
--}}
@php
    use App\Support\SystemConfig;
    $fields = SystemConfig::kpis($program);
@endphp

@if (! empty($fields))
    <div class="sysed-grid">
        @foreach ($fields as $field)
            @php
                [$key, $label, $unit] = $field;
                $options = $field[3] ?? null;
                $id = 'kpi-' . $key;
                $v = $kpi[$key] ?? null;
            @endphp
            <div class="f {{ $unit ? 'has-unit' : '' }}">
                <label for="{{ $id }}">{{ $label }}</label>

                @if ($options)
                    <select id="{{ $id }}" name="kpi[{{ $key }}]">
                        <option value="">Select {{ strtolower($label) }}</option>
                        @foreach ($options as $o)
                            <option value="{{ $o }}" @selected((string) $v === $o)>{{ $o }}</option>
                        @endforeach
                    </select>
                @else
                    <span class="unit-input">
                        <input id="{{ $id }}" type="number" placeholder="—" step="any" name="kpi[{{ $key }}]"
                               value="{{ $v }}">
                        @if ($unit)<span class="unit-chip">{{ $unit }}</span>@endif
                    </span>
                @endif
            </div>
        @endforeach
    </div>
@else
    <p class="fnote">This program has no KPI field.</p>
@endif
