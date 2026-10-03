@php
    $logoPath = public_path('Images/Logo-dashboards.webp');
    $logoUrl = asset('Images/Logo-dashboards.webp').(is_file($logoPath) ? '?v='.filemtime($logoPath) : '');
@endphp
<div
    class="admin-sidebar-brand"
    x-show="$store.sidebar.isOpen"
    x-cloak
>
    <div class="admin-sidebar-brand-inner">
        <img
            src="{{ $logoUrl }}"
            alt="TheraLink"
            class="admin-sidebar-brand-logo"
            width="703"
            height="497"
            loading="eager"
            fetchpriority="high"
            decoding="async"
        >
        <p class="admin-sidebar-brand-kicker">Console</p>
        <p class="admin-sidebar-brand-title">System administration</p>
    </div>
</div>
