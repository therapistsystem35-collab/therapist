<x-filament-panels::page>

@php
    $appointmentsCalendarJs = public_path('js/filament/appointments-calendar.bundle.js');
@endphp
@if (file_exists($appointmentsCalendarJs))
<script
    src="{{ asset('js/filament/appointments-calendar.bundle.js') }}?v={{ filemtime($appointmentsCalendarJs) }}"
    nonce="{{ $cspNonce ?? '' }}"
></script>
@else
@vite(['resources/js/filament/appointments-calendar.js'])
@endif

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
@script
<script>
(() => {
    const appointmentFields = @js([
        'newDate',
        'newTimeHour',
        'newTimeMinute',
        'newTimePeriod',
        'newDuration',
        'newType',
        'newLocationType',
        'newNotes',
        'newPatient',
        'selectedPatientId',
        'selectedPatientLabel',
    ]);

    window.physioAppointmentsPage = () => ({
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
        legendsModalOpen: false,
        init() {
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'appointment',
                key: (wire) => wire.isEditing ? `modal-appointment:${wire.editingApptId}` : 'modal-appointment:new',
                fields: appointmentFields,
                alpineShow: 'appointmentModalOpen',
                wireResetMethod: 'resetAppointmentForm',
                isSubmitting: (c) => c.saveAppointmentSubmitting,
                snapshotExtra: (wire) => ({ isEditing: wire.isEditing }),
                applyExtra: (wire, draft) => {
                    if (Object.prototype.hasOwnProperty.call(draft, 'isEditing')) {
                        wireSet(wire, 'isEditing', draft.isEditing);
                    }
                },
            }));
        },
        closeLegendsModal() {
            this.legendsModalOpen = false;
        },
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
        openAppointmentCreateModal(fromCalendar = false) {
            this.saveAppointmentSubmitting = false;
            this.appointmentModalOpen = true;
            this.appointmentDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft && ! fromCalendar) {
                    await $wire.openSlideover();
                }
            });
        },
        openEditAppointment(encryptedId) {
            if (this.appointmentActionSubmitting) return;
            this.appointmentActionSubmitting = true;
            $wire.openEdit(encryptedId)
                .then(() => {
                    this.showDetail = false;
                    this.appointmentModalOpen = true;
                    this.$nextTick(() => {
                        const form = document.querySelector('#appointment-form form[data-appt-form]');
                        if (this.appointmentDraftHasStored($wire)) {
                            this.appointmentDraftRestore($wire);
                        } else if (form && typeof window.theralinkSyncWireToFormFields === 'function') {
                            window.theralinkSyncWireToFormFields($wire, form);
                        }
                    });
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
    });

    const wireSet = (wire, field, value) => {
        if (typeof wire.set === 'function') {
            wire.set(field, value, false);
            return;
        }
        wire[field] = value;
    };
})();
</script>
@endscript

<div
    class="cal-wrap appointments-page"
    x-data="window.physioAppointmentsPage ? physioAppointmentsPage() : {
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
        legendsModalOpen: false,
    }"
    x-on:open-appointment-modal.window="openAppointmentCreateModal(true)"
    x-on:open-appointment-detail.window="showDetail = true"
    x-on:close-appointment-modal.window="appointmentModalOpen = false; saveAppointmentSubmitting = false; typeof appointmentDraftHandleSaved === 'function' && appointmentDraftHandleSaved($wire)"
    x-effect="document.body.style.overflow = (appointmentModalOpen || showDetail || deleteAppointmentModalOpen || legendsModalOpen) ? 'hidden' : ''"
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
            <button type="button" class="btn-add" x-on:click="openAppointmentCreateModal()">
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

        <div class="cal-toolbar-right">
            <button
                type="button"
                class="appt-legends-btn"
                x-on:click="legendsModalOpen = true"
            >
                <x-physio.icon name="info-circle" class="appt-icon appt-icon--sm" aria-hidden="true" />
                View legends
            </button>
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
        if (typeof window.__apptCalendarInstall === 'function') {
            window.__apptCalendarInstall($wire);
        }
        </script>
        @endscript

    </div>{{-- /cal-card --}}

    @include('filament.physio.pages.partials.appointment-form-modal')

    <x-form-modal
        title="Appointment legends"
        subtitle="Calendar status, type, and location keys."
        alpine-show="legendsModalOpen"
        alpine-close-method="closeLegendsModal"
        dialog-id="appointment-legends"
        modal-class="appt-legends-modal"
    >
        <div class="appt-legends-dialog">
            <section class="appt-legends-dialog__group" aria-labelledby="appt-legends-status-heading">
                <h3 id="appt-legends-status-heading" class="appt-legends-dialog__title">Status</h3>
                <div class="appt-legends-dialog__items">
                    <div class="leg"><div class="leg-dot leg-dot--scheduled"></div> Scheduled</div>
                    <div class="leg"><div class="leg-dot leg-dot--completed"></div> Completed</div>
                    <div class="leg"><div class="leg-dot leg-dot--missed"></div> Missed</div>
                    <div class="leg"><div class="leg-dot leg-dot--cancelled"></div> Cancelled</div>
                </div>
            </section>

            <section class="appt-legends-dialog__group" aria-labelledby="appt-legends-type-heading">
                <h3 id="appt-legends-type-heading" class="appt-legends-dialog__title">Type</h3>
                <div class="appt-legends-dialog__items">
                    <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-initial"></div> Initial</div>
                    <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-followup"></div> Follow-up</div>
                    <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-reassessment"></div> Re-assessment</div>
                    <div class="leg"><div class="leg-dot leg-dot--square leg-dot--type-discharge"></div> Discharge</div>
                </div>
            </section>

            <section class="appt-legends-dialog__group" aria-labelledby="appt-legends-location-heading">
                <h3 id="appt-legends-location-heading" class="appt-legends-dialog__title">Location</h3>
                <div class="appt-legends-dialog__items">
                    <div class="leg">
                        <x-physio.icon name="building" class="appt-icon appt-icon--xs appt-icon--muted appt-loc-legend-icon" aria-hidden="true" />
                        Clinic
                    </div>
                    <div class="leg">
                        <x-physio.icon name="home" class="appt-icon appt-icon--xs appt-icon--muted appt-loc-legend-icon" aria-hidden="true" />
                        Private
                    </div>
                </div>
            </section>
        </div>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeLegendsModal()"
            >
                Close
            </button>
        </div>
    </x-form-modal>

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

    @include('filament.physio.pages.partials.appointment-detail-modal', [
        'showEdit' => true,
        'showViewPatient' => true,
    ])

</div>{{-- /cal-wrap --}}
</x-filament-panels::page>