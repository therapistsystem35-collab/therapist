{{--
  Shared appointment detail overlay (calendar + patient appointment chain).

  Rendered entirely client-side from the `detail` payload built by
  App\Filament\Physio\Support\AppointmentDetailPayload — opening it costs no
  Livewire round-trip. `detailLastSession` is filled in asynchronously after
  the overlay is already visible.

  Expected Alpine root: detail, detailLastSession, detailDaySessions, showDetail,
  appointmentActionSubmitting, appointmentDeleteSubmitting, runWire(),
  detailAction(), closeAppointmentDetail(), painColor(),
  openEditAppointment(), openDeleteAppointmentModal().

  Optional locals (default true for calendar):
  - $showEdit
  - $showViewPatient
--}}
@php
    $showEdit = $showEdit ?? true;
    $showViewPatient = $showViewPatient ?? true;
@endphp

<template x-teleport="body">
    <div x-show="showDetail && detail" x-cloak>
        <div class="detail-overlay appt-detail-backdrop">
            <div style="position:absolute;inset:0;" x-on:click="closeAppointmentDetail()"></div>
            <div class="detail-card appt-detail-modal">
                <div class="dc-header">
                    <div>
                        <div class="dc-name" x-text="detail?.patientName || '—'"></div>
                        <div class="dc-time">
                            <span x-text="detail?.dateLabel"></span>
                            — <span x-text="detail?.timeLabel"></span> · <span x-text="detail?.durationMinutes"></span> min
                        </div>
                    </div>
                    <button
                        type="button"
                        class="appt-detail-close"
                        x-on:click="closeAppointmentDetail()"
                        aria-label="Close"
                    >
                        <x-physio.icon name="x-mark" class="appt-icon appt-icon--md" aria-hidden="true" />
                    </button>
                </div>
                <div class="dc-body">
                    <div class="dc-body__col">
                        <div class="dc-row">
                            <x-physio.icon name="tag" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                            <div class="dc-row__content">
                                <span class="dc-row__label">Type</span>
                                <span
                                    class="d-type-badge"
                                    x-bind:class="detail?.typeClass"
                                    x-text="detail?.typeLabel"
                                ></span>
                            </div>
                        </div>
                        <div class="dc-row">
                            <x-physio.icon name="map-pin" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                            <div class="dc-row__content">
                                <span class="dc-row__label">Location</span>
                                <span class="appt-loc-badge">
                                    <span x-show="detail?.isPrivateLocation">
                                        <x-physio.icon name="home" class="appt-icon appt-icon--xs appt-icon--muted" aria-hidden="true" />
                                    </span>
                                    <span x-show="! detail?.isPrivateLocation">
                                        <x-physio.icon name="building" class="appt-icon appt-icon--xs appt-icon--muted" aria-hidden="true" />
                                    </span>
                                    <span x-text="detail?.locationLabel"></span>
                                </span>
                            </div>
                        </div>
                        <div class="dc-row">
                            <x-physio.icon name="status-dot" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                            <div class="dc-row__content">
                                <span class="dc-row__label">Status</span>
                                <span
                                    class="d-status-pill"
                                    x-bind:class="detail?.statusValue"
                                    x-text="detail?.statusLabel"
                                ></span>
                            </div>
                        </div>

                        <div class="dc-row" x-show="detail?.phoneDisplay">
                            <x-physio.icon name="phone" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
                            <div class="dc-row__content">
                                <span class="dc-row__label">Phone</span>
                                <a
                                    class="dc-row__link"
                                    x-bind:href="'tel:' + (detail?.phone || '')"
                                    x-text="detail?.phoneDisplay"
                                ></a>
                            </div>
                        </div>

                        <div class="dc-row dc-row--top" x-show="detail?.notes">
                            <x-physio.icon name="note" class="appt-icon appt-icon--md appt-icon--muted appt-icon--align-top" aria-hidden="true" />
                            <div class="dc-row__content">
                                <span class="dc-row__label">Notes</span>
                                <span class="dc-row__value dc-row__value--muted" x-text="detail?.notes"></span>
                            </div>
                        </div>
                    </div>

                    <div
                        class="dc-body__col dc-body__col--side"
                        x-show="detailDaySessions.length || detailLastSession"
                    >
                        <div class="dc-row dc-row--top" x-show="detailDaySessions.length">
                            <x-physio.icon name="numbered-circle" class="appt-icon appt-icon--md appt-icon--muted appt-icon--align-top" aria-hidden="true" />
                            <div class="dc-row__content">
                                <span class="dc-row__label">
                                    Sessions this day
                                    <template x-if="detailDaySessions.length > 1">
                                        <span x-text="'(' + detailDaySessions.length + ')'"></span>
                                    </template>
                                </span>
                                <div class="dc-day-sessions">
                                    <template x-for="session in detailDaySessions" x-bind:key="session.id">
                                        <div class="dc-day-session">
                                            <span class="dc-day-session__name" x-text="session.name"></span>
                                            <span
                                                class="dc-day-session__badge"
                                            x-bind:class="session.isPaid ? 'is-paid' : 'is-unpaid'"
                                            x-bind:title="session.amountLabel"
                                            x-text="session.paidLabel"
                                            ></span>
                                        </div>
                                    </template>
                                </div>
                                <template x-if="detailDaySessions.length > 1">
                                    <span class="dc-day-sessions__note">Session fees are recorded per day, not per session.</span>
                                </template>
                            </div>
                        </div>

                        <div class="dc-row dc-row--top" x-show="detailLastSession">
                            <x-physio.icon name="clock" class="appt-icon appt-icon--md appt-icon--muted appt-icon--align-top" aria-hidden="true" />
                            <div class="dc-row__content">
                                <span class="dc-row__label">Last session</span>
                                <div class="dc-row__value">
                                    <span x-text="detailLastSession?.dateLabel"></span>
                                    <template x-if="detailLastSession?.painBefore !== null && detailLastSession?.painBefore !== undefined">
                                        <span>
                                            &nbsp;·&nbsp;
                                            <span
                                                class="dc-row__pain"
                                                x-bind:style="'color:' + painColor(detailLastSession.painBefore)"
                                                x-text="'Pain ' + detailLastSession.painBefore + '/10'"
                                            ></span>
                                            <template x-if="detailLastSession?.painAfter !== null && detailLastSession?.painAfter !== undefined">
                                                <span>
                                                    →
                                                    <span
                                                        class="dc-row__pain"
                                                        x-bind:style="'color:' + painColor(detailLastSession.painAfter)"
                                                        x-text="detailLastSession.painAfter + '/10'"
                                                    ></span>
                                                </span>
                                            </template>
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                <div class="dc-actions">

                    <div class="appt-detail-primary-actions">

                        <button
                            type="button"
                            class="appt-detail-btn-complete"
                            x-show="detail?.statusValue !== 'completed'"
                            x-bind:disabled="appointmentActionSubmitting"
                            x-on:click="detailAction((id) => $wire.completeAppointment(id))"
                        >
                            <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="✓ Complete" busy-label="Completing…" />
                        </button>

                        <button
                            type="button"
                            class="appt-detail-missed-btn"
                            x-show="detail?.statusValue !== 'missed'"
                            x-bind:disabled="appointmentActionSubmitting"
                            x-on:click="detailAction((id) => $wire.markNoShow(id))"
                        >
                            <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Missed" busy-label="Updating…" />
                        </button>

                        <button
                            type="button"
                            class="appt-detail-btn-cancel-outline"
                            x-show="detail?.statusValue !== 'cancelled'"
                            x-bind:disabled="appointmentActionSubmitting"
                            x-on:click="detailAction((id) => $wire.cancelAppointment(id))"
                        >
                            <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Cancel" busy-label="Cancelling…" />
                        </button>

                        <button
                            type="button"
                            class="appt-detail-btn-scheduled"
                            x-show="detail?.statusValue !== 'scheduled' && detail?.canRevertToScheduled"
                            x-bind:disabled="appointmentActionSubmitting"
                            x-on:click="detailAction((id) => $wire.rescheduleToActive(id))"
                        >
                            <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Scheduled" busy-label="Updating…" />
                        </button>

                    </div>

                    <div style="width:100%;height:1px;background:#f3f4f6;margin-bottom:8px;"></div>

                    <div class="appt-detail-secondary-row">

                        @if ($showViewPatient)
                            <a
                                class="appt-detail-secondary-btn"
                                x-show="detail?.patientUrl"
                                x-bind:href="detail?.patientUrl"
                            >
                                <x-physio.icon name="user" class="appt-icon appt-icon--sm" aria-hidden="true" />
                                View Patient
                            </a>
                        @endif

                        @if ($showEdit)
                            <button
                                type="button"
                                class="appt-detail-secondary-btn"
                                x-bind:disabled="appointmentActionSubmitting"
                                x-on:click="openEditAppointment(detail?.editId)"
                            >
                                <x-loading.busy-button alpine-busy="appointmentActionSubmitting" idle-label="Edit" busy-label="Opening…" />
                            </button>
                        @endif

                        <button
                            type="button"
                            class="appt-detail-secondary-btn danger"
                            x-bind:disabled="appointmentActionSubmitting || appointmentDeleteSubmitting"
                            x-on:click="openDeleteAppointmentModal(detail?.id, detail?.patientName || 'this patient')"
                        >
                            Delete
                        </button>

                        <button
                            type="button"
                            class="appt-detail-secondary-btn"
                            x-bind:disabled="appointmentActionSubmitting"
                            x-on:click="closeAppointmentDetail()"
                        >
                            Close
                        </button>

                    </div>

                </div>
            </div>
        </div>
    </div>
</template>
