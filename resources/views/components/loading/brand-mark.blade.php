@props([
    'size' => 'lg',
])

@php
    $presetWidths = [
        'sm' => '5.5rem',
        'md' => '9rem',
        'lg' => '13rem',
    ];

    $sizeKey = is_string($size) && isset($presetWidths[$size]) ? $size : null;
    $width = $sizeKey !== null
        ? $presetWidths[$sizeKey]
        : (is_numeric($size) ? $size.'px' : (string) $size);

    $logoPath = public_path('Images/Logo-dashboards.svg');
    $logoUrl = asset('Images/Logo-dashboards.svg').(is_file($logoPath) ? '?v='.filemtime($logoPath) : '');
@endphp

<div
    {{ $attributes->class([
        'tl-brand-mark',
        'tl-brand-mark--'.$sizeKey => $sizeKey !== null,
    ]) }}
    style="--tl-brand-mark-width: {{ $width }}; --tl-brand-mark-src: url('{{ $logoUrl }}');"
    aria-hidden="true"
>
    <div class="tl-brand-mark__frame">
        <img
            class="tl-brand-mark__img tl-brand-mark__img--reveal"
            src="{{ $logoUrl }}"
            alt=""
            width="1400"
            height="371"
            decoding="async"
        >
    </div>
</div>
