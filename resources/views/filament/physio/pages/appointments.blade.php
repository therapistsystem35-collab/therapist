<x-filament-panels::page>
@include('filament.physio.partials.modal-draft-js')

@push('styles')
<link
    rel="stylesheet"
    href="{{ asset('css/filament/Physio/Pages/appointments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments.css')) }}"
>
<link
    rel="stylesheet"
    href="{{ asset('css/filament/Physio/Pages/appointments-fullcalendar.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments-fullcalendar.css')) }}"
>
@if (config('booking.enabled'))
<link
    rel="stylesheet"
    href="{{ asset('css/filament/Physio/Pages/booking-requests.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/booking-requests.css')) }}"
>
@endif
@endpush
{{-- ═══════════════════════════════════════════════════════════════
     ROOT ALPINE COMPONENT — all UI state lives here
     Livewire handles: navigation, search, filtering, appointment form data
     Alpine handles: view toggle, modal open/close (no server round-trip)
═══════════════════════════════════════════════════════════════ --}}
@script
<script>
(() => {
    window.physioAppointmentsPage = () => ({
        calView: @entangle('calendarView'),
        currentYear: @entangle('currentYear'),
        currentMonth: @entangle('currentMonth'),
        currentDay: @entangle('currentDay'),
        appointmentModalOpen: false,
        isEditingLocal: false,
        editingEditId: '',
        formDraft: {},
        patientPickerOpen: false,
        patientPickerOptionsLocal: [],
        defaultTherapistLocationId: @js($this->defaultTherapistLocationId()),
        showDetail: false,
        detail: null,
        detailLastSession: null,
        detailDaySessions: [],
        saveAppointmentSubmitting: false,
        appointmentActionSubmitting: false,
        deleteAppointmentModalOpen: false,
        pendingDeleteAppointmentId: null,
        pendingDeleteAppointmentName: '',
        appointmentDeleteSubmitting: false,
        legendsModalOpen: false,
        calendarCapacityOpen: false,
        calendarCapacitySubmitting: false,
        calendarBooting: true,
        bookingWire() {
            return window.theralinkAppointmentBookingWire?.() ?? null;
        },
        init() {
            this.formDraft = this.defaultAppointmentDraft();
            if (document.getElementById('appt-fullcalendar')) {
                this.calendarBooting = true;
                this._onCalendarBooting = () => { this.calendarBooting = true; };
                this._onCalendarReady = () => { this.calendarBooting = false; };
                window.addEventListener('appt-calendar-booting', this._onCalendarBooting);
                window.addEventListener('appt-calendar-ready', this._onCalendarReady);
            }
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'appointment',
                key: (wire, component) => component.isEditingLocal
                    ? `modal-appointment:${component.editingEditId}`
                    : 'modal-appointment:new',
                fields: [],
                alpineShow: 'appointmentModalOpen',
                wireResetMethod: 'resetAppointmentForm',
                isSubmitting: (c) => c.saveAppointmentSubmitting,
                snapshotExtra: (wire, component) => ({
                    isEditingLocal: component.isEditingLocal,
                    editingEditId: component.editingEditId,
                    formDraft: Object.assign({}, component.formDraft),
                }),
                applyExtra: (wire, draft, component) => {
                    if (Object.prototype.hasOwnProperty.call(draft, 'isEditingLocal')) {
                        component.isEditingLocal = Boolean(draft.isEditingLocal);
                    }
                    if (Object.prototype.hasOwnProperty.call(draft, 'editingEditId')) {
                        component.editingEditId = draft.editingEditId || '';
                    }
                    if (draft.formDraft && typeof draft.formDraft === 'object') {
                        component.formDraft = Object.assign(
                            {},
                            component.defaultAppointmentDraft(),
                            draft.formDraft,
                        );
                    }
                },
            }));
        },
        destroy() {
            if (this._onCalendarBooting) {
                window.removeEventListener('appt-calendar-booting', this._onCalendarBooting);
            }
            if (this._onCalendarReady) {
                window.removeEventListener('appt-calendar-ready', this._onCalendarReady);
            }
        },
        currentDateStr() {
            const year = Number(this.currentYear);
            const month = String(Number(this.currentMonth)).padStart(2, '0');
            const day = String(this.safeDay()).padStart(2, '0');

            return `${year}-${month}-${day}`;
        },
        defaultAppointmentDraft(dateStr = null) {
            return {
                newDate: dateStr || this.currentDateStr(),
                newTimeHour: '9',
                newTimeMinute: '00',
                newTimePeriod: 'AM',
                newDuration: '45',
                newType: 'followup',
                newLocationType: 'clinic',
                newTherapistLocationId: this.defaultTherapistLocationId || '',
                newNotes: '',
                newPatient: '',
                selectedPatientId: 0,
                selectedPatientLabel: '',
                injuryId: 0,
                originalPatientId: 0,
            };
        },
        mapDetailToAppointmentDraft(detail) {
            const patientId = Number(detail?.patientId || 0);
            const patientName = String(detail?.patientName || '').trim();

            return {
                newDate: detail?.date || this.currentDateStr(),
                newTimeHour: String(detail?.timeHour || '9'),
                newTimeMinute: String(detail?.timeMinute || '00').padStart(2, '0'),
                newTimePeriod: detail?.timePeriod === 'PM' ? 'PM' : 'AM',
                newDuration: String(detail?.durationMinutes || 45),
                newType: detail?.type || 'followup',
                newLocationType: detail?.locationType || 'clinic',
                newTherapistLocationId: detail?.therapistLocationId
                    ? String(detail.therapistLocationId)
                    : (this.defaultTherapistLocationId || ''),
                newNotes: detail?.notes || '',
                newPatient: patientName,
                selectedPatientId: patientId,
                selectedPatientLabel: patientId > 0 ? patientName : '',
                injuryId: Number(detail?.injuryId || 0),
                originalPatientId: patientId,
            };
        },
        patientPickerOptions() {
            if (Array.isArray(this.patientPickerOptionsLocal) && this.patientPickerOptionsLocal.length > 0) {
                return this.patientPickerOptionsLocal;
            }

            const livewireOptions = this.bookingWire()?.patientPickerOptions;

            return Array.isArray(livewireOptions) ? livewireOptions : [];
        },
        filteredPatientPickerOptions() {
            const query = String(this.formDraft?.newPatient || '').trim().toLowerCase();
            const options = this.patientPickerOptions();
            const selectedId = Number(this.formDraft?.selectedPatientId || 0);
            const selectedLabel = String(this.formDraft?.selectedPatientLabel || '').trim().toLowerCase();

            // Linked profile: the input already shows that name. Treat it as
            // the current value, not a search, so Edit can browse everyone.
            if (selectedId > 0 && query === selectedLabel) {
                return options;
            }

            if (! query) {
                return options;
            }

            const queryDigits = query.replace(/\D/g, '');

            return options.filter((patient) => {
                const name = String(patient.name || '').toLowerCase();
                const phoneDigits = String(patient.phone || '').replace(/\D/g, '');

                return name.includes(query)
                    || (queryDigits.length >= 2 && phoneDigits.includes(queryDigits));
            });
        },
        showPatientPickerWalkIn() {
            return String(this.formDraft?.newPatient || '').trim().length >= 2
                && Number(this.formDraft?.selectedPatientId || 0) === 0;
        },
        showPatientPickerDropdown() {
            return this.patientPickerOpen && (
                this.filteredPatientPickerOptions().length > 0
                || this.showPatientPickerWalkIn()
                || this.patientPickerOptions().length === 0
            );
        },
        async openPatientPickerMenu() {
            this.patientPickerOpen = true;

            if (Array.isArray(this.patientPickerOptionsLocal) && this.patientPickerOptionsLocal.length > 0) {
                return;
            }

            const wire = this.bookingWire();
            if (! wire || typeof wire.openPatientPicker !== 'function') {
                return;
            }

            const options = await wire.openPatientPicker();
            this.patientPickerOptionsLocal = Array.isArray(options) ? options : [];
        },
        onAppointmentPatientInput(event) {
            this.formDraft.newPatient = event.target.value;
            this.patientPickerOpen = true;

            if (
                Number(this.formDraft.selectedPatientId || 0) > 0
                && String(this.formDraft.newPatient || '').trim() !== String(this.formDraft.selectedPatientLabel || '').trim()
            ) {
                this.formDraft.selectedPatientId = 0;
                this.formDraft.selectedPatientLabel = '';
            }

            this.syncPatientSelectionFromTypedName();
        },
        syncPatientSelectionFromTypedName() {
            const typed = String(this.formDraft?.newPatient || '').trim();

            if (typed === '' || Number(this.formDraft?.selectedPatientId || 0) > 0) {
                return;
            }

            const needle = typed.toLowerCase();
            const exactMatches = this.patientPickerOptions().filter(
                (patient) => String(patient.name || '').trim().toLowerCase() === needle,
            );

            if (exactMatches.length === 1) {
                this.selectAppointmentPatient(exactMatches[0]);
            }
        },
        onAppointmentPatientKeydown(event) {
            if (event.key !== 'Enter') {
                return;
            }

            if (! this.patientPickerOpen) {
                return;
            }

            const typed = String(this.formDraft?.newPatient || '').trim().toLowerCase();
            const exactMatches = this.filteredPatientPickerOptions().filter(
                (patient) => String(patient.name || '').trim().toLowerCase() === typed,
            );

            if (exactMatches.length === 1) {
                event.preventDefault();
                this.selectAppointmentPatient(exactMatches[0]);
            }
        },
        selectAppointmentPatient(result) {
            this.formDraft.newPatient = result.name;
            this.formDraft.selectedPatientId = Number(result.id || 0);
            this.formDraft.selectedPatientLabel = result.name;
            this.patientPickerOpen = false;
        },
        useWalkInAppointmentPatient() {
            this.formDraft.selectedPatientId = 0;
            this.formDraft.selectedPatientLabel = '';
            this.patientPickerOpen = false;
        },
        submitAppointmentForm(formEl, wire = null) {
            if (this.saveAppointmentSubmitting) {
                return;
            }

            if (! formEl?.reportValidity()) {
                return;
            }

            this.syncPatientSelectionFromTypedName();

            this.saveAppointmentSubmitting = true;
            const draft = Object.assign({}, this.formDraft);
            const targetWire = this.bookingWire() || wire;
            if (! targetWire) {
                this.saveAppointmentSubmitting = false;
                return;
            }
            const request = this.isEditingLocal && this.editingEditId
                ? targetWire.submitEditAppointmentFromClient(this.editingEditId, draft)
                : targetWire.saveAppointmentFromClient(draft);

            request.finally(() => {
                this.saveAppointmentSubmitting = false;
            });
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
        openAppointmentDetail(payload) {
            if (! payload || ! payload.id) return;
            this.detail = payload;
            this.detailLastSession = null;
            this.detailDaySessions = [];
            this.appointmentActionSubmitting = false;
            this.showDetail = true;
            this.loadDetailContext(payload.id);
        },
        loadDetailContext(id) {
            $wire.loadDetailContext(id).then((result) => {
                if (this.showDetail && this.detail && this.detail.id === id) {
                    this.detailLastSession = (result && result.lastSession) || null;
                    this.detailDaySessions = (result && result.daySessions) || [];
                }
            });
        },
        closeAppointmentDetail() {
            this.showDetail = false;
            this.detail = null;
            this.detailLastSession = null;
            this.detailDaySessions = [];
        },
        detailAction(callback) {
            const id = this.detail && this.detail.id;
            if (! id) return;
            this.runWire('appointmentActionSubmitting', () =>
                Promise.resolve(callback(id)).then(() => this.closeAppointmentDetail())
            );
        },
        painColor(value) {
            const level = Number(value);
            return level >= 7 ? '#dc2626' : (level >= 4 ? '#d97706' : '#16a34a');
        },
        openAppointmentCreateModal(fromCalendar = false, dateStr = null) {
            this.saveAppointmentSubmitting = false;
            this.patientPickerOpen = false;
            this.isEditingLocal = false;
            this.editingEditId = '';
            this.formDraft = this.defaultAppointmentDraft(dateStr || null);
            this.appointmentModalOpen = true;
            this.appointmentDraftPrepareOpen(this.bookingWire(), async () => {});
            if (typeof Livewire !== 'undefined') {
                Livewire.dispatch('open-appointment-booking', { dateStr: dateStr || null });
            }
        },
        openEditAppointment(detail) {
            if (! detail || ! detail.editId) {
                return;
            }

            this.closeAppointmentDetail();
            this.saveAppointmentSubmitting = false;
            this.patientPickerOpen = false;
            this.isEditingLocal = true;
            this.editingEditId = detail.editId;
            this.formDraft = this.mapDetailToAppointmentDraft(detail);
            this.appointmentModalOpen = true;
            this.appointmentDraftPrepareOpen(this.bookingWire(), async () => {});
            if (typeof Livewire !== 'undefined') {
                Livewire.dispatch('open-appointment-edit', { encryptedId: detail.editId });
            }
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
                    this.closeAppointmentDetail();
                    this.deleteAppointmentModalOpen = false;
                    this.pendingDeleteAppointmentId = null;
                    this.pendingDeleteAppointmentName = '';
                })
                .finally(() => {
                    this.appointmentDeleteSubmitting = false;
                });
        },
        // A drag or resize that would pass the online booking capacity waits here (spec 10.13).
        closeCalendarCapacity() {
            if (this.calendarCapacitySubmitting) return;
            this.calendarCapacityOpen = false;
            $wire.dismissCalendarCapacityWarning();
        },
        confirmCalendarCapacity() {
            if (this.calendarCapacitySubmitting) return;
            this.calendarCapacitySubmitting = true;
            $wire.saveCalendarMoveAnyway()
                .then(() => {
                    this.calendarCapacityOpen = false;
                })
                .finally(() => {
                    this.calendarCapacitySubmitting = false;
                });
        },
        apptChangeView(view) {
            this.calView = view;
            $wire.changeCalendarView(view);
            var fcView = { month: 'dayGridMonth', week: 'timeGridWeek', day: 'timeGridDay' }[view] || 'timeGridDay';
            if (window.__apptCalendar) {
                window.__apptCalendar.changeView(fcView);
            }
        },
    });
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
        isEditingLocal: false,
        editingEditId: '',
        formDraft: {},
        patientPickerOpen: false,
        patientPickerOptionsLocal: [],
        showDetail: false,
        detail: null,
        detailLastSession: null,
        detailDaySessions: [],
        saveAppointmentSubmitting: false,
        appointmentActionSubmitting: false,
        deleteAppointmentModalOpen: false,
        pendingDeleteAppointmentId: null,
        pendingDeleteAppointmentName: '',
        appointmentDeleteSubmitting: false,
        legendsModalOpen: false,
        calendarCapacityOpen: false,
        calendarCapacitySubmitting: false,
        calendarBooting: true,
    }"
    x-on:open-appointment-modal.window="openAppointmentCreateModal(true, $event.detail?.date)"
    x-on:open-appointment-detail.window="openAppointmentDetail($event.detail)"
    x-on:close-appointment-modal.window="appointmentModalOpen = false; saveAppointmentSubmitting = false; isEditingLocal = false; editingEditId = ''; patientPickerOpen = false; typeof appointmentDraftHandleSaved === 'function' && appointmentDraftHandleSaved(bookingWire())"
    x-on:appointments-capacity-warning.window="calendarCapacityOpen = true"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('appointments', (appointmentModalOpen || showDetail || deleteAppointmentModalOpen || legendsModalOpen || calendarCapacityOpen))"
