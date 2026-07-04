<x-filament-panels::page>

{{-- Tabler icon webfont powers every `<i class="ti ti-…">` icon on this
     page (chevrons, stat-card icons, search/plus/X, calendar, etc.).
     Same CDN reference and pinned version used on the patients page. --}}
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css"
>
<link
    rel="stylesheet"
    href="{{ asset('css/filament/form-modal.css') }}?v={{ filemtime(public_path('css/filament/form-modal.css')) }}"
>
<link
    rel="stylesheet"
    href="{{ asset('css/filament/Physio/Pages/appointments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments.css')) }}"
>
{{-- ═══════════════════════════════════════════════════════════════
     ROOT ALPINE COMPONENT — all UI state lives here
     Livewire handles: navigation, search, filtering, appointment form data
     Alpine handles: view toggle, modal open/close (no server round-trip)
═══════════════════════════════════════════════════════════════ --}}
<div
    class="cal-wrap appointments-page"
    x-data="{
        calView: @entangle('calendarView'),
        appointmentModalOpen: false,
        showDetail: @entangle('showDetail'),
        saveAppointmentSubmitting: false,
        exportDayPdfSubmitting: false,
        exportWeekScheduleSubmitting: false,
        appointmentActionSubmitting: false,
        deleteAppointmentModalOpen: false,
        pendingDeleteAppointmentId: null,
        pendingDeleteAppointmentName: '',
        appointmentDeleteSubmitting: false,
        toast: false,
        toastMsg: '',
        toastError: false,
        runWire(flag, callback) {
            if (this[flag]) {
                return Promise.resolve();
            }
            this[flag] = true;
            return Promise.resolve(callback()).finally(() => {
                this[flag] = false;
            });
        },
        openEditAppointment(encryptedId) {
            if (this.appointmentActionSubmitting) return;
            this.appointmentActionSubmitting = true;
            $wire.openEdit(encryptedId)
                .then(() => {
                    this.showDetail = false;
                    $wire.closeDetail();
                    this.appointmentModalOpen = true;
                })
                .finally(() => { this.appointmentActionSubmitting = false; });
        },
        openDeleteAppointmentModal(id, name) {
            this.pendingDeleteAppointmentId = id;
            this.pendingDeleteAppointmentName = name;
            this.deleteAppointmentModalOpen = true;
        },
        closeDeleteAppointmentModal() {
            if (this.appointmentDeleteSubmitting) return;
            this.deleteAppointmentModalOpen = false;
            this.pendingDeleteAppointmentId = null;
            this.pendingDeleteAppointmentName = '';
        },
        confirmDeleteAppointment() {
            if (this.appointmentDeleteSubmitting || ! this.pendingDeleteAppointmentId) return;
            this.appointmentDeleteSubmitting = true;
            $wire.deleteAppointment(this.pendingDeleteAppointmentId)
                .then(() => {
                    this.showDetail = false;
                    this.closeDeleteAppointmentModal();
                })
                .finally(() => { this.appointmentDeleteSubmitting = false; });
        },
    }"
    x-on:close-appointment-modal.window="appointmentModalOpen = false; saveAppointmentSubmitting = false"
    x-on:notify.window="toastMsg = $event.detail.message || ''; toastError = ($event.detail.type === 'error'); toast = true; clearTimeout(window.__apptToast); window.__apptToast = setTimeout(() => { toast = false; }, 4000)"
    x-effect="document.body.style.overflow = (appointmentModalOpen || showDetail || deleteAppointmentModalOpen) ? 'hidden' : ''"
