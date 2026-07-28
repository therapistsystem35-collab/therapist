<x-filament-panels::page>

@vite(['resources/js/filament/appointments-calendar.js'])

@push('styles')
<link
    rel="stylesheet"
    href="{{ asset('css/filament/Physio/Pages/appointments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments.css')) }}"
>
<link
    rel="stylesheet"
    href="{{ asset('css/filament/Physio/Pages/appointments-fullcalendar.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments-fullcalendar.css')) }}"
>
@endpush
{{-- ═══════════════════════════════════════════════════════════════
     ROOT ALPINE COMPONENT — all UI state lives here
     Livewire handles: navigation, search, filtering, appointment form data
     Alpine handles: view toggle, modal open/close (no server round-trip)
═══════════════════════════════════════════════════════════════ --}}
<div
    class="cal-wrap appointments-page"
    x-data="{
        calView: @entangle('calendarView'),
        currentYear: @entangle('currentYear'),
        currentMonth: @entangle('currentMonth'),
        currentDay: @entangle('currentDay'),
        appointmentModalOpen: false,
        showDetail: @entangle('showDetail'),
        saveAppointmentSubmitting: false,
        appointmentActionSubmitting: false,
        deleteAppointmentModalOpen: false,
        pendingDeleteAppointmentId: null,
        pendingDeleteAppointmentName: '',
        appointmentDeleteSubmitting: false,
        safeDay() {
            var daysInMonth = new Date(this.currentYear, this.currentMonth, 0).getDate();
            return Math.min(Math.max(1, this.currentDay || 1), daysInMonth);
        },
        anchorDate() {
            return new Date(this.currentYear, this.currentMonth - 1, this.safeDay());
        },
        fmtMonthDay(date, withYear) {
            var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            var label = months[date.getMonth()] + ' ' + String(date.getDate()).padStart(2, '0');
            return withYear ? (label + ', ' + date.getFullYear()) : label;
        },
        calendarTitleFull() {
            var date = this.anchorDate();
            if (this.calView === 'month') {
                var months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
                return months[date.getMonth()] + ' ' + date.getFullYear();
            }
            if (this.calView === 'week') {
                var sunday = new Date(date);
                sunday.setDate(date.getDate() - date.getDay());
                var saturday = new Date(sunday);
                saturday.setDate(sunday.getDate() + 6);
                return this.fmtMonthDay(sunday, false) + ' – ' + this.fmtMonthDay(saturday, true);
            }
            var days = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
            var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            return days[date.getDay()] + ', ' + months[date.getMonth()] + ' ' + String(date.getDate()).padStart(2, '0') + ' ' + date.getFullYear();
        },
        calendarTitleShort() {
            var date = this.anchorDate();
            if (this.calView === 'month') {
                var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
                return months[date.getMonth()] + ' ' + date.getFullYear();
            }
            if (this.calView === 'week') {
                var sunday = new Date(date);
                sunday.setDate(date.getDate() - date.getDay());
                var saturday = new Date(sunday);
                saturday.setDate(sunday.getDate() + 6);
                return this.fmtMonthDay(sunday, false) + ' – ' + this.fmtMonthDay(saturday, false);
            }
            var days = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
            var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            return days[date.getDay()] + ', ' + months[date.getMonth()] + ' ' + date.getDate();
        },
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
                    // Close confirm + detail after success (do not call
                    // closeDeleteAppointmentModal while submitting — it no-ops).
                    this.showDetail = false;
                    this.deleteAppointmentModalOpen = false;
                    this.pendingDeleteAppointmentId = null;
                    this.pendingDeleteAppointmentName = '';
                })
                .finally(() => {
                    this.appointmentDeleteSubmitting = false;
                });
        },
        apptChangeView(view) {
            this.calView = view;
            $wire.changeCalendarView(view);
            var fcView = { month: 'dayGridMonth', week: 'timeGridWeek', day: 'timeGridDay' }[view] || 'timeGridDay';
            if (window.__apptCalendar) {
                window.__apptCalendar.changeView(fcView);
            }
            if (window.__apptApplyScrollMode) {
                window.__apptApplyScrollMode(view);
            }
        },
    }"
    x-on:open-appointment-modal.window="appointmentModalOpen = true"
    x-on:open-appointment-detail.window="showDetail = true"
    x-on:close-appointment-modal.window="appointmentModalOpen = false; saveAppointmentSubmitting = false"
    x-effect="document.body.style.overflow = (appointmentModalOpen || showDetail || deleteAppointmentModalOpen) ? 'hidden' : ''"
