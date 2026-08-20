@props([
    'total' => 0,
    'perPage' => 25,
    'currentPage' => 1,
    'lastPage' => 1,
    'onPage' => 'gotoPage',
    'label' => 'records',
    'maxVisible' => 7,
    'showSummary' => true,
])

@php
    $from = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
    $to = min($currentPage * $perPage, $total);
    $lastPage = max(1, (int) $lastPage);
    $currentPage = max(1, min((int) $currentPage, $lastPage));

    $visiblePages = [];

    if ($lastPage > 1) {
        if ($lastPage <= $maxVisible) {
            $visiblePages = range(1, $lastPage);
        } else {
            $start = max(1, $currentPage - (int) floor($maxVisible / 2));
            $end = min($lastPage, $start + $maxVisible - 1);
            $start = max(1, $end - $maxVisible + 1);
            $visiblePages = range($start, $end);
        }
    }
@endphp

<nav {{ $attributes->merge(['class' => 'tl-pagination tl-pagination--numbered']) }} aria-label="Pagination">
    @if ($showSummary)
        <p class="tl-pagination__summary">
            @if ($total === 0)
                No {{ $label }} found
            @else
                Showing <strong>{{ number_format($from) }}–{{ number_format($to) }}</strong>
                of <strong>{{ number_format($total) }}</strong> {{ $label }}
            @endif
        </p>
    @endif

    @if ($lastPage > 1)
        <div class="tl-pagination__controls" role="navigation" aria-label="Page navigation">
            <button
                type="button"
                class="tl-pagination__page-btn tl-pagination__page-btn--arrow"
                aria-label="Previous page"
                wire:click="{{ $onPage }}({{ max(1, $currentPage - 1) }})"
                wire:loading.attr="disabled"
                @disabled($currentPage <= 1)
            >
                <x-heroicon-o-chevron-left class="tl-pagination__page-icon" />
            </button>

            @foreach ($visiblePages as $page)
                <button
                    type="button"
                    class="tl-pagination__page-btn @if ($page === $currentPage) tl-pagination__page-btn--active @endif"
                    wire:click="{{ $onPage }}({{ $page }})"
                    wire:loading.attr="disabled"
                    @if ($page === $currentPage) aria-current="page" @endif
                >
                    {{ $page }}
                </button>
            @endforeach

            <button
                type="button"
                class="tl-pagination__page-btn tl-pagination__page-btn--arrow"
                aria-label="Next page"
                wire:click="{{ $onPage }}({{ min($lastPage, $currentPage + 1) }})"
                wire:loading.attr="disabled"
                @disabled($currentPage >= $lastPage)
            >
                <x-heroicon-o-chevron-right class="tl-pagination__page-icon" />
            </button>
        </div>
    @endif
</nav>
