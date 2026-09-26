@props([
    'field',
    'wireKey',
])

@php
    $errorId = \App\Core\Support\FormFieldA11y::errorId($wireKey);
@endphp

@error($wireKey)
    <span
        id="{{ $errorId }}"
        role="alert"
        {{ $attributes->merge(['class' => 'tm-error']) }}
    >{{ $message }}</span>
@else
    {{--
        hasError/getError come from TheraLinkFormValidator (admin create/plan forms).
        Many Pattern A modals only use server @error — guard so Livewire morphs
        (e.g. mounting a session payment island) do not throw in Alpine.
    --}}
    <span
        id="{{ $errorId }}"
        role="alert"
        {{ $attributes->merge(['class' => 'tm-error']) }}
        x-show="typeof hasError === 'function' && hasError(@js($field))"
        x-cloak
        x-text="typeof getError === 'function' ? getError(@js($field)) : ''"
        x-bind:aria-hidden="(typeof hasError !== 'function' || ! hasError(@js($field))).toString()"
    ></span>
@enderror
