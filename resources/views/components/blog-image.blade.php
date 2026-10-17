@props(['image', 'class' => '', 'eager' => false, 'sizes' => '(max-width: 768px) 100vw, 50vw'])
@php
    $renderer = app(\App\Domains\Blog\Services\BlogContentRenderer::class);
    $hero = $image->variantDimensions('hero');
@endphp
<img
    class="{{ $class }}"
    src="{{ $renderer->imageUrl($image, 'hero') }}"
    srcset="{{ $renderer->imageUrl($image, 'card') }} 800w, {{ $renderer->imageUrl($image, 'hero') }} 1600w"
    sizes="{{ $sizes }}"
    width="{{ $hero['width'] }}"
    height="{{ $hero['height'] }}"
    alt="{{ $image->alt }}"
    @if ($eager) fetchpriority="high" @else loading="lazy" @endif
    decoding="async"
>
