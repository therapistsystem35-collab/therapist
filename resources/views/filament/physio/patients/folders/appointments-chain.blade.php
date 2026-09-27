@php
    $patient = $this->patient;
    $appointments = $this->appointments;
    $today = now()->toDateString();
    $appointmentDateCounts = $appointments
        ->groupBy(fn ($appointment) => $appointment->date->toDateString())
        ->map(fn ($group) => $group->count())
        ->all();
    $calendarSeed = $appointments->isNotEmpty()
        ? $appointments->first()->date
        : now();
@endphp
<x-filament::page>
@include('filament.physio.partials.modal-draft-js')
@include('filament.physio.patients._responsive-utils')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientDetails.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientDetails.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/appointments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientAppointmentsChain.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientAppointmentsChain.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
@endpush

@php
    $appointmentsChainPatientId = (int) $patient->id;
    $bookingFields = [
        'bookingDate',
        'bookingTimeHour',
        'bookingTimeMinute',
        'bookingTimePeriod',
        'bookingDuration',
        'bookingType',
        'bookingLocationType',
        'bookingTherapistLocationId',
        'bookingNotes',
    ];
@endphp

@script
<script>
(() => {
    const patientId = @js($appointmentsChainPatientId);
    const bookingFields = @js($bookingFields);

    /** Re-read on click — the JSON island is re-rendered whenever the chain changes. */
    const readDetailPayloads = () => {
        const el = document.getElementById('pac-detail-payloads');

        if (! el || ! el.textContent) {
            return {};
        }

        try {
            return JSON.parse(el.textContent);
        } catch {
            return {};
        }
    };

    window.physioAppointmentsChainPage = () => ({
        legendOpen: false,
        filterOpen: false,
        filterDate: null,
        appointmentCounts: {{ \Illuminate\Support\Js::from($appointmentDateCounts) }},
        calYear: {{ (int) $calendarSeed->year }},
        calMonth: {{ (int) $calendarSeed->month }},
        todayKey: {{ \Illuminate\Support\Js::from($today) }},
        monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        weekDays: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
        bookingModalOpen: false,
        bookingSubmitting: false,
        showDetail: false,
        detail: null,
        detailLastSession: null,
        detailDaySessions: [],
        appointmentActionSubmitting: false,
        deleteAppointmentModalOpen: false,
        pendingDeleteAppointmentId: null,
        pendingDeleteAppointmentName: '',
        appointmentDeleteSubmitting: false,
        init() {
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'booking',
                key: `modal-booking:${patientId}`,
                fields: bookingFields,
                alpineShow: 'bookingModalOpen',
                wireResetMethod: 'resetBookingForm',
                isSubmitting: (c) => c.bookingSubmitting,
            }));
        },
        get calTitle() {
            return this.monthNames[this.calMonth - 1] + ' ' + this.calYear;
        },
        get filterLabel() {
            if (! this.filterDate) {
                return 'Filter by date';
            }
            const [y, m, d] = this.filterDate.split('-').map(Number);
            return new Date(y, m - 1, d).toLocaleDateString(undefined, {
                weekday: 'short',
                month: 'short',
                day: 'numeric',
                year: 'numeric',
            });
        },
        get filteredCount() {
            if (! this.filterDate) {
                return null;
            }
            return this.appointmentCounts[this.filterDate] || 0;
        },
        get calCells() {
            const year = this.calYear;
            const monthIndex = this.calMonth - 1;
            const startPad = new Date(year, monthIndex, 1).getDay();
            const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();
            const total = Math.ceil((startPad + daysInMonth) / 7) * 7;
            const cells = [];

            for (let i = 0; i < total; i++) {
                const date = new Date(year, monthIndex, i - startPad + 1);
                cells.push(this.makeCalCell(date, date.getMonth() === monthIndex));
            }

            return cells;
        },
        makeCalCell(date, inMonth) {
            const key = this.toDateKey(date);
            return {
                key,
                day: date.getDate(),
                inMonth,
                count: this.appointmentCounts[key] || 0,
                isToday: key === this.todayKey,
                isSelected: key === this.filterDate,
            };
        },
        toDateKey(date) {
            const y = date.getFullYear();
            const m = String(date.getMonth() + 1).padStart(2, '0');
            const d = String(date.getDate()).padStart(2, '0');
            return y + '-' + m + '-' + d;
        },
        prevMonth() {
            if (this.calMonth === 1) {
                this.calMonth = 12;
                this.calYear -= 1;
            } else {
                this.calMonth -= 1;
            }
        },
        nextMonth() {
            if (this.calMonth === 12) {
                this.calMonth = 1;
                this.calYear += 1;
            } else {
                this.calMonth += 1;
            }
        },
        selectFilterDate(key) {
            this.filterDate = key;
            this.filterOpen = false;
        },
        clearFilter() {
            this.filterDate = null;
            this.filterOpen = false;
        },
        matchesFilter(dateKey) {
            return ! this.filterDate || this.filterDate === dateKey;
        },
        openBookingModal() {
            if (this.bookingSubmitting) {
                return;
            }

            this.bookingModalOpen = true;
            this.bookingDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft) {
                    await $wire.openBookingPanel();
                }
            });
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
        openManageAppointment(id) {
            if (this.appointmentActionSubmitting) return;
            const payloads = readDetailPayloads();
            const payload = payloads[String(id)] || payloads[id];
            if (! payload) return;
            this.legendOpen = false;
            this.filterOpen = false;
            this.detail = payload;
            this.detailLastSession = null;
            this.detailDaySessions = [];
            this.showDetail = true;
            $wire.loadDetailContext(payload.id).then((result) => {
                if (this.showDetail && this.detail && this.detail.id === payload.id) {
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
    });
})();
</script>
@endscript

