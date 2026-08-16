{{--
  Shared appointment detail overlay (calendar + patient appointment chain).
  Expected Alpine root: showDetail, appointmentActionSubmitting,
  appointmentDeleteSubmitting, runWire(), openEditAppointment(),
  openDeleteAppointmentModal(), $wire.closeDetail / status / delete methods.

  Optional locals (default true for calendar):
  - $showEdit
  - $showViewPatient
--}}
@php
    $showEdit = $showEdit ?? true;
    $showViewPatient = $showViewPatient ?? true;
@endphp

<template x-teleport="body">
    <div x-show="showDetail" x-cloak>
        @if ($detail = $this->getDetailAppointment())
            @php
                $apptTime = (string) $detail->time;
                [$hh, $mm] = array_map('intval', explode(':', substr($apptTime, 0, 5)));
                $ampm = $hh >= 12 ? 'PM' : 'AM';
                $h12 = $hh > 12 ? $hh - 12 : ($hh === 0 ? 12 : $hh);
                $timeF = sprintf('%d:%02d %s', $h12, $mm, $ampm);
                $typeClass = match ($detail->type) {
                    \App\Domains\Appointments\Enums\AppointmentType::Initial => 'initial',
                    \App\Domains\Appointments\Enums\AppointmentType::FollowUp => 'follow-up',
                    \App\Domains\Appointments\Enums\AppointmentType::ReAssessment => 're-assessment',
                    \App\Domains\Appointments\Enums\AppointmentType::Discharge => 'discharge',
                };
                $patientFirst = $detail->patient?->user?->first_name ?? '';
                $patientLast = $detail->patient?->user?->last_name ?? '';
                $patientName = filled($detail->guest_patient_name)
                    ? trim($detail->guest_patient_name)
                    : trim($patientFirst.' '.$patientLast);
                $statusValue = $detail->status->value;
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
                                    @if ($detail->location_type === \App\Domains\Appointments\Enums\AppointmentLocationType::Private)
                                        <x-physio.icon name="home" class="appt-icon appt-icon--xs appt-icon--muted" aria-hidden="true" />
                                    @else
                                        <x-physio.icon name="building" class="appt-icon appt-icon--xs appt-icon--muted" aria-hidden="true" />
                                    @endif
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

                        @if (! blank($detail->patient?->user?->phone))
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

                        @php
                            $lastSession = $this->getDetailContext()['lastSession'];
                            $painPre = $lastSession?->pain_level_before;
                            $painPost = $lastSession?->pain_level_after;
                            $painColor = static fn (int $v): string =>
                                $v >= 7 ? '#dc2626' : ($v >= 4 ? '#d97706' : '#16a34a');
                        @endphp

                        @if ($lastSession)
                            <div class="dc-row dc-row--top">
                                <x-physio.icon name="clock" class="appt-icon appt-icon--md appt-icon--muted appt-icon--align-top" aria-hidden="true" />
                                <div class="dc-row__content">
                                    <span class="dc-row__label">Last session</span>
                                    <div class="dc-row__value">
                                        {{ $lastSession->session_date->format('M j, Y') }}
                                        @if (! is_null($painPre))
                                            &nbsp;·&nbsp;
                                            <span class="dc-row__pain" style="color:{{ $painColor((int) $painPre) }};">
                                                Pain {{ (int) $painPre }}/10
                                            </span>
                                            @if (! is_null($painPost))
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

                        @if ($detail->notes)
                            <div class="dc-row dc-row--top">
                                <x-physio.icon name="note" class="appt-icon appt-icon--md appt-icon--muted appt-icon--align-top" aria-hidden="true" />
                                <div class="dc-row__content">
                                    <span class="dc-row__label">Notes</span>
                                    <span class="dc-row__value dc-row__value--muted">{{ $detail->notes }}</span>
                                </div>
                            </div>
                        @endif

                    </div>
                    <div class="dc-actions">

                        <div class="appt-detail-primary-actions">

                            @if ($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Completed)
                                <button
                                    type="button"
                                    class="appt-detail-btn-complete"
                                    x-bind:disabled="appointmentActionSubmitting"
                                    x-on:click="runWire('appointmentActionSubmitting', () => $wire.completeAppointment({{ $detail->id }}))"
                                >
                                    <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="✓ Complete" busy-label="Completing…" />
                                </button>
                            @endif

                            @if ($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Missed)
                                <button
                                    type="button"
                                    class="appt-detail-missed-btn"
                                    x-bind:disabled="appointmentActionSubmitting"
                                    x-on:click="runWire('appointmentActionSubmitting', () => $wire.markNoShow({{ $detail->id }}))"
                                >
                                    <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Missed" busy-label="Updating…" />
                                </button>
                            @endif

                            @if ($detail->status !== \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled)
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

                        <div style="width:100%;height:1px;background:#f3f4f6;margin-bottom:8px;"></div>

                        <div class="appt-detail-secondary-row">

                            @if ($showViewPatient && $detail->patient_id !== null && blank($detail->guest_patient_name))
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

                            @if (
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

                            @if ($showEdit)
                                <button
                                    type="button"
                                    class="appt-detail-secondary-btn"
                                    x-bind:disabled="appointmentActionSubmitting"
                                    x-on:click="openEditAppointment(@js($editEncryptedId))"
                                >
                                    <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Edit" busy-label="Opening…" />
                                </button>
                            @endif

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
