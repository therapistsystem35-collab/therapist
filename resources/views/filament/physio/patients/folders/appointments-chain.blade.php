@php
    $patient = $this->patient;
    $appointments = $this->appointments;
    $today = now()->toDateString();
@endphp
<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@include('filament.shared.tabler-icons-webfont')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientDetails.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientDetails.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/appointments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientAppointmentsChain.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientAppointmentsChain.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
@endpush

<div
    class="pac-page patients-page page-container pp-page"
    x-data="{
        legendOpen: false,
        bookingModalOpen: false,
        bookingSubmitting: false,
        showDetail: @entangle('showDetail'),
        appointmentActionSubmitting: false,
        deleteAppointmentModalOpen: false,
        pendingDeleteAppointmentId: null,
        pendingDeleteAppointmentName: '',
        appointmentDeleteSubmitting: false,
        openBookingModal() {
            if (this.bookingSubmitting) return;
            $wire.openBookingPanel().then(() => {
                this.bookingModalOpen = true;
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
            this.legendOpen = false;
            $wire.openDetail(id).then(() => {
                this.showDetail = true;
            });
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
    }"
    x-on:keydown.escape.window="if (!bookingModalOpen && !showDetail && !deleteAppointmentModalOpen) legendOpen = false"
    x-on:close-booking-modal.window="bookingModalOpen = false; bookingSubmitting = false"
    x-effect="document.body.style.overflow = (bookingModalOpen || showDetail || deleteAppointmentModalOpen) ? 'hidden' : ''"
>
    <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

    <div class="pac-header">
        <div class="pac-header__titles">
            <p class="pac-eyebrow">Patient</p>
            <h1 class="pac-title">Appointment chain</h1>
            <p class="pac-sub">
                {{ $patient->fullName() }}
                <span class="pac-sub__sep" aria-hidden="true">·</span>
                {{ $appointments->count() }} {{ $appointments->count() === 1 ? 'visit' : 'visits' }}
            </p>
        </div>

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
        <div class="pac-empty">
            <div class="pac-empty__icon" aria-hidden="true">
                <x-physio.icon name="calendar-event" class="pp-icon" />
            </div>
            <h2 class="pac-empty__title">No appointments yet</h2>
            <p class="pac-empty__desc">Scheduled visits for this patient will appear here as a timeline.</p>
            <button type="button" class="pp-btn-secondary pac-empty__cta" x-on:click="openBookingModal()">
                <x-physio.icon name="calendar-event" class="pp-icon pp-icon--sm" aria-hidden="true" />
                Schedule first visit
            </button>
        </div>
    @else
        <ol class="pac-chain" aria-label="Appointment timeline">
            @foreach ($appointments as $appointment)
                @php
                    /** @var \App\Domains\Appointments\Models\AppointmentSchedule $appointment */
                    $statusValue = $appointment->status->value;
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
                        ? \Illuminate\Support\Carbon::parse($appointment->time)->format('g:i A')
                        : null;
                    $location = $appointment->location_type;
                @endphp
                <li
                    class="pac-node pac-node--{{ $statusValue }} {{ $isToday ? 'pac-node--today' : '' }} {{ $isUpcoming ? 'pac-node--upcoming' : '' }} {{ $isPast ? 'pac-node--past' : '' }}"
                    wire:key="pac-appt-{{ $appointment->id }}"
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
                                <span class="d-status-pill {{ $statusValue }}">{{ $appointment->status->label() }}</span>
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

    @include('filament.physio.patients.partials.booking-appointment-form-modal')

    @include('filament.physio.pages.partials.appointment-detail-modal', [
        'showEdit' => false,
        'showViewPatient' => false,
    ])

    <x-confirm-modal
        title="Delete appointment"
        subtitle="This action cannot be undone."
        alpine-show="deleteAppointmentModalOpen"
        lock-when="appointmentDeleteSubmitting"
        dialog-id="patient-chain-appointment-delete"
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
