<div
    class="admin-sidebar-brand"
    x-show="$store.sidebar.isOpen"
    x-cloak
>
    <div class="admin-sidebar-brand-inner">
        <img
            src="{{ asset('Images/Logo-dashboards.png') }}?v={{ filemtime(public_path('Images/Logo-dashboards.png')) }}"
            alt="TheraLink"
            class="admin-sidebar-brand-logo"
            loading="lazy"
        >
        <p class="admin-sidebar-brand-kicker">Console</p>
        <p class="admin-sidebar-brand-title">System administration</p>
    </div>
</div>