<div
    class="pac-page patients-page page-container pp-page"
    wire:key="pac-root-{{ md5($appointments->map(fn ($a) => $a->id.':'.$a->date->toDateString().':'.$a->status->value)->implode('|')) }}"
    x-data="window.physioAppointmentsChainPage ? physioAppointmentsChainPage() : {
        legendOpen: false,
        filterOpen: false,
        filterDate: null,
        bookingModalOpen: false,
        bookingSubmitting: false,
        showDetail: false,
        detail: null,
        detailLastSession: null,
        detailDaySessions: [],
        appointmentActionSubmitting: false,
        deleteAppointmentModalOpen: false,
        pendingDeleteAppointmentId: null,
        pendingDeleteAppointmentName: '',
        appointmentDeleteSubmitting: false,
    }"
    x-on:keydown.escape.window="
        if (bookingModalOpen || showDetail || deleteAppointmentModalOpen) return;
        if (filterOpen) { filterOpen = false; return; }
        legendOpen = false;
    "
    x-on:close-booking-modal.window="bookingModalOpen = false; bookingSubmitting = false; typeof bookingDraftHandleSaved === 'function' && bookingDraftHandleSaved($wire)"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('appointments-chain', (bookingModalOpen || showDetail || deleteAppointmentModalOpen))"
