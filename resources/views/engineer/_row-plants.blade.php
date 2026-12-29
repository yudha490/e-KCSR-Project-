{{--
    One row of the Plants table, the mockup's `paintPlantRows` (master.html:1287).
    Five cells. The mockup prints ONE Location cell ("Anyer, Banten") while the
    form asks city and province separately, so the two are joined here.
--}}
@php $dash = fn ($v) => filled($v) ? $v : '—'; @endphp
<td><div class="nm">{{ $row->plant_name }}</div></td>
<td class="mut">{{ $row->customer?->customer_name ?? '—' }}</td>
<td class="mut">{{ collect([$row->settings['city'] ?? null, $row->settings['province'] ?? null])->filter()->implode(', ') ?: '—' }}</td>
<td class="mut">
    @if ($row->customer_pic_name)
        {{ $row->customer_pic_name }}@if ($row->pic_title) - {{ $row->pic_title }}@endif
    @else
        —
    @endif
</td>
<td class="num">{{ $row->systems_count }}</td>
