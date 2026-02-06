{{-- Physio Dashboard: Primary #207Fbf, Action Green #4CAF93, Background Mint #EEF7F1 --}}
<style>
    /* ========== COLORS ========== */
    :root {
        --physio-primary: #207Fbf;
        --physio-action-green: #4CAF93;
        --physio-bg-mint: #EEF7F1;
    }

    /* ========== MAIN CONTENT BACKGROUND ========== */
    .fi-panel-physio .fi-main-ctn {
        background-color: #EEF7F1 !important;
    }
    .dark.fi-panel-physio .fi-main-ctn {
        background-color: rgb(15 23 42);
    }

    /* ========== SIDEBAR ========== */
    .fi-panel-physio .fi-sidebar.fi-main-sidebar {
        background-color: #fff;
        box-shadow: 1px 0 0 rgba(0,0,0,.05);
    }
    .dark.fi-panel-physio .fi-sidebar.fi-main-sidebar {
        background-color: rgb(30 41 59);
    }
    .fi-panel-physio .fi-sidebar-item.fi-active .fi-sidebar-item-btn {
        background-color: #207Fbf !important;
        color: #FFFFFF !important;
    }
    .fi-panel-physio .fi-sidebar-item.fi-active .fi-sidebar-item-btn .fi-sidebar-item-icon {
        color: #FFFFFF !important;
    }

    /* ========== CARDS ========== */
    .physio-card {
        background: #fff;
        border-radius: 0.75rem;
        box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.08);
        overflow: hidden;
    }
    .dark .physio-card {
        background: rgb(30 41 59);
    }
    .physio-stat-card {
        background: #fff;
        border-radius: 0.75rem;
        box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.08);
        padding: 1.25rem 1.5rem;
    }
    .dark .physio-stat-card {
        background: rgb(30 41 59);
    }

    /* ========== BUTTONS ========== */
    .physio-btn-primary {
        background-color: #207Fbf !important;
        color: #fff !important;
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        border: none;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }
    .physio-btn-primary:hover {
        background-color: #1a6ba3 !important;
        color: #fff !important;
    }
    .physio-btn-green {
        background-color: #4CAF93 !important;
        color: #fff !important;
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        border: none;
    }
    .physio-btn-green:hover {
        background-color: #3d9a7a !important;
        color: #fff !important;
    }
    .physio-btn-outline {
        background: transparent;
        color: #207Fbf;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        border: 1px solid #207Fbf;
    }

    /* ========== BADGES ========== */
    .physio-badge-active {
        background-color: rgba(76, 175, 147, 0.2);
        color: #4CAF93;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .physio-badge-scheduled {
        background-color: rgba(32, 127, 191, 0.15);
        color: #207Fbf;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .physio-badge-completed {
        background-color: rgba(76, 175, 147, 0.2);
        color: #4CAF93;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .physio-badge-missed, .physio-badge-cancelled {
        background-color: rgb(241 245 249);
        color: rgb(100 116 139);
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .physio-avatar {
        width: 2.5rem;
        height: 2.5rem;
        min-width: 2.5rem;
        border-radius: 9999px;
        background-color: #207Fbf;
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 600;
    }
</style>
