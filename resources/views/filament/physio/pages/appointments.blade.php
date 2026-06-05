<x-filament-panels::page>

{{-- Tabler icon webfont powers every `<i class="ti ti-…">` icon on this
     page (chevrons, stat-card icons, search/plus/X, calendar, etc.).
     Same CDN reference and pinned version used on the patients page. --}}
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css"
>

{{-- ═══════════════════════════════════════════════════════════════
     SCOPED STYLES — Tailwind responsive utilities are NOT compiled
     inside the Filament panel CSS. Use raw @media rules here only.
═══════════════════════════════════════════════════════════════ --}}
<style>
/* ── Reset ──────────────────────────────────────────────────── */
.cal-wrap * { box-sizing: border-box; }

/* ── Stat cards ──────────────────────────────────────────────── */
.stat-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
    margin-bottom: 24px;
}
@media (min-width: 768px) {
    .stat-grid { grid-template-columns: repeat(3, 1fr); }
}
.stat-card {
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px 24px;
    display: flex;
    align-items: center;
    gap: 16px;
}
.stat-icon {
    width: 40px; height: 40px;
    border-radius: 8px;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.stat-icon.blue   { background: #e6f1fb; color: #1a7abf; }
.stat-icon.green  { background: #e1f5ee; color: #0f6e56; }
.stat-icon.red    { background: #fcebeb; color: #a32d2d; }
.stat-label { font-size: 12px; color: #6b7280; margin-bottom: 3px; }
.stat-value { font-size: 22px; font-weight: 600; color: #111827; line-height: 1; }

/* ── Toolbar ─────────────────────────────────────────────────── */
.cal-toolbar {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
}
.cal-toolbar-left  { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex: 1; min-width: 0; }
.cal-toolbar-right { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }

.btn-add {
    background: #1a7abf; color: #ffffff;
    border: none; border-radius: 8px;
    padding: 8px 16px; font-size: 13px; font-weight: 500;
    cursor: pointer; display: flex; align-items: center; gap: 6px;
    white-space: nowrap;
}
.btn-add:hover { background: #185fa5; }

.search-wrap {
    position: relative; flex: 1; min-width: 160px; max-width: 320px;
}
.search-wrap i {
    position: absolute; left: 10px; top: 50%; transform: translateY(-50%);
    font-size: 15px; color: #9ca3af; pointer-events: none;
}
.search-input {
    width: 100%; padding: 7px 12px 7px 32px;
    border: 1px solid #e5e7eb; border-radius: 8px;
    font-size: 13px; color: #111827; background: #ffffff;
    outline: none;
}
.search-input:focus { border-color: #1a7abf; box-shadow: 0 0 0 3px #e6f1fb; }

.status-select {
    padding: 7px 10px; border: 1px solid #e5e7eb; border-radius: 8px;
    font-size: 13px; color: #374151; background: #ffffff; cursor: pointer;
    outline: none;
}
.status-select:focus { border-color: #1a7abf; }

/* ── Calendar card ───────────────────────────────────────────── */
.cal-card {
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    overflow: hidden;
}

/* ── Calendar header ─────────────────────────────────────────── */
.cal-header {
    display: flex; align-items: center; justify-content: space-between;
    padding: 14px 18px;
    border-bottom: 1px solid #f3f4f6;
    flex-wrap: wrap; gap: 10px;
}
.cal-header-left  { display: flex; align-items: center; gap: 8px; }
.cal-title        { font-size: 18px; font-weight: 600; color: #111827; }
.nav-btn {
    width: 32px; height: 32px; border-radius: 8px;
    border: 1px solid #e5e7eb; background: #f9fafb;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; font-size: 14px; color: #374151;
}
.nav-btn:hover { background: #f3f4f6; }
.today-btn {
    padding: 5px 12px; border: 1px solid #e5e7eb; border-radius: 8px;
    background: #f9fafb; font-size: 13px; color: #374151; cursor: pointer;
}
.today-btn:hover { background: #f3f4f6; }
.view-tabs {
    display: flex; gap: 2px;
    background: #f3f4f6; border-radius: 8px; padding: 3px;
}
.view-tab {
    padding: 5px 14px; font-size: 13px; border-radius: 6px;
    cursor: pointer; border: none; background: transparent; color: #6b7280;
}
.view-tab.active {
    background: #ffffff; color: #111827; font-weight: 500;
    border: 1px solid #e5e7eb;
}

/* ── Status legend ───────────────────────────────────────────── */
.legend-bar {
    display: flex; align-items: center; flex-wrap: wrap; gap: 14px;
    padding: 8px 18px; background: #f9fafb;
    border-bottom: 1px solid #f3f4f6; font-size: 11px; color: #6b7280;
}
.leg { display: flex; align-items: center; gap: 5px; }
.leg-dot {
    width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0;
}
.dot-scheduled { background: #378add; }
.dot-completed { background: #888780; }
.dot-cancelled { background: #d1d5db; }
.dot-missed    { background: #e24b4a; }

/* ── MONTHLY VIEW ────────────────────────────────────────────── */
.month-dow {
    display: grid; grid-template-columns: repeat(7,1fr);
    border-bottom: 1px solid #f3f4f6;
}
.month-dow-cell {
    text-align: center; padding: 8px 4px;
    font-size: 11px; font-weight: 600; color: #9ca3af; letter-spacing: 0.04em;
    border-right: 1px solid #f3f4f6;
}
.month-dow-cell:last-child { border-right: none; }
.month-cells {
    display: grid; grid-template-columns: repeat(7,1fr);
}
.m-cell {
    min-height: 72px; padding: 6px;
    border-right: 1px solid #f3f4f6;
    border-bottom: 1px solid #f3f4f6;
    cursor: pointer;
}
.m-cell:nth-child(7n) { border-right: none; }
.m-cell:hover { background: #f9fafb; }
.m-cell.today  { background: #eff8ff; }
.m-cell.other-month .m-num { color: #d1d5db; }
.m-num {
    font-size: 13px; font-weight: 500; color: #374151;
    margin-bottom: 4px; text-align: right; padding-right: 2px;
}
.m-cell.today .m-num {
    color: #1a7abf;
    background: #1a7abf; color: #fff;
    width: 22px; height: 22px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; margin-left: auto;
}
.m-evt {
    font-size: 10px; padding: 2px 6px; border-radius: 3px;
    margin-bottom: 2px; white-space: nowrap;
    overflow: hidden; text-overflow: ellipsis;
}
.m-evt.scheduled  { background: #dbeafe; color: #1e40af; }
.m-evt.completed  { background: #f3f4f6; color: #4b5563; }
.m-evt.cancelled  { background: #f3f4f6; color: #9ca3af; text-decoration: line-through; }
.m-evt.missed     { background: #fee2e2; color: #991b1b; }
.m-more { font-size: 10px; color: #9ca3af; padding-left: 2px; }

/* ── WEEKLY VIEW ─────────────────────────────────────────────── */
.week-wrap { overflow-x: auto; }
.week-table { min-width: 600px; }
.week-head {
    display: grid;
    grid-template-columns: 52px repeat(7,1fr);
    border-bottom: 1px solid #f3f4f6;
}
.week-head-spacer { border-right: 1px solid #f3f4f6; }
.week-head-cell {
    text-align: center; padding: 8px 4px;
    border-right: 1px solid #f3f4f6;
    font-size: 11px; font-weight: 600; color: #6b7280;
}
.week-head-cell:last-child { border-right: none; }
.week-head-cell.today-col { background: #eff8ff; color: #1a7abf; }
.wh-day { font-size: 20px; font-weight: 600; color: #111827; line-height: 1.2; }
.week-head-cell.today-col .wh-day { color: #1a7abf; }
.week-body {
    display: grid;
    grid-template-columns: 52px repeat(7,1fr);
    max-height: 380px; overflow-y: auto;
}
.week-time-col {}
.week-time-cell {
    height: 56px; display: flex; align-items: flex-start; justify-content: flex-end;
    padding: 4px 8px 0 0; font-size: 10px; color: #9ca3af;
    border-bottom: 1px solid #f9fafb; border-right: 1px solid #f3f4f6;
}
.week-day-col {
    position: relative; border-right: 1px solid #f3f4f6;
}
.week-day-col:last-child { border-right: none; }
.week-day-col.today-col { background: #fafcff; }
.week-slot {
    height: 56px; border-bottom: 1px solid #f9fafb; cursor: pointer;
}
.week-slot:hover { background: #f9fafb; }
.w-evt {
    position: absolute; left: 3px; right: 3px;
    border-radius: 4px; padding: 3px 6px;
    font-size: 10px; cursor: pointer; overflow: hidden; z-index: 1;
}
.w-evt.scheduled  { background: #bfdbfe; color: #1e3a8a; border-left: 3px solid #378add; }
.w-evt.completed  { background: #e5e7eb; color: #374151; border-left: 3px solid #9ca3af; }
.w-evt.missed     { background: #fecaca; color: #7f1d1d; border-left: 3px solid #e24b4a; }
.w-evt.cancelled  { background: #f3f4f6; color: #9ca3af; border-left: 3px solid #d1d5db; }
.w-evt-name { font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.w-evt-meta { font-size: 9px; opacity: 0.75; }

/* ── DAILY VIEW ──────────────────────────────────────────────── */
.day-header {
    display: flex; align-items: center; justify-content: space-between;
    padding: 12px 18px; border-bottom: 1px solid #f3f4f6; flex-wrap: wrap; gap: 8px;
}
.day-date { font-size: 20px; font-weight: 600; color: #111827; }
.day-meta  { font-size: 13px; color: #6b7280; }
.day-badges { display: flex; gap: 8px; flex-wrap: wrap; }
.day-badge {
    font-size: 11px; padding: 3px 10px; border-radius: 99px; font-weight: 500;
}
.day-badge.total     { background: #f3f4f6; color: #4b5563; }
.day-badge.scheduled { background: #dbeafe; color: #1e40af; }
.day-badge.missed    { background: #fee2e2; color: #991b1b; }
.day-body {
    display: grid; grid-template-columns: 52px 1fr;
    max-height: 440px; overflow-y: auto;
}
.d-time-col {}
.d-time-cell {
    height: 56px; display: flex; align-items: flex-start; justify-content: flex-end;
    padding: 4px 8px 0 0; font-size: 10px; color: #9ca3af;
    border-bottom: 1px solid #f9fafb; border-right: 1px solid #f3f4f6;
}
.d-slots-col { position: relative; }
.d-slot {
    height: 56px; border-bottom: 1px solid #f9fafb; cursor: pointer;
}
.d-slot:hover { background: #f9fafb; }
.d-slot.break-slot {
    background: repeating-linear-gradient(
        45deg, transparent, transparent 4px,
        #fafafa 4px, #fafafa 8px
    );
}
/* The day-view appointment block has to render at every width from
   ~600px (single column) down to ~120px (4-way overlap). The previous
   layout used `flex-direction: column` on the right-side badge stack,
   which clipped the status pill out of the 42px-tall 45-min block
   whenever the badges totalled more than ~36px of vertical space
   (type pill + status pill + Edit button = ~64px). The new layout
   has two compact horizontal rows: name|type-pill on top, meta|status
   pill on the bottom — same information, always visible regardless
   of how narrow the column gets. */
.d-appt {
    position: absolute; left: 8px; right: 8px;
    border-radius: 8px; padding: 6px 10px;
    display: flex; flex-direction: column; justify-content: space-between;
    gap: 2px; cursor: pointer; z-index: 1; overflow: hidden;
}
.d-appt.scheduled  { background: #dbeafe; border-left: 4px solid #378add; }
.d-appt.completed  { background: #f3f4f6; border-left: 4px solid #9ca3af; }
.d-appt.missed     { background: #fee2e2; border-left: 4px solid #e24b4a; }
.d-appt.cancelled  { background: #f9fafb; border-left: 4px solid #d1d5db; opacity: 0.6; }
.d-appt-row {
    display: flex; align-items: center; justify-content: space-between;
    gap: 6px; min-width: 0;
}
.d-appt-name   {
    font-size: 12px; font-weight: 600; color: #111827;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    flex: 1; min-width: 0;
}
.d-appt-meta   {
    font-size: 10px; color: #6b7280;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    flex: 1; min-width: 0;
}
.d-type-badge {
    font-size: 10px; padding: 1px 6px; border-radius: 4px;
    white-space: nowrap; flex-shrink: 0;
}
.d-type-badge.initial      { background: #ede9fe; color: #4c1d95; }
.d-type-badge.follow-up    { background: #dbeafe; color: #1e3a8a; }
.d-type-badge.re-assessment{ background: #fef3c7; color: #78350f; }
.d-type-badge.discharge    { background: #d1fae5; color: #064e3b; }
.d-status-pill {
    font-size: 10px; padding: 1px 7px; border-radius: 99px;
    font-weight: 500; white-space: nowrap; flex-shrink: 0;
}
.d-status-pill.scheduled  { background: #dbeafe; color: #1e40af; }
.d-status-pill.completed  { background: #f3f4f6; color: #4b5563; }
.d-status-pill.missed     { background: #fee2e2; color: #991b1b; }
.d-status-pill.cancelled  { background: #f3f4f6; color: #9ca3af; }

/* ── SLIDE-OVER ──────────────────────────────────────────────── */
.so-overlay {
    position: fixed; inset: 0; background: rgba(0,0,0,0.35);
    z-index: 9990;
}
.so-panel {
    position: fixed; top: 0; right: 0; bottom: 0;
    width: 100%; max-width: 380px;
    background: #ffffff; z-index: 9991;
    display: flex; flex-direction: column;
    box-shadow: -4px 0 24px rgba(0,0,0,0.08);
}
.so-header {
    padding: 16px 18px; border-bottom: 1px solid #f3f4f6;
    display: flex; align-items: center; justify-content: space-between;
    flex-shrink: 0;
}
.so-title { font-size: 15px; font-weight: 600; color: #111827; }
.so-close {
    width: 30px; height: 30px; border-radius: 6px; border: 1px solid #e5e7eb;
    background: #f9fafb; display: flex; align-items: center; justify-content: center;
    cursor: pointer; font-size: 16px; color: #6b7280;
}
.so-close:hover { background: #f3f4f6; }
.so-body { flex: 1; overflow-y: auto; padding: 18px; display: flex; flex-direction: column; gap: 14px; }
.so-field { display: flex; flex-direction: column; gap: 4px; }
.so-label { font-size: 11px; font-weight: 600; color: #9ca3af; letter-spacing: 0.06em; }
.so-input {
    width: 100%; padding: 8px 10px;
    border: 1px solid #e5e7eb; border-radius: 8px;
    font-size: 13px; color: #111827; background: #ffffff; outline: none;
}
.so-input:focus { border-color: #1a7abf; box-shadow: 0 0 0 3px #e6f1fb; }
.so-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.so-type-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
.so-type-btn {
    padding: 7px; font-size: 12px; text-align: center;
    border: 1px solid #e5e7eb; border-radius: 8px;
    cursor: pointer; background: #f9fafb; color: #6b7280;
}
.so-type-btn:hover { background: #f3f4f6; }
.so-type-btn.sel { border-color: #1a7abf; background: #eff8ff; color: #1a7abf; font-weight: 500; }
.so-warn {
    display: flex; align-items: flex-start; gap: 8px;
    background: #fef3c7; border: 1px solid #fcd34d;
    border-radius: 8px; padding: 10px 12px;
    font-size: 12px; color: #78350f;
}
.so-footer {
    padding: 14px 18px; border-top: 1px solid #f3f4f6;
    display: flex; gap: 8px; flex-shrink: 0;
}
.so-btn-cancel {
    flex: 1; padding: 9px; font-size: 13px;
    background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;
    cursor: pointer; color: #374151;
}
.so-btn-cancel:hover { background: #f3f4f6; }
.so-btn-save {
    flex: 2; padding: 9px; font-size: 13px;
    background: #1a7abf; border: none; border-radius: 8px;
    cursor: pointer; color: #ffffff; font-weight: 500;
}
.so-btn-save:hover { background: #185fa5; }

/* ── DETAIL MODAL ────────────────────────────────────────────── */
/* The overlay carries the centering AND a 16px gutter so the card
   can never bleed past the viewport edges on narrow widths. The
   card itself uses `width: calc(100% - 32px)` as a hard cap that
   matches the overlay padding even if the flex layout is overridden
   by Filament defaults. */
.detail-overlay {
    position: fixed; inset: 0; background: rgba(0,0,0,0.4);
    z-index: 9990;
    display: flex; align-items: center; justify-content: center;
    padding: 16px;
}
.detail-card {
    position: relative; z-index: 9991;
    background: #ffffff; border-radius: 12px;
    width: calc(100% - 32px); max-width: 480px;
    overflow: hidden; margin: 0 auto;
}
.dc-header {
    padding: 16px 18px; border-bottom: 1px solid #f3f4f6;
    display: flex; align-items: flex-start; justify-content: space-between;
}
.dc-name  { font-size: 16px; font-weight: 600; color: #111827; }
.dc-time  { font-size: 12px; color: #6b7280; margin-top: 3px; }
.dc-body  { padding: 14px 18px; display: flex; flex-direction: column; gap: 10px; }
.dc-row   { display: flex; align-items: center; gap: 10px; font-size: 13px; color: #4b5563; }
.dc-row i { font-size: 15px; color: #9ca3af; flex-shrink: 0; }
.dc-actions {
    padding: 12px 18px; border-top: 1px solid #f3f4f6;
    display: flex; flex-direction: column; align-items: stretch;
}
.dc-act {
    font-size: 12px; padding: 6px 12px;
    border-radius: 8px; border: 1px solid #e5e7eb;
    background: #f9fafb; cursor: pointer; color: #374151; font-weight: 500;
}
.dc-act:hover { background: #f3f4f6; }
.dc-act.confirm  { background: #d1fae5; border-color: #34d399; color: #065f46; }
.dc-act.complete { background: #f3f4f6; border-color: #9ca3af; color: #374151; }
.dc-act.cancel   { background: #fee2e2; border-color: #fca5a5; color: #991b1b; }
.appt-detail-missed-btn {
    background-color: #e24b4a;
    color: #ffffff;
    border: none;
}
.appt-detail-missed-btn:hover { background-color: #c73c3b; }

/* ── WEEK VIEW TOOLTIP ───────────────────────────────────────── */
.appt-week-tooltip {
    position: absolute;
    bottom: calc(100% + 6px);
    left: 50%;
    transform: translateX(-50%);
    background: #1f2937;
    color: #ffffff;
    font-size: 12px;
    line-height: 1.4;
    padding: 6px 10px;
    border-radius: 6px;
    white-space: nowrap;
    z-index: 9999;
    pointer-events: none;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}
.appt-week-tooltip-name { font-weight: 600; }
.appt-week-tooltip-meta { color: #9ca3af; }
.appt-week-tooltip-arrow {
    position: absolute;
    top: 100%;
    left: 50%;
    transform: translateX(-50%);
    border: 5px solid transparent;
    border-top-color: #1f2937;
}

/* ── EMPTY STATE ─────────────────────────────────────────────── */
.empty-state {
    padding: 60px 20px; text-align: center; color: #9ca3af;
}
.empty-state i   { font-size: 36px; margin-bottom: 12px; display: block; }
.empty-state p   { font-size: 14px; }

/* ── RESPONSIVE ──────────────────────────────────────────────── */
@media (max-width: 767px) {
    /* Toolbar stacks */
    .cal-toolbar       { flex-direction: column; align-items: stretch; }
    .cal-toolbar-left  { flex-direction: column; align-items: stretch; }
    .cal-toolbar-right { justify-content: flex-end; }
    .search-wrap       { max-width: 100%; }
    .btn-add           { justify-content: center; width: 100%; }

    /* Calendar header stacks */
    .cal-header        { flex-direction: column; align-items: flex-start; }

    /* Month: smaller cells */
    .m-cell            { min-height: 58px; padding: 4px; }
    .m-evt             { display: none; }   /* hide event pills, show only dots */
    .m-dot-row         { display: flex; gap: 2px; flex-wrap: wrap; }
    .m-dot             { width: 5px; height: 5px; border-radius: 50%; }

    /* Week: scroll horizontally */
    .week-wrap         { overflow-x: auto; -webkit-overflow-scrolling: touch; }

    /* Daily view: full width */
    .day-header        { flex-direction: column; align-items: flex-start; }

    /* Slide-over: full width on mobile */
    .so-panel          { max-width: 100%; }

    /* Detail card already inherits the calc(100% - 32px) cap from
       its base rule; nothing extra to override on mobile. */

    /* Hide medium columns in week time labels */
    .week-head-cell .wh-label { display: none; }

    /* Month "+" stays visible on touch — no hover state */
    .appt-month-add-btn {
        opacity: 1 !important;
        display: flex !important;
    }

    /* Week tooltips suppressed on touch */
    .appt-week-tooltip { display: none !important; }
}

@media (min-width: 768px) and (max-width: 1023px) {
    /* Tablet: hide some week columns */
    .so-panel { max-width: 340px; }
    .m-cell   { min-height: 72px; }
}

/* ── SECTION 4 – Month: mobile day-list vs grid ──────────────── */
.appt-month-grid { display: block; }
.appt-month-list {
    display: none;
    flex-direction: column;
    gap: 12px;
    padding: 12px;
}
.appt-month-list-day {
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 10px 12px;
}
.appt-month-list-day-header {
    font-size: 13px;
    font-weight: 600;
    color: #374151;
    margin-bottom: 6px;
}
@media (max-width: 767px) {
    .appt-month-grid  { display: none; }
    .appt-month-list  { display: flex; }
    .appt-month-cell  { min-height: 60px; }
}
@media (min-width: 768px) {
    .appt-month-cell  { min-height: 60px; }
}
@media (min-width: 1280px) {
    .appt-month-cell  { min-height: 90px; }
}

/* ── SECTION 5 – Week: mobile day-pill strip ─────────────────── */
.appt-week-day-pills {
    display: none;
    gap: 6px;
    overflow-x: auto;
    padding: 8px 12px;
    margin-bottom: 4px;
    -webkit-overflow-scrolling: touch;
}
.appt-week-day-pill {
    flex-shrink: 0;
    padding: 5px 12px;
    border-radius: 99px;
    border: 1px solid #d1d5db;
    font-size: 12px;
    cursor: pointer;
    white-space: nowrap;
    background: none;
    color: #374151;
}
.appt-week-day-pill.active {
    background: #378add;
    color: #fff;
    border-color: #378add;
}
@media (max-width: 767px) {
    .appt-week-day-pills { display: flex; }
}

/* ── SECTION 6 – Day view: mobile overrides ──────────────────── */
@media (max-width: 767px) {
    .appt-day-header-badges {
        flex-wrap: wrap;
        gap: 6px;
    }
    .appt-day-hour-label {
        width: 32px !important;
        font-size: 10px;
    }
    .appt-day-block {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        font-size: 11px !important;
        padding: 3px 6px !important;
        width: 100% !important;
        left: 0 !important;
    }
    .appt-block-duration { display: none; }
}

/* ── SECTION 7 – Slide-over: date+time stacking ──────────────── */
.appt-slideover-panel {
    width: 100%;
    max-width: 100%;
}
@media (min-width: 768px) {
    .appt-slideover-panel { max-width: 28rem; }
}
.appt-form-date-time {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
@media (min-width: 480px) {
    .appt-form-date-time {
        flex-direction: row;
    }
    .appt-form-date-time > * { flex: 1; }
}
.appt-type-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
}
@media (min-width: 480px) {
    .appt-type-grid { grid-template-columns: repeat(4, 1fr); }
}

/* ── SECTION 8 – Detail modal: action stacking ───────────────── */
@media (max-width: 480px) {
    .appt-detail-primary-actions {
        flex-direction: column;
    }
    .appt-detail-primary-actions > button { width: 100%; }
    .appt-detail-secondary-actions {
        flex-wrap: wrap;
        gap: 6px;
    }
}

/* ── SECTION 9 – Nav header: short date on mobile ────────────── */
@media (max-width: 480px) {
    .appt-nav-date-full  { display: none; }
    .appt-nav-date-short { display: inline; }
}
@media (min-width: 481px) {
    .appt-nav-date-full  { display: inline; }
    .appt-nav-date-short { display: none; }
}
</style>

{{-- ═══════════════════════════════════════════════════════════════
     ROOT ALPINE COMPONENT — all UI state lives here
     Livewire handles: navigation, search, filtering, slide-over data
     Alpine handles: view toggle, modal open/close (no server round-trip)
═══════════════════════════════════════════════════════════════ --}}
<div
    class="cal-wrap"
    x-data="{
        calView: @entangle('calendarView'),
        showSlideover: @entangle('showSlideover'),
        showDetail: @entangle('showDetail'),
        saveAppointmentSubmitting: false,
        exportDayPdfSubmitting: false,
        exportWeekScheduleSubmitting: false,
        appointmentActionSubmitting: false,
        runWire(flag, callback) {
            return window.tlRunWire(this, flag, callback);
        },
    }"
>

    {{-- ── STAT CARDS ─────────────────────────────────────────────── --}}
    {{-- The three tiles are tuned for "what does the therapist need to act
         on right now?": today's plan, the scheduled rows still ahead this
         week, and the misses that need follow-up. Full-week totals
         (Mon-Sun completed/cancelled) were previous-page chrome — the
         number kept growing all week and didn't surface anything actionable. --}}
    <div class="stat-grid appt-stat-grid">
        {{-- Stat card 1: Today --}}
        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-label">Today's appointments</div>
                <div class="stat-value">{{ $this->getTodayCount() }}</div>
            </div>
        </div>

        {{-- Stat card 2: Remaining this week --}}
        <div class="stat-card">
            <div class="stat-icon green">
                <i class="ti ti-calendar-week" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-label">Scheduled remaining</div>
                <div class="stat-value">{{ $this->getRemainingWeekCount() }}</div>
            </div>
        </div>

        {{-- Stat card 3: Missed this week --}}
        <div class="stat-card">
            <div class="stat-icon red">
                <i class="ti ti-user-x" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-label">Missed this week</div>
                <div class="stat-value">{{ $this->getMissedWeekCount() }}</div>
            </div>
        </div>
    </div>

    {{-- ── TOOLBAR ─────────────────────────────────────────────────── --}}
    <div class="cal-toolbar appt-toolbar">
        <div class="cal-toolbar-left appt-toolbar-top">
            {{-- Add appointment --}}
            <button class="btn-add" x-on:click="showSlideover = true" wire:click="openSlideover">
                <i class="ti ti-plus" style="font-size:14px;line-height:1;" aria-hidden="true"></i>Add Appointment
            </button>

            {{-- Patient search (toolbar filter — separate from slide-over search) --}}
            <div
                class="search-wrap appt-search"
                x-data="{ open: false }"
                style="position:relative;"
            >
                <i class="ti ti-search" aria-hidden="true"></i>
                <input
                    type="text"
                    class="search-input"
                    placeholder="Search patient..."
                    wire:model.live.debounce.300ms="toolbarPatientSearch"
                    x-on:focus="open = true"
                    x-on:click.outside="open = false"
                    autocomplete="off"
                    aria-label="Filter calendar by patient"
                    @if($toolbarSelectedPatientId > 0)
                        style="border-color:#1a7abf;background:#eff8ff;"
                    @endif
                >

                @if($toolbarSelectedPatientId > 0)
                    <button
                        wire:click="clearToolbarPatient"
                        style="position:absolute;right:8px;top:50%;transform:translateY(-50%);
                               background:none;border:none;cursor:pointer;
                               font-size:14px;color:#9ca3af;padding:2px;"
                        title="Clear patient filter"
                        aria-label="Clear patient filter"
                    >
                        <i class="ti ti-x" aria-hidden="true"></i>
                    </button>
                @endif

                @if(count($toolbarPatientResults) > 0)
                    <div
                        x-show="open"
                        style="position:absolute;top:calc(100% + 4px);left:0;right:0;
                               background:#ffffff;border:1px solid #e5e7eb;
                               border-radius:8px;
                               box-shadow:0 4px 16px rgba(0,0,0,0.08);
                               z-index:200;max-height:220px;overflow-y:auto;"
                    >
                        @foreach($toolbarPatientResults as $result)
                            <div
                                wire:click="selectToolbarPatient({{ $result['id'] }}, '{{ addslashes($result['name']) }}')"
                                x-on:click="open = false"
                                style="padding:10px 14px;cursor:pointer;border-bottom:1px solid #f9fafb;"
                                onmouseover="this.style.background='#f9fafb'"
                                onmouseout="this.style.background='#ffffff'"
                            >
                                <div style="font-size:13px;font-weight:500;color:#111827;">
                                    {{ $result['name'] }}
                                </div>
                                @if($result['phone'])
                                    <div style="font-size:11px;color:#6b7280;margin-top:2px;">
                                        {{ $result['phone'] }}
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if(strlen($toolbarPatientSearch) >= 2 && count($toolbarPatientResults) === 0 && $toolbarSelectedPatientId === 0)
                    <div
                        x-show="open"
                        style="position:absolute;top:calc(100% + 4px);left:0;right:0;
                               background:#ffffff;border:1px solid #e5e7eb;border-radius:8px;
                               padding:12px 14px;font-size:12px;color:#9ca3af;z-index:200;"
                    >
                        No patients found.
                    </div>
                @endif
            </div>

            {{-- Status filter --}}
            <select class="status-select" wire:model.live="statusFilter" aria-label="Filter by status">
                <option value="all">All Statuses</option>
                <option value="scheduled">Scheduled</option>
                <option value="completed">Completed</option>
                <option value="cancelled">Cancelled</option>
                <option value="missed">Missed</option>
            </select>
        </div>
    </div>

    {{-- ── CALENDAR CARD ───────────────────────────────────────────── --}}
    <div class="cal-card">

        {{-- Header --}}
        <div class="cal-header">
            <div class="cal-header-left">
                {{-- Prev --}}
                <button class="nav-btn" wire:click="navigatePrev" aria-label="Previous">
                    <i class="ti ti-chevron-left" aria-hidden="true"></i>
                </button>
                {{-- Next --}}
                <button class="nav-btn" wire:click="navigateNext" aria-label="Next">
                    <i class="ti ti-chevron-right" aria-hidden="true"></i>
                </button>
                {{-- Today --}}
                <button class="today-btn" wire:click="goToday">Today</button>
                {{-- Title --}}
                <span class="cal-title">
                    <span class="appt-nav-date-full">{{ $this->getCalendarTitle() }}</span>
                    <span class="appt-nav-date-short">{{ \Carbon\Carbon::create($currentYear, $currentMonth, $currentDay)->format('D, M j') }}</span>
                </span>
            </div>

            {{-- View tabs + week-only export. Wrapping the tabs and the export
                 button in a flex container keeps the export tucked next to the
                 tab strip on desktop and lets the responsive `.cal-header`
                 stack absorb both on mobile without layout breaks. --}}
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <div class="view-tabs" role="tablist">
                    <button
                        class="view-tab"
                        :class="{ active: calView === 'month' }"
                        x-on:click="calView = 'month'"
                        wire:click="$set('calendarView','month')"
                        role="tab"
                        :aria-selected="calView === 'month'"
                    >Month</button>
                    <button
                        class="view-tab"
                        :class="{ active: calView === 'week' }"
                        x-on:click="calView = 'week'"
                        wire:click="$set('calendarView','week')"
                        role="tab"
                        :aria-selected="calView === 'week'"
                    >Week</button>
                    <button
                        class="view-tab"
                        :class="{ active: calView === 'day' }"
                        x-on:click="calView = 'day'"
                        wire:click="$set('calendarView','day')"
                        role="tab"
                        :aria-selected="calView === 'day'"
                    >Day</button>
                </div>

                {{-- Per-view print buttons. The export surface is view-scoped:
                     Day view prints just today's table; Week view prints the
                     full Sun-Sat receptionist hand-off. x-show keys to the
                     Alpine `calView`, which is entangled to `$calendarView`,
                     so toggling tabs hides/shows the right button without a
                     server round-trip. --}}
                <button
                    type="button"
                    x-bind:disabled="exportDayPdfSubmitting"
                    x-on:click="runWire('exportDayPdfSubmitting', () => $wire.exportDayPdf())"
                    x-show="calView === 'day'"
                    x-cloak
                    style="padding:5px 12px;font-size:12px;
                           border:1px solid #e5e7eb;border-radius:8px;
                           background:#f9fafb;cursor:pointer;color:#374151;
                           display:flex;align-items:center;gap:5px;"
                    title="Print today's schedule as PDF"
                    aria-label="Print today's schedule as PDF"
                >
                    <i class="ti ti-printer" aria-hidden="true" style="font-size:13px;"></i>
                    <x-loading.busy-button alpine-busy="exportDayPdfSubmitting" idle-label="Print Day" busy-label="Generating…" />
                </button>

                <button
                    type="button"
                    x-bind:disabled="exportWeekScheduleSubmitting"
                    x-on:click="runWire('exportWeekScheduleSubmitting', () => $wire.exportWeekSchedule())"
                    x-show="calView === 'week'"
                    x-cloak
                    style="padding:5px 12px;font-size:12px;
                           border:1px solid #e5e7eb;border-radius:8px;
                           background:#f9fafb;cursor:pointer;color:#374151;
                           display:flex;align-items:center;gap:5px;"
                    title="Export this week's schedule as PDF"
                    aria-label="Export this week's schedule as PDF"
                >
                    <i class="ti ti-download" aria-hidden="true" style="font-size:13px;"></i>
                    <x-loading.busy-button alpine-busy="exportWeekScheduleSubmitting" idle-label="Export week" busy-label="Generating…" />
                </button>
            </div>
        </div>

        {{-- Status legend — four dots, one per enum case. Inline colors keep
             this self-contained even if the page-level CSS forgets a class. --}}
        <div class="legend-bar" aria-hidden="true">
            <div class="leg"><div class="leg-dot" style="background:#378add;"></div> Scheduled</div>
            <div class="leg"><div class="leg-dot" style="background:#888780;"></div> Completed</div>
            <div class="leg"><div class="leg-dot" style="background:#e24b4a;"></div> Missed</div>
            <div class="leg"><div class="leg-dot" style="background:#d1d5db;"></div> Cancelled</div>
        </div>

        {{-- Type legend — square swatches mirror the rectangular border accent
             on day/week blocks and visually distinguish "type" from the round
             status dots above. Status answers "what happened?", type answers
             "what do I need to prepare for?". --}}
        <div style="display:flex;align-items:center;flex-wrap:wrap;gap:14px;
                    padding:6px 18px;background:#fafafa;
                    border-bottom:1px solid #f3f4f6;font-size:11px;color:#6b7280;"
             aria-hidden="true">
            <span style="font-weight:500;color:#9ca3af;font-size:10px;letter-spacing:.04em;">
                TYPE:
            </span>
            <div class="leg"><div class="leg-dot" style="background:#7c3aed;border-radius:2px;width:10px;height:10px;"></div> Initial</div>
            <div class="leg"><div class="leg-dot" style="background:#1a7abf;border-radius:2px;width:10px;height:10px;"></div> Follow-up</div>
            <div class="leg"><div class="leg-dot" style="background:#d97706;border-radius:2px;width:10px;height:10px;"></div> Re-assessment</div>
            <div class="leg"><div class="leg-dot" style="background:#059669;border-radius:2px;width:10px;height:10px;"></div> Discharge</div>
        </div>

        {{-- ── MONTHLY VIEW ───────────────────────────────────────────── --}}
        <div x-show="calView === 'month'" x-cloak>
            <div class="appt-month-grid">
            {{-- Day-of-week headers --}}
            <div class="month-dow" aria-hidden="true">
                @foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $dow)
                    <div class="month-dow-cell">{{ $dow }}</div>
                @endforeach
            </div>

            {{-- 42-cell grid --}}
            <div class="month-cells" role="grid">
                @foreach($this->getMonthGrid() as $cell)
                    @php
                        $cellDate     = $cell['date'];
                        $evts         = $cell['appointments']; // Collection of (date,status,total) groups
                        $totalEvts    = (int) $evts->sum('total');
                        [$cy,$cm,$cd] = explode('-', $cellDate);
                    @endphp
                    {{-- position:relative is REQUIRED here so the absolutely-
                         positioned "+" button anchors inside the cell — without
                         it the button would float relative to the page. --}}
                    <div
                        class="m-cell appt-month-cell {{ $cell['isToday'] ? 'today' : '' }} {{ !$cell['currentMonth'] ? 'other-month' : '' }}"
                        style="position:relative;"
                        x-data="{ hovered: false }"
                        x-on:mouseenter="hovered = true"
                        x-on:mouseleave="hovered = false"
                        wire:click="switchToDay({{ (int)$cy }}, {{ (int)$cm }}, {{ (int)$cd }})"
                        role="gridcell"
                        aria-label="{{ \Carbon\Carbon::parse($cellDate)->format('M d, Y') }}, {{ $totalEvts }} appointment(s)"
                    >
                        <div class="m-num">{{ $cell['day'] }}</div>

                        {{-- Quick-add "+" — invisible-until-hover pill in the
                             top-LEFT corner. The cell's day number and "today"
                             circle both live at the top-RIGHT, so right-aligning
                             the button would overlap the date label; this is a
                             deliberate deviation from the spec sketch. The
                             button is only rendered for current-month cells —
                             greyed-out neighbouring days don't book. Both
                             `.stop` modifiers are needed: `wire:click.stop`
                             keeps the parent cell's `switchToDay` from firing,
                             and `x-on:click.stop` keeps Alpine from also
                             routing the click to a possible upstream handler. --}}
                        @if($cell['currentMonth'])
                            <button
                                type="button"
                                class="appt-month-add-btn"
                                wire:click.stop="openSlideoverForDate('{{ $cell['date'] }}')"
                                x-on:click.stop="showSlideover = true"
                                x-show="hovered"
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0"
                                x-transition:enter-end="opacity-100"
                                x-transition:leave="transition ease-in duration-100"
                                x-transition:leave-start="opacity-100"
                                x-transition:leave-end="opacity-0"
                                style="position:absolute;top:4px;left:4px;
                                       width:18px;height:18px;
                                       background:transparent;border:none;
                                       border-radius:4px;cursor:pointer;
                                       font-size:14px;color:#d1d5db;
                                       display:flex;align-items:center;justify-content:center;
                                       line-height:1;"
                                title="Add appointment for {{ \Carbon\Carbon::parse($cell['date'])->format('M d') }}"
                                aria-label="Add appointment for {{ \Carbon\Carbon::parse($cell['date'])->format('M d, Y') }}"
                                x-on:mouseover="$el.style.color='#1a7abf';$el.style.background='#eff8ff'"
                                x-on:mouseout="$el.style.color='#d1d5db';$el.style.background='transparent'"
                            >+</button>
                        @endif

                        {{-- Desktop: status count pills --}}
                        <div class="m-events" style="display:flex;flex-direction:column;gap:2px;">
                            @foreach($evts as $evt)
                                <div class="m-evt {{ $evt->status->value }}">
                                    {{ (int) $evt->total }} {{ $evt->status->label() }}
                                </div>
                            @endforeach
                        </div>

                        {{-- Mobile: colored dots only --}}
                        @if($totalEvts > 0)
                            <div class="m-dot-row">
                                @foreach($evts as $evt)
                                    @php
                                        $dotColor = match($evt->status) {
                                            \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled => '#378add',
                                            \App\Domains\Appointments\Enums\AppointmentStatus::Completed => '#888780',
                                            \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled => '#d1d5db',
                                            \App\Domains\Appointments\Enums\AppointmentStatus::Missed    => '#e24b4a',
                                        };
                                    @endphp
                                    <div class="m-dot" style="background:{{ $dotColor }}"></div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            </div>{{-- /appt-month-grid --}}

            {{-- Mobile month list — only days with appointments --}}
            <div class="appt-month-list">
                @foreach($this->getMonthGrid() as $cell)
                    @if($cell['currentMonth'] && $cell['appointments']->sum('total') > 0)
                        <div
                            class="appt-month-list-day"
                            wire:click="switchToDay({{ (int) explode('-', $cell['date'])[0] }}, {{ (int) explode('-', $cell['date'])[1] }}, {{ (int) explode('-', $cell['date'])[2] }})"
                            style="cursor:pointer;"
                        >
                            <div class="appt-month-list-day-header">
                                {{ \Carbon\Carbon::parse($cell['date'])->format('D, M j') }}
                            </div>
                            @foreach($cell['appointments'] as $evtGroup)
                                <div style="font-size:12px;padding:2px 0;color:#374151;">
                                    {{ (int) $evtGroup->total }} {{ $evtGroup->status->label() }}
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </div>
        </div>

        {{-- ── WEEKLY VIEW ────────────────────────────────────────────── --}}
        <div x-show="calView === 'week'" x-cloak>
            {{-- Mobile day-pill strip — Alpine-only, no Livewire round-trip --}}
            <div class="appt-week-day-pills" x-data="{ activeDay: 0 }">
                @foreach($this->getWeekColumnsWithPositions() as $i => $col)
                    <button
                        type="button"
                        class="appt-week-day-pill"
                        :class="{ active: activeDay === {{ $i }} }"
                        x-on:click="activeDay = {{ $i }}"
                    >{{ \Carbon\Carbon::parse($col['date'])->format('D j') }}</button>
                @endforeach
            </div>
            <div class="week-wrap">
                <div class="week-table">
                    {{-- Column headers --}}
                    <div class="week-head">
                        <div class="week-head-spacer"></div>
                        @foreach($this->getWeekColumnsWithPositions() as $col)
                            <div class="week-head-cell {{ $col['isToday'] ? 'today-col' : '' }}">
                                <div style="font-size:11px;color:inherit;">{{ $col['label'] }}</div>
                                <div class="wh-day">{{ $col['dayNum'] }}</div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Time grid + events.
                         Auto-scroll: collect top offsets from every .w-evt
                         across all columns and scroll so the earliest is
                         ~60px from the top of the viewport. --}}
                    <div
                        class="week-body"
                        x-data="{}"
                        x-init="
                            $nextTick(() => {
                                const tops = Array.from($el.querySelectorAll('.w-evt'))
                                    .map(e => parseInt(e.style.top) || 0);
                                if (tops.length === 0) return;
                                $el.scrollTop = Math.max(0, Math.min(...tops) - 60);
                            })
                        "
                    >
                        {{-- Time labels --}}
                        <div class="week-time-col">
                            @foreach($this->getHourSlots() as $hour)
                                <div class="week-time-cell">{{ $hour }}</div>
                            @endforeach
                        </div>

                        {{-- Day columns — ALL appointments shown as positioned
                             blocks. Overlapping appointments are placed in
                             side-by-side sub-columns. No overflow badge. --}}
                        @foreach($this->getWeekColumnsWithPositions() as $col)
                            @php
                                [$cy, $cm, $cd] = explode('-', $col['date']);
                            @endphp
                            <div
                                class="week-day-col {{ $col['isToday'] ? 'today-col' : '' }}"
                                style="position:relative;"
                            >
                                {{-- Background hour slots --}}
                                @foreach($this->getHourSlots() as $hour)
                                    <div
                                        class="week-slot"
                                        wire:click="switchToDay({{ (int)$cy }}, {{ (int)$cm }}, {{ (int)$cd }})"
                                    ></div>
                                @endforeach

                                {{-- All appointment blocks --}}
                                @foreach($col['positioned'] as $item)
                                    @php
                                        $appt      = $item['appointment'];
                                        $colIdx    = $item['column'];
                                        $totalCols = $item['totalColumns'];
                                        $pos       = $this->getApptPosition(substr((string) $appt->time, 0, 5), (int) $appt->duration);
                                        $widthPct  = 100 / $totalCols;
                                        $leftPct   = $colIdx * $widthPct;
                                        $gapPx     = $totalCols > 1 ? 2 : 0;
                                        // Type-driven left border — same key as
                                        // the day view so a therapist can look
                                        // at either grid and know "what should
                                        // I prepare for". Status still drives
                                        // the block background colour.
                                        $typeBorderColor = match($appt->type) {
                                            \App\Domains\Appointments\Enums\AppointmentType::Initial      => '#7c3aed',
                                            \App\Domains\Appointments\Enums\AppointmentType::FollowUp     => '#1a7abf',
                                            \App\Domains\Appointments\Enums\AppointmentType::ReAssessment => '#d97706',
                                            \App\Domains\Appointments\Enums\AppointmentType::Discharge    => '#059669',
                                        };
                                        // Overdue = still 'scheduled' in the DB but the end time
                                        // already slipped past wall-clock now. Background-only
                                        // tint here — the type colour owns the border so two
                                        // dimensions of information stay visible at once.
                                        $isOverdue = $appt->status === \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled
                                                     && $appt->isPast();
                                    @endphp
                                    <div
                                        class="w-evt appt-week-block {{ $appt->status->value }}"
                                        x-data="{ tooltip: false }"
                                        x-on:mouseenter="tooltip = true"
                                        x-on:mouseleave="tooltip = false"
                                        style="top:{{ $pos['top'] }}px;
                                               height:{{ $pos['height'] }}px;
                                               left:calc({{ $leftPct }}% + {{ $colIdx > 0 ? $gapPx : 0 }}px);
                                               width:calc({{ $widthPct }}% - {{ $gapPx }}px);
                                               right:auto;
                                               position:absolute;
                                               border-left:3px solid {{ $typeBorderColor }};
                                               {{ $isOverdue ? 'background:#fef9c3;' : '' }}"
                                        wire:click="openDetail({{ $appt->id }})"
                                        x-on:click="showDetail = true"
                                    >
                                        <div class="w-evt-name">{{ $appt->patient?->user?->first_name ?? '—' }}</div>
                                        <div class="w-evt-meta">{{ substr((string) $appt->time, 0, 5) }} · {{ (int) $appt->duration }}m</div>
                                        {{-- Type label only renders when the block is tall
                                             enough to swallow another line — short 30-min
                                             blocks (~28px) would clip and look messy, so we
                                             trade a label for a clean visual instead. --}}
                                        @if($pos['height'] >= 40)
                                            <div style="font-size:9px;opacity:0.75;margin-top:1px;">
                                                {{ $appt->type->label() }}
                                            </div>
                                        @endif
                                        @if(! blank($appt->notes))
                                            <div style="font-size:9px;opacity:0.75;margin-top:1px;display:flex;gap:4px;align-items:center;">
                                                <i class="ti ti-note" aria-hidden="true"></i>
                                            </div>
                                        @endif

                                        <div
                                            class="appt-week-tooltip"
                                            x-show="tooltip"
                                            x-transition:enter="transition ease-out duration-100"
                                            x-transition:enter-start="opacity-0 scale-95"
                                            x-transition:enter-end="opacity-100 scale-100"
                                            x-transition:leave="transition ease-in duration-75"
                                            x-transition:leave-start="opacity-100 scale-100"
                                            x-transition:leave-end="opacity-0 scale-95"
                                        >
                                            <div class="appt-week-tooltip-name">{{ $appt->patient?->user?->first_name ?? '' }} {{ $appt->patient?->user?->last_name ?? '' }}</div>
                                            <div class="appt-week-tooltip-meta">{{ \Carbon\Carbon::parse($appt->time)->format('g:i A') }} · {{ (int) $appt->duration }}min</div>
                                            <div class="appt-week-tooltip-meta">{{ $appt->type->label() }}</div>
                                            <div class="appt-week-tooltip-arrow"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- ── DAILY VIEW ──────────────────────────────────────────────── --}}
        <div x-show="calView === 'day'" x-cloak>
            @php
                // Calculate the day's column layout once at the top of the
                // panel — both the header badges and the side-by-side
                // appointment grid below derive their counts from it. Going
                // through getDayAppointmentsWithColumns() (instead of
                // getDayAppointments() again) means a single repository
                // call powers the entire view and the two sections can
                // never disagree on how many rows exist.
                $dayApptColumns = $this->getDayAppointmentsWithColumns();
                $totalCnt       = count($dayApptColumns);
                $scheduledCnt   = collect($dayApptColumns)->filter(
                    fn ($i) => $i['appointment']->status === \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled
                )->count();
                $missedCnt      = collect($dayApptColumns)->filter(
                    fn ($i) => $i['appointment']->status === \App\Domains\Appointments\Enums\AppointmentStatus::Missed
                )->count();
                // Overdue = still Scheduled but end-time has elapsed. Surfaced
                // as its own badge so the therapist sees at a glance which
                // sessions need a status update before they leave the clinic.
                $overdueCnt     = collect($dayApptColumns)->filter(
                    fn ($i) => $i['appointment']->status === \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled
                              && $i['appointment']->isPast()
                )->count();
                $dayLabel       = \Carbon\Carbon::create($currentYear, $currentMonth, $currentDay)->format('D, M d Y');
            @endphp

            @php $totalHours = $this->getDayTotalHours(); @endphp

            <div class="day-header">
                <div>
                    <div class="day-date">{{ $dayLabel }}</div>
                </div>
                <div class="day-badges appt-day-header-badges">
                    <div class="day-badge total">
                        {{ $totalCnt }} appointment{{ $totalCnt !== 1 ? 's' : '' }}
                    </div>
                    @if($scheduledCnt > 0)
                        <div class="day-badge scheduled">{{ $scheduledCnt }} scheduled</div>
                    @endif
                    @if($missedCnt > 0)
                        <div class="day-badge missed">{{ $missedCnt }} missed</div>
                    @endif
                    @if($overdueCnt > 0)
                        <div class="day-badge"
                             style="background:#fef9c3;color:#b45309;border:1px solid #fcd34d;">
                            ⚠ {{ $overdueCnt }} overdue
                        </div>
                    @endif
                    {{-- Booked-hours pulse — green to suggest "committed
                         time", hidden when zero so an empty day reads as
                         calm rather than annotated. Tracks committed
                         (non-cancelled) duration only. --}}
                    @if($totalHours !== '0m')
                        <div class="day-badge"
                             style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;display:inline-flex;align-items:center;gap:4px;">
                            <i class="ti ti-clock" aria-hidden="true" style="font-size:11px;"></i>
                            {{ $totalHours }} booked
                        </div>
                    @endif
                </div>
            </div>

            @if($totalCnt === 0 && ($toolbarSelectedPatientId > 0 || $statusFilter !== 'all'))
                <div class="empty-state">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <p>No appointments match the active filter.</p>
                    <p style="font-size:12px;color:#9ca3af;margin-top:6px;">Try a different filter or clear the search.</p>
                </div>
            @elseif($totalCnt === 0)
                <div class="empty-state">
                    <i class="ti ti-calendar-off" aria-hidden="true"></i>
                    <p>No appointments scheduled for this day.</p>
                    <button
                        class="btn-add"
                        style="margin-top:14px;display:inline-flex;"
                        wire:click="openSlideover"
                        x-on:click="showSlideover = true"
                    >
                        <i class="ti ti-plus" style="font-size:14px;line-height:1;" aria-hidden="true"></i>Add appointment
                    </button>
                </div>
            @else
                {{-- Auto-scroll to the first appointment of the day on render.
                     The grid is dynamic (08–17 default, expands around the
                     earliest/latest appt), but a 14:30-only day still loads
                     scrolled to the top by default. $nextTick runs after the
                     d-appt blocks are in the DOM; we read the inline top
                     style (set by getApptPosition) and scroll the body 60px
                     above it so the slot label just before the appointment
                     is also visible. --}}
                <div
                    class="day-body"
                    x-data="{}"
                    x-init="
                        $nextTick(() => {
                            const firstAppt = $el.querySelector('.d-appt');
                            if (firstAppt) {
                                const top = parseInt(firstAppt.style.top) || 0;
                                $el.scrollTop = Math.max(0, top - 60);
                            }
                        })
                    "
                >
                    <div class="d-time-col">
                        @foreach($this->getHourSlots() as $hour)
                            <div class="d-time-cell appt-day-hour-label">{{ $hour }}</div>
                        @endforeach
                    </div>
                    <div class="d-slots-col">
                        @foreach($this->getHourSlots() as $hour)
                            <div class="d-slot {{ $hour === '13:00' ? 'break-slot' : '' }}"></div>
                        @endforeach

                        {{-- Side-by-side column layout: appointments that
                             overlap in time get distinct column indexes,
                             so a double-booked 10:00 slot renders as two
                             half-width blocks instead of one row hiding
                             the other. $dayApptColumns is computed once
                             at the top of this panel so the header badges
                             and this grid stay in lockstep. --}}
                        @foreach($dayApptColumns as $item)
                            @php
                                $appt       = $item['appointment'];
                                $col        = $item['column'];
                                $totalCols  = $item['totalColumns'];
                                $apptHHMM   = substr((string) $appt->time, 0, 5);
                                $pos        = $this->getApptPosition($apptHHMM, (int) $appt->duration);
                                $firstName  = $appt->patient?->user?->first_name ?? '';
                                $lastName   = $appt->patient?->user?->last_name ?? '';
                                $fullName   = trim($firstName . ' ' . $lastName);
                                $typeClass  = match($appt->type) {
                                    \App\Domains\Appointments\Enums\AppointmentType::Initial      => 'initial',
                                    \App\Domains\Appointments\Enums\AppointmentType::FollowUp     => 'follow-up',
                                    \App\Domains\Appointments\Enums\AppointmentType::ReAssessment => 're-assessment',
                                    \App\Domains\Appointments\Enums\AppointmentType::Discharge    => 'discharge',
                                };
                                // Two-dimensional encoding: status drives the
                                // block background (already-known: did this
                                // happen, was it cancelled, was it missed?),
                                // type drives the left border (what should
                                // I prepare for: initial vs follow-up vs
                                // re-assessment vs discharge?). The legend
                                // bar below renders both keys side by side.
                                $typeBorderColor = match($appt->type) {
                                    \App\Domains\Appointments\Enums\AppointmentType::Initial      => '#7c3aed',
                                    \App\Domains\Appointments\Enums\AppointmentType::FollowUp     => '#1a7abf',
                                    \App\Domains\Appointments\Enums\AppointmentType::ReAssessment => '#d97706',
                                    \App\Domains\Appointments\Enums\AppointmentType::Discharge    => '#059669',
                                };
                                $caseTitle  = $appt->injury?->title;
                                $widthPct   = 100 / max($totalCols, 1);
                                $leftPct    = $col * $widthPct;
                                $gapPx      = 4;
                                $leftOffset = $col > 0 ? $gapPx : 0;
                                $widthOffset = $totalCols > 1 ? $gapPx : 0;
                                // Overdue rows look identical to future scheduled
                                // ones unless we visually distinguish them. Amber
                                // BACKGROUND only (the type colour owns the left
                                // border now); overdue is signalled by the yellow
                                // tint plus the inline "⚠ Overdue" tag, leaving
                                // the type accent intact.
                                $isOverdue   = $appt->status === \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled
                                               && $appt->isPast();
                                // Visit ordinal — surfaced as a tiny badge on
                                // the block. "First visit" gets a colored
                                // pulse so the therapist slows down on a
                                // fresh patient; later visits get a neutral
                                // gray "Visit #N" stamp for context only.
                                $visitNum = $this->getVisitNumber($appt);
                            @endphp
                            {{-- Two-row compact layout. The block is as small
                                 as ~120px × 42px under a 4-way overlap, so
                                 every text node uses `nowrap` + ellipsis and
                                 every badge uses `flex-shrink: 0` to keep
                                 the status pill — the most operationally
                                 important piece — visible at every width.
                                 The inline "Edit" button was removed: it
                                 was the first thing clipped on narrow blocks
                                 and the detail modal already exposes Edit
                                 (a single click on the block opens it). --}}
                            <div
                                class="d-appt appt-day-block {{ $appt->status->value }}"
                                style="top:{{ $pos['top'] }}px;
                                       height:{{ $pos['height'] }}px;
                                       left:calc({{ $leftPct }}% + {{ $leftOffset }}px);
                                       width:calc({{ $widthPct }}% - {{ $widthOffset }}px);
                                       right:auto;
                                       border-left:4px solid {{ $typeBorderColor }};
                                       {{ $isOverdue ? 'background:#fef9c3;' : '' }}"
                                wire:click="openDetail({{ $appt->id }})"
                                x-on:click="showDetail = true"
                                title="{{ ($fullName !== '' ? $fullName : '—') }} · {{ $apptHHMM }} · {{ (int) $appt->duration }} min · {{ $appt->type->label() }} · {{ $appt->status->label() }}{{ $isOverdue ? ' · Overdue' : '' }}"
                            >
                                <div class="d-appt-row">
                                    <div class="d-appt-name">
                                        {{ $fullName !== '' ? $fullName : '—' }}
                                        @if($isOverdue)
                                            <span style="font-size:10px;color:#b45309;margin-left:4px;font-weight:500;">⚠ Overdue</span>
                                        @endif
                                    </div>
                                    <span class="d-type-badge {{ $typeClass }}">{{ $appt->type->label() }}</span>
                                </div>
                                <div class="d-appt-row">
                                    <div class="d-appt-meta">
                                        {{ $apptHHMM }} · <span class="appt-block-duration">{{ (int) $appt->duration }} min</span>
                                        @if($caseTitle)
                                            · <span style="opacity:0.8;">{{ $caseTitle }}</span>
                                        @endif
                                    </div>
                                    <span class="d-status-pill {{ $appt->status->value }}">
                                        {{ $appt->status->label() }}
                                    </span>
                                </div>

                                @if(! blank($appt->notes))
                                    <div style="margin-top:3px;display:flex;gap:8px;align-items:center;">
                                        <span>
                                            <i
                                                class="ti ti-note"
                                                aria-hidden="true"
                                                style="font-size:11px;color:#6b7280;"
                                                title="{{ $appt->notes }}"
                                            ></i>
                                            <span style="font-size:10px;color:#6b7280;margin-left:2px;">
                                                Note
                                            </span>
                                        </span>
                                    </div>
                                @endif

                                {{-- Visit-history badge. First-visit gets a
                                     coloured pulse to slow the therapist down
                                     on a fresh patient; subsequent visits get
                                     a neutral grey stamp so the marker is
                                     informative without competing with the
                                     status pill for attention. --}}
                                @if($visitNum === 1)
                                    <div style="margin-top:3px;">
                                        <span style="font-size:9px;padding:1px 5px;border-radius:3px;
                                                     background:#ede9fe;color:#6d28d9;font-weight:500;">
                                            First visit
                                        </span>
                                    </div>
                                @elseif($visitNum > 1)
                                    <div style="margin-top:3px;">
                                        <span style="font-size:9px;padding:1px 5px;border-radius:3px;
                                                     background:#f3f4f6;color:#6b7280;">
                                            Visit #{{ $visitNum }}
                                        </span>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

    </div>{{-- /cal-card --}}

    {{-- ═══════════════════════════════════════════════════════════════
         SLIDE-OVER — NEW APPOINTMENT
         Teleported to body to escape Filament overflow/transform chrome
    ═══════════════════════════════════════════════════════════════ --}}
    <template x-teleport="body">
        <div x-show="showSlideover" x-cloak style="position:fixed;inset:0;z-index:9990;">
            {{-- Backdrop --}}
            <div class="so-overlay" x-on:click="showSlideover = false; $wire.closeSlideover()"></div>

            {{-- Panel --}}
            <div
                class="so-panel appt-slideover-panel"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="transform translate-x-full"
                x-transition:enter-end="transform translate-x-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="transform translate-x-0"
                x-transition:leave-end="transform translate-x-full"
            >
                <div class="so-header">
                    <span class="so-title">{{ $isEditing ? 'Edit Appointment' : 'New Appointment' }}</span>
                    <button
                        class="so-close"
                        x-on:click="showSlideover = false; $wire.closeSlideover()"
                        aria-label="Close"
                    >
                        <i class="ti ti-x" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="so-body">
                    {{-- Patient — create mode is a live-search typeahead
                         backed by PatientRepository::searchForTherapist();
                         edit mode shows a read-only label because patient_id
                         is immutable on an existing appointment. --}}
                    @if($isEditing)
                        <div class="so-field">
                            <div class="so-label">PATIENT</div>
                            <div style="padding:8px 10px;background:#f9fafb;border:1px solid #e5e7eb;
                                        border-radius:8px;font-size:13px;color:#374151;">
                                {{ $editingPatientName !== '' ? $editingPatientName : '—' }}
                            </div>
                            <div style="font-size:11px;color:#9ca3af;margin-top:4px;">
                                Patient cannot be changed on an existing appointment.
                            </div>
                        </div>
                    @else
                        {{-- PATIENT — live search, therapist patients only --}}
                        <div class="so-field" x-data="{ open: false, confirmed: false }">
                            <label class="so-label" for="so-patient">PATIENT</label>

                            <div style="position:relative;">
                                <input
                                    id="so-patient"
                                    class="so-input"
                                    type="text"
                                    placeholder="Type name to search..."
                                    wire:model.live.debounce.300ms="newPatient"
                                    x-on:focus="open = true"
                                    x-on:click.outside="open = false"
                                    autocomplete="off"
                                    :style="confirmed
                                        ? 'border-color:#1d9e75;background:#f0fdf4;'
                                        : ''"
                                >

                                {{-- Results list --}}
                                @if(count($patientSearchResults) > 0)
                                    <div
                                        x-show="open"
                                        style="position:absolute;top:calc(100% + 4px);left:0;right:0;
                                               background:#ffffff;border:1px solid #e5e7eb;
                                               border-radius:8px;
                                               box-shadow:0 4px 16px rgba(0,0,0,0.08);
                                               z-index:200;max-height:200px;overflow-y:auto;"
                                    >
                                        @foreach($patientSearchResults as $result)
                                            <div
                                                wire:click="selectPatient({{ $result['id'] }}, '{{ addslashes($result['name']) }}')"
                                                x-on:click="open = false; confirmed = true"
                                                style="padding:10px 14px;cursor:pointer;
                                                       border-bottom:1px solid #f3f4f6;"
                                                onmouseover="this.style.background='#f9fafb'"
                                                onmouseout="this.style.background='#ffffff'"
                                            >
                                                <div style="font-size:13px;font-weight:500;color:#111827;">
                                                    {{ $result['name'] }}
                                                </div>
                                                @if(! empty($result['phone']))
                                                    <div style="font-size:11px;color:#6b7280;margin-top:2px;">
                                                        {{ $result['phone'] }}
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- No results hint --}}
                                @if(strlen($newPatient) >= 2 && count($patientSearchResults) === 0)
                                    <div style="position:absolute;top:calc(100% + 4px);left:0;right:0;
                                                background:#ffffff;border:1px solid #e5e7eb;
                                                border-radius:8px;padding:12px 14px;
                                                font-size:12px;color:#9ca3af;z-index:200;">
                                        No patients found for "{{ $newPatient }}".
                                    </div>
                                @endif
                            </div>

                            @error('selectedPatientId')
                                <span style="font-size:11px;color:#dc2626;margin-top:4px;display:block;">
                                    {{ $message }}
                                </span>
                            @enderror
                        </div>
                    @endif

                    {{-- Date + Time --}}
                    <div class="so-row appt-form-date-time">
                        <div class="so-field">
                            <label class="so-label" for="so-date">DATE</label>
                            <input id="so-date" class="so-input" type="date" wire:model="newDate">
                            @error('newDate')
                                <span style="font-size:11px;color:#a32d2d;">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="so-field">
                            <label class="so-label" for="so-time">TIME</label>
                            <input
                                id="so-time"
                                class="so-input"
                                type="time"
                                wire:model="newTime"
                                step="900"
                            >
                            @error('newTime')
                                <span style="font-size:11px;color:#a32d2d;">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    {{-- Duration --}}
                    <div class="so-field">
                        <label class="so-label" for="so-dur">DURATION</label>
                        <select id="so-dur" class="so-input" wire:model="newDuration">
                            @foreach($this->getDurationOptions() as $d)
                                <option value="{{ $d }}">{{ $d }} min</option>
                            @endforeach
                        </select>
                        @error('newDuration')
                            <span style="font-size:11px;color:#a32d2d;">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Type --}}
                    <div class="so-field">
                        <div class="so-label">TYPE</div>
                        <div class="so-type-grid appt-type-grid" role="radiogroup" aria-label="Appointment type">
                            @foreach(\App\Domains\Appointments\Enums\AppointmentType::cases() as $typeCase)
                                <button
                                    type="button"
                                    class="so-type-btn {{ $newType === $typeCase->value ? 'sel' : '' }}"
                                    wire:click="$set('newType', '{{ $typeCase->value }}')"
                                    role="radio"
                                    aria-checked="{{ $newType === $typeCase->value ? 'true' : 'false' }}"
                                >{{ $typeCase->label() }}</button>
                            @endforeach
                        </div>
                        @error('newType')
                            <span style="font-size:11px;color:#a32d2d;">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Notes --}}
                    <div class="so-field">
                        <label class="so-label" for="so-notes">NOTES</label>
                        <textarea
                            id="so-notes"
                            class="so-input"
                            rows="2"
                            placeholder="Pre-session notes or reminders…"
                            wire:model="newNotes"
                            style="resize:none;"
                        ></textarea>
                    </div>

                </div>

                <div class="so-footer">
                    <button
                        class="so-btn-cancel"
                        x-on:click="showSlideover = false; $wire.closeSlideover()"
                    >Cancel</button>
                    <button
                        type="button"
                        class="so-btn-save"
                        x-bind:disabled="saveAppointmentSubmitting"
                        x-on:click="runWire('saveAppointmentSubmitting', () => $wire.saveAppointment())"
                    >
                        @if ($isEditing)
                            <x-loading.busy-button alpine-busy="saveAppointmentSubmitting" idle-label="Save changes" busy-label="Saving…" />
                        @else
                            <x-loading.busy-button alpine-busy="saveAppointmentSubmitting" idle-label="Save appointment" busy-label="Saving…" />
                        @endif
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- ═══════════════════════════════════════════════════════════════
         DETAIL MODAL — view appointment + status actions
         Teleported to body — escapes Filament overflow/transform chrome
    ═══════════════════════════════════════════════════════════════ --}}
    <template x-teleport="body">
        <div x-show="showDetail" x-cloak>
            @if($detail = $this->getDetailAppointment())
                @php
                    $apptTime  = (string) $detail->time;
                    [$hh, $mm] = array_map('intval', explode(':', substr($apptTime, 0, 5)));
                    $ampm      = $hh >= 12 ? 'PM' : 'AM';
                    $h12       = $hh > 12 ? $hh - 12 : ($hh === 0 ? 12 : $hh);
                    $timeF     = sprintf('%d:%02d %s', $h12, $mm, $ampm);
                    $typeClass = match($detail->type) {
                        \App\Domains\Appointments\Enums\AppointmentType::Initial      => 'initial',
                        \App\Domains\Appointments\Enums\AppointmentType::FollowUp     => 'follow-up',
                        \App\Domains\Appointments\Enums\AppointmentType::ReAssessment => 're-assessment',
                        \App\Domains\Appointments\Enums\AppointmentType::Discharge    => 'discharge',
                    };
                    $patientFirst = $detail->patient?->user?->first_name ?? '';
                    $patientLast  = $detail->patient?->user?->last_name ?? '';
                    $patientName  = trim($patientFirst . ' ' . $patientLast);
                    $statusValue  = $detail->status->value;
                @endphp
                <div class="detail-overlay appt-detail-backdrop">
                    <div style="position:absolute;inset:0;" x-on:click="showDetail=false;$wire.closeDetail()"></div>
                    <div class="detail-card appt-detail-modal">
                        <div class="dc-header">
                            <div>
                                <div class="dc-name">{{ $patientName !== '' ? $patientName : '—' }}</div>
                                <div class="dc-time">
                                    {{ $detail->date->format('D, M d') }}
                                    — {{ $timeF }} · {{ (int) $detail->duration }} min
                                </div>
                            </div>
                            <button
                                class="so-close"
                                x-on:click="showDetail=false;$wire.closeDetail()"
                                aria-label="Close"
                            >
                                <i class="ti ti-x" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="dc-body">
                            {{-- Case row — only rendered when a case is actually
                                 linked. Title links to the patient profile page
                                 (not the case detail page) so the therapist
                                 lands on the full patient context surface. --}}
                            @if(! empty($detail->injury_id) && $detail->injury)
                                @php
                                    $caseStatus    = (string) $detail->injury->status;
                                    $patientHref   = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl([
                                        'patient_id' => \App\Core\Support\EncryptedId::encode((int) $detail->patient_id),
                                    ], panel: 'physio');
                                    $caseBadge = match ($caseStatus) {
                                        'active'  => ['bg' => '#d1fae5', 'fg' => '#065f46'],
                                        'on_hold' => ['bg' => '#fef3c7', 'fg' => '#92400e'],
                                        'closed'  => ['bg' => '#f3f4f6', 'fg' => '#6b7280'],
                                        default   => ['bg' => '#f3f4f6', 'fg' => '#6b7280'],
                                    };
                                @endphp
                                <div class="dc-row" style="align-items:flex-start;">
                                    <i class="ti ti-folder" aria-hidden="true" style="margin-top:2px;"></i>
                                    <div style="display:flex;flex-direction:column;gap:2px;min-width:0;">
                                        <div style="font-size:10px;font-weight:600;color:#9ca3af;letter-spacing:.04em;text-transform:uppercase;">
                                            Case
                                        </div>
                                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                            <a
                                                href="{{ $patientHref }}"
                                                style="font-size:13px;font-weight:500;color:#1a7abf;text-decoration:none;"
                                                onmouseover="this.style.textDecoration='underline';this.style.color='#185fa5';"
                                                onmouseout="this.style.textDecoration='none';this.style.color='#1a7abf';"
                                            >
                                                📁 {{ $detail->injury->title }}
                                            </a>
                                            <span style="font-size:10px;padding:1px 6px;border-radius:4px;font-weight:500;
                                                         background:{{ $caseBadge['bg'] }};color:{{ $caseBadge['fg'] }};">
                                                {{ ucfirst(str_replace('_', ' ', $caseStatus)) }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <div class="dc-row">
                                <i class="ti ti-tag" aria-hidden="true"></i>
                                <span class="d-type-badge {{ $typeClass }}">{{ $detail->type->label() }}</span>
                            </div>
                            <div class="dc-row">
                                <i class="ti ti-circle-dot" aria-hidden="true"></i>
                                <span class="d-status-pill {{ $statusValue }}">
                                    {{ $detail->status->label() }}
                                </span>
                            </div>

                            {{-- Phone — tap-to-call. Rendered as <a href="tel:">
                                 so iOS/Android dial directly; on desktop the link
                                 is harmless (the OS routes it to a registered
                                 protocol handler or no-ops). Hidden when the
                                 patient has no phone on file — an empty row would
                                 falsely suggest "phone unknown" instead of "not
                                 captured yet". --}}
                            @if(! blank($detail->patient?->user?->phone))
                                <div class="dc-row">
                                    <i class="ti ti-phone" aria-hidden="true"></i>
                                    <a
                                        href="tel:{{ $detail->patient->user->phone }}"
                                        style="font-size:13px;color:#1a7abf;text-decoration:none;"
                                    >
                                        {{ $detail->patient->user->phone }}
                                    </a>
                                </div>
                            @endif

                            {{-- Last session — one-line summary. Visit ordinal,
                                 pain bars, and trend arrows have moved to the
                                 patient profile; the calendar detail surface
                                 only needs the "did we see this patient
                                 before, when, at what pain level" answer. --}}
                            @php
                                $lastSession = $this->getDetailContext()['lastSession'];
                                $painPre     = $lastSession?->pain_level_before;
                                $painPost    = $lastSession?->pain_level_after;
                                $painColor   = static fn (int $v): string =>
                                    $v >= 7 ? '#dc2626' : ($v >= 4 ? '#d97706' : '#16a34a');
                            @endphp

                            @if($lastSession)
                                <div class="dc-row" style="align-items:flex-start;">
                                    <i class="ti ti-clock" aria-hidden="true" style="margin-top:2px;"></i>
                                    <div style="display:flex;flex-direction:column;gap:2px;min-width:0;">
                                        <div style="font-size:10px;font-weight:600;color:#9ca3af;letter-spacing:.04em;text-transform:uppercase;">
                                            Last Session
                                        </div>
                                        <div style="font-size:12px;color:#4b5563;">
                                            {{ $lastSession->session_date->format('M j, Y') }}
                                            @if(! is_null($painPre))
                                                &nbsp;·&nbsp;
                                                <span style="font-weight:600;color:{{ $painColor((int) $painPre) }};">
                                                    Pain {{ (int) $painPre }}/10
                                                </span>
                                                @if(! is_null($painPost))
                                                    →
                                                    <span style="font-weight:600;color:{{ $painColor((int) $painPost) }};">
                                                        {{ (int) $painPost }}/10
                                                    </span>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endif

                            {{-- Notes row — only when present. --}}
                            @if($detail->notes)
                                <div class="dc-row">
                                    <i class="ti ti-note" aria-hidden="true"></i>
                                    <span style="font-size:12px;color:#6b7280;">{{ $detail->notes }}</span>
                                </div>
                            @endif

                        </div>
                        {{-- The action panel splits into two visually-distinct
                             rows. The top row carries the three high-frequency
                             clinical decisions (Complete / Missed / Cancel) at
                             full width and full color so the therapist hits
                             the right button at a glance, even on a busy day.
                             The bottom row gathers the rare/recovery actions
                             (Mark scheduled / Edit / Delete / Close) as small
                             gray pills — Delete keeps the wire:confirm prompt
                             so an accidental tap on a small button can't
                             destroy a row. --}}
                        <div class="dc-actions">

                            {{-- PRIMARY ACTIONS — large, colored, immediate clinical decisions --}}
                            <div class="appt-detail-primary-actions" style="display:flex;gap:8px;width:100%;margin-bottom:8px;">

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Completed)
                                    <button
                                        type="button"
                                        class="dc-act complete"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.completeAppointment({{ $detail->id }})).then(() => { showDetail = false; })"
                                        style="flex:1;padding:10px;font-size:13px;font-weight:600;
                                               background:#d1fae5;border-color:#34d399;color:#065f46;"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="✓ Complete" busy-label="Completing…" />
                                    </button>
                                @endif

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Missed)
                                    <button
                                        type="button"
                                        class="dc-act appt-detail-missed-btn"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.markNoShow({{ $detail->id }})).then(() => { showDetail = false; })"
                                        style="flex:1;padding:10px;font-size:13px;font-weight:600;"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Missed" busy-label="Updating…" />
                                    </button>
                                @endif

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled)
                                    <button
                                        type="button"
                                        class="dc-act"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.cancelAppointment({{ $detail->id }})).then(() => { showDetail = false; })"
                                        style="flex:1;padding:10px;font-size:13px;"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Cancel" busy-label="Cancelling…" />
                                    </button>
                                @endif

                            </div>

                            {{-- DIVIDER --}}
                            <div style="width:100%;height:1px;background:#f3f4f6;margin-bottom:8px;"></div>

                            {{-- SECONDARY ACTIONS — small, gray, less frequent --}}
                            <div class="appt-detail-secondary-actions" style="display:flex;gap:6px;width:100%;flex-wrap:wrap;">

                                {{-- View Patient — full-context jump to the
                                     patient's profile. First item so the
                                     therapist can pivot from "this slot" to
                                     "this person" without hunting through
                                     status-mutation buttons. --}}
                                <a
                                    href="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl([
                                        'patient_id' => \App\Core\Support\EncryptedId::encode((int) $detail->patient_id),
                                    ], panel: 'physio') }}"
                                    class="dc-act"
                                    style="font-size:11px;padding:5px 10px;color:#374151;
                                           display:inline-flex;align-items:center;gap:4px;text-decoration:none;"
                                >
                                    <i class="ti ti-user" aria-hidden="true" style="font-size:13px;"></i>
                                    View Patient
                                </a>

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled)
                                    <button
                                        type="button"
                                        class="dc-act"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.rescheduleToActive({{ $detail->id }})).then(() => { showDetail = false; })"
                                        style="font-size:11px;padding:5px 10px;color:#6b7280;"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="↩ Mark scheduled" busy-label="Updating…" />
                                    </button>
                                @endif

                                <button
                                    type="button"
                                    class="dc-act"
                                    x-bind:disabled="appointmentActionSubmitting"
                                    x-on:click="runWire('appointmentActionSubmitting', () => $wire.openEdit('{{ \App\Core\Support\EncryptedId::encode($detail->id) }}')).then(() => { showDetail = false; showSlideover = true; })"
                                    style="font-size:11px;padding:5px 10px;color:#6b7280;"
                                >
                                    <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Edit" busy-label="Opening…" />
                                </button>

                                <button
                                    class="dc-act"
                                    wire:click="deleteAppointment({{ $detail->id }})"
                                    x-on:click="showDetail=false"
                                    wire:confirm="Delete this appointment? This cannot be undone."
                                    style="font-size:11px;padding:5px 10px;color:#dc2626;"
                                >
                                    Delete
                                </button>

                                <button
                                    class="dc-act"
                                    wire:click="closeDetail"
                                    x-on:click="showDetail = false"
                                    style="font-size:11px;padding:5px 10px;margin-left:auto;"
                                >
                                    Close
                                </button>

                            </div>

                        </div>
                    </div>
                </div>
            @endif
        </div>
    </template>

</div>{{-- /cal-wrap --}}
</x-filament-panels::page>