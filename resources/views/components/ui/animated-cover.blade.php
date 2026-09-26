{{--
  Hover-play animated cover (WebP/GIF). First frame stays frozen until hover/focus.
  Pass Alpine URL expression via src-expr (e.g. src-expr="ex.cover_url"),
  or a static URL via :src="$url".
--}}
@props([
    'src' => null,
    'srcExpr' => '',
    'altExpr' => "''",
    'wrapperClass' => '',
])

@php
    $alpineSrc = $srcExpr !== ''
        ? $srcExpr
        : \Illuminate\Support\Js::from(is_string($src) ? $src : '');
@endphp

<div
    {{ $attributes->class(['tm-animated-cover', $wrapperClass]) }}
    x-data="tmAnimatedCover({{ $alpineSrc }})"
    x-bind:class="{ 'is-playing': playing }"
    x-on:mouseenter="play()"
    x-on:mouseleave="pause()"
    x-on:focusin="play()"
    x-on:focusout="pause()"
    tabindex="0"
    role="img"
    x-bind:aria-label="{{ $altExpr }}"
>
    <div class="tm-animated-cover__fallback" aria-hidden="true"></div>
    <canvas
        x-ref="poster"
        class="tm-animated-cover__poster"
        x-bind:class="{ 'is-ready': posterReady }"
        aria-hidden="true"
    ></canvas>
    <img
        x-ref="live"
        class="tm-animated-cover__live"
        alt=""
        decoding="async"
        draggable="false"
    />
</div>
