@props([
    'alt' => '',
    'loading' => 'lazy',
    'wrapperClass' => '',
])

{{--
  Image with shimmer skeleton until decode completes (cached images included).
  Pass src / x-bind:src / class on the component — they forward to the <img>.
  Media stays opacity:1 (see loading.css) so animated WebP is not frozen by fade-in.
  For hover-to-play covers use <x-ui.animated-cover> instead.
--}}
<div
    @class(['tl-loading-img', $wrapperClass])
    x-data="{ loaded: false }"
>
    <div
        class="tl-loading-img__skeleton"
        x-show="!loaded"
        aria-hidden="true"
    ></div>
    <img
        {{ $attributes
            ->class(['tl-loading-img__media'])
            ->merge([
                'alt' => $alt,
                'loading' => $loading,
                'decoding' => 'async',
            ]) }}
        x-bind:class="{ 'is-loaded': loaded }"
        x-on:load="loaded = true"
        x-on:error="loaded = true"
        x-init="if ($el.complete && $el.naturalWidth > 0) { loaded = true }"
    />
</div>
