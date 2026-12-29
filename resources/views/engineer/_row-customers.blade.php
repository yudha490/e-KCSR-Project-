{{--
    One row of the Customers table, printed by the mockup's `paintCustRows`
    (master.html:1269). Eight cells in the `<thead>`'s order — that order is
    the contract. The element nesting is the mockup's own: `.nm` over `.sub2`
    for the name, `.mut` on every prose cell, one `.tag.sect` (or the `.hint`
    that says the record is invisible to non-admins).
--}}
@php $dash = fn ($v) => filled($v) ? $v : '—'; @endphp
<td>
    <div class="nm">{{ $row->customer_name }}</div>
    <div class="sub2">{{ $row->plants_count }} {{ Str::plural('plant', $row->plants_count) }}</div>
</td>
<td class="mut">{{ $dash($row->hq_address) }}</td>
<td class="mut">{{ $dash($row->city) }}</td>
<td class="mut">{{ $dash($row->industry) }}</td>
<td class="mut">{{ $dash($row->business_type) }}</td>
<td>
    {{-- ONE section per customer. The mockup's static markup shows two tags on
         one row (master.html:1126), but its own record form can only save one
         (1281, and FORM.customers:2383 is a single picker) — the table was
         promising a list the form never writes. The controller has coerced
         saves to a one-entry list since K-115; the cell now prints it that way
         too, so the table and the form agree. `No section` stays because it is
         a DATA-QUALITY FLAG on records that predate the rule, not a value the
         form can produce: `sales_sections` is required on Add and Edit. --}}
    @php $sections = (array) ($row->sales_sections ?? []); $section = $sections[0] ?? null; @endphp
    @if ($section)
        <span class="tag sect">{{ $section }}</span>
    @else
        <span class="hint" title="Without a section only an admin can see the customer.">No section</span>
    @endif
</td>
<td class="mut num">{{ $dash($row->customer_since_year) }}</td>
