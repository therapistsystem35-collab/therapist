<div
    x-show="$store.sidebar.isOpen"
    x-transition.opacity.duration.150ms
    class="admin-sidebar-brand"
>
    <div class="admin-sidebar-brand-inner">
        <img
            src="{{ asset('Images/TheraLink-icon.png') }}"
            alt="TheraLink"
            class="admin-sidebar-brand-logo"
            loading="lazy"
        >
        <p class="admin-sidebar-brand-kicker">Console</p>
        <p class="admin-sidebar-brand-title">System administration</p>
    </div>
</div>