>
    {{-- ── ROW 1: title + stat strip, one line ────────────────────── --}}
    <div class="appt-row1">
        <div class="appt-row1__lead">
            {{-- Immersive layout hides the shell header (see shell-open.blade.php),
                 so mobile needs its own sidebar trigger to reopen off-canvas nav. --}}
            <x-laralcn.sidebar.trigger
                class="appt-sidebar-trigger laralcn-shell-header-trigger"
                aria-label="Open navigation menu"
            />
            <h1 class="appointments-page__title">Appointments</h1>
        </div>

        <div class="appt-stat-strip" role="group" aria-label="Appointment summary">
            <span class="appt-stat-strip__item">
                <span class="appt-stat-strip__label">Today</span>
                <span class="appt-stat-strip__value">{{ $this->getTodayCount() }}</span>
            </span>
            <span class="appt-stat-strip__sep" aria-hidden="true">&middot;</span>
            <span class="appt-stat-strip__item">
                <span class="appt-stat-strip__label">Remaining<span class="appt-phone-only"> this week</span></span>
                <span class="appt-stat-strip__value">{{ $this->getRemainingWeekCount() }}</span>
            </span>
            <span class="appt-stat-strip__sep" aria-hidden="true">&middot;</span>
            <span class="appt-stat-strip__item">
                <span class="appt-stat-strip__label">Missed<span class="appt-phone-only"> this week</span></span>
                <span class="appt-stat-strip__value">{{ $this->getMissedWeekCount() }}</span>
            </span>
        </div>
    </div>

    {{-- ── ROW 2: toolbar + calendar nav merged into one compact row ──
         Immersive layout: patient search collapses to an icon until
         clicked/focused, status+location filters share one "Filters"
         popover (x-laralcn.dropdown-menu — same component the shell's
         own avatar menu uses), View legends / Print / Export go
         icon-only with a tooltip, and the date label always renders in
         its short form (previously a <480px-only fallback).

         Nested groups (__tools / __nav / __views) keep desktop as one
         horizontal row, while mobile uses three bands:
         Add + tools → date nav → view tabs + output.
         Expanded patient search occupies its own line below Add + tools. --}}
    <div class="appt-row2">
        <div class="appt-row2__left">
            <button type="button" class="btn-add" x-on:click="openAppointmentCreateModal()">
                <x-physio.icon name="plus" class="appt-icon appt-icon--sm" aria-hidden="true" />
                <span class="btn-add__label">Add Appointment</span>
            </button>

            <div class="appt-row2__tools" role="group" aria-label="Appointment filters">
                {{-- Patient search (toolbar filter — separate from slide-over search).
                     Results + open state are Alpine-driven from $wire so Livewire remorph
                     does not leave the dropdown stuck closed (Pattern D). Collapses to an
                     icon button when empty to save row width; stays expanded while a
                     search or selected patient is active. --}}
                <div
                    class="search-wrap appt-search"
                    x-bind:class="{ 'appt-search--expanded': expanded }"
                    wire:key="appt-toolbar-patient-search"
                    x-data="{
                        open: false,
                        expanded: false,
                        hasValue() {
                            return Number(this.$wire.toolbarSelectedPatientId) > 0
                                || String(this.$wire.toolbarPatientSearch || '').length > 0;
                        },
                        syncOpenFromWire() {
                            const results = this.$wire.toolbarPatientResults || [];
                            if (Array.isArray(results) && results.length > 0) {
                                this.open = true;
                            }
                        },
                        init() {
                            this.syncOpenFromWire();
                            this.expanded = this.hasValue();
                            this.$wire.$watch('toolbarPatientResults', () => this.syncOpenFromWire());
                            this.$wire.$watch('toolbarSelectedPatientId', (id) => {
                                if (Number(id) > 0) {
                                    this.open = false;
                                }
                            });
                        },
                    }"
                    x-on:click.outside="open = false; if (! hasValue()) { expanded = false; }"
                >
                    <button
                        type="button"
                        class="appt-icon-btn appt-search-trigger"
                        x-show="! expanded"
                        x-on:click="expanded = true; $nextTick(() => $refs.apptSearchInput.focus())"
                        title="Search patient"
                        aria-label="Search patient"
                    >
                        <x-physio.icon name="search" class="appt-icon appt-icon--sm" aria-hidden="true" />
                    </button>

                    {{-- Field shell only — clear/search icons position against the input,
                         not against the wrap (dropdown used to pull clear off-center). --}}
                    <div class="appt-search__field" x-show="expanded" x-cloak>
                        <x-physio.icon name="search" class="appt-icon appt-icon--md appt-icon--muted appt-search__icon" aria-hidden="true" />
                        <input
                            x-ref="apptSearchInput"
                            type="text"
                            class="search-input"
                            placeholder="Search patient..."
                            wire:model.live.debounce.300ms="toolbarPatientSearch"
                            x-on:focus="open = true"
                            autocomplete="off"
                            aria-label="Filter calendar by patient"
                            aria-autocomplete="list"
                            aria-expanded="false"
                            x-bind:aria-expanded="open ? 'true' : 'false'"
                            x-bind:class="{
                                'search-input--selected': Number($wire.toolbarSelectedPatientId) > 0
                                    || String($wire.toolbarSelectedGuestName || '').length > 0,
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
                        <template x-for="result in ($wire.toolbarPatientResults || [])" :key="result.key || result.id">
                            <div
                                role="option"
                                class="appt-toolbar-patient-dropdown__row"
                                x-on:mousedown.prevent="open = false; result.kind === 'guest'
                                    ? $wire.selectToolbarGuest(result.name)
                                    : $wire.selectToolbarPatient(result.id, result.name)"
                            >
                                <div class="appt-toolbar-patient-dropdown__name" x-text="result.name"></div>
                                <div
                                    class="appt-toolbar-patient-dropdown__phone"
                                    x-show="result.phone"
                                    x-text="result.phone_display || result.phone"
                                    x-cloak
                                ></div>
                                <div
                                    class="appt-toolbar-patient-dropdown__phone"
                                    x-show="result.kind === 'guest'"
                                    x-cloak
                                >Walk-in</div>
                            </div>
                        </template>
                    </div>

                    <div
                        class="appt-toolbar-patient-empty"
                        x-show="open
                            && String($wire.toolbarPatientSearch || '').length >= 2
                            && ($wire.toolbarPatientResults || []).length === 0
                            && Number($wire.toolbarSelectedPatientId) === 0
                            && String($wire.toolbarSelectedGuestName || '').length === 0"
                        x-cloak
                    >
                        No patients found.
                    </div>
                </div>

                {{-- Status + location filters, merged into one popover (was two
                     separate <select> elements in the toolbar). --}}
                <x-laralcn.dropdown-menu align="start" class="appt-row2__filter-menu">
                    <x-slot:trigger>
                        <button
                            type="button"
                            class="appt-icon-btn"
                            x-bind:class="{ 'appt-icon-btn--active': $wire.statusFilter !== 'all' || $wire.locationFilter !== 'all' || $wire.sourceFilter !== 'all' }"
                            title="Filters"
                            aria-label="Filters"
                        >
                            <x-heroicon-o-funnel class="appt-icon appt-icon--sm" aria-hidden="true" />
                        </button>
                    </x-slot:trigger>
                    <div class="appt-filters-popover">
                        <label class="appt-filters-popover__label" for="appt-status-filter">Status</label>
                        <select id="appt-status-filter" class="status-select" wire:model.live="statusFilter" aria-label="Filter by status">
                            <option value="all">All Statuses</option>
                            <option value="scheduled">Scheduled</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="missed">Missed</option>
                        </select>

                        <label class="appt-filters-popover__label" for="appt-location-filter">Location</label>
                        <select id="appt-location-filter" class="status-select" wire:model.live="locationFilter" aria-label="Filter by location">
                            <option value="all">All Locations</option>
                            <option value="clinic">Clinic</option>
                            <option value="private">Private</option>
                        </select>

                        @if (config('booking.enabled'))
                            <label class="appt-filters-popover__label" for="appt-source-filter">{{ __('booking.physio_calendar.filter_source') }}</label>
                            <select id="appt-source-filter" class="status-select" wire:model.live="sourceFilter">
                                <option value="all">{{ __('booking.physio_calendar.filter_source_all') }}</option>
                                <option value="online">{{ __('booking.physio_calendar.filter_source_online') }}</option>
                            </select>
                        @endif
                    </div>
                </x-laralcn.dropdown-menu>

                @if (config('booking.enabled'))
                    @livewire(\App\Filament\Physio\Livewire\BookingRequestsSheet::class, key('booking-requests-sheet'))
                @endif

                <button
                    type="button"
                    class="appt-icon-btn"
                    x-on:click="legendsModalOpen = true"
                    title="View legends"
                    aria-label="View legends"
                >
                    <x-physio.icon name="info-circle" class="appt-icon appt-icon--sm" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div class="appt-row2__right">
            <div class="appt-row2__nav" role="group" aria-label="Calendar navigation">
                {{-- Prev --}}
                <button type="button" class="nav-btn" wire:click="navigatePrev" aria-label="Previous">
                    <x-physio.icon name="chevron-left" class="appt-icon appt-icon--md" aria-hidden="true" />
                </button>
                {{-- Next --}}
                <button type="button" class="nav-btn" wire:click="navigateNext" aria-label="Next">
                    <x-physio.icon name="chevron-right" class="appt-icon appt-icon--md" aria-hidden="true" />
                </button>
                {{-- Today --}}
                <button type="button" class="today-btn" wire:click="goToday">Today</button>
                {{-- Title: Alpine-driven so month/week/day tabs update instantly
                     without remorphing the FullCalendar island. Short form always
                     (row is too tight for the full date); full date on hover. --}}
                <span
                    class="cal-title"
                    wire:ignore
                    x-text="calendarTitleShort()"
                    x-bind:title="calendarTitleFull()"
                >{{ \Carbon\Carbon::parse($this->getCalendarAnchorDate())->format('D, M j') }}</span>
            </div>

            <div class="appt-row2__views">
                <div class="view-tabs" role="tablist" aria-label="Calendar view">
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

                {{-- Per-view print buttons, icon-only. The export surface is
                     view-scoped: Day / Week / Month each print the matching
                     range. x-show keys to Alpine `calView` (synced via
                     changeCalendarView). --}}
                <x-physio.export-form
                    route="filament.physio.exports.appointments.day"
                    :fields="[
                        'year' => $currentYear,
                        'month' => $currentMonth,
                        'day' => $currentDay,
                    ]"
                    button-class="appt-icon-btn appt-export-btn"
                    icon="printer"
                    icon-only
                    icon-component="physio.icon"
                    title="Export this day's schedule as PDF"
                    aria-label="Export this day's schedule as PDF"
                    x-show="calView === 'day'"
                    x-cloak
                />

                <x-physio.export-form
                    route="filament.physio.exports.appointments.week"
                    :fields="[
                        'year' => $currentYear,
                        'month' => $currentMonth,
                        'day' => $currentDay,
                    ]"
                    button-class="appt-icon-btn appt-export-btn"
                    icon-only
                    icon-component="physio.icon"
                    title="Export this week's schedule as PDF"
                    aria-label="Export this week's schedule as PDF"
                    x-show="calView === 'week'"
                    x-cloak
                />

                <x-physio.export-form
                    route="filament.physio.exports.appointments.month"
                    :fields="[
                        'year' => $currentYear,
                        'month' => $currentMonth,
                    ]"
                    button-class="appt-icon-btn appt-export-btn"
                    icon-only
                    icon-component="physio.icon"
                    title="Export this month's schedule as PDF"
                    aria-label="Export this month's schedule as PDF"
                    x-show="calView === 'month'"
                    x-cloak
                />
            </div>
        </div>
    </div>

    <div class="appt-phone-only appt-active-filters"
        x-show="$wire.statusFilter !== 'all' || $wire.locationFilter !== 'all' || $wire.sourceFilter !== 'all'"
        x-cloak role="group" aria-label="Active calendar filters">
        <span x-show="$wire.statusFilter !== 'all'" x-text="'Status: ' + $wire.statusFilter"></span>
        <span x-show="$wire.locationFilter !== 'all'" x-text="'Location: ' + $wire.locationFilter"></span>
        <span x-show="$wire.sourceFilter !== 'all'">{{ __('booking.physio_calendar.filter_chip_online') }}</span>
        <button type="button" x-on:click="$wire.$set('statusFilter', 'all', false); $wire.$set('sourceFilter', 'all', false); $wire.$set('locationFilter', 'all')">Clear filters</button>
    </div>
    <div id="appt-week-presentation" class="appt-week-presentation" wire:ignore hidden>
        <div class="appt-week-presentation__switch" role="group" aria-label="Week layout">
            <button type="button" data-week-layout="agenda" aria-pressed="true" aria-controls="appt-week-agenda">Agenda</button>
            <button type="button" data-week-layout="grid" aria-pressed="false" aria-controls="appt-fullcalendar">Week grid</button>
        </div>
        <p class="appt-week-hint" data-week-hint>Appointments grouped by day. Tap an appointment for details.</p>
    </div>

    {{-- ── CALENDAR CARD ───────────────────────────────────────────── --}}
    <div class="cal-card cal-card--timegrid relative">

        <x-loading.section-overlay
            alpine-show="calendarBooting"
            variant="skeleton"
            class="appt-calendar-skeleton"
        />

        @php
            $calendarConfig = [
                'initialView'  => $this->getFullCalendarViewName(),
                'initialDate'  => $this->getCalendarAnchorDate(),
                'calendarView' => $calendarView,
                'now'          => $this->getCalendarNow(),
                'labels'       => $this->getCalendarLabels(),
            ];
        @endphp
        <script
            type="application/json"
            id="appt-calendar-config"
            wire:key="appt-cal-{{ $calendarView }}-{{ $currentYear }}-{{ $currentMonth }}-{{ $currentDay }}-{{ $statusFilter }}-{{ $locationFilter }}-{{ $sourceFilter }}-{{ $toolbarSelectedPatientId }}"
        >@json($calendarConfig)</script>

        <div id="appt-fullcalendar" class="appt-fc-root" wire:ignore></div>

        @script
        <script nonce="{{ $cspNonce }}">
        if (typeof window.__apptCalendarInstall === 'function') {
            window.__apptCalendarInstall($wire);
        } else {
            window.__apptCalendarPendingWire = $wire;
        }
        </script>
        @endscript

    </div>{{-- /cal-card --}}

    {{-- Presentation only: JS reads the existing FullCalendar cache. Hidden
         outside phone Month view; never starts its own Livewire event request. --}}
    <section
        id="appt-month-agenda"
        class="appt-month-agenda"
        aria-labelledby="appt-month-agenda-title"
        wire:ignore
        hidden
    ></section>

    <section id="appt-week-agenda" class="appt-week-agenda" aria-label="Weekly appointment agenda" wire:ignore hidden></section>

    <div>
        @livewire(\App\Filament\Physio\Livewire\AppointmentBookingModal::class, key('appointment-booking-modal'))
    </div>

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
                    @if (config('booking.enabled'))
                        <div class="leg"><div class="leg-dot leg-dot--pending" aria-hidden="true"></div> {{ __('booking.physio_calendar.legend_pending') }}</div>
                    @endif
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

            @if (config('booking.enabled'))
                <section class="appt-legends-dialog__group" aria-labelledby="appt-legends-online-heading">
                    <h3 id="appt-legends-online-heading" class="appt-legends-dialog__title">{{ __('booking.physio_calendar.legend_source') }}</h3>
                    <div class="appt-legends-dialog__items">
                        <div class="leg leg--online">
                            <span class="leg-online-chip" aria-hidden="true"><span class="leg-online-globe"></span></span>
                            <span class="appt-online-pill">{{ __('booking.physio_calendar.online_badge') }}</span>
                            {{ __('booking.physio_calendar.legend_online') }}
                        </div>
                    </div>
                </section>
            @endif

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

    @include('filament.physio.pages.partials.appointment-detail-modal', [
        'showEdit' => true,
        'showViewPatient' => true,
        'mobileAppointmentPage' => true,
    ])

    {{-- After teleported detail so delete stacks above the appointment card. --}}
    <x-confirm-modal
        title="Delete appointment"
        subtitle="This action cannot be undone."
        alpine-show="deleteAppointmentModalOpen"
        alpine-close-method="closeDeleteAppointmentModal"
        lock-when="appointmentDeleteSubmitting"
        dialog-id="appointment-delete"
        teleport
        overlay-class="tm-overlay--stacked"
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

    {{-- A drag or resize into a time online booking counts as full: the same warning and "Save anyway"
         as the booking modal (spec 10.13). Nothing is saved until the therapist picks. --}}
    <x-confirm-modal
        :title="__('booking.capacity.title')"
        alpine-show="calendarCapacityOpen"
        alpine-close-method="closeCalendarCapacity"
        lock-when="calendarCapacitySubmitting"
        dialog-id="appointment-calendar-capacity"
    >
        <div class="tm-alert tm-alert--warn" data-calendar-capacity-warning>
            @if ($calendarCapacityWarning)
                @include('filament.physio.partials.booking-capacity-warning', ['warning' => $calendarCapacityWarning])
            @endif
        </div>

        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="calendarCapacitySubmitting"
                x-on:click="closeCalendarCapacity()"
            >
                {{ __('booking.capacity.change_time') }}
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="calendarCapacitySubmitting"
                x-on:click="confirmCalendarCapacity()"
            >
                <x-loading.busy-button alpine-busy="calendarCapacitySubmitting" :idle-label="__('booking.capacity.save_anyway')" :busy-label="__('booking.capacity.saving')" />
            </button>
        </x-slot>
    </x-confirm-modal>

</div>{{-- /cal-wrap --}}

@push('scripts')
<script
    type="module"
    src="{{ \Illuminate\Support\Facades\Vite::asset('resources/js/filament/appointments-calendar.js') }}"
    data-navigate-once
    nonce="{{ $cspNonce ?? '' }}"
></script>
@endpush
</x-filament-panels::page>
