@props([
    'dashboardUrl',
    'panelLabel',
    'tooltip' => null,
])

@php
    $logoUrl = asset('Images/Logo-dashboards.png').'?v='.filemtime(public_path('Images/Logo-dashboards.png'));
    $iconUrl = asset('Images/icon.png').'?v='.filemtime(public_path('Images/icon.png'));
    $tooltipLabel = $tooltip ?? 'TheraLink · '.$panelLabel;
@endphp

<x-laralcn.sidebar.menu-item>
    <x-laralcn.sidebar.menu-button
        size="lg"
        href="{{ $dashboardUrl }}"
        :tooltip="$tooltipLabel"
        class="laralcn-sidebar-brand-button data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
    >
        <div class="laralcn-sidebar-brand-mark flex w-full items-center justify-start overflow-visible">
            <img
                src="{{ $logoUrl }}"
                alt="TheraLink"
                class="laralcn-sidebar-brand-logo"
                loading="eager"
            >
            <img
                src="{{ $iconUrl }}"
                alt=""
                aria-hidden="true"
                class="laralcn-sidebar-brand-icon"
                loading="eager"
            >
        </div>
    </x-laralcn.sidebar.menu-button>
</x-laralcn.sidebar.menu-item>
