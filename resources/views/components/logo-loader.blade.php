@props([
    'size' => 'md',
    'overlay' => false,
    'variant' => null,
])

@php
    $presetWidths = [
        'sm' => '1.375rem',
        'md' => '2.75rem',
        'lg' => '5.5rem',
    ];

    $sizeKey = is_string($size) && isset($presetWidths[$size]) ? $size : null;
    $width = $sizeKey !== null
        ? $presetWidths[$sizeKey]
        : (is_numeric($size) ? $size.'px' : $size);

    $logoUrl = asset('loadingspinner.png');
@endphp

<div
    {{ $attributes->class([
        'tl-logo-loader',
        'tl-logo-loader--'.$sizeKey => $sizeKey !== null,
        'tl-logo-loader--overlay' => $overlay,
        'tl-logo-loader--on-primary' => $variant === 'on-primary',
    ]) }}
    style="--tl-logo-loader-width: {{ $width }};"
    role="status"
>
    <span class="tl-logo-loader__sr-only">{{ __('marketing.hero.loading') }}</span>
    <div class="tl-logo-loader__frame" aria-hidden="true">
        <img
            class="tl-logo-loader__img tl-logo-loader__img--base"
            src="{{ $logoUrl }}"
            alt=""
            width="3509"
            height="2481"
            decoding="async"
        >
        <img
            class="tl-logo-loader__img tl-logo-loader__img--reveal"
            src="{{ $logoUrl }}"
            alt=""
            width="3509"
            height="2481"
            decoding="async"
        >
    </div>
</div>

@once
    <link rel="stylesheet" href="{{ asset('css/logo-loader.css') }}?v={{ @filemtime(public_path('css/logo-loader.css')) ?: time() }}">
@endonce
