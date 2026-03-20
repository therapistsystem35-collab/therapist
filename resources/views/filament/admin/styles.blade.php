<style>
    .fi-panel-admin .fi-sidebar.fi-main-sidebar {
        --admin-sidebar-active-bg: #eaf0f8;
        --admin-sidebar-active-text: #3e6ab3;
        --admin-sidebar-hover-bg: #f5f7fa;
        --admin-sidebar-border: #e5e7eb;
        --admin-sidebar-surface: #ffffff;
        --admin-sidebar-surface-muted: #f8fafc;
        --admin-sidebar-text: #111827;
        --admin-sidebar-muted: #6b7280;
        --admin-sidebar-muted-soft: #9ca3af;
        display: flex;
        flex-direction: column;
        position: relative;
        padding-block: 0.75rem 1rem;
        background: #fafbfc;
        border-right: 1px solid #e5e7eb;
        border-inline-end: 1px solid var(--admin-sidebar-border);
        box-shadow: 1px 0 0 rgba(15, 23, 42, 0.04);
    }

    .fi-panel-admin .fi-sidebar.fi-main-sidebar::after {
        content: "";
        position: absolute;
        top: 0;
        right: 0;
        width: 1px;
        height: 100%;
        background: linear-gradient(
            180deg,
            rgba(15, 23, 42, 0.06) 0%,
            rgba(15, 23, 42, 0.02) 50%,
            rgba(15, 23, 42, 0.06) 100%
        );
        pointer-events: none;
    }

    .dark .fi-panel-admin .fi-sidebar.fi-main-sidebar {
        --admin-sidebar-active-bg: rgba(62, 106, 179, 0.18);
        --admin-sidebar-hover-bg: rgba(148, 163, 184, 0.08);
        --admin-sidebar-border: rgba(148, 163, 184, 0.14);
        --admin-sidebar-surface: #0f172a;
        --admin-sidebar-surface-muted: #111827;
        --admin-sidebar-text: #f8fafc;
        --admin-sidebar-muted: #94a3b8;
        --admin-sidebar-muted-soft: #64748b;
        background: #0f172a;
    }

    .fi-panel-admin .fi-sidebar-header-ctn,
    .fi-panel-admin .fi-sidebar-nav,
    .fi-panel-admin .admin-sidebar-profile {
        padding-inline: 0.75rem;
    }

    .fi-panel-admin .fi-main-ctn {
        padding: 24px;
    }

    .fi-panel-admin .fi-sidebar-header {
        border-radius: 0.9rem;
        background: transparent;
    }

    .fi-panel-admin .fi-sidebar-nav {
        flex: 1 1 auto;
        min-height: 0;
    }

    .fi-panel-admin .fi-sidebar-nav-groups {
        gap: 0;
    }

    .fi-panel-admin .fi-sidebar-group + .fi-sidebar-group {
        position: relative;
        margin-top: 1.125rem;
        padding-top: 1.125rem;
    }

    .fi-panel-admin .fi-sidebar-group + .fi-sidebar-group::before {
        content: "";
        position: absolute;
        inset-inline: 0.75rem;
        top: 0;
        height: 1px;
        background: var(--admin-sidebar-border);
    }

    .fi-panel-admin .fi-sidebar-group-btn {
        min-height: 1.75rem;
        padding: 0 0.75rem 0.5rem;
    }

    .fi-panel-admin .fi-sidebar-group-label {
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: var(--admin-sidebar-muted);
    }

    .fi-panel-admin .fi-sidebar-group-items,
    .fi-panel-admin .fi-sidebar-sub-group-items {
        display: grid;
        gap: 0.25rem;
    }

    .fi-panel-admin .fi-sidebar-item-btn {
        min-height: 2.75rem;
        border-radius: 0.7rem;
        padding: 0.7rem 0.85rem;
        gap: 0.75rem;
        color: var(--admin-sidebar-text);
        transition: background-color 0.2s ease, color 0.2s ease;
    }

    .fi-panel-admin .fi-sidebar-item-btn:hover {
        background: var(--admin-sidebar-hover-bg);
    }

    .fi-panel-admin .fi-sidebar-item-label {
        font-size: 0.93rem;
        font-weight: 500;
        color: inherit;
    }

    .fi-panel-admin .fi-sidebar-item-icon {
        color: #6b7280;
        transition: color 0.2s ease;
    }

    .dark .fi-panel-admin .fi-sidebar-item-icon {
        color: var(--admin-sidebar-muted);
    }

    .fi-panel-admin .fi-sidebar-item.fi-active > .fi-sidebar-item-btn,
    .fi-panel-admin
        .fi-sidebar-item.fi-sidebar-item-has-active-child-items
        > .fi-sidebar-item-btn {
        background: var(--admin-sidebar-active-bg);
        color: var(--admin-sidebar-active-text);
    }

    .fi-panel-admin .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
    .fi-panel-admin
        .fi-sidebar-item.fi-sidebar-item-has-active-child-items
        > .fi-sidebar-item-btn
        .fi-sidebar-item-label {
        font-weight: 700;
    }

    .fi-panel-admin .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon,
    .fi-panel-admin
        .fi-sidebar-item.fi-sidebar-item-has-active-child-items
        > .fi-sidebar-item-btn
        .fi-sidebar-item-icon,
    .fi-panel-admin .fi-sidebar-item-btn:hover .fi-sidebar-item-icon {
        color: var(--admin-sidebar-active-text);
    }

    .fi-panel-admin .fi-sidebar-item-badge-ctn .fi-badge {
        border-radius: 999px;
    }

    .fi-panel-admin .admin-sidebar-brand {
        margin-top: 0.35rem;
        padding-inline: 0.75rem;
    }

    .fi-panel-admin .admin-sidebar-brand-inner {
        border-radius: 0.75rem;
        border: 1px solid var(--admin-sidebar-border);
        background: var(--admin-sidebar-surface-muted);
        padding: 0.65rem 0.85rem;
    }

    .fi-panel-admin .admin-sidebar-brand-kicker {
        margin: 0;
        font-size: 0.65rem;
        font-weight: 700;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: var(--admin-sidebar-muted-soft);
    }

    .fi-panel-admin .admin-sidebar-brand-title {
        margin: 0.2rem 0 0;
        font-size: 0.82rem;
        font-weight: 600;
        color: var(--admin-sidebar-text);
    }

    .fi-panel-admin .admin-sidebar-profile {
        margin-top: 1rem;
    }

    .fi-panel-admin .admin-sidebar-profile-card {
        border: 1px solid var(--admin-sidebar-border);
        border-radius: 1rem;
        background: var(--admin-sidebar-surface);
        overflow: hidden;
    }

    .fi-panel-admin .admin-sidebar-profile-head {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.9rem;
        background: var(--admin-sidebar-surface-muted);
    }

    .fi-panel-admin .admin-sidebar-profile-copy {
        min-width: 0;
    }

    .fi-panel-admin .admin-sidebar-profile-name {
        margin: 0;
        font-size: 0.92rem;
        font-weight: 700;
        color: var(--admin-sidebar-text);
    }

    .fi-panel-admin .admin-sidebar-profile-role {
        margin: 0.15rem 0 0;
        font-size: 0.76rem;
        font-weight: 500;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--admin-sidebar-muted);
    }

    .fi-panel-admin .admin-sidebar-profile-actions {
        display: grid;
        gap: 0.25rem;
        padding: 0.7rem;
        border-top: 1px solid var(--admin-sidebar-border);
    }

    .fi-panel-admin .admin-sidebar-profile-form {
        margin: 0;
    }

    .fi-panel-admin .admin-sidebar-profile-link {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        width: 100%;
        border: 0;
        border-radius: 0.7rem;
        padding: 0.7rem 0.75rem;
        background: transparent;
        color: var(--admin-sidebar-text);
        font-size: 0.88rem;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 0.2s ease, color 0.2s ease;
    }

    .fi-panel-admin .admin-sidebar-profile-link svg {
        flex: 0 0 auto;
        color: var(--admin-sidebar-muted-soft);
        transition: color 0.2s ease;
    }

    .fi-panel-admin .admin-sidebar-profile-link:hover {
        background: var(--admin-sidebar-hover-bg);
    }

    .fi-panel-admin .admin-sidebar-profile-link:hover svg {
        color: var(--admin-sidebar-active-text);
    }

    .fi-panel-admin .admin-sidebar-profile-link-danger:hover {
        color: #b91c1c;
        background: rgba(239, 68, 68, 0.08);
    }

    .fi-panel-admin .admin-sidebar-profile-link-danger:hover svg {
        color: #ef4444;
    }

    .fi-panel-admin .fi-user-menu .fi-dropdown-panel {
        border: 1px solid var(--admin-sidebar-border);
        border-radius: 0.95rem;
        background: #ffffff;
        box-shadow: 0 18px 38px rgba(15, 23, 42, 0.08);
        padding: 0.35rem;
        min-width: 15rem;
    }

    .dark .fi-panel-admin .fi-user-menu .fi-dropdown-panel {
        background: #111827;
        box-shadow: 0 18px 38px rgba(2, 6, 23, 0.45);
    }

    .fi-panel-admin .fi-user-menu .fi-dropdown-header {
        min-height: auto;
        border-radius: 0.7rem;
        padding: 0.8rem 0.85rem;
        color: var(--admin-sidebar-text);
        font-size: 0.92rem;
        font-weight: 700;
    }

    .fi-panel-admin .fi-user-menu .fi-dropdown-list + .fi-dropdown-list {
        margin-top: 0.35rem;
        padding-top: 0.35rem;
        border-top: 1px solid var(--admin-sidebar-border);
    }

    .fi-panel-admin .fi-user-menu .fi-dropdown-list-item {
        border-radius: 0.7rem;
        min-height: 2.5rem;
    }

    .fi-panel-admin .fi-user-menu .fi-dropdown-list-item:hover {
        background: var(--admin-sidebar-hover-bg);
    }

    /* Admin page shells (main content) */
    .fi-panel-admin .admin-page-shell {
        width: 100%;
        max-width: 72rem;
    }

    .fi-panel-admin .admin-page-shell__card {
        border-radius: 1rem;
        border: 1px solid #e5e7eb;
        background: #ffffff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }

    .dark .fi-panel-admin .admin-page-shell__card {
        border-color: rgba(148, 163, 184, 0.2);
        background: #0f172a;
        box-shadow: none;
    }

    .fi-panel-admin .admin-page-shell__placeholder {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        gap: 0.5rem;
        padding: 3rem 1.75rem;
        min-height: 14rem;
    }

    .fi-panel-admin .admin-page-shell__placeholder-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 3.5rem;
        height: 3.5rem;
        margin-bottom: 0.35rem;
        border-radius: 0.85rem;
        background: #eaf0f8;
        color: #3e6ab3;
    }

    .dark .fi-panel-admin .admin-page-shell__placeholder-icon {
        background: rgba(62, 106, 179, 0.2);
        color: #93b4e8;
    }

    .fi-panel-admin .admin-page-shell__placeholder-title {
        margin: 0;
        font-size: 1rem;
        font-weight: 600;
        color: #111827;
        letter-spacing: -0.01em;
    }

    .dark .fi-panel-admin .admin-page-shell__placeholder-title {
        color: #f8fafc;
    }

    .fi-panel-admin .admin-page-shell__placeholder-text {
        margin: 0;
        max-width: 26rem;
        font-size: 0.9rem;
        line-height: 1.5;
        color: #6b7280;
    }

    .dark .fi-panel-admin .admin-page-shell__placeholder-text {
        color: #94a3b8;
    }
</style>