>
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
                <x-physio.icon name="calendar-event" class="appt-icon appt-icon--lg" aria-hidden="true" />
            </div>
            <div>
                <div class="stat-label">Today's appointments</div>
                <div class="stat-value">{{ $this->getTodayCount() }}</div>
            </div>
        </div>

        {{-- Stat card 2: Remaining this week --}}
        <div class="stat-card">
            <div class="stat-icon green">
                <x-physio.icon name="calendar-week" class="appt-icon appt-icon--lg" aria-hidden="true" />
            </div>
            <div>
                <div class="stat-label">Scheduled remaining</div>
                <div class="stat-value">{{ $this->getRemainingWeekCount() }}</div>
            </div>
        </div>

        {{-- Stat card 3: Missed this week --}}
        <div class="stat-card">
            <div class="stat-icon red">
                <x-physio.icon name="user-x" class="appt-icon appt-icon--lg" aria-hidden="true" />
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
                <x-physio.icon name="plus" class="appt-icon appt-icon--sm" aria-hidden="true" />Add Appointment
            </button>

            {{-- Patient search (toolbar filter — separate from slide-over search).
                 Results + open state are Alpine-driven from $wire so Livewire remorph
                 does not leave the dropdown stuck closed (Pattern D). --}}
            <div
                class="search-wrap appt-search"
                wire:key="appt-toolbar-patient-search"
                x-data="{
                    open: false,
                    syncOpenFromWire() {
                        const results = this.$wire.toolbarPatientResults || [];
                        if (Array.isArray(results) && results.length > 0) {
                            this.open = true;
                        }
                    },
                    init() {
                        this.syncOpenFromWire();
                        this.$wire.$watch('toolbarPatientResults', () => this.syncOpenFromWire());
                        this.$wire.$watch('toolbarSelectedPatientId', (id) => {
                            if (Number(id) > 0) {
                                this.open = false;
                            }
                        });
                    },
                }"
            >
                {{-- Field shell only — clear/search icons position against the input,
                     not against the wrap (dropdown used to pull clear off-center). --}}
                <div class="appt-search__field">
                    <x-physio.icon name="search" class="appt-icon appt-icon--md appt-icon--muted appt-search__icon" aria-hidden="true" />
                    <input
                        type="text"
                        class="search-input"
                        placeholder="Search patient..."
                        wire:model.live.debounce.300ms="toolbarPatientSearch"
                        x-on:focus="open = true"
                        x-on:click.outside="open = false"
                        autocomplete="off"
                        aria-label="Filter calendar by patient"
                        aria-autocomplete="list"
                        aria-expanded="false"
                        x-bind:aria-expanded="open ? 'true' : 'false'"
                        x-bind:class="{
                            'search-input--selected': Number($wire.toolbarSelectedPatientId) > 0,
                            'search-input--has-clear': Number($wire.toolbarSelectedPatientId) > 0
                                || String($wire.toolbarPatientSearch || '').length > 0,
                        }"
                    >

                    <button
                        type="button"
                        wire:click="clearToolbarPatient"
                        class="appt-search-clear"
                        title="Clear patient filter"
                        aria-label="Clear patient filter"
                        x-show="Number($wire.toolbarSelectedPatientId) > 0
                            || String($wire.toolbarPatientSearch || '').length > 0"
                        x-cloak
                    >
                        <x-physio.icon name="x-mark" class="appt-icon appt-icon--sm appt-icon--muted" aria-hidden="true" />
                    </button>
                </div>

                <div
                    class="appt-toolbar-patient-dropdown"
                    x-show="open && ($wire.toolbarPatientResults || []).length > 0"
                    x-cloak
                    role="listbox"
                >
                    <template x-for="result in ($wire.toolbarPatientResults || [])" :key="result.id">
                        <div
                            role="option"
                            class="appt-toolbar-patient-dropdown__row"
                            x-on:mousedown.prevent="open = false; $wire.selectToolbarPatient(result.id, result.name)"
                        >
                            <div class="appt-toolbar-patient-dropdown__name" x-text="result.name"></div>
                            <div
                                class="appt-toolbar-patient-dropdown__phone"
                                x-show="result.phone"
                                x-text="result.phone"
                                x-cloak
                            ></div>
                        </div>
                    </template>
                </div>

                <div
                    class="appt-toolbar-patient-empty"
                    x-show="open
                        && String($wire.toolbarPatientSearch || '').length >= 2
                        && ($wire.toolbarPatientResults || []).length === 0
                        && Number($wire.toolbarSelectedPatientId) === 0"
                    x-cloak
                >
                    No patients found.
                </div>
            </div>

            {{-- Status filter --}}
            <select class="status-select" wire:model.live="statusFilter" aria-label="Filter by status">
                <option value="all">All Statuses</option>
                <option value="scheduled">Scheduled</option>
                <option value="completed">Completed</option>
                <option value="cancelled">Cancelled</option>
                <option value="missed">Missed</option>
            </select>

            {{-- Location filter — same Pattern D wiring as statusFilter --}}
            <select class="status-select" wire:model.live="locationFilter" aria-label="Filter by location">
                <option value="all">All Locations</option>
                <option value="clinic">Clinic</option>
                <option value="private">Private</option>
            </select>
        </div>
    </div>

    {{-- ── CALENDAR CARD ───────────────────────────────────────────── --}}
    <div class="cal-card" x-bind:class="{ 'cal-card--timegrid': calView !== 'month' }">

        <div class="cal-toolbar-sticky">
        {{-- Header --}}
        <div class="cal-header">
            <div class="cal-header-left">
                {{-- Prev --}}
                <button class="nav-btn" wire:click="navigatePrev" aria-label="Previous">
                    <x-physio.icon name="chevron-left" class="appt-icon appt-icon--md" aria-hidden="true" />
                </button>
                {{-- Next --}}
                <button class="nav-btn" wire:click="navigateNext" aria-label="Next">
                    <x-physio.icon name="chevron-right" class="appt-icon appt-icon--md" aria-hidden="true" />
                </button>
                {{-- Today --}}
                <button class="today-btn" wire:click="goToday">Today</button>
                {{-- Title: Alpine-driven so month/week/day tabs update instantly
                     without remorphing the FullCalendar island. --}}
                <span class="cal-title" wire:ignore>
                    <span class="appt-nav-date-full" x-text="calendarTitleFull()">{{ $this->getCalendarTitle() }}</span>
                    <span class="appt-nav-date-short" x-text="calendarTitleShort()">{{ \Carbon\Carbon::parse($this->getCalendarAnchorDate())->format('D, M j') }}</span>
                </span>
            </div>

            {{-- View tabs + week-only export. Wrapping the tabs and the export
                 button in a flex container keeps the export tucked next to the
                 tab strip on desktop and lets the responsive `.cal-header`
                 stack absorb both on mobile without layout breaks. --}}
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <div class="view-tabs" role="tablist">
                    <button
                        type="button"
                        class="view-tab"
                        :class="{ active: calView === 'month' }"
                        x-on:click="apptChangeView('month')"
                        role="tab"
                        :aria-selected="calView === 'month'"
                    >Month</button>
                    <button
                        type="button"
                        class="view-tab"
                        :class="{ active: calView === 'week' }"
                        x-on:click="apptChangeView('week')"
                        role="tab"
                        :aria-selected="calView === 'week'"
                    >Week</button>
                    <button
                        type="button"
                        class="view-tab"
                        :class="{ active: calView === 'day' }"
                        x-on:click="apptChangeView('day')"
                        role="tab"
                        :aria-selected="calView === 'day'"
                    >Day</button>
                </div>

                {{-- Per-view print buttons. The export surface is view-scoped:
                     Day / Week / Month each print the matching range. x-show keys
                     to Alpine `calView` (synced via changeCalendarView). --}}
                <a
                    href="{{ route('filament.physio.exports.appointments.day', [
                        'year' => $currentYear,
                        'month' => $currentMonth,
                        'day' => $currentDay,
                    ]) }}"
                    class="appt-export-btn"
                    x-show="calView === 'day'"
                    x-cloak
                    title="Print today's schedule as PDF"
                    aria-label="Print today's schedule as PDF"
                >
                    <x-physio.icon name="printer" class="appt-icon appt-icon--xs" aria-hidden="true" />
                    <span>Print Day</span>
                </a>

                <a
                    href="{{ route('filament.physio.exports.appointments.week', [
                        'year' => $currentYear,
                        'month' => $currentMonth,
                        'day' => $currentDay,
                    ]) }}"
                    class="appt-export-btn"
                    x-show="calView === 'week'"
                    x-cloak
                    title="Export this week's schedule as PDF"
                    aria-label="Export this week's schedule as PDF"
                >
                    <x-physio.icon name="download" class="appt-icon appt-icon--xs" aria-hidden="true" />
                    <span>Export week</span>
                </a>

                <a
                    href="{{ route('filament.physio.exports.appointments.month', [
                        'year' => $currentYear,
                        'month' => $currentMonth,
                    ]) }}"
                    class="appt-export-btn"
                    x-show="calView === 'month'"
                    x-cloak
                    title="Export this month's schedule as PDF"
                    aria-label="Export this month's schedule as PDF"
                >
                    <x-physio.icon name="download" class="appt-icon appt-icon--xs" aria-hidden="true" />
                    <span>Export month</span>
                </a>
            </div>
        </div>

        {{-- Status legend — four dots, one per enum case. Inline colors keep
             this self-contained even if the page-level CSS forgets a class. --}}
        <div class="legend-bar" aria-hidden="true">
            <span class="legend-bar__label">STATUS:</span>
            <div class="leg"><div class="leg-dot leg-dot--scheduled"></div> Scheduled</div>
            <div class="leg"><div class="leg-dot leg-dot--completed"></div> Completed</div>
            <div class="leg"><div class="leg-dot leg-dot--missed"></div> Missed</div>
            <div class="leg"><div class="leg-dot leg-dot--cancelled"></div> Cancelled</div>
        </div>

        {{-- Type legend — colour key for appointment type (detail / filters).
             Event cards use status fill + left border only. --}}
        <div
            class="legend-bar legend-bar--types"
            x-show="calView !== 'month'"
            x-cloak
            aria-hidden="true"
        >
            <span class="legend-bar__label">TYPE:</span>
            <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-initial"></div> Initial</div>
            <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-followup"></div> Follow-up</div>
            <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-reassessment"></div> Re-assessment</div>
            <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-discharge"></div> Discharge</div>
        </div>

        {{-- Location legend — icon-based (no colored dots; avoids STATUS/TYPE hue collision). --}}
        <div class="legend-bar legend-bar--locations" aria-hidden="true">
            <span class="legend-bar__label">LOCATION:</span>
            <div class="leg">
                <x-physio.icon name="building" class="appt-icon appt-icon--xs appt-icon--muted appt-loc-legend-icon" aria-hidden="true" />
                Clinic
            </div>
            <div class="leg">
                <x-physio.icon name="home" class="appt-icon appt-icon--xs appt-icon--muted appt-loc-legend-icon" aria-hidden="true" />
                Private
            </div>
        </div>
        </div>{{-- /cal-toolbar-sticky --}}

        @php
            $calendarConfig = [
                'initialView'  => $this->getFullCalendarViewName(),
                'initialDate'  => $this->getCalendarAnchorDate(),
                'calendarView' => $calendarView,
            ];
        @endphp
        <script
            type="application/json"
            id="appt-calendar-config"
            wire:key="appt-cal-{{ $calendarView }}-{{ $currentYear }}-{{ $currentMonth }}-{{ $currentDay }}-{{ $statusFilter }}-{{ $locationFilter }}-{{ $toolbarSelectedPatientId }}"
        >@json($calendarConfig)</script>

        <div id="appt-fullcalendar" class="appt-fc-root" wire:ignore></div>

        @script
        <script nonce="{{ $cspNonce }}">
        (function () {
            var calendar = null;

            function getLib() {
                return window.FullCalendarLib || null;
            }

            function readConfig() {
                var el = document.getElementById('appt-calendar-config');
                if (!el || !el.textContent) {
                    return {};
                }
                try {
                    return JSON.parse(el.textContent);
                } catch (e) {
                    return {};
                }
            }

            function destroyCalendar() {
                if (calendar) {
                    calendar.destroy();
                    calendar = null;
                    window.__apptCalendar = null;
                }
            }

            function isTimeGridView(view) {
                return view === 'week' || view === 'day';
            }

            function computeTimeGridHeight() {
                var card = document.querySelector('.appointments-page .cal-card');
                var root = document.getElementById('appt-fullcalendar');
                if (!card || !root) {
                    return 520;
                }

                var toolbar = card.querySelector('.cal-toolbar-sticky');
                var toolbarH = toolbar ? toolbar.offsetHeight : 0;
                var top = card.getBoundingClientRect().top;
                var available = window.innerHeight - top - 24;

                return Math.max(520, available - toolbarH);
            }

            function applyScrollMode(view) {
                var isTimeGrid = isTimeGridView(view);
                var root = document.getElementById('appt-fullcalendar');
                if (!root) {
                    return;
                }

                if (!isTimeGrid) {
                    root.style.height = '';
                    if (calendar) {
                        calendar.setOption('height', 'auto');
                        calendar.setOption('expandRows', true);
                        calendar.updateSize();
                    }
                    return;
                }

                var height = computeTimeGridHeight();
                root.style.height = height + 'px';

                if (calendar) {
                    calendar.setOption('height', height);
                    calendar.setOption('expandRows', false);
                    calendar.updateSize();
                }
            }

            function refreshTimeGridLayout(view) {
                applyScrollMode(view);
                requestAnimationFrame(function () {
                    applyScrollMode(view);
                    if (calendar) {
                        calendar.updateSize();
                    }
                });
            }

            function scheduleLayoutRefresh(view) {
                refreshTimeGridLayout(view);
                setTimeout(function () { refreshTimeGridLayout(view); }, 50);
                setTimeout(function () { refreshTimeGridLayout(view); }, 250);
            }

            window.__apptApplyScrollMode = applyScrollMode;

            // One rAF-coalesced resize listener for our layout helper only — do not touch FullCalendar's own listeners.
            if (!window.__apptResizeBound) {
                window.__apptResizeBound = true;
                var resizeRaf = null;
                window.addEventListener('resize', function () {
                    if (resizeRaf !== null) {
                        return;
                    }
                    resizeRaf = requestAnimationFrame(function () {
                        resizeRaf = null;
                        if (!document.getElementById('appt-fullcalendar')) {
                            return;
                        }
                        var view = 'day';
                        var configEl = document.getElementById('appt-calendar-config');
                        if (configEl && configEl.textContent) {
                            try {
                                var cfg = JSON.parse(configEl.textContent);
                                if (cfg && cfg.calendarView) {
                                    view = cfg.calendarView;
                                }
                            } catch (e) {
                                // keep default view
                            }
                        }
                        if (typeof window.__apptApplyScrollMode === 'function') {
                            window.__apptApplyScrollMode(view);
                        }
                    });
                });
            }

            function buildCalendar() {
                var lib = getLib();
                if (!lib) {
                    return;
                }

                var config = readConfig();
                var view = config.calendarView || 'day';
                var isTimeGrid = isTimeGridView(view);
                var mountEl = document.getElementById('appt-fullcalendar');
                if (!mountEl) {
                    return;
                }

                destroyCalendar();

                var fcHeight = isTimeGrid ? computeTimeGridHeight() : 'auto';
                if (isTimeGrid) {
                    mountEl.style.height = fcHeight + 'px';
                } else {
                    mountEl.style.height = '';
                }

                calendar = new lib.Calendar(mountEl, {
                    plugins: [lib.dayGridPlugin, lib.timeGridPlugin, lib.interactionPlugin],
                    initialView: config.initialView || 'timeGridDay',
                    initialDate: config.initialDate || undefined,
                    headerToolbar: false,
                    firstDay: 0,
                    nowIndicator: true,
                    allDaySlot: false,
                    height: fcHeight,
                    expandRows: !isTimeGrid,
                    slotEventOverlap: true,
                    // Use "am"/"pm" (short) instead of FullCalendar's default "a"/"p" (narrow).
                    eventTimeFormat: {
                        hour: 'numeric',
                        minute: '2-digit',
                        omitZeroMinute: true,
                        meridiem: 'short',
                    },
                    slotLabelFormat: {
                        hour: 'numeric',
                        minute: '2-digit',
                        omitZeroMinute: true,
                        meridiem: 'short',
                    },
                    // Theme colors come from CSS classNames — disable FC default blue+white text.
                    eventBackgroundColor: 'transparent',
                    eventBorderColor: 'transparent',
                    eventTextColor: 'inherit',
                    // Narrow viewports: show fewer pills so "+N more" engages sooner.
                    dayMaxEvents: window.matchMedia('(max-width: 480px)').matches ? 1 : 3,
                    editable: true,
                    eventDurationEditable: true,
                    eventAllow: function (dropInfo, draggedEvent) {
                        return draggedEvent.extendedProps.status === 'scheduled';
                    },
                    events: function (info) {
                        return $wire.getCalendarEvents(info.startStr, info.endStr);
                    },
                    dateClick: function (info) {
                        var dateStr = info.dateStr.slice(0, 10);
                        $wire.openSlideoverForDate(dateStr).then(function () {
                            window.dispatchEvent(new CustomEvent('open-appointment-modal'));
                        });
                    },
                    eventClick: function (info) {
                        info.jsEvent.preventDefault();
                        var appointmentId = info.event.extendedProps.appointment_id;
                        if (!appointmentId) {
                            return;
                        }
                        $wire.openDetail(appointmentId).then(function () {
                            window.dispatchEvent(new CustomEvent('open-appointment-detail'));
                        });
                    },
                    eventDrop: function (info) {
                        var id = info.event.extendedProps.appointment_id;
                        var start = info.event.start;
                        if (!id || !start) {
                            info.revert();
                            return;
                        }
                        var newDate = start.getFullYear() + '-'
                            + String(start.getMonth() + 1).padStart(2, '0') + '-'
                            + String(start.getDate()).padStart(2, '0');
                        var newTime = String(start.getHours()).padStart(2, '0') + ':'
                            + String(start.getMinutes()).padStart(2, '0');
                        $wire.rescheduleFromCalendar(id, newDate, newTime).then(function (ok) {
                            if (ok === false) {
                                info.revert();
                            }
                        });
                    },
                    eventResize: function (info) {
                        var id = info.event.extendedProps.appointment_id;
                        var start = info.event.start;
                        var end = info.event.end;
                        if (!id || !start || !end) {
                            info.revert();
                            return;
                        }
                        var newDuration = Math.round((end - start) / 60000);
                        if (newDuration < 1) {
                            info.revert();
                            return;
                        }
                        var newDate = start.getFullYear() + '-'
                            + String(start.getMonth() + 1).padStart(2, '0') + '-'
                            + String(start.getDate()).padStart(2, '0');
                        var newTime = String(start.getHours()).padStart(2, '0') + ':'
                            + String(start.getMinutes()).padStart(2, '0');
                        $wire.resizeFromCalendar(id, newDate, newTime, newDuration).then(function (ok) {
                            if (ok === false) {
                                info.revert();
                            }
                        });
                    },
                });

                calendar.render();
                window.__apptCalendar = calendar;
                scheduleLayoutRefresh(view);
            }

            function refetchEvents() {
                if (calendar) {
                    calendar.refetchEvents();
                }
            }

            function syncNavigation(payload) {
                if (!calendar || !payload) {
                    return;
                }
                if (payload.date) {
                    calendar.gotoDate(payload.date);
                }
                if (payload.view) {
                    calendar.changeView(payload.view);
                    var viewMap = {
                        dayGridMonth: 'month',
                        timeGridWeek: 'week',
                        timeGridDay: 'day',
                    };
                    applyScrollMode(viewMap[payload.view] || 'day');
                }
            }

            function initCalendar() {
                if (!document.getElementById('appt-fullcalendar')) {
                    return;
                }

                function boot() {
                    if (!document.getElementById('appt-fullcalendar')) {
                        return;
                    }
                    if (getLib()) {
                        buildCalendar();
                        return true;
                    }
                    return false;
                }

                if (boot()) {
                    scheduleLayoutRefresh(readConfig().calendarView || 'day');
                    return;
                }

                var onLibReady = function () {
                    boot();
                };

                window.addEventListener('fullcalendar-lib-ready', onLibReady);

                var attempts = 0;
                var poll = setInterval(function () {
                    if (boot()) {
                        clearInterval(poll);
                        window.removeEventListener('fullcalendar-lib-ready', onLibReady);
                        scheduleLayoutRefresh(readConfig().calendarView || 'day');
                    } else if (++attempts >= 100) {
                        clearInterval(poll);
                        window.removeEventListener('fullcalendar-lib-ready', onLibReady);
                    }
                }, 50);
            }

            window.__apptCalendarBoot = initCalendar;

            initCalendar();
            function onAppointmentsNavigated() {
                if (!document.getElementById('appt-fullcalendar')) {
                    return;
                }
                initCalendar();
                setTimeout(initCalendar, 100);
                setTimeout(function () {
                    var config = readConfig();
                    scheduleLayoutRefresh(config.calendarView || 'day');
                }, 300);
            }
            if (window.__apptNavHandler) {
                document.removeEventListener('livewire:navigated', window.__apptNavHandler);
            }
            window.__apptNavHandler = onAppointmentsNavigated;
            document.addEventListener('livewire:navigated', onAppointmentsNavigated);

            $wire.on('appointments-updated', function () {
                setTimeout(refetchEvents, 30);
            });

            $wire.on('appointments-calendar-sync', function () {
                var payload = arguments[0];
                if (payload && payload.detail) {
                    payload = payload.detail;
                }
                if (Array.isArray(payload)) {
                    payload = payload[0] || {};
                }
                setTimeout(function () {
                    syncNavigation(payload || {});
                }, 30);
            });
        })();
        </script>
        @endscript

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
                                <x-physio.icon name="x-mark" class="appt-icon appt-icon--md" aria-hidden="true" />
                            </button>
                        </div>
                        <div class="dc-body">
                            <div class="dc-row">
                                <x-physio.icon name="tag" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                                <div class="dc-row__content">
                                    <span class="dc-row__label">Type</span>
                                    <span class="d-type-badge {{ $typeClass }}">{{ $detail->type->label() }}</span>
                                </div>
                            </div>
                            <div class="dc-row">
                                <x-physio.icon name="map-pin" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                                <div class="dc-row__content">
                                    <span class="dc-row__label">Location</span>
                                    <span class="appt-loc-badge">
                                        <x-physio.icon
                                            :name="$detail->location_type === \App\Domains\Appointments\Enums\AppointmentLocationType::Private ? 'home' : 'building'"
                                            class="appt-icon appt-icon--xs appt-icon--muted"
                                            aria-hidden="true"
                                        />
                                        {{ $detail->location_type->label() }}
                                    </span>
                                </div>
                            </div>
                            <div class="dc-row">
                                <x-physio.icon name="status-dot" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                                <div class="dc-row__content">
                                    <span class="dc-row__label">Status</span>
                                    <span class="d-status-pill {{ $statusValue }}">
                                        {{ $detail->status->label() }}
                                    </span>
                                </div>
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
                                    <x-physio.icon name="phone" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                                    <div class="dc-row__content">
                                        <span class="dc-row__label">Phone</span>
                                        <a
                                            href="tel:{{ $detail->patient->user->phone }}"
                                            class="dc-row__link"
                                        >
                                            @phoneDisplay($detail->patient->user->phone)
                                        </a>
                                    </div>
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
                                <div class="dc-row dc-row--top">
                                    <x-physio.icon name="clock" class="appt-icon appt-icon--md appt-icon--muted appt-icon--align-top" aria-hidden="true" />
                                    <div class="dc-row__content">
                                        <span class="dc-row__label">Last session</span>
                                        <div class="dc-row__value">
                                            {{ $lastSession->session_date->format('M j, Y') }}
                                            @if(! is_null($painPre))
                                                &nbsp;·&nbsp;
                                                <span class="dc-row__pain" style="color:{{ $painColor((int) $painPre) }};">
                                                    Pain {{ (int) $painPre }}/10
                                                </span>
                                                @if(! is_null($painPost))
                                                    →
                                                    <span class="dc-row__pain" style="color:{{ $painColor((int) $painPost) }};">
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
                                <div class="dc-row dc-row--top">
                                    <x-physio.icon name="note" class="appt-icon appt-icon--md appt-icon--muted appt-icon--align-top" aria-hidden="true" />
                                    <div class="dc-row__content">
                                        <span class="dc-row__label">Notes</span>
                                        <span class="dc-row__value dc-row__value--muted">{{ $detail->notes }}</span>
                                    </div>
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
                                        <x-physio.icon name="user" class="appt-icon appt-icon--sm" aria-hidden="true" />
                                        View Patient
                                    </a>
                                @endif

                                @if(
                                    $detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Scheduled
                                    && ! $detail->isPast()
                                )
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