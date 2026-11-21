<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * One therapist's own WhatsApp reminders, for their Reminders page. Every method takes the owner's
 * user id and filters on it inside the query, so no search value can reach another therapist's
 * row. Both tabs share one rule for which reminder rows count:
 *
 * - therapist_id is the given therapist (a row with no therapist is nobody's);
 * - not closed as replaced or appointment_closed (superseded attempts);
 * - a backfill row only with a patient name snapshot;
 * - only the latest row (occurred_at, then id) of each send window: the same appointment and the
 *   same appointment date snapshot. A row whose appointment was deleted is its own window.
 *
 * Upcoming and Past are split by the appointment's own start, compared as a wall-clock date and
 * time against $localDate / $localTime: the therapist's "now" in the practice zone (Y-m-d, H:i:s).
 * Upcoming is strictly after now, Past is at or before it, so no appointment time is in both.
 * Rejected and not_sent rows are in neither: no reminder reached WhatsApp.
 */
interface ITherapistReminderReadRepository
{
    /**
     * Future appointments that have a reminder (sent, being sent, or armed for a patient who
     * accepts reminders and has a phone on file), soonest first. Each row carries its current
     * reminder row as cur_* attributes (null when none), the live patient name parts, and
     * linkable_patient_id: the patient's id only while they are still this therapist's own and
     * not removed (null otherwise), for the profile link.
     *
     * $label keeps the rows the service gives that label: Not delivered (a real failure) or No
     * confirmation yet (sent, no delivery report after the wait); any other label throws. A filter
     * needs the cutoff (TherapistReminderStatusMapper::noConfirmationCutoff, any zone: it is
     * converted to the storage zone before binding).
     *
     * @return LengthAwarePaginator<int, AppointmentSchedule>
     */
    public function paginateUpcoming(
        int $therapistUserId,
        string $localDate,
        string $localTime,
        string $search,
        int $page,
        int $perPage,
        ?TherapistReminderLabel $label = null,
        ?CarbonInterface $noConfirmationCutoff = null,
    ): LengthAwarePaginator;

    /**
     * How many Upcoming rows (search applied) the service labels Not delivered and No
     * confirmation yet, in one aggregate query.
     *
     * @return array{not_delivered: int, no_confirmation: int}
     */
    public function countUpcoming(int $therapistUserId, string $localDate, string $localTime, string $search, CarbonInterface $noConfirmationCutoff): array;

    /**
     * Reminders that went out (sent, delivered, read or failed) for appointments that already
     * started, newest appointment first. A row with no appointment date snapshot comes last. Each
     * row carries linkable_patient_id as in Upcoming.
     *
     * $label keeps only the rows TherapistReminderStatusMapper gives that label; it needs the
     * No confirmation yet cutoff (see paginateUpcoming). $since keeps only appointments that
     * started at or after it (a wall-clock date and time in the practice zone, like $localDate /
     * $localTime); a row with no appointment date snapshot is then left out. Null: no limit.
     *
     * @return LengthAwarePaginator<int, AppointmentReminderMessage>
     */
    public function paginatePast(
        int $therapistUserId,
        string $localDate,
        string $localTime,
        string $search,
        int $page,
        int $perPage,
        ?TherapistReminderLabel $label = null,
        ?CarbonInterface $noConfirmationCutoff = null,
        ?CarbonInterface $since = null,
    ): LengthAwarePaginator;

    /**
     * Past rows per label, in one aggregate query: the search and the $since range (as in
     * paginatePast) apply, a status filter does not.
     *
     * @return array{all: int, not_delivered: int, no_confirmation: int, sent: int, delivered: int, read: int}
     */
    public function countPast(int $therapistUserId, string $localDate, string $localTime, string $search, CarbonInterface $noConfirmationCutoff, ?CarbonInterface $since = null): array;
}
