{{--
  Shared appointment detail overlay (calendar + patient appointment chain).

  Pattern A shell — payload stays Alpine-only (`AppointmentDetailPayload`).
  Expected Alpine root: detail, detailLastSession, detailDaySessions, showDetail,
  appointmentActionSubmitting, appointmentDeleteSubmitting, runWire(),
  detailAction(), closeAppointmentDetail(),
  openEditAppointment(detail), openDeleteAppointmentModal().

  Optional locals (default true for calendar):
  - $showEdit
  - $showViewPatient
--}}
@php
    $showEdit = $showEdit ?? true;
    $showViewPatient = $showViewPatient ?? true;
    $modalClass = trim('appt-detail-modal '.(($mobileAppointmentPage ?? false) ? 'appt-phone-detail' : ''));
@endphp

<x-form-modal
    title="Appointment"
    alpine-show="showDetail && detail"
    alpine-title="detail?.patientName || 'Appointment'"
    alpine-subtitle="(detail?.dateLabel || '') + ' — ' + (detail?.timeLabel || '') + ' · ' + (detail?.durationMinutes || '') + ' min'"
    alpine-close-method="closeAppointmentDetail()"
    lock-when="appointmentActionSubmitting || appointmentDeleteSubmitting"
    dialog-id="appt-detail"
    :modal-class="$modalClass"
    teleport
>
    <x-slot:headerTrailing>
        <x-laralcn.dropdown-menu align="end" class="appt-detail-overflow-menu">
            <x-slot:trigger>
                <button
                    type="button"
                    class="appt-detail-overflow-btn"
                    x-bind:disabled="appointmentActionSubmitting || appointmentDeleteSubmitting"
                    aria-label="Appointment actions"
                >
                    <x-physio.icon name="dots-vertical" class="appt-icon appt-icon--md" aria-hidden="true" />
                </button>
            </x-slot:trigger>

            @if ($showViewPatient)
                <a
                    role="menuitem"
                    class="appt-detail-overflow-item"
                    x-show="detail?.patientUrl"
                    x-bind:href="detail?.patientUrl"
                    x-on:click="open = false"
                >
                    <x-physio.icon name="user" class="appt-icon appt-icon--sm" aria-hidden="true" />
                    View patient
                </a>
            @endif

            @if ($showEdit)
                <button
                    type="button"
                    role="menuitem"
                    class="appt-detail-overflow-item"
                    x-bind:disabled="appointmentActionSubmitting"
                    x-on:click="open = false; openEditAppointment(detail)"
                >
                    <x-physio.icon name="pencil" class="appt-icon appt-icon--sm" aria-hidden="true" />
                    Edit
                </button>
            @endif

            <button
                type="button"
                role="menuitem"
                class="appt-detail-overflow-item appt-detail-overflow-item--danger"
                x-bind:disabled="appointmentActionSubmitting || appointmentDeleteSubmitting"
                x-on:click="open = false; openDeleteAppointmentModal(detail?.id, detail?.patientName || 'this patient')"
            >
                <x-physio.icon name="trash" class="appt-icon appt-icon--sm" aria-hidden="true" />
                Delete
            </button>
        </x-laralcn.dropdown-menu>
    </x-slot:headerTrailing>

    <div class="dc-body" x-show="detail">
        <table class="dc-kv-table">
            <tbody>
                <tr x-show="detail?.timezoneFriendlyName">
                    <th scope="row">Time zone</th>
                    <td>
                        <span class="dc-kv-table__value" x-text="detail?.timezoneFriendlyName"></span>
                        <p
                            class="dc-time-zone-note"
                            x-show="detail?.timezoneMismatchNote"
                            x-text="detail?.timezoneMismatchNote"
                        ></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Type</th>
                    <td>
                        <span
                            class="d-type-badge"
                            x-bind:class="detail?.typeClass"
                            x-text="detail?.typeLabel"
                        ></span>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Location</th>
                    <td>
                        <span class="appt-loc-badge">
                            <span x-show="detail?.isPrivateLocation">
                                <x-physio.icon name="home" class="appt-icon appt-icon--xs appt-icon--muted" aria-hidden="true" />
                            </span>
                            <span x-show="! detail?.isPrivateLocation">
                                <x-physio.icon name="building" class="appt-icon appt-icon--xs appt-icon--muted" aria-hidden="true" />
                            </span>
                            <span x-text="detail?.locationLabel"></span>
                        </span>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Status</th>
                    <td>
                        <span
                            class="d-status-pill"
                            x-bind:class="detail?.displayStatusValue || detail?.statusValue"
                            x-text="detail?.statusLabel"
                        ></span>
                    </td>
                </tr>
                <tr x-show="detail?.isOnlineBooked">
                    <th scope="row">{{ __('booking.physio_calendar.legend_source') }}</th>
                    <td><span class="appt-online-pill">{{ __('booking.physio_calendar.online_badge') }}</span></td>
                </tr>
                <tr x-show="detail?.phoneDisplay">
                    <th scope="row">Phone</th>
                    <td>
                        <a
                            class="dc-row__link"
                            x-bind:href="'tel:' + (detail?.phone || '')"
                            x-text="detail?.phoneDisplay"
                        ></a>
                    </td>
                </tr>
                <tr x-show="detail?.notes">
                    <th scope="row">Notes</th>
                    <td>
                        <span class="dc-kv-table__value dc-kv-table__value--muted" x-text="detail?.notes"></span>
                    </td>
                </tr>
                <tr x-show="detailDaySessions.length">
                    <th scope="row">
                        Sessions this day
                        <template x-if="detailDaySessions.length > 1">
                            <span x-text="'(' + detailDaySessions.length + ')'"></span>
                        </template>
                    </th>
                    <td>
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
                    </td>
                </tr>
                <tr x-show="detailLastSession">
                    <th scope="row">Last session</th>
                    <td>
                        <span class="dc-kv-table__value" x-text="detailLastSession?.dateLabel"></span>
                    </td>
                </tr>
            </tbody>
        </table>
        <p class="dc-time-zone-note" x-show="detail && detail.remindersEnabled === false" x-cloak>Reminders are off for this patient</p>
    </div>

    <div class="dc-actions" x-show="detail">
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
    </div>
</x-form-modal>
