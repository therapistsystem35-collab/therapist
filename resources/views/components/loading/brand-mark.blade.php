@props([
    'size' => 'lg',
])

@php
    $presetWidths = [
        'sm' => '2.75rem',
        'md' => '4.5rem',
        'lg' => '7.25rem',
    ];

    $sizeKey = is_string($size) && isset($presetWidths[$size]) ? $size : null;
    $width = $sizeKey !== null
        ? $presetWidths[$sizeKey]
        : (is_numeric($size) ? $size.'px' : (string) $size);

    $iconPath = public_path('Images/icon.svg');
    $iconUrl = asset('Images/icon.svg').(is_file($iconPath) ? '?v='.filemtime($iconPath) : '');
@endphp

<div
    {{ $attributes->class([
        'tl-brand-mark',
        'tl-brand-mark--'.$sizeKey => $sizeKey !== null,
    ]) }}
    style="--tl-brand-mark-width: {{ $width }};"
    aria-hidden="true"
>
    <div class="tl-brand-mark__frame">
        <img
            class="tl-brand-mark__img tl-brand-mark__img--base"
            src="{{ $iconUrl }}"
            alt=""
            width="1808"
            height="1348"
            decoding="async"
        >
        <img
            class="tl-brand-mark__img tl-brand-mark__img--reveal"
            src="{{ $iconUrl }}"
            alt=""
            width="1808"
            height="1348"
            decoding="async"
        >
    </div>
</div>
