@props([
    'dashboardUrl',
    'panelLabel',
    'tooltip' => null,
    'logoAsset' => 'Images/Logo-dashboards.png',
    'iconAsset' => 'Images/icon.png',
])

@php
    $logoPath = public_path($logoAsset);
    $iconPath = public_path($iconAsset);
    $logoUrl = asset($logoAsset).(is_file($logoPath) ? '?v='.filemtime($logoPath) : '');
    $iconUrl = asset($iconAsset).(is_file($iconPath) ? '?v='.filemtime($iconPath) : '');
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
