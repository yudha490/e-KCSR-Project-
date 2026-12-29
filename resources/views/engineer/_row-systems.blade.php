{{--
    One row of the Water systems table, the mockup's `paintSystemRows`
    (master.html:1304) and `flagsCell` (1330): name, "Plant · Customer", program
    token, a STACK of flags in `.flagcol`, the count of parameters the system is
    CONFIGURED to test.
--}}
<td><div class="nm">{{ $row->name }}</div></td>
<td class="mut">{{ $row->plant?->plant_name ?? '—' }} · {{ $row->plant?->customer?->customer_name ?? '—' }}</td>
<td class="mut">{{ $row->system_type }}</td>
<td class="mut">
    <div class="flagcol">
        @if ($row->is_make_up)
            <span class="tag mu">Make-up</span>
        @endif
        @if ($row->is_coc_benchmark)
            <span class="tag coc" title="The reference make-up: new reports at this plant divide every cycle of concentration by this stream."><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4v14M9 4a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM9 18c4.97 0 9-4.03 9-9h-2M9 18c-4.97 0-9-4.03-9-9h2M6 8h6"/></svg>COC benchmark</span>
        @endif
        {{-- No flag set is a STATE, not a blank — the mockup's `flagsCell` says
             the word "None" rather than the page's dash, which means "missing". --}}
        @if (! $row->is_make_up && ! $row->is_coc_benchmark)
            @if ($row->is_active)
                <span class="tag none">None</span>
            @else
                <span class="mut">Inactive</span>
            @endif
        @endif
    </div>
</td>
<td class="num">{{ $row->parameterCount() }} parameters</td>
