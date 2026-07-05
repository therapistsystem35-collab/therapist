@props([
    'isActive' => false,
    'wireTarget' => 'setTherapistActive',
    'activateLabel' => 'Activate account',
    'deactivateLabel' => 'Deactivate account',
    'reactiveState' => false,
])

<button
    type="button"
    role="switch"
    {{ $attributes->class([
        'therapists-page__toggle',
        'is-on' => (bool) $isActive,
    ]) }}
    @unless($reactiveState)
        aria-checked="{{ $isActive ? 'true' : 'false' }}"
        aria-label="{{ $isActive ? $deactivateLabel : $activateLabel }}"
    @endunless
    wire:loading.attr="disabled"
    wire:loading.class="therapists-page__toggle--loading"
    wire:target="{{ $wireTarget }}"
>
    <span class="therapists-page__toggle-track-wrap">
        <span class="therapists-page__toggle-track" aria-hidden="true">
            <span class="therapists-page__toggle-thumb"></span>
        </span>
        <span
            class="therapists-page__toggle-loading"
            wire:loading
            wire:target="{{ $wireTarget }}"
            aria-hidden="true"
        >
            <span class="therapists-page__toggle-loading-bar"></span>
        </span>
    </span>
    <span class="therapists-page__toggle-label" wire:loading.remove wire:target="{{ $wireTarget }}">
        {{ $isActive ? 'On' : 'Off' }}
    </span>
    <span
        class="therapists-page__toggle-label therapists-page__toggle-label--busy"
        wire:loading
        wire:target="{{ $wireTarget }}"
        aria-hidden="true"
    >···</span>
</button>
