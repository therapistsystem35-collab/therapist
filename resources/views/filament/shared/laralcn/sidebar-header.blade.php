@props([
    'dashboardUrl',
    'panelLabel',
    'logoAsset' => 'Images/Logo-dashboards.png',
    'iconAsset' => 'Images/icon.png',
    'tooltip' => null,
])

<x-laralcn.sidebar.header class="laralcn-sidebar-header">
    <div class="laralcn-sidebar-header__row flex w-full items-center gap-1">
        <x-laralcn.sidebar.menu class="min-w-0 flex-1">
            @include('filament.shared.laralcn.sidebar-brand-button', [
                'dashboardUrl' => $dashboardUrl,
                'panelLabel' => $panelLabel,
                'logoAsset' => $logoAsset,
                'iconAsset' => $iconAsset,
                'tooltip' => $tooltip,
            ])
        </x-laralcn.sidebar.menu>

        <x-laralcn.sidebar.trigger class="laralcn-sidebar-header-trigger shrink-0" />
    </div>
</x-laralcn.sidebar.header>
