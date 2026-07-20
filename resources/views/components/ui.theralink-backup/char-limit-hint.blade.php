@props([
    'value' => '',
    'max' => 255,
])

@php
    $length = mb_strlen((string) $value);
    $maxLength = max(1, (int) $max);
    $isNearLimit = $length >= (int) floor($maxLength * 0.9);
    $isAtLimit = $length >= $maxLength;
@endphp

<p
    {{ $attributes->class([
        'mh-field-hint',
        'mh-field-hint--warn' => $isNearLimit && ! $isAtLimit,
        'mh-field-hint--limit' => $isAtLimit,
    ]) }}
    aria-live="polite"
>
    {{ number_format($length) }} / {{ number_format($maxLength) }}
</p>
