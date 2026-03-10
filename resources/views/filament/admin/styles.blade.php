{{-- Thera-Link Admin Panel: Global layout & branding (Primary #3E6AB3, Secondary #4CAF93) --}}
<style>
    /* ========== SIDEBAR ========== */
    .fi-sidebar.fi-main-sidebar {
        background-color: #f8fafc;
    }
    .dark .fi-sidebar.fi-main-sidebar {
        background-color: rgb(15 23 42);
    }
    .fi-sidebar-nav-groups {
        gap: 1.25rem;
    }
    .fi-sidebar-group + .fi-sidebar-group {
        margin-top: 1rem;
    }
    .fi-sidebar-group-label {
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: rgb(100 116 139);
        padding: 0 0.75rem;
        margin-bottom: 0.5rem;
    }
    .dark .fi-sidebar-group-label {
        color: rgb(148 163 184);
    }
    .fi-sidebar-item:not(.fi-active) .fi-sidebar-item-icon {
        opacity: 0.75;
    }
    /* Active item: solid primary blue, white text (reference) */
    .fi-sidebar-item.fi-active .fi-sidebar-item-btn {
        background-color: #3E6AB3 !important;
        color: #FFFFFF !important;
    }
    .fi-sidebar-item.fi-active .fi-sidebar-item-btn .fi-sidebar-item-icon {
        color: #FFFFFF !important;
    }
    .dark .fi-sidebar-item.fi-active .fi-sidebar-item-btn {
        background-color: #3E6AB3 !important;
        color: #FFFFFF !important;
    }

    /* ========== MAIN CONTENT ========== */
    .fi-main-ctn {
        background-color: #f1f5f9;
        min-height: auto;
    }
    .dark .fi-main-ctn {
        background-color: rgb(15 23 42);
    }
    .fi-main, .fi-main > div, .fi-page-content {
        max-width: 100%;
    }
    .fi-section-content {
        max-width: 100%;
        border-radius: 0.5rem;
    }

    /* ========== BUTTONS: Primary blue, secondary green ========== */
    .fi-btn-primary, .fi-btn[data-color="primary"] {
        background-color: #3E6AB3 !important;
        color: #FFFFFF !important;
        border-radius: 0.5rem;
    }
    .fi-btn-success, .fi-btn[data-color="success"] {
        background-color: #4CAF93 !important;
        color: #FFFFFF !important;
    }
    .fi-btn-outline[data-color="primary"], .fi-btn-ghost[data-color="primary"] {
        border-color: #3E6AB3;
        color: #3E6AB3;
    }

    /* ========== BADGES: Active/Success=green, Pending=blue, Inactive/Failed=gray ========== */
    .fi-badge-success, [data-badge-color="success"] {
        background-color: rgba(76, 175, 147, 0.2) !important;
        color: #4CAF93 !important;
    }
    .fi-badge-primary, [data-badge-color="primary"] {
        background-color: rgba(62, 106, 179, 0.2) !important;
        color: #3E6AB3 !important;
    }
    .fi-badge-gray, [data-badge-color="gray"] {
        background-color: rgb(241 245 249) !important;
        color: rgb(100 116 139) !important;
    }
    .dark .fi-badge-gray {
        background-color: rgb(51 65 85) !important;
        color: rgb(148 163 184) !important;
    }

    /* ========== PAGE SUBTITLE (muted) ========== */
    .fi-page-subtitle {
        color: rgb(100 116 139);
        font-size: 0.875rem;
        margin-top: 0.25rem;
        margin-bottom: 1.5rem;
    }
    .dark .fi-page-subtitle {
        color: rgb(148 163 184);
    }

    /* ========== PATIENTS / THERAPISTS / APPOINTMENTS – table & cards ========== */
    .thera-avatar {
        width: 2.5rem;
        height: 2.5rem;
        border-radius: 9999px;
        background-color: #3E6AB3;
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 600;
    }
    .thera-table-card {
        background: #fff;
        border-radius: 0.75rem;
        box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.08);
        overflow: hidden;
    }
    .dark .thera-table-card {
        background: rgb(30 41 59);
    }
    .thera-stat-card {
        background: #fff;
        border-radius: 0.75rem;
        box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.08);
        padding: 1.25rem;
    }
    .thera-btn-primary {
        background-color: #3E6AB3;
        color: #fff;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        border: none;
        cursor: default;
    }
    .thera-btn-outline {
        background: transparent;
        color: #3E6AB3;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        border: 1px solid #3E6AB3;
        cursor: default;
    }
    .thera-badge-active {
        background-color: rgba(22, 163, 74, 0.15);
        color: #16A34A;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .thera-badge-inactive {
        background-color: rgb(241 245 249);
        color: rgb(100 116 139);
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .thera-badge-scheduled {
        background-color: rgba(62, 106, 179, 0.15);
        color: #3E6AB3;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .thera-badge-completed {
        background-color: rgba(22, 163, 74, 0.15);
        color: #16A34A;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .thera-badge-missed {
        background-color: rgb(241 245 249);
        color: rgb(100 116 139);
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
</style>
