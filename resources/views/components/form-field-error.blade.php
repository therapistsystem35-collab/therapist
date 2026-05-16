@props([
    'field',
    'wireKey',
])

@error($wireKey)
    <span {{ $attributes->merge(['class' => 'tm-error']) }}>{{ $message }}</span>
@else
    <span
        {{ $attributes->merge(['class' => 'tm-error']) }}
        x-show="hasError('{{ $field }}')"
        x-cloak
        x-text="getError('{{ $field }}')"
    ></span>
@enderror
