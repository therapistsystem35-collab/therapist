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
    <span
        id="{{ $errorId }}"
        role="alert"
        {{ $attributes->merge(['class' => 'tm-error']) }}
        x-show="hasError('{{ $field }}')"
        x-cloak
        x-text="getError('{{ $field }}')"
        x-bind:aria-hidden="(! hasError('{{ $field }}')).toString()"
    ></span>
@enderror
