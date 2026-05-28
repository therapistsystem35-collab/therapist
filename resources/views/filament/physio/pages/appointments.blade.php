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
    display: flex; gap: 8px; flex-wrap: wrap;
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
}

@media (min-width: 768px) and (max-width: 1023px) {
    /* Tablet: hide some week columns */
    .so-panel { max-width: 340px; }
    .m-cell   { min-height: 72px; }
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
    }"
>

    {{-- ── STAT CARDS ─────────────────────────────────────────────── --}}
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-label">Sessions this week</div>
                <div class="stat-value">{{ $this->getWeekSessionsCount() }}</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green">
                <i class="ti ti-users" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-label">Patients this week</div>
                <div class="stat-value">{{ $this->getPatientsThisWeekCount() }}</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon red">
                <i class="ti ti-calendar-x" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-label">Cancelled this week</div>
                <div class="stat-value">{{ $this->getCancelledThisWeekCount() }}</div>
            </div>
        </div>
    </div>

    {{-- ── TOOLBAR ─────────────────────────────────────────────────── --}}
    <div class="cal-toolbar">
        <div class="cal-toolbar-left">
            {{-- Add appointment --}}
            <button class="btn-add" x-on:click="showSlideover = true" wire:click="openSlideover">
                <i class="ti ti-plus" style="font-size:14px;line-height:1;" aria-hidden="true"></i>Add Appointment
            </button>

            {{-- Patient search (toolbar filter — separate from slide-over search) --}}
            <div
                class="search-wrap"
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
                <option value="all">All Sessions</option>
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
                <span class="cal-title">{{ $this->getCalendarTitle() }}</span>
            </div>

            {{-- View tabs — Alpine only, no server round-trip --}}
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
        </div>

        {{-- Status legend — four dots, one per enum case. Inline colors keep
             this self-contained even if the page-level CSS forgets a class. --}}
        <div class="legend-bar" aria-hidden="true">
            <div class="leg"><div class="leg-dot" style="background:#378add;"></div> Scheduled</div>
            <div class="leg"><div class="leg-dot" style="background:#888780;"></div> Completed</div>
            <div class="leg"><div class="leg-dot" style="background:#e24b4a;"></div> Missed</div>
            <div class="leg"><div class="leg-dot" style="background:#d1d5db;"></div> Cancelled</div>
        </div>

        {{-- ── MONTHLY VIEW ───────────────────────────────────────────── --}}
        <div x-show="calView === 'month'" x-cloak>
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
                    <div
                        class="m-cell {{ $cell['isToday'] ? 'today' : '' }} {{ !$cell['currentMonth'] ? 'other-month' : '' }}"
                        wire:click="switchToDay({{ (int)$cy }}, {{ (int)$cm }}, {{ (int)$cd }})"
                        role="gridcell"
                        aria-label="{{ \Carbon\Carbon::parse($cellDate)->format('M d, Y') }}, {{ $totalEvts }} appointment(s)"
                    >
                        <div class="m-num">{{ $cell['day'] }}</div>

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
        </div>

        {{-- ── WEEKLY VIEW ────────────────────────────────────────────── --}}
        <div x-show="calView === 'week'" x-cloak>
            <div class="week-wrap">
                <div class="week-table">
                    {{-- Column headers --}}
                    <div class="week-head">
                        <div class="week-head-spacer"></div>
                        @foreach($this->getWeekColumns() as $col)
                            <div class="week-head-cell {{ $col['isToday'] ? 'today-col' : '' }}">
                                <div style="font-size:11px;color:inherit;">{{ $col['label'] }}</div>
                                <div class="wh-day">{{ $col['dayNum'] }}</div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Time grid + events.

                         Auto-scroll mirrors the day view's behaviour, with
                         one important twist: the week has 7 columns and any
                         of them may hold the earliest appointment of the
                         visible range. We collect the inline `top` from
                         every .w-evt across all columns and scroll the body
                         so the smallest top is ~60px from the top of the
                         viewport. Without this, a 14:30 appointment in a
                         week that also contains a 06:00 appointment (which
                         expanded the dynamic grid down to 05:00) would sit
                         ~520px down in a 380px-tall scroll container and
                         appear "missing" from the week view, even though
                         the same row renders fine in the day view. --}}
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

                        {{-- Day columns ─ each column shows the first
                             appointment block. Anything beyond that surfaces
                             as a single "+N more" badge that switches the
                             calendar to day view for that date — the day
                             view's side-by-side layout is the right place
                             to disambiguate overlapping bookings. --}}
                        @foreach($this->getWeekColumnsGrouped() as $col)
                            <div class="week-day-col {{ $col['isToday'] ? 'today-col' : '' }}">
                                {{-- Background slots --}}
                                @foreach($this->getHourSlots() as $hour)
                                    <div class="week-slot"></div>
                                @endforeach

                                {{-- Visible appointment block (max 1). --}}
                                @foreach($col['visibleAppointments'] as $appt)
                                    @php
                                        $apptTime  = (string) $appt->time;
                                        $apptHHMM  = substr($apptTime, 0, 5);
                                        $pos       = $this->getApptPosition($apptHHMM, (int) $appt->duration);
                                        $firstName = $appt->patient?->user?->first_name ?? '—';
                                        $lastName  = $appt->patient?->user?->last_name ?? '';
                                    @endphp
                                    <div
                                        class="w-evt {{ $appt->status->value }}"
                                        style="top:{{ $pos['top'] }}px; height:{{ $pos['height'] }}px;"
                                        wire:click="openDetail({{ $appt->id }})"
                                        x-on:click="showDetail = true"
                                        title="{{ trim($firstName . ' ' . $lastName) }} — {{ $appt->type->label() }}"
                                    >
                                        <div class="w-evt-name">{{ $firstName }}</div>
                                        <div class="w-evt-meta">{{ $apptHHMM }} · {{ (int) $appt->duration }}m</div>
                                    </div>
                                @endforeach

                                {{-- Overflow badge — anchored just below the
                                     visible block so it never overlaps the
                                     first appointment's title/meta area. --}}
                                @if($col['overflowCount'] > 0)
                                    @php
                                        $firstAppt  = $col['appointments'][0] ?? null;
                                        $badgeTop   = $firstAppt
                                            ? $this->getApptPosition(substr((string) $firstAppt->time, 0, 5), (int) $firstAppt->duration)
                                            : ['top' => 0, 'height' => 0];
                                        [$cy, $cm, $cd] = array_map('intval', explode('-', $col['date']));
                                        $apptsTotal = $col['overflowCount'] + count($col['visibleAppointments']);
                                    @endphp
                                    <div
                                        wire:click="switchToDay({{ $cy }}, {{ $cm }}, {{ $cd }})"
                                        style="position:absolute;
                                               top:{{ $badgeTop['top'] + $badgeTop['height'] + 2 }}px;
                                               left:4px; right:4px;
                                               background:#1a7abf;
                                               color:#ffffff;
                                               border-radius:4px;
                                               font-size:10px;
                                               font-weight:500;
                                               padding:3px 6px;
                                               cursor:pointer;
                                               text-align:center;
                                               z-index:2;"
                                        title="Click to see all {{ $apptsTotal }} appointments on this day"
                                    >
                                        +{{ $col['overflowCount'] }} more
                                    </div>
                                @endif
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
                $dayLabel       = \Carbon\Carbon::create($currentYear, $currentMonth, $currentDay)->format('D, M d Y');
            @endphp

            <div class="day-header">
                <div>
                    <div class="day-date">{{ $dayLabel }}</div>
                </div>
                <div class="day-badges">
                    <div class="day-badge total">
                        {{ $totalCnt }} appointment{{ $totalCnt !== 1 ? 's' : '' }}
                    </div>
                    @if($scheduledCnt > 0)
                        <div class="day-badge scheduled">{{ $scheduledCnt }} scheduled</div>
                    @endif
                    @if($missedCnt > 0)
                        <div class="day-badge missed">{{ $missedCnt }} missed</div>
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
                            <div class="d-time-cell">{{ $hour }}</div>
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
                                $caseTitle  = $appt->injury?->title;
                                $widthPct   = 100 / max($totalCols, 1);
                                $leftPct    = $col * $widthPct;
                                $gapPx      = 4;
                                $leftOffset = $col > 0 ? $gapPx : 0;
                                $widthOffset = $totalCols > 1 ? $gapPx : 0;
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
                                class="d-appt {{ $appt->status->value }}"
                                style="top:{{ $pos['top'] }}px;
                                       height:{{ $pos['height'] }}px;
                                       left:calc({{ $leftPct }}% + {{ $leftOffset }}px);
                                       width:calc({{ $widthPct }}% - {{ $widthOffset }}px);
                                       right:auto;"
                                wire:click="openDetail({{ $appt->id }})"
                                x-on:click="showDetail = true"
                                title="{{ ($fullName !== '' ? $fullName : '—') }} · {{ $apptHHMM }} · {{ (int) $appt->duration }} min · {{ $appt->type->label() }} · {{ $appt->status->label() }}"
                            >
                                <div class="d-appt-row">
                                    <div class="d-appt-name">{{ $fullName !== '' ? $fullName : '—' }}</div>
                                    <span class="d-type-badge {{ $typeClass }}">{{ $appt->type->label() }}</span>
                                </div>
                                <div class="d-appt-row">
                                    <div class="d-appt-meta">
                                        {{ $apptHHMM }} · {{ (int) $appt->duration }}m{{ $caseTitle ? ' · ' . $caseTitle : '' }}
                                    </div>
                                    <span class="d-status-pill {{ $appt->status->value }}">
                                        {{ $appt->status->label() }}
                                    </span>
                                </div>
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
                class="so-panel"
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
                    <div class="so-row">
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
                        <div class="so-type-grid" role="radiogroup" aria-label="Appointment type">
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
                        class="so-btn-save"
                        wire:click="saveAppointment"
                        wire:loading.attr="disabled"
                        wire:target="saveAppointment"
                    >
                        <span wire:loading.remove wire:target="saveAppointment">
                            {{ $isEditing ? 'Save changes' : 'Save appointment' }}
                        </span>
                        <span wire:loading wire:target="saveAppointment">Saving…</span>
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
                <div class="detail-overlay">
                    <div style="position:absolute;inset:0;" x-on:click="showDetail=false;$wire.closeDetail()"></div>
                    <div class="detail-card">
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
                                 linked. Showing "— No case linked" on every
                                 appointment was noise; absence is the signal. --}}
                            @if(! empty($detail->injury_id) && $detail->injury)
                                <div class="dc-row">
                                    <i class="ti ti-activity" aria-hidden="true"></i>
                                    <span>{{ $detail->injury->title }}</span>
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

                            {{-- Notes row — only when present. --}}
                            @if($detail->notes)
                                <div class="dc-row">
                                    <i class="ti ti-note" aria-hidden="true"></i>
                                    <span style="font-size:12px;color:#6b7280;">{{ $detail->notes }}</span>
                                </div>
                            @endif
                        </div>
                        <div class="dc-actions">
                            {{-- Edit + Delete are ALWAYS available — record
                                 correction on a clinical history row is a
                                 legitimate flow (wrong patient / wrong time
                                 written after the fact). The service layer
                                 still enforces ownership. --}}
                            <button
                                class="dc-act"
                                wire:click="openEdit('{{ \App\Core\Support\EncryptedId::encode($detail->id) }}')"
                                wire:loading.attr="disabled"
                                wire:target="openEdit"
                                x-on:click="showDetail=false; showSlideover=true"
                            >
                                Edit
                            </button>
                            <button
                                class="dc-act cancel"
                                wire:click="deleteAppointment({{ $detail->id }})"
                                x-on:click="showDetail=false"
                                wire:confirm="Delete this appointment? This cannot be undone."
                            >
                                Delete
                            </button>

                            {{-- Status transitions: no status is terminal
                                 anymore, so the only thing we hide is the
                                 button that matches the current status —
                                 clicking "Mark complete" on a completed
                                 appointment would be a no-op the service
                                 would reject for InvalidStatusTransition
                                 anyway. The enum still owns transition
                                 legality at the API surface; this is the
                                 cheap UI mirror. --}}
                            @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Completed)
                                <button
                                    class="dc-act complete"
                                    wire:click="completeAppointment({{ $detail->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="completeAppointment"
                                    x-on:click="showDetail=false"
                                >
                                    Mark complete
                                </button>
                            @endif

                            @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled)
                                <button
                                    class="dc-act confirm"
                                    wire:click="rescheduleToActive({{ $detail->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="rescheduleToActive"
                                    x-on:click="showDetail=false"
                                >
                                    Mark scheduled
                                </button>
                            @endif

                            @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled)
                                <button
                                    class="dc-act"
                                    wire:click="cancelAppointment({{ $detail->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="cancelAppointment"
                                    x-on:click="showDetail=false"
                                >
                                    Cancel
                                </button>
                            @endif

                            @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Missed)
                                <button
                                    class="dc-act"
                                    wire:click="markNoShow({{ $detail->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="markNoShow"
                                    x-on:click="showDetail=false"
                                >
                                    Missed
                                </button>
                            @endif

                            <button class="dc-act" wire:click="closeDetail" x-on:click="showDetail=false">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </template>

</div>{{-- /cal-wrap --}}
</x-filament-panels::page>