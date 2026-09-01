@props([
    'id' => null,
    'class' => '',
    'alt' => '',
    'loading' => 'lazy',
    'variant' => 'full',
])

@php
    $modernBase = $variant === 'thumb' ? 'Images/pain_image-thumb' : 'Images/pain_image';
@endphp

<picture class="pcd-pain-map-picture">
    <source srcset="{{ asset($modernBase.'.avif') }}" type="image/avif">
    <source srcset="{{ asset($modernBase.'.webp') }}" type="image/webp">
    <img
        @if ($id) id="{{ $id }}" @endif
        src="{{ asset('Images/pain_image.png') }}"
        alt="{{ $alt }}"
        class="{{ $class }}"
        width="1103"
        height="976"
        loading="{{ $loading }}"
        decoding="async"
    >
</picture>
