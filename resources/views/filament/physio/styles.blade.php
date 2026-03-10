{{-- Thera-Link Physio Panel: Global layout & branding (Primary #207Fbf, Secondary #4CAF93, Background Mint #EEF7F1) --}}
<style>
    /* ========== SIDEBAR ========== */
    .fi-panel-physio .fi-sidebar.fi-main-sidebar {
        background-color: #fff;
        box-shadow: 1px 0 0 rgba(0, 0, 0, 0.05);
    }
    .dark.fi-panel-physio .fi-sidebar.fi-main-sidebar {
        background-color: rgb(30 41 59);
    }
    .fi-panel-physio .fi-sidebar-nav-groups {
        gap: 1.25rem;
    }
    .fi-panel-physio .fi-sidebar-group + .fi-sidebar-group {
        margin-top: 1rem;
    }
    .fi-panel-physio .fi-sidebar-group-label {
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: rgb(100 116 139);
        padding: 0 0.75rem;
        margin-bottom: 0.5rem;
    }
    .dark.fi-panel-physio .fi-sidebar-group-label {
        color: rgb(148 163 184);
    }
    .fi-panel-physio .fi-sidebar-item:not(.fi-active) .fi-sidebar-item-icon {
        opacity: 0.75;
    }
    .fi-panel-physio .fi-sidebar-item.fi-active .fi-sidebar-item-btn {
        background-color: #207Fbf !important;
        color: #FFFFFF !important;
    }
    .fi-panel-physio .fi-sidebar-item.fi-active .fi-sidebar-item-btn .fi-sidebar-item-icon {
        color: #FFFFFF !important;
    }
    .dark.fi-panel-physio .fi-sidebar-item.fi-active .fi-sidebar-item-btn {
        background-color: #207Fbf !important;
        color: #FFFFFF !important;
    }

    /* ========== MAIN CONTENT ========== */
    .fi-panel-physio .fi-main-ctn {
        background-color: #EEF7F1;
        min-height: auto;
    }
    .dark.fi-panel-physio .fi-main-ctn {
        background-color: rgb(15 23 42);
    }
    .fi-panel-physio .fi-main,
    .fi-panel-physio .fi-main > div,
    .fi-panel-physio .fi-page-content {
        max-width: 100%;
    }
    .fi-panel-physio .fi-section-content {
        max-width: 100%;
        border-radius: 0.5rem;
    }

    /* ========== BUTTONS: Primary blue, secondary green ========== */
    .fi-panel-physio .fi-btn-primary,
    .fi-panel-physio .fi-btn[data-color="primary"] {
        background-color: #207Fbf !important;
        color: #FFFFFF !important;
        border-radius: 0.5rem;
    }
    .fi-panel-physio .fi-btn-success,
    .fi-panel-physio .fi-btn[data-color="success"] {
        background-color: #4CAF93 !important;
        color: #FFFFFF !important;
    }
    .fi-panel-physio .fi-btn-outline[data-color="primary"],
    .fi-panel-physio .fi-btn-ghost[data-color="primary"] {
        border-color: #207Fbf;
        color: #207Fbf;
    }

    /* ========== BADGES: Active/Success=green, Pending=blue, Inactive/Failed=gray ========== */
    .fi-panel-physio .fi-badge-success,
    .fi-panel-physio [data-badge-color="success"] {
        background-color: rgba(76, 175, 147, 0.2) !important;
        color: #4CAF93 !important;
    }
    .fi-panel-physio .fi-badge-primary,
    .fi-panel-physio [data-badge-color="primary"] {
        background-color: rgba(32, 127, 191, 0.2) !important;
        color: #207Fbf !important;
    }
    .fi-panel-physio .fi-badge-gray,
    .fi-panel-physio [data-badge-color="gray"] {
        background-color: rgb(241 245 249) !important;
        color: rgb(100 116 139) !important;
    }
    .dark.fi-panel-physio .fi-badge-gray {
        background-color: rgb(51 65 85) !important;
        color: rgb(148 163 184) !important;
    }

    /* ========== PAGE SUBTITLE (muted) ========== */
    .fi-panel-physio .fi-page-subtitle {
        color: rgb(100 116 139);
        font-size: 0.875rem;
        margin-top: 0.25rem;
        margin-bottom: 1.5rem;
    }
    .dark.fi-panel-physio .fi-page-subtitle {
        color: rgb(148 163 184);
    }

    /* ========== PHYSIO PAGES – table, cards, stat cards, avatars, badges ========== */
    .fi-panel-physio .physio-avatar,
    .fi-panel-physio .thera-avatar {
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
    .fi-panel-physio .physio-avatar-lg {
        width: 3.5rem;
        height: 3.5rem;
        min-width: 3.5rem;
        font-size: 0.875rem;
    }
    .fi-panel-physio .physio-card,
    .fi-panel-physio .thera-table-card {
        background: #fff;
        border-radius: 0.75rem;
        box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.08);
        overflow: hidden;
    }
    .dark.fi-panel-physio .physio-card,
    .dark.fi-panel-physio .thera-table-card {
        background: rgb(30 41 59);
    }
    .fi-panel-physio .physio-stat-card,
    .fi-panel-physio .thera-stat-card {
        background: #fff;
        border-radius: 0.75rem;
        box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.08);
        padding: 1.25rem;
    }
    .dark.fi-panel-physio .physio-stat-card,
    .dark.fi-panel-physio .thera-stat-card {
        background: rgb(30 41 59);
    }
    .fi-panel-physio .physio-btn-primary,
    .fi-panel-physio .thera-btn-primary {
        background-color: #207Fbf;
        color: #fff;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        border: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }
    .fi-panel-physio .physio-btn-primary:hover,
    .fi-panel-physio .thera-btn-primary:hover {
        background-color: #1a6ba3;
    }
    .fi-panel-physio .physio-btn-green {
        background-color: #4CAF93;
        color: #fff;
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        border: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }
    .fi-panel-physio .physio-btn-green:hover {
        background-color: #3d9a7a;
    }
    .fi-panel-physio .physio-btn-outline,
    .fi-panel-physio .thera-btn-outline {
        background: transparent;
        color: #207Fbf;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        border: 1px solid #207Fbf;
        cursor: pointer;
    }
    .fi-panel-physio .physio-btn-secondary {
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        background: #fff;
        color: #475569;
        border: 1px solid #cbd5e1;
        cursor: pointer;
    }
    .fi-panel-physio .physio-btn-secondary:hover {
        background: #f8fafc;
    }
    .fi-panel-physio .physio-badge-active,
    .fi-panel-physio .thera-badge-active {
        background-color: rgba(76, 175, 147, 0.2);
        color: #4CAF93;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .fi-panel-physio .physio-badge-inactive,
    .fi-panel-physio .thera-badge-inactive {
        background-color: rgb(241 245 249);
        color: rgb(100 116 139);
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .fi-panel-physio .physio-badge-scheduled,
    .fi-panel-physio .thera-badge-scheduled {
        background-color: rgba(32, 127, 191, 0.15);
        color: #207Fbf;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .fi-panel-physio .physio-badge-completed,
    .fi-panel-physio .thera-badge-completed {
        background-color: rgba(76, 175, 147, 0.2);
        color: #4CAF93;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }
    .fi-panel-physio .physio-badge-missed,
    .fi-panel-physio .physio-badge-cancelled,
    .fi-panel-physio .thera-badge-missed {
        background-color: rgb(241 245 249);
        color: rgb(100 116 139);
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }

    /* ========== PHYSIO-SPECIFIC: Tables, time pills, view toggle, appointment rows ========== */
    .fi-panel-physio .physio-table-wrap {
        background: #fff;
        border-radius: 0.75rem;
        box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.08);
        overflow: hidden;
    }
    .dark.fi-panel-physio .physio-table-wrap {
        background: rgb(30 41 59);
    }
    .fi-panel-physio .physio-table {
        width: 100%;
        border-collapse: collapse;
    }
    .fi-panel-physio .physio-table th {
        text-align: left;
        padding: 0.75rem 1rem;
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: rgb(100 116 139);
        background: rgb(248 250 252);
        border-bottom: 1px solid rgb(226 232 240);
    }
    .dark.fi-panel-physio .physio-table th {
        background: rgb(51 65 85);
        color: rgb(148 163 184);
        border-color: rgb(71 85 105);
    }
    .fi-panel-physio .physio-table td {
        padding: 0.875rem 1rem;
        border-bottom: 1px solid rgb(226 232 240);
        font-size: 0.875rem;
    }
    .dark.fi-panel-physio .physio-table td {
        border-color: rgb(51 65 85);
    }
    .fi-panel-physio .physio-table tbody tr:hover {
        background: rgb(248 250 252);
    }
    .dark.fi-panel-physio .physio-table tbody tr:hover {
        background: rgb(51 65 85 / 0.5);
    }
    .fi-panel-physio .physio-time-pill,
    .fi-panel-physio .physio-time-block {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.8125rem;
        font-weight: 600;
        background-color: rgba(32, 127, 191, 0.15);
        color: #207Fbf;
    }
    .fi-panel-physio .physio-view-toggle {
        display: inline-flex;
        border-radius: 0.75rem;
        background: #f1f5f9;
        padding: 0.25rem;
        border: 1px solid #e2e8f0;
    }
    .fi-panel-physio .physio-view-toggle button {
        padding: 0.5rem 1rem;
        font-size: 0.875rem;
        font-weight: 500;
        border-radius: 0.5rem;
        cursor: pointer;
        border: none;
        background: transparent;
        color: #64748b;
    }
    .fi-panel-physio .physio-view-toggle button.physio-view-active {
        background: #fff;
        color: #0f172a;
        box-shadow: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    }
    .fi-panel-physio .physio-appt-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 1rem;
        padding: 1rem 1.5rem;
        background: #fff;
        border-bottom: 1px solid #e2e8f0;
    }
    .fi-panel-physio .physio-appt-row:last-child {
        border-bottom: none;
    }
    .fi-panel-physio .physio-exercise-card {
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .fi-panel-physio .physio-exercise-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.08), 0 4px 6px -4px rgb(0 0 0 / 0.06);
    }

    /* ========== SVG ICON SIZING (prevent oversized icons) ========== */
    .fi-panel-physio .fi-main-ctn svg,
    .fi-panel-physio .fi-main svg,
    .fi-panel-physio .fi-page svg,
    .fi-panel-physio .fi-schema svg {
        max-width: 1.5rem !important;
        max-height: 1.5rem !important;
    }
    .fi-panel-physio .physio-stat-card svg {
        max-width: 1.25rem !important;
        max-height: 1.25rem !important;
    }
    .fi-panel-physio .physio-btn-primary svg,
    .fi-panel-physio .physio-btn-green svg,
    .fi-panel-physio .physio-btn-outline svg {
        max-width: 1rem !important;
        max-height: 1rem !important;
    }
</style>
