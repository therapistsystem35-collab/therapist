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

<div style="
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 4px 4px;
    gap: 12px;
">
    @if ($hasPrev)
        <button
            type="button"
            wire:click="{{ $onPrev }}('{{ $prevCursor }}')"
            wire:loading.attr="disabled"
            style="
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 13px;
                font-weight: 500;
                padding: 6px 14px;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
                background: #ffffff;
                color: #374151;
                cursor: pointer;
                transition: background 0.15s;
            "
            onmouseover="this.style.background='#f9fafb'"
            onmouseout="this.style.background='#ffffff'"
        >
            ← Prev
        </button>
    @else
        <button
            type="button"
            disabled
            style="
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 13px;
                font-weight: 500;
                padding: 6px 14px;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
                background: #f9fafb;
                color: #9CA3AF;
                cursor: not-allowed;
            "
        >
            ← Prev
        </button>
    @endif

    <span style="font-size: 13px; color: #9CA3AF; text-align: center; flex: 1;">
        @if ($total === 0)
            No {{ $label }} found
        @else
            Showing {{ number_format($from) }}–{{ number_format($to) }}
            of {{ number_format($total) }} {{ $label }}
            &nbsp;·&nbsp;
            Page {{ $currentPage }} of {{ $pages }}
        @endif
    </span>

    @if ($hasMore)
        <button
            type="button"
            wire:click="{{ $onNext }}('{{ $nextCursor }}')"
            wire:loading.attr="disabled"
            style="
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 13px;
                font-weight: 500;
                padding: 6px 14px;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
                background: #ffffff;
                color: #374151;
                cursor: pointer;
                transition: background 0.15s;
            "
            onmouseover="this.style.background='#f9fafb'"
            onmouseout="this.style.background='#ffffff'"
        >
            Next →
        </button>
    @else
        <button
            type="button"
            disabled
            style="
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 13px;
                font-weight: 500;
                padding: 6px 14px;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
                background: #f9fafb;
                color: #9CA3AF;
                cursor: not-allowed;
            "
        >
            Next →
        </button>
    @endif
</div>
