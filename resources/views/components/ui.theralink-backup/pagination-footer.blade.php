@props([
    'total' => 0,
    'perPage' => 25,
    'currentPage' => 1,
    'hasMore' => false,
    'hasPrev' => false,
    'nextCursor' => '',
    'prevCursor' => '',
    'onNext' => 'nextPage',
    'onPrev' => 'prevPage',
    'label' => 'records',
])

@php
    $from = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
    $to = min($currentPage * $perPage, $total);
    $pages = $perPage > 0 && $total > 0 ? (int) ceil($total / $perPage) : 1;
@endphp

<nav {{ $attributes->merge(['class' => 'tl-pagination']) }} aria-label="Pagination">
    @if ($hasPrev)
        <button
            type="button"
            class="tl-pagination__btn tl-pagination__btn--prev tl-pagination__btn--arrow"
            wire:click="{{ $onPrev }}({{ \Illuminate\Support\Js::from($prevCursor) }})"
            wire:loading.attr="disabled"
        >
            ← Prev
        </button>
    @else
        <button
            type="button"
            class="tl-pagination__btn tl-pagination__btn--prev tl-pagination__btn--arrow"
            disabled
        >
            ← Prev
        </button>
    @endif

    <p class="tl-pagination__summary">
        @if ($total === 0)
            No {{ $label }} found
        @else
            Showing <strong>{{ number_format($from) }}–{{ number_format($to) }}</strong>
            of <strong>{{ number_format($total) }}</strong> {{ $label }}
            <span aria-hidden="true"> · </span>
            Page <strong>{{ $currentPage }}</strong> of <strong>{{ $pages }}</strong>
        @endif
    </p>

    @if ($hasMore)
        <button
            type="button"
            class="tl-pagination__btn tl-pagination__btn--next tl-pagination__btn--arrow"
            wire:click="{{ $onNext }}({{ \Illuminate\Support\Js::from($nextCursor) }})"
            wire:loading.attr="disabled"
        >
            Next →
        </button>
    @else
        <button
            type="button"
            class="tl-pagination__btn tl-pagination__btn--next tl-pagination__btn--arrow"
            disabled
        >
            Next →
        </button>
    @endif
</nav>
