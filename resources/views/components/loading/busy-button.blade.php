@props([
    'alpineBusy' => null,
    'idleLabel' => '',
    'busyLabel' => 'Loading…',
    'wireTarget' => null,
    /** Optional Alpine expression for dynamic idle label (x-text). */
    'idleLabelAlpine' => null,
])

@if ($alpineBusy !== null)
    <span class="tl-loading-busy" x-bind:aria-busy="{{ $alpineBusy }} ? 'true' : 'false'">
        <span
            class="tl-loading-spinner tl-loading-spinner--btn"
            x-show="{{ $alpineBusy }}"
            x-cloak
            aria-hidden="true"
        ></span>
        {{-- Idle label stays in layout without x-show so text remains visible if Alpine is late/fails. --}}
        <span
            class="tl-loading-busy-label"
            x-bind:hidden="{{ $alpineBusy }}"
            @if ($idleLabelAlpine)
                x-text="{{ $idleLabelAlpine }}"
            @endif
        >{{ $idleLabel }}</span>
        <span class="tl-loading-busy-label" x-show="{{ $alpineBusy }}" x-cloak>{{ $busyLabel }}</span>
    </span>
@elseif ($wireTarget !== null)
    <span class="tl-loading-busy" wire:loading.class="is-busy" wire:target="{{ $wireTarget }}">
        <span
            class="tl-loading-spinner tl-loading-spinner--btn"
            wire:loading
            wire:target="{{ $wireTarget }}"
            aria-hidden="true"
        ></span>
        <span class="tl-loading-busy-label" wire:loading.remove wire:target="{{ $wireTarget }}">{{ $idleLabel }}</span>
        <span class="tl-loading-busy-label" wire:loading wire:target="{{ $wireTarget }}">{{ $busyLabel }}</span>
    </span>
@endif
