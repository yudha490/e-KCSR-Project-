{{--
    Monitoring unit.

    A card per facility, from the program's own catalogue: a boiler has no
    cooling-tower rack to inspect, so one shared list would offer a facility the
    plant cannot have and store a unit that does not exist.

    The whole card is the label, so the click target is the card and not the
    12-pixel box, and the checkbox keeps focus and Space working for free.
--}}
@php
    use App\Support\SystemConfig;
    $catalogue = SystemConfig::monitoringUnits($program);
    $ticked = (array) $monitoring;
@endphp

@if (empty($catalogue))
    <p class="fnote">No facility is offered for this program.</p>
@else
    {{-- `.mon-hd` + `.mon-grid` + `.mon-card`, the mockup's own block
         (master.html:384, 789-817). A tick-card grid, not a two-column list
         of switches: every facility the program offers is on screen at once,
         so what is left off reads as clearly as what is on. The catalogue
         string is "Brand - Model - What it measures", split on the dashes into
         a name and a line of small print; the whole string stays the stored
         value and stays in `title`. --}}
    <div class="mon-hd">
        <div>
            <div class="mon-t">Configured monitoring facilities</div>
            <p class="mon-s">Tick the units this plant actually runs. Each one becomes a row on the
                report's Monitoring System table.</p>
        </div>
    </div>

    <div class="mon-grid">
        @foreach ($catalogue as $i => $unit)
            @php
                $id = 'mon-' . $i;
                $on = in_array($unit, $ticked, true);
                $parts = explode(' - ', $unit);
                $name = array_shift($parts);
            @endphp
            <label class="mon-card {{ $on ? 'on' : '' }}" title="{{ $unit }}">
                <span class="mon-c-t">
                    <b>{{ $name }}</b>
                    @if ($parts)<small>{{ implode(' - ', $parts) }}</small>@endif
                </span>
                <input id="{{ $id }}" type="checkbox" name="monitoring_units[]" value="{{ $unit }}"
                       @checked($on)>
                <span class="mon-c-box" aria-hidden="true"></span>
            </label>
        @endforeach
    </div>

    {{-- `.on` carries the border, the tint and the drawn tick, and nothing put
         it on after the page had rendered: ticking a card moved the checkbox
         and the submitted value while the card stayed white, so the only sign
         the unit had been chosen was a 18px box. The mockup syncs it on change
         (master.html:3875) and this panel did not. Delegated on the grid so it
         still holds for a card a later render adds. --}}
    <script>
        (function () {
            var grid = document.querySelector('.mon-grid');
            if (!grid || grid.dataset.monBound) return;
            grid.dataset.monBound = '1';
            grid.addEventListener('change', function (e) {
                var cb = e.target;
                if (!cb || cb.name !== 'monitoring_units[]') return;
                var card = cb.closest('.mon-card');
                if (card) card.classList.toggle('on', cb.checked);
            });
        })();
    </script>
@endif
