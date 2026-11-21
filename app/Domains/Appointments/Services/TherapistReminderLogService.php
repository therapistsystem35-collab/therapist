<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\TherapistReminderCountsData;
use App\Domains\Appointments\DTO\TherapistReminderRowData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Enums\TherapistReminderRange;
use App\Domains\Appointments\Interface\Repositories\ITherapistReminderReadRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentReminderSendInstantResolver;
use App\Domains\Appointments\Support\TherapistReminderStatusMapper;
use App\Domains\Appointments\Support\TherapistReminderTracker;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * What the therapist Reminders page shows: the Upcoming and Past tabs, one page at a time, as
 * allow-listed row DTOs in plain language. "Now" and every time shown are in the practice zone.
 *
 * Does no authorization: the page checks AppointmentReminderMessagePolicy (viewOwnLog) first. The
 * owner is still a required argument, and the repository filters on it.
 */
final class TherapistReminderLogService
{
    /** The only labels Upcoming filters by. */
    private const array UPCOMING_FILTERS = [TherapistReminderLabel::NotDelivered, TherapistReminderLabel::NoConfirmation];

    public function __construct(
        private readonly ITherapistReminderReadRepository $reminders,
        private readonly IAppointmentClock $clock,
    ) {}

    /**
     * Future appointments that have a reminder, soonest first. $status NotDelivered or
     * NoConfirmation keeps only those; any other status is not an Upcoming filter and is ignored.
     *
     * @return LengthAwarePaginator<int, TherapistReminderRowData>
     */
    public function upcoming(int $therapistUserId, string $search, int $page, ?TherapistReminderLabel $status = null): LengthAwarePaginator
    {
        $now = $this->clock->nowFor($therapistUserId);
        $paginator = $this->reminders->paginateUpcoming(
            $therapistUserId,
            $now->toDateString(),
            $now->format('H:i:s'),
            $search,
            $page,
            $this->perPage(),
            in_array($status, self::UPCOMING_FILTERS, true) ? $status : null,
            $this->noConfirmationCutoff($now),
        );

        $paginator->setCollection($paginator->getCollection()->map(fn (AppointmentSchedule $appointment): TherapistReminderRowData => $this->upcomingRow($appointment, $now)));

        return $paginator;
    }

    /**
     * How many Upcoming reminders (search applied) are Not delivered and No confirmation yet. Only
     * those two counts are filled: they are the only Upcoming filters.
     */
    public function upcomingCounts(int $therapistUserId, string $search): TherapistReminderCountsData
    {
        $now = $this->clock->nowFor($therapistUserId);

        return TherapistReminderCountsData::fromArray(
            $this->reminders->countUpcoming($therapistUserId, $now->toDateString(), $now->format('H:i:s'), $search, $this->noConfirmationCutoff($now)),
        );
    }

    /**
     * Reminders of appointments that already started, newest appointment first, optionally only
     * those with one label, within $range (by appointment start; null is no limit).
     *
     * @return LengthAwarePaginator<int, TherapistReminderRowData>
     */
    public function past(int $therapistUserId, string $search, int $page, ?TherapistReminderLabel $status = null, ?TherapistReminderRange $range = null): LengthAwarePaginator
    {
        $now = $this->clock->nowFor($therapistUserId);
        $paginator = $this->reminders->paginatePast(
            $therapistUserId,
            $now->toDateString(),
            $now->format('H:i:s'),
            $search,
            $page,
            $this->perPage(),
            $status,
            $this->noConfirmationCutoff($now),
            $range?->since($now),
        );

        $paginator->setCollection($paginator->getCollection()->map(fn (AppointmentReminderMessage $message): TherapistReminderRowData => $this->pastRow($message, $now)));

        return $paginator;
    }

    /** Past reminders per label, with the search and the same range as the list, and no status filter. */
    public function pastCounts(int $therapistUserId, string $search, ?TherapistReminderRange $range = null): TherapistReminderCountsData
    {
        $now = $this->clock->nowFor($therapistUserId);

        return TherapistReminderCountsData::fromArray(
            $this->reminders->countPast($therapistUserId, $now->toDateString(), $now->format('H:i:s'), $search, $this->noConfirmationCutoff($now), $range?->since($now)),
        );
    }

