<style>
    .fi-sidebar.fi-main-sidebar {
        --physio-sidebar-active-bg: #ebf5ee;
        --physio-sidebar-active-text: #207fbf;
        --physio-sidebar-hover-bg: #f5f7fa;
        --physio-sidebar-border: #e5e7eb;
        --physio-sidebar-surface: #ffffff;
        --physio-sidebar-surface-muted: #f8fafc;
        --physio-sidebar-text: #111827;
        --physio-sidebar-muted: #6b7280;
        --physio-sidebar-muted-soft: #9ca3af;
        display: flex;
        flex-direction: column;
        position: relative;
        padding-block: 0.75rem 1rem;
        background: #fafbfc;
        border-right: 1px solid #e5e7eb;
        border-inline-end: 1px solid var(--physio-sidebar-border);
    }

    .fi-sidebar.fi-main-sidebar::after {
        content: "";
        position: absolute;
        top: 0;
        right: 0;
        width: 1px;
        height: 100%;
        background: #e5e7eb;
        pointer-events: none;
    }

    .dark .fi-sidebar.fi-main-sidebar {
        --physio-sidebar-active-bg: rgba(32, 127, 191, 0.16);
        --physio-sidebar-hover-bg: rgba(148, 163, 184, 0.08);
        --physio-sidebar-border: rgba(148, 163, 184, 0.14);
        --physio-sidebar-surface: #0f172a;
        --physio-sidebar-surface-muted: #111827;
        --physio-sidebar-text: #f8fafc;
        --physio-sidebar-muted: #94a3b8;
        --physio-sidebar-muted-soft: #64748b;
        background: #0f172a;
    }

    .fi-sidebar-header-ctn,
    .fi-sidebar-nav,
    .physio-sidebar-profile {
        padding-inline: 0.75rem;
    }

    .fi-main-ctn {
        padding: 24px;
    }

    .fi-sidebar-header {
        border-radius: 0.9rem;
        background: transparent;
    }

    .fi-sidebar-nav {
        flex: 1 1 auto;
        min-height: 0;
    }

    .fi-sidebar-nav-groups {
        gap: 0;
    }

    .fi-sidebar-group + .fi-sidebar-group {
        position: relative;
        margin-top: 1.125rem;
        padding-top: 1.125rem;
    }

    .fi-sidebar-group + .fi-sidebar-group::before {
        content: "";
        position: absolute;
        inset-inline: 0.75rem;
        top: 0;
        height: 1px;
        background: var(--physio-sidebar-border);
    }

    .fi-sidebar-group-btn {
        min-height: 1.75rem;
        padding: 0 0.75rem 0.5rem;
    }

    .fi-sidebar-group-label {
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: var(--physio-sidebar-muted);
    }

    .fi-sidebar-group-items,
    .fi-sidebar-sub-group-items {
        display: grid;
        gap: 0.25rem;
    }

    .fi-sidebar-item-btn {
        min-height: 2.75rem;
        border-radius: 0.7rem;
        padding: 0.7rem 0.85rem;
        gap: 0.75rem;
        color: var(--physio-sidebar-text);
        transition: background-color 0.2s ease, color 0.2s ease;
    }

    .fi-sidebar-item-btn:hover {
        background: var(--physio-sidebar-hover-bg);
    }

    .fi-sidebar-item-label {
        font-size: 0.93rem;
        font-weight: 500;
        color: inherit;
    }

    .fi-sidebar-item-icon {
        color: #6b7280;
        transition: color 0.2s ease;
    }

    .dark .fi-sidebar-item-icon {
        color: var(--physio-sidebar-muted);
    }

    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn,
    .fi-sidebar-item.fi-sidebar-item-has-active-child-items > .fi-sidebar-item-btn {
        background: var(--physio-sidebar-active-bg);
        color: var(--physio-sidebar-active-text);
    }

    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
    .fi-sidebar-item.fi-sidebar-item-has-active-child-items > .fi-sidebar-item-btn .fi-sidebar-item-label {
        font-weight: 700;
    }

    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon,
    .fi-sidebar-item.fi-sidebar-item-has-active-child-items > .fi-sidebar-item-btn .fi-sidebar-item-icon,
    .fi-sidebar-item-btn:hover .fi-sidebar-item-icon {
        color: var(--physio-sidebar-active-text);
    }

    .fi-sidebar-item-badge-ctn .fi-badge {
        border-radius: 999px;
    }

    .physio-sidebar-profile {
        margin-top: 1rem;
    }

    .physio-sidebar-profile-card {
        border: 1px solid var(--physio-sidebar-border);
        border-radius: 0.9rem;
        background: var(--physio-sidebar-surface);
        overflow: hidden;
    }

    .physio-sidebar-profile-head {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.9rem;
        background: var(--physio-sidebar-surface-muted);
    }

    .physio-sidebar-profile-copy {
        min-width: 0;
    }

    .physio-sidebar-profile-name {
        margin: 0;
        font-size: 0.92rem;
        font-weight: 700;
        color: var(--physio-sidebar-text);
    }

    .physio-sidebar-profile-role {
        margin: 0.15rem 0 0;
        font-size: 0.76rem;
        font-weight: 500;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--physio-sidebar-muted);
    }

    .physio-sidebar-profile-actions {
        display: grid;
        gap: 0.25rem;
        padding: 0.7rem;
        border-top: 1px solid var(--physio-sidebar-border);
    }

    .physio-sidebar-profile-form {
        margin: 0;
    }

    .physio-sidebar-profile-link {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        width: 100%;
        border: 0;
        border-radius: 0.7rem;
        padding: 0.7rem 0.75rem;
        background: transparent;
        color: var(--physio-sidebar-text);
        font-size: 0.88rem;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 0.2s ease, color 0.2s ease;
    }

    .physio-sidebar-profile-link svg {
        flex: 0 0 auto;
        color: var(--physio-sidebar-muted-soft);
        transition: color 0.2s ease;
    }

    .physio-sidebar-profile-link:hover {
        background: var(--physio-sidebar-hover-bg);
    }

    .physio-sidebar-profile-link:hover svg {
        color: var(--physio-sidebar-active-text);
    }

    .physio-sidebar-profile-link-danger:hover {
        color: #b91c1c;
        background: rgba(239, 68, 68, 0.08);
    }

    .physio-sidebar-profile-link-danger:hover svg {
        color: #ef4444;
    }

    .fi-user-menu .fi-dropdown-panel {
        border: 1px solid var(--physio-sidebar-border);
        border-radius: 0.95rem;
        background: #ffffff;
        box-shadow: 0 18px 38px rgba(15, 23, 42, 0.08);
        padding: 0.35rem;
        min-width: 15rem;
    }

    .dark .fi-user-menu .fi-dropdown-panel {
        background: #111827;
        box-shadow: 0 18px 38px rgba(2, 6, 23, 0.45);
    }

    .fi-user-menu .fi-dropdown-header {
        min-height: auto;
        border-radius: 0.7rem;
        padding: 0.8rem 0.85rem;
        color: var(--physio-sidebar-text);
        font-size: 0.92rem;
        font-weight: 700;
    }

    .fi-user-menu .fi-dropdown-list + .fi-dropdown-list {
        margin-top: 0.35rem;
        padding-top: 0.35rem;
        border-top: 1px solid var(--physio-sidebar-border);
    }

    .fi-user-menu .fi-dropdown-list-item {
        border-radius: 0.7rem;
        min-height: 2.5rem;
    }

    .fi-user-menu .fi-dropdown-list-item:hover {
        background: var(--physio-sidebar-hover-bg);
    }
</style>
