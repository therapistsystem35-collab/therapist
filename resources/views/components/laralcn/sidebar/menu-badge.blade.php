@props([
    'color' => null,
])

@php
    $colorClasses = match ($color) {
        'danger' => 'text-white peer-hover/menu-button:text-white peer-data-[active=true]/menu-button:text-white',
        default => 'text-sidebar-foreground peer-hover/menu-button:text-sidebar-accent-foreground peer-data-[active=true]/menu-button:text-sidebar-accent-foreground',
    };
    $style = $color === 'danger'
        ? 'background: var(--admin-danger, var(--physio-danger, #dc2626)); color: #ffffff;'
        : null;

    $classes = \TailwindMerge\Laravel\Facades\TailwindMerge::merge(
        'pointer-events-none absolute right-1 flex h-5 min-w-5 select-none items-center justify-center rounded-md px-1 text-xs font-medium tabular-nums peer-data-[size=sm]/menu-button:top-1 peer-data-[size=default]/menu-button:top-1.5 peer-data-[size=lg]/menu-button:top-2.5 group-data-[collapsible=icon]:hidden',
        $colorClasses,
        $attributes->get('class'),
    );
@endphp

<div data-sidebar="menu-badge"
    {{ $attributes->except('class')->merge(['class' => $classes, 'style' => $style]) }}>
    {{ $slot }}
</div>
