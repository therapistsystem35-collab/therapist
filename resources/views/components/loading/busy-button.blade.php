@props([
    'alpineBusy' => null,
    'idleLabel' => '',
    'busyLabel' => 'Loading…',
    'wireTarget' => null,
])

@if ($alpineBusy !== null)
    <span class="tl-loading-busy-label" x-show="!{{ $alpineBusy }}" x-cloak>{{ $idleLabel }}</span>
    <span class="tl-loading-busy-label" x-show="{{ $alpineBusy }}" x-cloak>{{ $busyLabel }}</span>
@elseif ($wireTarget !== null)
    <span class="tl-loading-busy-label" wire:loading.remove wire:target="{{ $wireTarget }}">{{ $idleLabel }}</span>
    <span class="tl-loading-busy-label" wire:loading wire:target="{{ $wireTarget }}">{{ $busyLabel }}</span>
@endif