    private function upcomingRow(AppointmentSchedule $appointment, CarbonImmutable $now): TherapistReminderRowData
    {
        $status = $appointment->cur_status !== null ? ReminderMessageStatus::tryFrom((string) $appointment->cur_status) : null;
        $label = null;
        $sentAt = null;
        $deliveredAt = null;
        $readAt = null;

        if ($status !== null) {
            $label = TherapistReminderStatusMapper::label(
                $status,
                $appointment->cur_accepted_at,
                $appointment->cur_sent_at,
                $appointment->cur_occurred_at,
                $now,
                $this->noConfirmationAfterHours(),
            );
            $sentAt = $appointment->cur_sent_at ?? $appointment->cur_accepted_at;
            $deliveredAt = $appointment->cur_delivered_at;
            $readAt = $appointment->cur_read_at;
        }

        // Sent, but the best-effort log row is missing (or says no reminder went): the appointment's own marker.
        if ($label === null && $appointment->reminder_sent_at !== null) {
            $sentAt = $appointment->reminder_sent_at;
            $label = TherapistReminderStatusMapper::label(ReminderMessageStatus::Sent, null, $sentAt, $sentAt, $now, $this->noConfirmationAfterHours());
            $deliveredAt = null;
            $readAt = null;
        }

        $label ??= TherapistReminderLabel::Scheduled;
        $liveName = trim(implode(' ', array_filter([
            $appointment->first_name,
            $appointment->middle_name,
            $appointment->last_name,
        ], static fn (mixed $part): bool => trim((string) $part) !== '')));
        $snapshotName = trim((string) $appointment->cur_patient_name);
        $locationType = $appointment->location_type instanceof BackedEnum ? (string) $appointment->location_type->value : $appointment->location_type;
        $date = $appointment->date?->toDateString();
        $time = $appointment->time !== null ? (string) $appointment->time : null;
        $steps = TherapistReminderTracker::steps($label, $sentAt, $deliveredAt, $readAt, $now->getTimezone());

        return new TherapistReminderRowData(
            rowKey: $this->rowKey('rm-up-', (int) $appointment->id),
            patientName: $liveName !== '' ? $liveName : ($snapshotName !== '' ? $snapshotName : 'Patient'),
            patientUrl: $this->patientUrl($appointment->linkable_patient_id),
            appointmentLabel: $this->appointmentLabel($date, $time),
            appointmentTimeLabel: $this->timeLabel($time),
            locationLabel: $this->locationLabel($locationType, $appointment->location_name !== null ? (string) $appointment->location_name : null),
            label: $label,
            hint: $label->hint(past: false),
            steps: $steps,
            progress: TherapistReminderTracker::progress($steps),
            latestEventLabel: TherapistReminderTracker::latestEvent($steps),
            dayKey: $date,
            dayLabel: $date !== null ? $this->dayLabel($date, $now) : null,
            sendsAtLabel: $label === TherapistReminderLabel::Scheduled
                ? $this->sendsAtLabel($appointment->cur_status === null, $date, $time, $now)
                : null,
        );
    }

    private function pastRow(AppointmentReminderMessage $message, CarbonImmutable $now): TherapistReminderRowData
    {
        // The query keeps only sent, delivered, read and failed rows, which always have a label.
        $label = TherapistReminderStatusMapper::label(
            $message->status,
            $message->accepted_at,
            $message->sent_at,
            $message->occurred_at,
            $now,
            $this->noConfirmationAfterHours(),
        ) ?? TherapistReminderLabel::NotDelivered;
        $time = $message->appointment_time !== null ? (string) $message->appointment_time : null;
        $steps = TherapistReminderTracker::steps(
            $label,
            $message->sent_at ?? $message->accepted_at,
            $message->delivered_at,
            $message->read_at,
            $now->getTimezone(),
        );

        return new TherapistReminderRowData(
            rowKey: $this->rowKey('rm-past-', (int) $message->id),
            patientName: trim((string) $message->patient_name) !== '' ? trim((string) $message->patient_name) : 'Patient',
            patientUrl: $this->patientUrl($message->getAttribute('linkable_patient_id')),
            appointmentLabel: $this->appointmentLabel($message->appointment_date?->toDateString(), $time),
            appointmentTimeLabel: $this->timeLabel($time),
            locationLabel: $this->locationLabel($message->location_type, $message->location_label),
            label: $label,
            hint: $label->hint(past: true),
            steps: $steps,
            progress: TherapistReminderTracker::progress($steps),
            latestEventLabel: TherapistReminderTracker::latestEvent($steps),
        );
    }

