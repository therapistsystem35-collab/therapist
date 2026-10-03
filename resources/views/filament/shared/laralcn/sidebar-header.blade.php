@props([
    'dashboardUrl',
    'panelLabel',
    'logoAsset' => 'Images/Logo-dashboards.webp',
    'lightThemeLogoAsset' => null,
    'iconAsset' => 'Images/icon.png',
    'lightThemeIconAsset' => null,
    'tooltip' => null,
])

<x-laralcn.sidebar.header class="laralcn-sidebar-header">
    <div class="laralcn-sidebar-header__row flex w-full items-center gap-1">
        <x-laralcn.sidebar.menu class="min-w-0 flex-1">
            @include('filament.shared.laralcn.sidebar-brand-button', [
                'dashboardUrl' => $dashboardUrl,
                'panelLabel' => $panelLabel,
                'logoAsset' => $logoAsset,
                'lightThemeLogoAsset' => $lightThemeLogoAsset,
                'iconAsset' => $iconAsset,
                'lightThemeIconAsset' => $lightThemeIconAsset,
                'tooltip' => $tooltip,
            ])
        </x-laralcn.sidebar.menu>

        <x-laralcn.sidebar.trigger class="laralcn-sidebar-header-trigger shrink-0" />
    </div>
</x-laralcn.sidebar.header>
