{{--
    The Past tab's date range, by appointment start: a small segmented control.
    @var list<array{value: string, label: string, active: bool}> $ranges
--}}
<div class="rm-range" role="group" aria-label="Appointment dates">
    @foreach ($ranges as $range)
        <button
            type="button"
            @class(['rm-range__opt', 'rm-range__opt--active' => $range['active']])
            data-range="{{ $range['value'] }}"
            aria-pressed="{{ $range['active'] ? 'true' : 'false' }}"
            wire:click="setRange('{{ $range['value'] }}')"
        >{{ $range['label'] }}</button>
    @endforeach
</div>
