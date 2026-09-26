@props([
    'prefix',
    'defaultMessage' => 'Restored unsaved changes',
])

{{--
    Use x-if (not x-show) so the blue banner chrome is not in the DOM
    until a draft was actually restored. Guard typeof so a missing mixin
    never throws during Alpine init on first wire:navigate.
--}}
<template x-if="typeof {{ $prefix }}DraftRestored !== 'undefined' && {{ $prefix }}DraftRestored">
    <p
        {{ $attributes->merge(['class' => 'tm-modal-draft-restored']) }}
        role="status"
        x-text="{{ $prefix }}DraftNote ? {{ $prefix }}DraftNote : @js($defaultMessage)"
    ></p>
</template>
