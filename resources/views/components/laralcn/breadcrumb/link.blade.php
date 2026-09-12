@props([
    'href' => '#',
])

@php
    $classes = \TailwindMerge\Laravel\Facades\TailwindMerge::merge(
        'transition-colors hover:text-foreground',
        $attributes->get('class'),
    );
    $isExternal = $attributes->get('target') === '_blank';
@endphp

<a href="{{ $href }}"
    @if (! $isExternal && ! $attributes->has('wire:navigate')) wire:navigate @endif
    {{ $attributes->except('class')->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
