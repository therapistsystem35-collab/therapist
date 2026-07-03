@props([
    'therapistId',
    'isActive',
])

<span wire:key="therapist-active-toggle-{{ (int) $therapistId }}-{{ (bool) $isActive ? 'on' : 'off' }}">
    <x-therapist-active-toggle
        :is-active="(bool) $isActive"
        wire:click="setTherapistActive({{ (int) $therapistId }}, {{ json_encode(! (bool) $isActive) }})"
        wire-target="setTherapistActive"
    />
</span>
