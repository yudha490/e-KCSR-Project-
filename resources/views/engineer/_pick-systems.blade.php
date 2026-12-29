{{-- One row per plant system the report does not yet cover (mockup
     `addSystemColumn`). Drawn inside the picker dialog that sits at body
     level, outside the tab's form, so each row carries `form` + `formaction`
     to post the same context fields the grid posts. Options are the plant's
     own active systems of this program, so this list can never invent one. --}}
@php
    $circ = $addable->reject(fn ($s) => $s->is_make_up);
    $mus = $addable->filter(fn ($s) => $s->is_make_up);
@endphp

@foreach ([['Systems', $circ], ['Make-up streams', $mus]] as [$label, $group])
    @if ($group->isNotEmpty())
        <div class="pick-group">{{ $label }}</div>
        @foreach ($group as $s)
            <button type="submit" class="pick-row"
                    form="{{ $formId }}" formaction="{{ route('engineer.new-report.system.add') }}"
                    name="plant_system" value="{{ $s->id }}">
                <span class="pick-name">{{ $s->name }}</span>
                <span class="pick-meta">{{ $s->system_type }}{{ $s->is_coc_benchmark ? ' · plant benchmark' : '' }}{{ $s->is_make_up ? ' · make-up, cells locked' : '' }}</span>
            </button>
        @endforeach
    @endif
@endforeach
