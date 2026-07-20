@props([])

@php
    $classes = \TailwindMerge\Laravel\Facades\TailwindMerge::merge(
        'laralcn-collapsible-content',
        $attributes->get('class'),
    );
@endphp

{{-- Smooth height animation without @alpinejs/collapse --}}
<div
    x-bind:data-state="open ? 'open' : 'closed'"
    {{ $attributes->except('class')->merge(['class' => $classes]) }}
>
    <div class="laralcn-collapsible-content__inner" x-bind:aria-hidden="(! open).toString()">
        {{ $slot }}
    </div>
</div>
