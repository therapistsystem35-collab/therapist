@props([
    'id' => null,
    'class' => '',
    'alt' => '',
    'loading' => 'lazy',
    'variant' => 'full',
])

@php
    $isThumb = $variant === 'thumb';
    $modernBase = $isThumb ? 'Images/pain_image-thumb' : 'Images/pain_image';
    // Thumb has no PNG sibling — use WebP so the case-detail strip never
    // references the ~313KB full PNG. Full modal keeps PNG as last resort.
    $imgSrc = $isThumb
        ? asset($modernBase.'.webp')
        : asset('Images/pain_image.png');
    $width = $isThumb ? 220 : 1103;
    $height = $isThumb ? 195 : 976;
@endphp

<picture class="pcd-pain-map-picture">
    <source srcset="{{ asset($modernBase.'.avif') }}" type="image/avif">
    <source srcset="{{ asset($modernBase.'.webp') }}" type="image/webp">
    <img
        @if ($id) id="{{ $id }}" @endif
        src="{{ $imgSrc }}"
        alt="{{ $alt }}"
        class="{{ $class }}"
        width="{{ $width }}"
        height="{{ $height }}"
        loading="{{ $loading }}"
        decoding="async"
    >
</picture>