>

    <template x-teleport="body">
        <div
            x-show="toast"
            x-cloak
            class="appt-toast"
            x-bind:class="{ 'appt-toast--error': toastError }"
            role="status"
            aria-live="polite"
            x-text="toastMsg"
        ></div>
    </template>

    <header class="appointments-page__header">
        <div>
            <h1 class="appointments-page__title">Appointments</h1>
            <p class="appointments-page__subtitle">Manage your schedule, book sessions, and track patient visits.</p>
        </div>
    </header>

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
            <button type="button" class="btn-add" x-on:click="appointmentModalOpen = true; $wire.openSlideover()">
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

        {{-- Type legend — only shown in week/day views where blocks carry
             type-coloured left borders. Hidden in month view (status counts
             only) to avoid implying type coding that isn't rendered. --}}
        <div x-show="calView !== 'month'"
             style="display:flex;align-items:center;flex-wrap:wrap;gap:14px;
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
                                x-on:click.stop="appointmentModalOpen = true"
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
                                        $gutterPercent = 1;
                                        $colWidthPct   = 100 / max($totalCols, 1);
                                        $widthPct      = $colWidthPct - $gutterPercent;
                                        $leftPct       = $colIdx * $colWidthPct;
                                        $firstName  = $appt->patient?->user?->first_name ?? '';
                                        $lastName   = $appt->patient?->user?->last_name ?? '';
                                        $fullName   = filled($appt->guest_patient_name)
                                            ? trim($appt->guest_patient_name)
                                            : trim($firstName . ' ' . $lastName);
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
                                               height:{{ max($pos['height'], 36) }}px;
                                               left:{{ $leftPct }}%;
                                               width:{{ $widthPct }}%;
                                               box-sizing:border-box;
                                               position:absolute;
                                               border-left:3px solid {{ $typeBorderColor }};
                                               {{ $isOverdue ? 'background:#fef9c3;' : '' }}"
                                        wire:click="openDetail({{ $appt->id }})"
                                        x-on:click="showDetail = true"
                                        title="{{ ($fullName !== '' ? $fullName : '—') }} · {{ substr((string) $appt->time, 0, 5) }} · {{ (int) $appt->duration }} min · {{ $appt->type->label() }}"
                                    >
                                        <div class="w-evt-name">{{ $fullName !== '' ? $fullName : '—' }}</div>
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
                                            <div class="appt-week-tooltip-name">{{ filled($appt->guest_patient_name) ? trim($appt->guest_patient_name) : trim(($appt->patient?->user?->first_name ?? '') . ' ' . ($appt->patient?->user?->last_name ?? '')) }}</div>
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
                $maxDayCols     = $totalCnt > 0
                    ? (int) collect($dayApptColumns)->max('totalColumns')
                    : 1;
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
                        type="button"
                        class="btn-add"
                        style="margin-top:14px;display:inline-flex;"
                        x-on:click="appointmentModalOpen = true; $wire.openSlideover()"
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
                    class="day-body appt-day-grid-container"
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
                    <div
                        class="d-slots-col appt-day-columns-area"
                        style="--appt-col-count: {{ $maxDayCols }};"
                    >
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
                                $fullName   = filled($appt->guest_patient_name)
                                    ? trim($appt->guest_patient_name)
                                    : trim($firstName . ' ' . $lastName);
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
                                $blockHeight = max(64, (int) $pos['height']);
                                $gutterPercent = 1;
                                $colWidthPct = 100 / max($totalCols, 1);
                                $widthPct    = $colWidthPct - $gutterPercent;
                                $leftPct     = $col * $colWidthPct;
                                // Overdue rows look identical to future scheduled
                                // ones unless we visually distinguish them. Amber
                                // BACKGROUND only (the type colour owns the left
                                // border now); overdue is signalled by the yellow
                                // tint plus the inline "⚠ Overdue" tag, leaving
                                // the type accent intact.
                                $isOverdue   = $appt->status === \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled
                                               && $appt->isPast();
                            @endphp
                            <div
                                class="d-appt appt-day-block {{ $appt->status->value }}"
                                style="top:{{ $pos['top'] }}px;
                                       height:{{ $blockHeight }}px;
                                       min-height:64px;
                                       left:{{ $leftPct }}%;
                                       width:{{ $widthPct }}%;
                                       box-sizing:border-box;
                                       overflow:hidden;
                                       border-left:4px solid {{ $typeBorderColor }};
                                       {{ $isOverdue ? 'background:#fef9c3;' : '' }}"
                                wire:click="openDetail({{ $appt->id }})"
                                x-on:click="showDetail = true"
                                title="{{ ($fullName !== '' ? $fullName : '—') }} · {{ $apptHHMM }} · {{ (int) $appt->duration }} min · {{ $appt->type->label() }} · {{ $appt->status->label() }}{{ $isOverdue ? ' · Overdue' : '' }}"
                            >
                                <div class="appt-day-block-inner">
                                    <div class="appt-day-block-row">
                                        <span class="d-appt-name">
                                            {{ $fullName !== '' ? $fullName : '—' }}
                                        </span>
                                        <span class="d-type-badge {{ $typeClass }}">{{ $appt->type->label() }}</span>
                                    </div>
                                    <div class="appt-day-block-time">
                                        {{ $apptHHMM }} · {{ (int) $appt->duration }} min
                                    </div>
                                    <div class="appt-day-block-status">
                                        {{ $appt->status->label() }}
                                    </div>
                                    @if(! blank($appt->notes))
                                        <div class="appt-day-block-note" title="{{ $appt->notes }}">📝</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

    </div>{{-- /cal-card --}}

    @include('filament.physio.pages.partials.appointment-form-modal')

    <x-confirm-modal
        title="Delete appointment"
        subtitle="This action cannot be undone."
        alpine-show="deleteAppointmentModalOpen"
        lock-when="appointmentDeleteSubmitting"
        dialog-id="appointment-delete"
    >
        <p class="tm-confirm-text">
            Are you sure you want to delete the appointment for
            <strong class="tm-confirm-name" x-text="pendingDeleteAppointmentName || 'this patient'"></strong>?
        </p>

        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="appointmentDeleteSubmitting"
                x-on:click="closeDeleteAppointmentModal()"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="appointmentDeleteSubmitting"
                x-on:click="confirmDeleteAppointment()"
            >
                <x-loading.busy-button alpine-busy="appointmentDeleteSubmitting" idle-label="Delete appointment" busy-label="Deleting…" />
            </button>
        </x-slot>
    </x-confirm-modal>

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
                    $patientName  = filled($detail->guest_patient_name)
                        ? trim($detail->guest_patient_name)
                        : trim($patientFirst . ' ' . $patientLast);
                    $statusValue  = $detail->status->value;
                    $editEncryptedId = \App\Core\Support\EncryptedId::encode($detail->id);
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
                                type="button"
                                class="appt-detail-close"
                                x-on:click="showDetail=false;$wire.closeDetail()"
                                aria-label="Close"
                            >
                                <i class="ti ti-x" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="dc-body">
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

                            {{-- PRIMARY ACTIONS — driven by status --}}
                            <div class="appt-detail-primary-actions">

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Completed)
                                    <button
                                        type="button"
                                        class="appt-detail-btn-complete"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.completeAppointment({{ $detail->id }}))"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="✓ Complete" busy-label="Completing…" />
                                    </button>
                                @endif

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Missed)
                                    <button
                                        type="button"
                                        class="appt-detail-missed-btn"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.markNoShow({{ $detail->id }}))"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Missed" busy-label="Updating…" />
                                    </button>
                                @endif

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled)
                                    <button
                                        type="button"
                                        class="appt-detail-btn-cancel-outline"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.cancelAppointment({{ $detail->id }}))"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Cancel" busy-label="Cancelling…" />
                                    </button>
                                @endif

                            </div>

                            {{-- DIVIDER --}}
                            <div style="width:100%;height:1px;background:#f3f4f6;margin-bottom:8px;"></div>

                            {{-- SECONDARY ACTIONS --}}
                            <div class="appt-detail-secondary-row">

                                @if($detail->patient_id !== null && blank($detail->guest_patient_name))
                                    <a
                                        href="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl([
                                            'patient_id' => \App\Core\Support\EncryptedId::encode((int) $detail->patient_id),
                                        ], panel: 'physio') }}"
                                        class="appt-detail-secondary-btn"
                                    >
                                        <i class="ti ti-user" aria-hidden="true" style="font-size:13px;"></i>
                                        View Patient
                                    </a>
                                @endif

                                @if($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled)
                                    <button
                                        type="button"
                                        class="appt-detail-secondary-btn"
                                        x-bind:disabled="appointmentActionSubmitting"
                                        x-on:click="runWire('appointmentActionSubmitting', () => $wire.rescheduleToActive({{ $detail->id }}))"
                                    >
                                        <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="↩ Mark scheduled" busy-label="Updating…" />
                                    </button>
                                @endif

                                <button
                                    type="button"
                                    class="appt-detail-secondary-btn"
                                    x-bind:disabled="appointmentActionSubmitting"
                                    x-on:click="openEditAppointment(@js($editEncryptedId))"
                                >
                                    <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Edit" busy-label="Opening…" />
                                </button>

                                <button
                                    type="button"
                                    class="appt-detail-secondary-btn danger"
                                    x-bind:disabled="appointmentActionSubmitting || appointmentDeleteSubmitting"
                                    x-on:click="openDeleteAppointmentModal({{ $detail->id }}, @js($patientName !== '' ? $patientName : 'this patient'))"
                                >
                                    Delete
                                </button>

                                <button
                                    type="button"
                                    class="appt-detail-secondary-btn"
                                    x-bind:disabled="appointmentActionSubmitting"
                                    x-on:click="showDetail = false; $wire.closeDetail()"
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