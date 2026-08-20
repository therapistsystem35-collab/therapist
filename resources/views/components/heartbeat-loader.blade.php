@props([
    'size' => 'md',
    'variant' => null,
])

@php
    $sizeKey = in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md';
@endphp

<div
    {{ $attributes->class([
        'tl-heartbeat-loader',
        'tl-heartbeat-loader--'.$sizeKey,
        'tl-heartbeat-loader--on-primary' => $variant === 'on-primary',
    ]) }}
    role="status"
>
    <span class="tl-heartbeat-loader__sr-only">Loading</span>
    <svg
        class="tl-heartbeat-loader__svg"
        viewBox="-16 2 632 56"
        preserveAspectRatio="xMidYMid meet"
        aria-hidden="true"
        focusable="false"
    >
        <path
            class="tl-heartbeat-loader__underlay"
            d="M0 30 H160 L190 30 L215 8 L240 52 L275 2 L310 40 L335 30 H600"
            fill="none"
            stroke="currentColor"
            stroke-width="3.5"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <path
            class="tl-heartbeat-loader__trace"
            pathLength="100"
            d="M0 30 H160 L190 30 L215 8 L240 52 L275 2 L310 40 L335 30 H600"
            fill="none"
            stroke="currentColor"
            stroke-width="4.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</div>

@once
    <link rel="stylesheet" href="{{ asset('css/heartbeat-loader.css') }}?v={{ @filemtime(public_path('css/heartbeat-loader.css')) ?: time() }}">
@endonce
