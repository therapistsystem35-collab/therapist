{{-- Sortable column header for the Leads table. $column is one of TherapistLeadSortColumn values; $class sizes the column. --}}
@php
    $isSortedColumn = $sort === $column;
    $isDescending = $isSortedColumn && $direction === 'desc';
@endphp
<th
    scope="col"
    @class([$class ?? '', 'leads-page__col-sortable', 'leads-page__col-sortable--active' => $isSortedColumn])
    @if ($isSortedColumn) aria-sort="{{ $isDescending ? 'descending' : 'ascending' }}" @endif
>
    <button type="button" class="leads-page__sort" wire:click="sortBy('{{ $column }}')">
        <span>{{ $label }}</span>
        @if (! $isSortedColumn)
            <x-heroicon-o-chevron-up-down class="leads-page__sort-icon" aria-hidden="true" />
            <span class="leads-page__sr-only">, sort ascending</span>
        @elseif ($isDescending)
            <x-heroicon-o-chevron-down class="leads-page__sort-icon" aria-hidden="true" />
            <span class="leads-page__sr-only">, sorted descending. Sort ascending</span>
        @else
            <x-heroicon-o-chevron-up class="leads-page__sort-icon" aria-hidden="true" />
            <span class="leads-page__sr-only">, sorted ascending. Sort descending</span>
        @endif
    </button>
</th>
