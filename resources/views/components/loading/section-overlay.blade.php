@props([
    'alpineShow' => null,
    'variant' => 'spinner',
    'message' => null,
    'role' => 'status',
])

@php
    $variantClass = match ($variant) {
        'pulse' => 'tl-loading-section tl-loading-section--pulse',
        'skeleton' => 'tl-loading-section',
        'text' => 'tl-loading-section tl-loading-section--text',
        default => 'tl-loading-section',
    };

    $usesWireLoading = $attributes->whereStartsWith('wire:loading')->isNotEmpty()
        || $attributes->has('wire:target');

    // Alpine mode is the default for case 4; omit x-show when the caller
    // drives visibility with wire:loading (e.g. remounting a nested panel).
    $alpineExpression = $alpineShow ?? ($usesWireLoading ? null : 'false');
@endphp

<div
    {{ $attributes->class([$variantClass]) }}
    @if ($alpineExpression !== null)
        x-show="{{ $alpineExpression }}"
        x-cloak
    @endif
    role="{{ $role }}"
    aria-live="polite"
>
    @if ($variant === 'spinner')
        <x-loading.brand-mark size="sm" class="tl-loading-section__brand" />
        @if ($message)
            <span>{{ $message }}</span>
        @endif
    @elseif ($variant === 'skeleton')
        <div class="tl-loading-skeleton" aria-hidden="true">
            <div class="tl-loading-skeleton__line"></div>
            <div class="tl-loading-skeleton__line tl-loading-skeleton__line--medium"></div>
            <div class="tl-loading-skeleton__line tl-loading-skeleton__line--short"></div>
        </div>
        @if ($message)
            <span class="sr-only">{{ $message }}</span>
        @endif
    @elseif ($message)
        <span>{{ $message }}</span>
    @endif
</div>
