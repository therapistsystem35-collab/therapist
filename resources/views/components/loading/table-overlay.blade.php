@props([
    'target' => null,
])

@php
    $wireTarget = $target ?? $attributes->get('wire:target');
@endphp

@if ($wireTarget)
    <div
        wire:loading
        wire:target="{{ $wireTarget }}"
        class="tl-loading-table-bar"
        aria-hidden="true"
    >
        <div class="tl-loading-table-bar__inner"></div>
    </div>

    <div
        wire:loading
        wire:target="{{ $wireTarget }}"
        class="tl-loading-table-dim"
        aria-hidden="true"
    ></div>
@endif
