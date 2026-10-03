@props([
    'dashboardUrl',
    'panelLabel',
    'tooltip' => null,
    'logoAsset' => 'Images/Logo-dashboards.webp',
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
    // Intrinsic WebP size (703×497); CSS sets display height — attributes prevent CLS.
    $logoWidth = 703;
    $logoHeight = 497;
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
                    width="{{ $logoWidth }}"
                    height="{{ $logoHeight }}"
                    loading="eager"
                    fetchpriority="high"
                    decoding="async"
                >
                <img
                    src="{{ $lightThemeLogoUrl }}"
                    alt="TheraLink"
                    class="laralcn-sidebar-brand-logo laralcn-sidebar-brand-logo--on-light"
                    width="{{ $logoWidth }}"
                    height="{{ $logoHeight }}"
                    loading="lazy"
                    decoding="async"
                >
            @else
                <img
                    src="{{ $logoUrl }}"
                    alt="TheraLink"
                    class="laralcn-sidebar-brand-logo"
                    width="{{ $logoWidth }}"
                    height="{{ $logoHeight }}"
                    loading="eager"
                    fetchpriority="high"
                    decoding="async"
                >
            @endif
            @if ($lightThemeIconUrl)
                <img
                    src="{{ $iconUrl }}"
                    alt=""
                    aria-hidden="true"
                    class="laralcn-sidebar-brand-icon laralcn-sidebar-brand-icon--on-dark"
                    width="32"
                    height="32"
                    loading="lazy"
                    decoding="async"
                >
                <img
                    src="{{ $lightThemeIconUrl }}"
                    alt=""
                    aria-hidden="true"
                    class="laralcn-sidebar-brand-icon laralcn-sidebar-brand-icon--on-light"
                    width="32"
                    height="32"
                    loading="lazy"
                    decoding="async"
                >
            @else
                <img
                    src="{{ $iconUrl }}"
                    alt=""
                    aria-hidden="true"
                    class="laralcn-sidebar-brand-icon"
                    width="32"
                    height="32"
                    loading="lazy"
                    decoding="async"
                >
            @endif
        </div>
    </x-laralcn.sidebar.menu-button>
</x-laralcn.sidebar.menu-item>
