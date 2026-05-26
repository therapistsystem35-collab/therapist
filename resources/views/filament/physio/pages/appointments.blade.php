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
.dot-confirmed { background: #1d9e75; }
.dot-completed { background: #888780; }
.dot-cancelled { background: #d1d5db; }
.dot-noshow    { background: #e24b4a; }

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
.m-evt.confirmed  { background: #d1fae5; color: #065f46; }
.m-evt.completed  { background: #f3f4f6; color: #4b5563; }
.m-evt.cancelled  { background: #f3f4f6; color: #9ca3af; text-decoration: line-through; }
.m-evt.noshow     { background: #fee2e2; color: #991b1b; }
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
.w-evt.confirmed  { background: #a7f3d0; color: #064e3b; border-left: 3px solid #1d9e75; }
.w-evt.completed  { background: #e5e7eb; color: #374151; border-left: 3px solid #9ca3af; }
.w-evt.noshow     { background: #fecaca; color: #7f1d1d; border-left: 3px solid #e24b4a; }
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
.day-badge.total    { background: #f3f4f6; color: #4b5563; }
.day-badge.conf     { background: #d1fae5; color: #065f46; }
.day-badge.noshow   { background: #fee2e2; color: #991b1b; }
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
.d-appt {
    position: absolute; left: 8px; right: 8px;
    border-radius: 8px; padding: 8px 12px;
    display: flex; align-items: flex-start; justify-content: space-between;
    cursor: pointer; z-index: 1; overflow: hidden;
}
.d-appt.scheduled  { background: #dbeafe; border-left: 4px solid #378add; }
.d-appt.confirmed  { background: #d1fae5; border-left: 4px solid #1d9e75; }
.d-appt.completed  { background: #f3f4f6; border-left: 4px solid #9ca3af; }
.d-appt.noshow     { background: #fee2e2; border-left: 4px solid #e24b4a; }
.d-appt.cancelled  { background: #f9fafb; border-left: 4px solid #d1d5db; opacity: 0.6; }
.d-appt-name   { font-size: 13px; font-weight: 500; color: #111827; }
.d-appt-meta   { font-size: 11px; color: #6b7280; margin-top: 2px; }
.d-appt-badges { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.d-type-badge {
    font-size: 10px; padding: 2px 7px; border-radius: 4px; white-space: nowrap;
}
.d-type-badge.initial      { background: #ede9fe; color: #4c1d95; }
.d-type-badge.follow-up    { background: #dbeafe; color: #1e3a8a; }
.d-type-badge.re-assessment{ background: #fef3c7; color: #78350f; }
.d-type-badge.discharge    { background: #d1fae5; color: #064e3b; }
.d-status-pill {
    font-size: 10px; padding: 2px 8px; border-radius: 99px; font-weight: 500;
}
.d-status-pill.scheduled  { background: #dbeafe; color: #1e40af; }
.d-status-pill.confirmed  { background: #d1fae5; color: #065f46; }
.d-status-pill.completed  { background: #f3f4f6; color: #4b5563; }
.d-status-pill.noshow     { background: #fee2e2; color: #991b1b; }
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
.detail-overlay {
    position: fixed; inset: 0; background: rgba(0,0,0,0.4);
    z-index: 9990; display: flex; align-items: center; justify-content: center;
}
.detail-card {
    position: relative; z-index: 9991;
    background: #ffffff; border-radius: 12px;
    width: 100%; max-width: 400px;
    overflow: hidden; margin: 0 16px;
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

    /* Detail card: full-width on mobile */
    .detail-card       { margin: 0 10px; }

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
        selectedType: 'Follow-up',
        setType(t) { this.selectedType = t; }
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

            {{-- Patient search --}}
            <div class="search-wrap">
                <i class="ti ti-search" aria-hidden="true"></i>
                <input
                    type="text"
                    class="search-input"
                    placeholder="Search patient..."
                    wire:model.live.debounce.300ms="search"
                    aria-label="Search patient"
                >
            </div>

            {{-- Status filter --}}
            <select class="status-select" wire:model.live="statusFilter" aria-label="Filter by status">
                <option value="all">All Sessions</option>
                <option value="scheduled">Scheduled</option>
                <option value="confirmed">Confirmed</option>
                <option value="completed">Completed</option>
                <option value="cancelled">Cancelled</option>
                <option value="noshow">No-show</option>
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

        {{-- Status legend --}}
        <div class="legend-bar" aria-hidden="true">
            <div class="leg"><div class="leg-dot dot-scheduled"></div> Scheduled</div>
            <div class="leg"><div class="leg-dot dot-confirmed"></div> Confirmed</div>
            <div class="leg"><div class="leg-dot dot-completed"></div> Completed</div>
            <div class="leg"><div class="leg-dot dot-noshow"></div> No-show</div>
            <div class="leg"><div class="leg-dot dot-cancelled"></div> Cancelled</div>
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
                        $cellDate   = $cell['date'];
                        $evts       = $cell['appointments'];
                        $shown      = array_slice($evts, 0, 3);
                        $more       = count($evts) - count($shown);
                        [$cy,$cm,$cd] = explode('-', $cellDate);
                    @endphp
                    <div
                        class="m-cell {{ $cell['isToday'] ? 'today' : '' }} {{ !$cell['currentMonth'] ? 'other-month' : '' }}"
                        wire:click="switchToDay({{ (int)$cy }}, {{ (int)$cm }}, {{ (int)$cd }})"
                        role="gridcell"
                        aria-label="{{ \Carbon\Carbon::parse($cellDate)->format('M d, Y') }}, {{ count($evts) }} appointment(s)"
                    >
                        <div class="m-num">{{ $cell['day'] }}</div>

                        {{-- Desktop: event pills --}}
                        <div class="m-events" style="display:flex;flex-direction:column;gap:2px;">
                            @foreach($shown as $evt)
                                <div class="m-evt {{ $evt['status'] }}">
                                    {{ substr($evt['time'], 0, 5) }} {{ explode(' ', $evt['name'])[0] }}
                                </div>
                            @endforeach
                            @if($more > 0)
                                <div class="m-more">+{{ $more }} more</div>
                            @endif
                        </div>

                        {{-- Mobile: colored dots only --}}
                        @if(count($evts) > 0)
                            <div class="m-dot-row">
                                @foreach(array_slice($evts, 0, 5) as $evt)
                                    <div class="m-dot" style="background:{{ match($evt['status']) {
                                        'scheduled' => '#378add',
                                        'confirmed' => '#1d9e75',
                                        'completed' => '#9ca3af',
                                        'noshow'    => '#e24b4a',
                                        default     => '#d1d5db',
                                    } }}"></div>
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

                    {{-- Time grid + events --}}
                    <div class="week-body">
                        {{-- Time labels --}}
                        <div class="week-time-col">
                            @foreach($this->getHourSlots() as $hour)
                                <div class="week-time-cell">{{ $hour }}</div>
                            @endforeach
                        </div>

                        {{-- Day columns --}}
                        @foreach($this->getWeekColumns() as $col)
                            <div class="week-day-col {{ $col['isToday'] ? 'today-col' : '' }}">
                                {{-- Background slots --}}
                                @foreach($this->getHourSlots() as $hour)
                                    <div class="week-slot"></div>
                                @endforeach

                                {{-- Positioned appointment blocks --}}
                                @foreach($col['appointments'] as $appt)
                                    @php $pos = $this->getApptPosition($appt['time'], $appt['duration']); @endphp
                                    <div
                                        class="w-evt {{ $appt['status'] }}"
                                        style="top:{{ $pos['top'] }}px; height:{{ $pos['height'] }}px;"
                                        wire:click="openDetail({{ $appt['id'] }})"
                                        x-on:click="showDetail = true"
                                        title="{{ $appt['name'] }} — {{ $appt['type'] }}"
                                    >
                                        <div class="w-evt-name">{{ explode(' ', $appt['name'])[0] }}</div>
                                        <div class="w-evt-meta">{{ $appt['time'] }} · {{ $appt['duration'] }}m</div>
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
                $dayAppts     = $this->getDayAppointments();
                $confirmedCnt = collect($dayAppts)->where('status','confirmed')->count();
                $noshowCnt    = collect($dayAppts)->where('status','noshow')->count();
                $dayLabel     = \Carbon\Carbon::create($currentYear, $currentMonth, $currentDay)->format('D, M d Y');
            @endphp

            <div class="day-header">
                <div>
                    <div class="day-date">{{ $dayLabel }}</div>
                </div>
                <div class="day-badges">
                    <div class="day-badge total">
                        {{ count($dayAppts) }} appointment{{ count($dayAppts) !== 1 ? 's' : '' }}
                    </div>
                    @if($confirmedCnt)
                        <div class="day-badge conf">{{ $confirmedCnt }} confirmed</div>
                    @endif
                    @if($noshowCnt)
                        <div class="day-badge noshow">{{ $noshowCnt }} no-show</div>
                    @endif
                </div>
            </div>

            @if(count($dayAppts) === 0 && !blank($search))
                <div class="empty-state">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <p>No appointments match "{{ $search }}".</p>
                    <p style="font-size:12px;color:#9ca3af;margin-top:6px;">Try a different name or clear the search.</p>
                </div>
            @elseif(count($dayAppts) === 0)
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
                <div class="day-body">
                    <div class="d-time-col">
                        @foreach($this->getHourSlots() as $hour)
                            <div class="d-time-cell">{{ $hour }}</div>
                        @endforeach
                    </div>
                    <div class="d-slots-col">
                        @foreach($this->getHourSlots() as $hour)
                            <div class="d-slot {{ $hour === '13:00' ? 'break-slot' : '' }}"></div>
                        @endforeach

                        @foreach($dayAppts as $appt)
                            @php
                                $pos      = $this->getApptPosition($appt['time'], $appt['duration']);
                                $typeKey  = strtolower(str_replace(' ', '-', $appt['type']));
                            @endphp
                            <div
                                class="d-appt {{ $appt['status'] }}"
                                style="top:{{ $pos['top'] }}px; height:{{ $pos['height'] }}px;"
                                wire:click="openDetail({{ $appt['id'] }})"
                                x-on:click="showDetail = true"
                            >
                                <div>
                                    <div class="d-appt-name">{{ $appt['name'] }}</div>
                                    <div class="d-appt-meta">
                                        {{ $appt['time'] }} · {{ $appt['duration'] }} min
                                        @if($appt['case']) · {{ $appt['case'] }} @endif
                                    </div>
                                </div>
                                <div class="d-appt-badges">
                                    <span class="d-type-badge {{ $typeKey }}">{{ $appt['type'] }}</span>
                                    <span class="d-status-pill {{ $appt['status'] }}">
                                        {{ ucfirst($appt['status']) }}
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
                    <span class="so-title">New Appointment</span>
                    <button
                        class="so-close"
                        x-on:click="showSlideover = false; $wire.closeSlideover()"
                        aria-label="Close"
                    >
                        <i class="ti ti-x" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="so-body">
                    {{-- Patient --}}
                    <div class="so-field">
                        <label class="so-label" for="so-patient">PATIENT</label>
                        <input
                            id="so-patient"
                            class="so-input"
                            type="text"
                            placeholder="Search by name or phone…"
                            wire:model="newPatient"
                            list="so-patient-suggestions"
                        >
                        <datalist id="so-patient-suggestions">
                            @foreach($this->getPatientSuggestions() as $suggestion)
                                <option value="{{ $suggestion }}">
                            @endforeach
                        </datalist>
                    </div>

                    {{-- Case --}}
                    <div class="so-field">
                        <label class="so-label" for="so-case">CASE (OPTIONAL)</label>
                        <select id="so-case" class="so-input" wire:model="newCase">
                            <option value="">— No case linked —</option>
                            <option>Left knee rehabilitation</option>
                            <option>Lower back pain</option>
                            <option>Shoulder impingement</option>
                            <option>Post-op knee</option>
                            <option>Cervical strain</option>
                        </select>
                    </div>

                    {{-- Date + Time --}}
                    <div class="so-row">
                        <div class="so-field">
                            <label class="so-label" for="so-date">DATE</label>
                            <input id="so-date" class="so-input" type="date" wire:model="newDate">
                        </div>
                        <div class="so-field">
                            <label class="so-label" for="so-time">TIME</label>
                            <select id="so-time" class="so-input" wire:model="newTime">
                                @foreach(['08:00','08:30','09:00','09:30','10:00','10:30','11:00','11:30','12:00','13:00','13:30','14:00','14:30','15:00','15:30','16:00','16:30','17:00'] as $t)
                                    <option value="{{ $t }}">{{ $t }}</option>
                                @endforeach
                            </select>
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
                    </div>

                    {{-- Type — Alpine toggle only --}}
                    <div class="so-field">
                        <div class="so-label">TYPE</div>
                        <div class="so-type-grid" role="radiogroup" aria-label="Appointment type">
                            @foreach($this->getAppointmentTypes() as $type)
                                <button
                                    class="so-type-btn"
                                    :class="{ sel: selectedType === '{{ $type }}' }"
                                    x-on:click="setType('{{ $type }}')"
                                    role="radio"
                                    :aria-checked="selectedType === '{{ $type }}'"
                                >{{ $type }}</button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Conflict warning --}}
                    @if($showConflictWarn)
                        <div class="so-warn" role="alert">
                            <i class="ti ti-alert-triangle" aria-hidden="true" style="font-size:15px;flex-shrink:0;margin-top:1px;"></i>
                            <span>This time slot overlaps with an existing appointment. You can still save to override.</span>
                        </div>
                    @endif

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
                        <span wire:loading.remove wire:target="saveAppointment">Save appointment</span>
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
                    [$hh, $mm] = array_map('intval', explode(':', $detail['time']));
                    $ampm  = $hh >= 12 ? 'PM' : 'AM';
                    $h12   = $hh > 12 ? $hh - 12 : ($hh === 0 ? 12 : $hh);
                    $timeF = sprintf('%d:%02d %s', $h12, $mm, $ampm);
                    $typeKey = strtolower(str_replace(' ', '-', $detail['type']));
                @endphp
                <div class="detail-overlay">
                    <div style="position:absolute;inset:0;" x-on:click="showDetail=false;$wire.closeDetail()"></div>
                    <div class="detail-card">
                        <div class="dc-header">
                            <div>
                                <div class="dc-name">{{ $detail['name'] }}</div>
                                <div class="dc-time">
                                    {{ \Carbon\Carbon::parse($detail['date'])->format('D, M d') }}
                                    — {{ $timeF }} · {{ $detail['duration'] }} min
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
                            <div class="dc-row">
                                <i class="ti ti-activity" aria-hidden="true"></i>
                                <span>{{ $detail['case'] ?: '— No case linked' }}</span>
                            </div>
                            <div class="dc-row">
                                <i class="ti ti-tag" aria-hidden="true"></i>
                                <span class="d-type-badge {{ $typeKey }}">{{ $detail['type'] }}</span>
                            </div>
                            <div class="dc-row">
                                <i class="ti ti-circle-dot" aria-hidden="true"></i>
                                <span class="d-status-pill {{ $detail['status'] }}">
                                    {{ ucfirst($detail['status']) }}
                                </span>
                            </div>
                        </div>
                        <div class="dc-actions">
                            @if($detail['status'] === 'scheduled')
                                <button class="dc-act confirm" wire:click="closeDetail" x-on:click="showDetail=false">
                                    ✓ Confirm
                                </button>
                            @endif
                            @if(in_array($detail['status'], ['scheduled','confirmed']))
                                <button class="dc-act complete" wire:click="closeDetail" x-on:click="showDetail=false">
                                    Mark complete
                                </button>
                                <button class="dc-act cancel" wire:click="closeDetail" x-on:click="showDetail=false">
                                    Cancel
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