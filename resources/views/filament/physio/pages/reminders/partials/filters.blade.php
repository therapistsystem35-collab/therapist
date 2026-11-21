{{--
    Status filter buttons of one tab, with how many reminders each would list (search applied).
    @var list<array{value: string, label: string, count: int|null, active: bool, alert: bool, warn: bool}> $filters
--}}
<div class="rm-filters" role="group" aria-label="Filter by status">
    @foreach ($filters as $filter)
        <button
            type="button"
            @class([
                'rm-filter',
                'rm-filter--active' => $filter['active'],
                'rm-filter--alert' => $filter['alert'],
                'rm-filter--warn' => $filter['warn'] ?? false,
            ])
            data-filter="{{ $filter['value'] !== '' ? $filter['value'] : 'all' }}"
            aria-pressed="{{ $filter['active'] ? 'true' : 'false' }}"
            wire:click="setStatus('{{ $filter['value'] }}')"
        >
            <span class="rm-filter__label">{{ $filter['label'] }}</span>
            @if ($filter['count'] !== null)
                <span class="rm-filter__count">{{ number_format($filter['count']) }}</span>
            @endif
        </button>
    @endforeach
</div>
