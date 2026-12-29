{{-- One row per plant system the report does not yet cover (mockup
     `addSystemColumn`). The dialog lives at body level, so the rows cannot
     lean on the grid they are drawn over: they carry the whole context as
     their own hidden fields and name their own endpoint.

     This used to post `form="opsForm"` with a `formaction`. Every click on a
     pick row therefore SUBMITTED the grid form, which is also why pressing
     Enter in a reading box added a system at random: the box owns the form's
     default submit. Measured 29 Dec 2026. --}}
@php
    $pickContext = [
        'draft' => $draft?->id,
        'customer' => $selected['customer'],
        'plant' => $selected['plant'],
        'program' => $selected['program'],
        'visit_date' => $selected['visit_date'],
        'tech' => $selected['tech'],
        'manager' => $selected['manager'],
    ];
@endphp
@php
    $circ = $addable->reject(fn ($s) => $s->is_make_up);
    $mus = $addable->filter(fn ($s) => $s->is_make_up);
@endphp

@foreach ([['Systems', $circ], ['Make-up streams', $mus]] as [$label, $group])
    @if ($group->isNotEmpty())
        <div class="pick-group">{{ $label }}</div>
        @foreach ($group as $s)
            <form method="POST" action="{{ route('engineer.new-report.system.add') }}" class="pick-form">
                @csrf
                @foreach ($pickContext as $field => $value)
                    @if ($value !== null && $value !== '')
                        <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                    @endif
                @endforeach
                <button type="submit" class="pick-row" name="plant_system" value="{{ $s->id }}">
                    <span class="pick-name">{{ $s->name }}</span>
                    <span class="pick-meta">{{ $s->system_type }}{{ $s->is_coc_benchmark ? ' · plant benchmark' : '' }}{{ $s->is_make_up ? ' · make-up, cells locked' : '' }}</span>
                </button>
            </form>
        @endforeach
    @endif
@endforeach