    /** An opaque, stable key for one row: a keyed hash, so no id reaches the page. */
    private function rowKey(string $prefix, int $id): string
    {
        return substr(hash_hmac('sha256', $prefix.$id, (string) config('app.key')), 0, 12);
    }

    /** The patient's profile, with a freshly encrypted id; the profile page checks ownership itself. */
    private function patientUrl(mixed $linkablePatientId): ?string
    {
        $id = is_numeric($linkablePatientId) ? (int) $linkablePatientId : 0;

        return $id > 0
            ? PatientProfile::getUrl(['patient_id' => EncryptedId::encode($id)], panel: 'physio')
            : null;
    }

    /** "Today · Thu, Nov 12", "Tomorrow · Fri, Nov 13", else "Sat, Nov 14" (with the year when it is not this year's). */
    private function dayLabel(string $date, CarbonImmutable $now): string
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);

        if ($day === false) {
            return '';
        }

        $today = $now->toDateString();
        $formatted = $day->format($day->year === $now->year ? 'D, M j' : 'D, M j, Y');

        return match ($date) {
            $today => 'Today · '.$formatted,
            $now->addDay()->toDateString() => 'Tomorrow · '.$formatted,
            default => $formatted,
        };
    }

    /**
     * When a Scheduled reminder goes out. The exact moment is known only while the reminder is
     * armed with no row yet and 24 hours before the start is still ahead; otherwise (a queued or
     * delayed row, or inside the last 24 hours) it is close.
     */
    private function sendsAtLabel(bool $armedWithoutRow, ?string $date, ?string $time, CarbonImmutable $now): string
    {
        if ($armedWithoutRow && $date !== null && $time !== null) {
            $zone = $now->getTimezone()->getName();
            $sendAt = AppointmentReminderSendInstantResolver::plannedSendAt($this->clock->localToInstant($date, $time, $zone), $now);

            if ($sendAt !== null) {
                return 'Sends '.$sendAt->setTimezone($zone)->format('D, M j \a\t g:i A');
            }
        }

        return 'Sending soon';
    }

    /** The appointment's wall-clock time ("3:00 PM"), or '' when none is recorded. */
    private function timeLabel(?string $time): string
    {
        $clock = $time !== null ? CarbonImmutable::createFromFormat('!H:i', substr($time, 0, 5)) : false;

        return $clock !== false ? $clock->format('g:i A') : '';
    }

    /**
     * Sent reminders anchored at or before this instant show as No confirmation yet. Taken from
     * the same "now" as the row labels, in the storage zone (IAppointmentClock::storageNow()),
     * since the timestamp columns hold that zone's wall clock.
     */
    private function noConfirmationCutoff(CarbonImmutable $now): CarbonImmutable
    {
        return TherapistReminderStatusMapper::noConfirmationCutoff(
            $now->setTimezone($this->clock->storageNow()->getTimezone()),
            $this->noConfirmationAfterHours(),
        );
    }

    /** The appointment's wall-clock date and time, as the calendar shows them. */
    private function appointmentLabel(?string $date, ?string $time): string
    {
        $day = $date !== null ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : false;

        if ($day === false) {
            return 'Not recorded';
        }

        $clock = $time !== null ? CarbonImmutable::createFromFormat('!H:i', substr($time, 0, 5)) : false;

        return $clock !== false
            ? $day->format('D, M j, Y').' at '.$clock->format('g:i A')
            : $day->format('D, M j, Y');
    }

    private function locationLabel(?string $type, ?string $name): string
    {
        if ($type === AppointmentLocationType::Private->value) {
            return 'Private session';
        }

        return trim((string) $name) !== '' ? trim((string) $name) : 'Clinic';
    }

    /**
     * Hours after which a sent reminder with no delivery report shows as No confirmation yet. The
     * key keeps its first name (therapist_not_delivered_after_hours) so existing overrides still work.
     */
    private function noConfirmationAfterHours(): int
    {
        return (int) config('whatsapp_reminder_log.therapist_not_delivered_after_hours');
    }

    private function perPage(): int
    {
        return max(1, (int) config('whatsapp_reminder_log.therapist_default_per_page'));
    }
}
