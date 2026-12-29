{{--
    One row of the Chemicals table, the mockup's `chemRow` (master.html:1421).
    A NAME summed over the plants that dose it, never a single stock record:
    every figure is computed in `MasterController::rows()` from the ledger.
--}}
@php
    /* The record's OWN answer first — what the engineer ticked on Add/Edit —
       and the catalogue only as a fallback for rows seeded before the column
       existed. Reading the catalogue alone would show a program the record
       does not claim. */
    $programs = (array) ($row->programs ?? []) ?: \App\Support\ChemicalCatalogue::programsOf($row->chemical_name);
    $days = $row->tightest_days === null ? null : round((float) $row->tightest_days, 1);
    $abnormal = (int) $row->abnormal;
    $lowN = (int) $row->low_stock;
@endphp
<td>
    <div class="nm">{{ $row->chemical_name }}@if ((int) $row->rows_with_a_reading === 0)<span class="tag new">New</span>@endif</div>
    <div class="sub2">{{ $row->unit }}</div>
</td>
<td class="mut">{{ $programs ? implode(' · ', $programs) : '—' }}</td>
{{-- a zero is a number, not a missing value — the mockup says so at 1425 --}}
<td class="num">{{ (int) $row->plants_using }}</td>
<td>
    @if ($abnormal)
        <span class="st warn">{{ $abnormal }} Abnormal</span>
    @else
        <span class="st ok">Normal</span>
    @endif
</td>
<td @if ($days !== null) title="Tightest {{ $days }} days across the plants holding this name{{ $lowN ? ', '.$lowN.' below the three-day reorder line' : '' }}" @endif>
    @if ($days === null)
        <span class="tag none">None</span>
    @elseif ($lowN)
        <span class="st bad">{{ $lowN }} Low stock</span>
    @else
        <span class="st info">Safe stock</span>
    @endif
</td>
