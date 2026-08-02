@php
    $sidebarCollapsible = filament()->isSidebarCollapsibleOnDesktop();
@endphp

<span
    wire:poll.visible.15s="refresh"
    @class([
        'fi-sidebar-item-badge-ctn',
        'hidden' => $count <= 0,
    ])
    @if ($sidebarCollapsible)
        x-show="$store.sidebar.isOpen"
        x-transition:enter="fi-transition-enter"
        x-transition:enter-start="fi-transition-enter-start"
        x-transition:enter-end="fi-transition-enter-end"
    @endif
>
    <x-filament::badge color="danger">{{ $count }}</x-filament::badge>
</span>