>
    <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
    @include('filament.physio.patients.partials.mobile-record-nav')

    <div class="pac-header">
        <div class="pac-header__titles">
            <p class="pac-eyebrow">Patient</p>
            <h1 class="pac-title">Appointment chain</h1>
            <p class="pac-sub">
                {{ $patient?->fullName() ?? '' }}
                <span class="pac-sub__sep" aria-hidden="true">·</span>
                {{ $appointments->count() }} {{ $appointments->count() === 1 ? 'visit' : 'visits' }}
            </p>
        </div>

        @if ($appointments->isNotEmpty())
            <div class="pac-filter" x-on:click.outside="filterOpen = false">
                <div class="pac-filter__bar">
                    <button
                        type="button"
                        class="pac-filter__btn"
                        x-on:click="legendOpen = false; filterOpen = !filterOpen"
                        :aria-expanded="filterOpen.toString()"
                        aria-controls="pac-filter-calendar"
                        :class="{ 'pac-filter__btn--active': filterDate || filterOpen }"
                    >
                        <x-physio.icon name="calendar-event" class="pp-icon pp-icon--sm" aria-hidden="true" />
                        <span x-text="filterLabel">Filter by date</span>
                        <span
                            class="pac-filter__count"
                            x-show="filterDate && filteredCount > 0"
                            x-cloak
                            x-text="filteredCount"
                        ></span>
                    </button>
                    <button
                        type="button"
                        class="pac-filter__clear"
                        x-show="filterDate"
                        x-cloak
                        x-on:click="clearFilter()"
                    >
                        Clear
                    </button>
                </div>

                <div
                    id="pac-filter-calendar"
                    class="pac-cal-wrap"
                    x-show="filterOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                >
                    <div
                        class="pac-cal"
                        role="dialog"
                        aria-label="Filter appointments by date"
                    >
                        <div class="pac-cal__nav">
                            <button type="button" class="pac-cal__nav-btn" x-on:click="prevMonth()" aria-label="Previous month">
                                <x-physio.icon name="chevron-left" class="pp-icon pp-icon--sm" aria-hidden="true" />
                            </button>
                            <p class="pac-cal__title" x-text="calTitle"></p>
                            <button type="button" class="pac-cal__nav-btn" x-on:click="nextMonth()" aria-label="Next month">
                                <x-physio.icon name="chevron-right" class="pp-icon pp-icon--sm" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="pac-cal__weekdays" aria-hidden="true">
                            <template x-for="label in weekDays" :key="label">
                                <span x-text="label"></span>
                            </template>
                        </div>

                        <div class="pac-cal__grid" role="grid" aria-label="Month days">
                            <template x-for="cell in calCells" :key="cell.key + (cell.inMonth ? '-in' : '-out')">
                                <button
                                    type="button"
                                    class="pac-cal__day"
                                    role="gridcell"
                                    x-bind:class="{
                                        'pac-cal__day--muted': ! cell.inMonth,
                                        'pac-cal__day--today': cell.isToday,
                                        'pac-cal__day--has': cell.count > 0,
                                        'pac-cal__day--selected': cell.isSelected,
                                    }"
                                    x-bind:aria-pressed="cell.isSelected.toString()"
                                    x-bind:aria-label="(cell.count > 0 ? (cell.count + ' appointment' + (cell.count === 1 ? '' : 's') + ' on ') : 'No appointments on ') + cell.key"
                                    x-on:click="selectFilterDate(cell.key)"
                                >
                                    <span class="pac-cal__day-num" x-text="cell.day"></span>
                                    <span
                                        class="pac-cal__day-badge"
                                        x-show="cell.count > 0"
                                        x-text="cell.count"
                                    ></span>
                                </button>
                            </template>
                        </div>

                        <p class="pac-cal__hint">Days with visits show a count. Pick a day to filter the timeline.</p>
                    </div>
                </div>
            </div>
        @endif

        <div class="pac-header__actions">
            <div class="pac-legend" x-on:click.outside="legendOpen = false">
                <button
                    type="button"
                    class="pac-legend__btn"
                    x-on:click="legendOpen = !legendOpen"
                    :aria-expanded="legendOpen.toString()"
                    aria-controls="pac-legend-panel"
                    aria-label="Appointment legends"
                >
                    <x-physio.icon name="info-circle" class="pp-icon pp-icon--sm" aria-hidden="true" />
                </button>
                <div
                    id="pac-legend-panel"
                    class="pac-legend__card"
                    role="dialog"
                    aria-label="Appointment legends"
                    x-show="legendOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="opacity-100 scale-100"
                    x-transition:leave-end="opacity-0 scale-95"
                >
                    <p class="pac-legend__heading">Status</p>
                    <ul class="pac-legend__list">
                        <li><span class="leg-dot leg-dot--scheduled" aria-hidden="true"></span> Scheduled</li>
                        <li><span class="leg-dot leg-dot--completed" aria-hidden="true"></span> Completed</li>
                        <li><span class="leg-dot leg-dot--unconfirmed" aria-hidden="true"></span> Unconfirmed</li>
                        <li><span class="leg-dot leg-dot--missed" aria-hidden="true"></span> Missed</li>
                        <li><span class="leg-dot leg-dot--cancelled" aria-hidden="true"></span> Cancelled</li>
                    </ul>

                    <p class="pac-legend__heading">Type</p>
                    <ul class="pac-legend__list">
                        <li><span class="leg-dot leg-dot--square leg-dot--type-initial" aria-hidden="true"></span> Initial</li>
                        <li><span class="leg-dot leg-dot--square leg-dot--type-followup" aria-hidden="true"></span> Follow-up</li>
                        <li><span class="leg-dot leg-dot--square leg-dot--type-reassessment" aria-hidden="true"></span> Re-assessment</li>
                        <li><span class="leg-dot leg-dot--square leg-dot--type-discharge" aria-hidden="true"></span> Discharge</li>
                    </ul>

                    <p class="pac-legend__heading">Location</p>
                    <ul class="pac-legend__list">
                        <li>
                            <x-physio.icon name="building" class="pp-icon pp-icon--sm pac-legend__loc-icon" aria-hidden="true" />
                            Clinic
                        </li>
                        <li>
                            <x-physio.icon name="home" class="pp-icon pp-icon--sm pac-legend__loc-icon" aria-hidden="true" />
                            Private
                        </li>
                    </ul>
                </div>
            </div>

            <button type="button" class="pp-btn-secondary" x-on:click="openBookingModal()">
                <x-physio.icon name="calendar-event" class="pp-icon pp-icon--sm" aria-hidden="true" />
                Schedule
            </button>
        </div>
    </div>

    @if ($appointments->isEmpty())
        <x-ui.empty-state
            title="No appointments yet"
            description="Scheduled visits for this patient will appear here as a timeline."
        >
            <x-slot:icon>
                <x-physio.icon name="calendar-event" class="tl-empty-state__icon" />
            </x-slot:icon>
            <x-slot:actions>
                <button type="button" class="pp-btn-secondary" x-on:click="openBookingModal()">
                    <x-physio.icon name="calendar-event" class="pp-icon pp-icon--sm" aria-hidden="true" />
                    Schedule first visit
                </button>
            </x-slot:actions>
        </x-ui.empty-state>
    @else
        <x-ui.empty-state
            title="No visits on this day"
            description="Try another date, or clear the filter to see the full chain."
            x-show="filterDate && filteredCount === 0"
            x-cloak
        >
            <x-slot:icon>
                <x-physio.icon name="calendar-event" class="tl-empty-state__icon" />
            </x-slot:icon>
            <x-slot:actions>
                <button type="button" class="pp-btn-secondary" x-on:click="clearFilter()">
                    Clear filter
                </button>
            </x-slot:actions>
        </x-ui.empty-state>

        <ol
            class="pac-chain"
            aria-label="Appointment timeline"
            x-show="! filterDate || filteredCount > 0"
        >
            @foreach ($appointments as $appointment)
                @php
                    /** @var \App\Domains\Appointments\Models\AppointmentSchedule $appointment */
                    $statusValue = $appointment->displayStatusValue();
                    $typeClass = match ($appointment->type) {
                        \App\Domains\Appointments\Enums\AppointmentType::Initial => 'initial',
                        \App\Domains\Appointments\Enums\AppointmentType::FollowUp => 'follow-up',
                        \App\Domains\Appointments\Enums\AppointmentType::ReAssessment => 're-assessment',
                        \App\Domains\Appointments\Enums\AppointmentType::Discharge => 'discharge',
                    };
                    $dateKey = $appointment->date->toDateString();
                    $isPast = $dateKey < $today;
                    $isToday = $dateKey === $today;
                    $isUpcoming = $dateKey > $today;
                    $timeLabel = $appointment->time
                        ? \App\Domains\Appointments\Support\TherapistTimezone::formatTime($appointment)
                        : null;
                    $location = $appointment->location_type;
                @endphp
                <li
                    class="pac-node pac-node--{{ $statusValue }} {{ $isToday ? 'pac-node--today' : '' }} {{ $isUpcoming ? 'pac-node--upcoming' : '' }} {{ $isPast ? 'pac-node--past' : '' }}"
                    wire:key="pac-appt-{{ $appointment->id }}"
                    data-date="{{ $dateKey }}"
                    x-show="matchesFilter(@js($dateKey))"
                >
                    <div class="pac-node__rail" aria-hidden="true">
                        <span class="pac-node__dot pac-node__dot--{{ $statusValue }}"></span>
                    </div>

                    <article class="pac-card">
                        <div class="pac-card__top">
                            <div class="pac-card__when">
                                <time datetime="{{ $dateKey }}">{{ $appointment->date->format('D, M j, Y') }}</time>
                                @if ($timeLabel)
                                    <span class="pac-card__time">{{ $timeLabel }}</span>
                                @endif
                                @if ($isToday)
                                    <span class="pac-card__flag">Today</span>
                                @elseif ($isUpcoming)
                                    <span class="pac-card__flag pac-card__flag--upcoming">Upcoming</span>
                                @endif
                            </div>
                            <div class="pac-card__badges">
                                <span class="d-status-pill {{ $statusValue }}">{{ $appointment->displayStatusLabel() }}</span>
                                <span class="d-type-badge {{ $typeClass }}">{{ $appointment->type->label() }}</span>
                            </div>
                        </div>

                        <div class="pac-card__meta">
                            <div class="pac-card__meta-items">
                                @if ($appointment->duration)
                                    <span class="pac-card__meta-item">
                                        <x-physio.icon name="clock" class="pp-icon pp-icon--sm" aria-hidden="true" />
                                        {{ (int) $appointment->duration }} min
                                    </span>
                                @endif
                                @if ($location)
                                    <span class="pac-card__meta-item">
                                        @if ($location === \App\Domains\Appointments\Enums\AppointmentLocationType::Private)
                                            <x-physio.icon name="home" class="pp-icon pp-icon--sm" aria-hidden="true" />
                                        @else
                                            <x-physio.icon name="building" class="pp-icon pp-icon--sm" aria-hidden="true" />
                                        @endif
                                        {{ $location->label() }}
                                    </span>
                                @endif
                                @if ($appointment->injury?->title)
                                    <span class="pac-card__meta-item pac-card__meta-item--case">
                                        <x-physio.icon name="file-text" class="pp-icon pp-icon--sm" aria-hidden="true" />
                                        {{ $appointment->injury->title }}
                                    </span>
                                @endif
                            </div>
                            <button
                                type="button"
                                class="pac-card__manage"
                                x-on:click="openManageAppointment({{ (int) $appointment->id }})"
                            >
                                <x-physio.icon name="settings" class="pp-icon pp-icon--sm" aria-hidden="true" />
                                Manage
                            </button>
                        </div>

                        @if (filled($appointment->notes))
                            <p class="pac-card__notes">{{ $appointment->notes }}</p>
                        @endif
                    </article>
                </li>
            @endforeach
        </ol>
    @endif

    <script
        type="application/json"
        id="pac-detail-payloads"
        wire:key="pac-detail-payloads-{{ md5($appointments->map(fn ($a) => $a->id.':'.$a->status->value.':'.$a->date->toDateString().':'.$a->time)->implode('|')) }}"
    >@json($this->appointmentDetailPayloads($appointments))</script>

    @include('filament.physio.patients.partials.booking-appointment-form-modal')

    @include('filament.physio.pages.partials.appointment-detail-modal', [
        'showEdit' => false,
        'showViewPatient' => false,
    ])

    <x-confirm-modal
        title="Delete appointment"
        subtitle="This action cannot be undone."
        alpine-show="deleteAppointmentModalOpen"
        alpine-close-method="closeDeleteAppointmentModal"
        lock-when="appointmentDeleteSubmitting"
        dialog-id="patient-chain-appointment-delete"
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
</div>
</x-filament::page>
