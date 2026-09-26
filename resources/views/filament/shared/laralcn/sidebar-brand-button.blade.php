@props([
    'dashboardUrl',
    'panelLabel',
    'tooltip' => null,
    'logoAsset' => 'Images/Logo-dashboards.png',
    'lightThemeLogoAsset' => null,
    'iconAsset' => 'Images/icon.png',
    'lightThemeIconAsset' => null,
])

@php
    $logoPath = public_path($logoAsset);
    $iconPath = public_path($iconAsset);
    $logoUrl = asset($logoAsset).(is_file($logoPath) ? '?v='.filemtime($logoPath) : '');
    $iconUrl = asset($iconAsset).(is_file($iconPath) ? '?v='.filemtime($iconPath) : '');
    $lightThemeLogoUrl = null;
    $lightThemeIconUrl = null;

    if (is_string($lightThemeLogoAsset) && $lightThemeLogoAsset !== '') {
        $lightThemeLogoPath = public_path($lightThemeLogoAsset);
        $lightThemeLogoUrl = asset($lightThemeLogoAsset).(is_file($lightThemeLogoPath) ? '?v='.filemtime($lightThemeLogoPath) : '');
    }

    if (is_string($lightThemeIconAsset) && $lightThemeIconAsset !== '') {
        $lightThemeIconPath = public_path($lightThemeIconAsset);
        $lightThemeIconUrl = asset($lightThemeIconAsset).(is_file($lightThemeIconPath) ? '?v='.filemtime($lightThemeIconPath) : '');
    }

    $tooltipLabel = $tooltip ?? 'TheraLink · '.$panelLabel;
@endphp

<x-laralcn.sidebar.menu-item>
    <x-laralcn.sidebar.menu-button
        size="lg"
        href="{{ $dashboardUrl }}"
        wire:navigate
        :tooltip="$tooltipLabel"
        class="laralcn-sidebar-brand-button hover:bg-transparent active:bg-transparent data-[active=true]:bg-transparent data-[state=open]:bg-transparent"
    >
        <div class="laralcn-sidebar-brand-mark flex w-full items-center justify-start overflow-visible">
            @if ($lightThemeLogoUrl)
                <img
                    src="{{ $logoUrl }}"
                    alt="TheraLink"
                    class="laralcn-sidebar-brand-logo laralcn-sidebar-brand-logo--on-dark"
                    loading="eager"
                >
                <img
                    src="{{ $lightThemeLogoUrl }}"
                    alt="TheraLink"
                    class="laralcn-sidebar-brand-logo laralcn-sidebar-brand-logo--on-light"
                    loading="eager"
                >
            @else
                <img
                    src="{{ $logoUrl }}"
                    alt="TheraLink"
                    class="laralcn-sidebar-brand-logo"
                    loading="eager"
                >
            @endif
            @if ($lightThemeIconUrl)
                <img
                    src="{{ $iconUrl }}"
                    alt=""
                    aria-hidden="true"
                    class="laralcn-sidebar-brand-icon laralcn-sidebar-brand-icon--on-dark"
                    loading="eager"
                >
                <img
                    src="{{ $lightThemeIconUrl }}"
                    alt=""
                    aria-hidden="true"
                    class="laralcn-sidebar-brand-icon laralcn-sidebar-brand-icon--on-light"
                    loading="eager"
                >
            @else
                <img
                    src="{{ $iconUrl }}"
                    alt=""
                    aria-hidden="true"
                    class="laralcn-sidebar-brand-icon"
                    loading="eager"
                >
            @endif
        </div>
    </x-laralcn.sidebar.menu-button>
</x-laralcn.sidebar.menu-item>
