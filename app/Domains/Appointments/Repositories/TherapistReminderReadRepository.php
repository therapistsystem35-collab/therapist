<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Interface\Repositories\ITherapistReminderReadRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Both tabs are one SQL query each (plus the paginator's count and one status-count aggregate), so
 * pagination stays exact and the query count does not grow with the rows. The status filters are
 * SQL mirrors of TherapistReminderStatusMapper and TherapistReminderLogService::upcomingRow; the
 * page tests check each filter against the labels the service gives. Upcoming starts from appointment_schedules and attaches
 * the appointment's current reminder row with a lateral join; Past starts from the reminder rows
 * through the latest-per-window rule, optionally from a start date ($since); Past's owner filter
 * and date range use arm_therapist_appointment_index, the owner filter elsewhere uses
 * arm_therapist_occurred_index; row
 * lookups by appointment use arm_appointment_job_index. No phone column is ever selected.
 */
final class TherapistReminderReadRepository implements ITherapistReminderReadRepository
{
    private const string TABLE = 'appointment_reminder_messages';

    /** Superseded attempts: a newer reminder or the appointment's own end took over. */
    private const array HIDDEN_CLOSED_REASONS = ['replaced', 'appointment_closed'];

    /** Rows where no reminder reached WhatsApp: in neither tab. */
    private const array NO_REMINDER = ['rejected', 'not_sent'];

    /** Rows of a reminder that went out, for appointments that already started. */
    private const array PAST_STATUSES = ['sent', 'delivered', 'read', 'failed'];

    /** When Meta took a sent reminder: the start of the delivery wait (TherapistReminderStatusMapper). */
    private const string PAST_SENT_ANCHOR = 'COALESCE(arm.accepted_at, arm.sent_at, arm.occurred_at)';

    /** Upcoming rows labelled Not delivered: the current row is a real failure. */
    private const string UPCOMING_FAILED = "cur.status = 'failed'";

    private const int SEARCH_MAX_LENGTH = 100;

    public function paginateUpcoming(
        int $therapistUserId,
        string $localDate,
        string $localTime,
        string $search,
        int $page,
        int $perPage,
        ?TherapistReminderLabel $label = null,
        ?CarbonInterface $noConfirmationCutoff = null,
    ): LengthAwarePaginator {
        $query = $this->upcomingQuery($therapistUserId, $localDate, $localTime, $search);

        if ($label !== null) {
            $this->applyUpcomingLabel($query, $label, $this->cutoff($noConfirmationCutoff));
        }

        return $query
            ->orderBy('a.date')
            ->orderBy('a.time')
            ->orderBy('a.id')
            ->withCasts([
                'cur_occurred_at' => 'datetime',
                'cur_accepted_at' => 'datetime',
                'cur_sent_at' => 'datetime',
                'cur_delivered_at' => 'datetime',
                'cur_read_at' => 'datetime',
            ])
            ->paginate($perPage, [
                'a.id', 'a.date', 'a.time', 'a.location_type', 'a.reminder_sent_at', 'tl.name as location_name',
                'u.first_name', 'u.middle_name', 'u.last_name',
                // The profile link only for a patient who is still this therapist's own and not removed.
                DB::raw('CASE WHEN p.deleted_at IS NULL AND p.therapist_id = a.therapist_id THEN p.id END as linkable_patient_id'),
                'cur.id as cur_id', 'cur.status as cur_status', 'cur.patient_name as cur_patient_name',
                'cur.occurred_at as cur_occurred_at', 'cur.accepted_at as cur_accepted_at', 'cur.sent_at as cur_sent_at',
                'cur.delivered_at as cur_delivered_at', 'cur.read_at as cur_read_at',
            ], 'page', max(1, $page));
    }

    public function countUpcoming(int $therapistUserId, string $localDate, string $localTime, string $search, CarbonInterface $noConfirmationCutoff): array
    {
        $cutoff = $this->cutoff($noConfirmationCutoff);
        [$noConfirmation, $noConfirmationBindings] = $this->upcomingNoConfirmationSql($cutoff);

        $counts = $this->upcomingQuery($therapistUserId, $localDate, $localTime, $search)
            ->toBase()
            ->selectRaw(
                'COUNT(*) FILTER (WHERE '.self::UPCOMING_FAILED.') AS not_delivered_count, '
                ."COUNT(*) FILTER (WHERE {$noConfirmation}) AS no_confirmation_count",
                $noConfirmationBindings,
            )
            ->first();

        return [
            'not_delivered' => (int) ($counts->not_delivered_count ?? 0),
            'no_confirmation' => (int) ($counts->no_confirmation_count ?? 0),
        ];
    }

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
    ): LengthAwarePaginator {
        $query = $this->pastQuery($therapistUserId, $localDate, $localTime, $search, $since)
            // The profile link only for a patient who is still this therapist's own and not removed.
            ->leftJoin('patients as p', static fn (JoinClause $join) => $join
                ->on('p.id', '=', 'arm.patient_id')
                ->on('p.therapist_id', '=', 'arm.therapist_id')
                ->whereNull('p.deleted_at'));

        if ($label !== null) {
            $this->applyPastLabel($query, $label, $this->cutoff($noConfirmationCutoff));
        }

        return $query
            ->orderByRaw('arm.appointment_date DESC NULLS LAST')
            ->orderByRaw('arm.appointment_time DESC NULLS LAST')
            ->orderByDesc('arm.occurred_at')
            ->orderByDesc('arm.id')
            ->paginate($perPage, [
                'arm.id', 'arm.patient_name', 'arm.appointment_date', 'arm.appointment_time', 'arm.location_type', 'arm.location_label',
                'arm.status', 'arm.occurred_at', 'arm.accepted_at', 'arm.sent_at', 'arm.delivered_at', 'arm.read_at',
                'p.id as linkable_patient_id',
            ], 'page', max(1, $page));
    }

    public function countPast(int $therapistUserId, string $localDate, string $localTime, string $search, CarbonInterface $noConfirmationCutoff, ?CarbonInterface $since = null): array
    {
        $cutoff = $this->cutoff($noConfirmationCutoff);
        $sql = static fn (TherapistReminderLabel $label): string => self::pastLabelSql($label)[0];

        $counts = $this->pastQuery($therapistUserId, $localDate, $localTime, $search, $since)
            ->toBase()
            ->selectRaw(
                'COUNT(*) AS all_count, '
                .'COUNT(*) FILTER (WHERE '.$sql(TherapistReminderLabel::NotDelivered).') AS not_delivered_count, '
                .'COUNT(*) FILTER (WHERE '.$sql(TherapistReminderLabel::NoConfirmation).') AS no_confirmation_count, '
                .'COUNT(*) FILTER (WHERE '.$sql(TherapistReminderLabel::Sent).') AS sent_count, '
                .'COUNT(*) FILTER (WHERE '.$sql(TherapistReminderLabel::Delivered).') AS delivered_count, '
                .'COUNT(*) FILTER (WHERE '.$sql(TherapistReminderLabel::Read).') AS read_count',
                [$cutoff, $cutoff],
            )
            ->first();

        return [
            'all' => (int) ($counts->all_count ?? 0),
            'not_delivered' => (int) ($counts->not_delivered_count ?? 0),
            'no_confirmation' => (int) ($counts->no_confirmation_count ?? 0),
            'sent' => (int) ($counts->sent_count ?? 0),
            'delivered' => (int) ($counts->delivered_count ?? 0),
            'read' => (int) ($counts->read_count ?? 0),
        ];
    }

    /**
     * Upcoming without order or columns: future appointments of this therapist that have a
     * reminder, with the current reminder row as `cur` and the patient as `p` / `u`.
     *
     * @return Builder<AppointmentSchedule>
     */
    private function upcomingQuery(int $therapistUserId, string $localDate, string $localTime, string $search): Builder
    {
        // The appointment's current reminder row: the latest that passes the row rules, of this
        // send (already sent) or of this exact date and time (not sent yet).
        $current = DB::table(self::TABLE.' as r')
            ->select(['r.id', 'r.status', 'r.patient_name', 'r.occurred_at', 'r.accepted_at', 'r.sent_at', 'r.delivered_at', 'r.read_at'])
            ->where('r.therapist_id', $therapistUserId)
            ->whereColumn('r.appointment_schedule_id', 'a.id')
            ->where(static fn (QueryBuilder $window) => $window
                ->whereNotNull('a.reminder_sent_at')
                ->orWhere(static fn (QueryBuilder $match) => $match
                    ->whereColumn('r.appointment_date', 'a.date')
                    ->whereColumn('r.appointment_time', 'a.time')));
        $this->applyRowRules($current, 'r');
        $current->orderByDesc('r.occurred_at')->orderByDesc('r.id')->limit(1);

        return AppointmentSchedule::query()
            ->from('appointment_schedules as a')
            ->leftJoinLateral($current, 'cur')
            // No soft-delete scope: a removed patient's sent reminder still shows.
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('therapist_locations as tl', 'tl.id', '=', 'a.therapist_location_id')
            ->where('a.therapist_id', $therapistUserId)
            ->whereNotNull('a.patient_id')
            ->where('a.status', '<>', AppointmentStatus::Cancelled->value)
            ->whereRaw('(a.date, a.time) > (?::date, ?::time)', [$localDate, $localTime])
            ->where(static fn (Builder $has) => $has
                ->where(static fn (Builder $row) => $row->whereNotNull('cur.id')->whereNotIn('cur.status', self::NO_REMINDER))
                ->orWhereNotNull('a.reminder_sent_at')
                ->orWhere(static fn (Builder $armed) => $armed
                    ->whereNotNull('a.reminder_job_id')
                    ->where('a.status', AppointmentStatus::Scheduled->value)
                    ->where(static fn (Builder $accepts) => $accepts
                        ->whereNull('p.appointment_reminders_enabled')
                        ->orWhere('p.appointment_reminders_enabled', true))
                    ->where(static fn (Builder $contact) => $contact
                        ->where(static fn (Builder $own) => $own
                            ->whereNull('p.deleted_at')
                            ->whereNull('u.deleted_at')
                            ->whereRaw("NULLIF(TRIM(u.phone), '') IS NOT NULL"))
                        ->orWhereExists(static fn (QueryBuilder $guardian) => $guardian
                            ->selectRaw('1')
                            ->from('guardian_patients as gp')
                            ->join('users as gu', 'gu.id', '=', 'gp.guardian_user_id')
                            ->whereColumn('gp.patient_id', 'a.patient_id')
                            ->whereNull('gp.revoked_at')
                            ->whereNull('gu.deleted_at')
                            ->whereRaw("NULLIF(TRIM(gu.phone), '') IS NOT NULL")))))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = $this->like($search);
                $query->where(static fn (Builder $name) => $name
                    ->whereRaw("concat_ws(' ', u.first_name, u.middle_name, u.last_name) ilike ?", [$like])
                    ->orWhere('cur.patient_name', 'ilike', $like));
            });
    }

    /**
     * Upcoming rows the service gives $label (TherapistReminderLogService::upcomingRow). Upcoming
     * filters by the two problem labels only.
     *
     * @param  Builder<AppointmentSchedule>  $query
     */
    private function applyUpcomingLabel(Builder $query, TherapistReminderLabel $label, string $cutoff): void
    {
        match ($label) {
            TherapistReminderLabel::NotDelivered => $query->whereRaw(self::UPCOMING_FAILED),
            TherapistReminderLabel::NoConfirmation => $query->whereRaw(...$this->upcomingNoConfirmationSql($cutoff)),
            default => throw new InvalidArgumentException('Upcoming filters by Not delivered or No confirmation yet only.'),
        };
    }

    /**
     * Upcoming rows the service labels No confirmation yet: a sent current row whose delivery wait
     * ran out, or, with no usable current row (none, rejected or not_sent), the appointment's own
     * sent marker past the wait.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function upcomingNoConfirmationSql(string $cutoff): array
    {
        $noReminder = "'".implode("', '", self::NO_REMINDER)."'";

        return [
            "((cur.status = 'sent' AND COALESCE(cur.accepted_at, cur.sent_at, cur.occurred_at) <= ?::timestamp)"
            ." OR ((cur.id IS NULL OR cur.status IN ({$noReminder})) AND a.reminder_sent_at <= ?::timestamp))",
            [$cutoff, $cutoff],
        ];
    }

    /**
     * Past without order or columns: the therapist's visible rows of reminders that went out, for
     * appointments that already started (and, with $since, started at or after it), matching the
     * search. Both the list and the counts are built on this, so they always share one range.
     *
     * @return Builder<AppointmentReminderMessage>
     */
    private function pastQuery(int $therapistUserId, string $localDate, string $localTime, string $search, ?CarbonInterface $since = null): Builder
    {
        $query = $this->visible($therapistUserId)
            ->whereIn('arm.status', self::PAST_STATUSES)
            ->where(static fn (Builder $started) => $started
                ->whereNull('arm.appointment_date')
                ->orWhereRaw("(arm.appointment_date, COALESCE(arm.appointment_time, TIME '00:00')) <= (?::date, ?::time)", [$localDate, $localTime]))
            ->when($search !== '', fn (Builder $query) => $query->where('arm.patient_name', 'ilike', $this->like($search)));

        if ($since !== null) {
            $query->whereRaw(...self::pastSinceSql($since));
        }

        return $query;
    }

    /**
     * The Past range: appointment start at or after $since, compared as a wall-clock date and time
     * like the "already started" bound ($since carries the practice zone; only its date and time
     * are read). The plain date bound comes first so arm_therapist_appointment_index (therapist_id,
     * appointment_date) can do the range scan; the row comparison then trims the first day to the
     * minute. A row with no appointment date is outside every range.
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function pastSinceSql(CarbonInterface $since): array
    {
        $date = $since->format('Y-m-d');

        return [
            'arm.appointment_date >= ?::date'
            ." AND (arm.appointment_date, COALESCE(arm.appointment_time, TIME '00:00')) >= (?::date, ?::time)",
            [$date, $date, $since->format('H:i:s')],
        ];
    }

    /**
     * Past rows the status mapper gives $label (TherapistReminderStatusMapper::label), including
     * its "at or before the cutoff" rule for a sent row with no delivery report.
     *
     * @param  Builder<AppointmentReminderMessage>  $query
     */
    private function applyPastLabel(Builder $query, TherapistReminderLabel $label, string $cutoff): void
    {
        [$sql, $cutoffBindings] = self::pastLabelSql($label);

        $query->whereRaw($sql, array_fill(0, $cutoffBindings, $cutoff));
    }

    /**
     * The SQL condition for one Past label, and how many cutoff bindings it takes. One source for
     * both the filter and the counts, so they cannot drift apart.
     *
     * @return array{0: string, 1: int}
     */
    private static function pastLabelSql(TherapistReminderLabel $label): array
    {
        $anchor = self::PAST_SENT_ANCHOR;

        return match ($label) {
            TherapistReminderLabel::Read => ["arm.status = 'read'", 0],
            TherapistReminderLabel::Delivered => ["arm.status = 'delivered'", 0],
            TherapistReminderLabel::Sent => ["(arm.status = 'sent' AND {$anchor} > ?::timestamp)", 1],
            // Only a real failure reported by WhatsApp.
            TherapistReminderLabel::NotDelivered => ["arm.status = 'failed'", 0],
            TherapistReminderLabel::NoConfirmation => ["(arm.status = 'sent' AND {$anchor} <= ?::timestamp)", 1],
            // Never a Past label: no row.
            TherapistReminderLabel::Scheduled => ['1 = 0', 0],
        };
    }

    /**
     * The cutoff as a naive timestamp in the storage zone: timestamp columns hold the app zone's
     * wall clock (IAppointmentClock::storageNow()), so the instant is converted before binding.
     */
    private function cutoff(?CarbonInterface $cutoff): string
    {
        if ($cutoff === null) {
            throw new InvalidArgumentException('A status filter needs the No confirmation yet cutoff.');
        }

        return CarbonImmutable::instance($cutoff)->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /**
     * The therapist's rows that pass the visibility rule (see the interface).
     *
     * @return Builder<AppointmentReminderMessage>
     */
    private function visible(int $therapistUserId): Builder
    {
        $query = AppointmentReminderMessage::query()
            ->from(self::TABLE.' as arm')
            ->where('arm.therapist_id', $therapistUserId);

        $this->applyRowRules($query->getQuery(), 'arm');

        // Latest per send window: hidden when a newer visible row of the same window exists.
        $query->whereNotExists(function (QueryBuilder $newer) use ($therapistUserId): void {
            $newer->selectRaw('1')
                ->from(self::TABLE.' as newer')
                ->where('newer.therapist_id', $therapistUserId)
                ->whereColumn('newer.appointment_schedule_id', 'arm.appointment_schedule_id')
                ->where(static fn (QueryBuilder $date) => $date
                    ->whereColumn('newer.appointment_date', 'arm.appointment_date')
                    ->orWhere(static fn (QueryBuilder $both) => $both->whereNull('newer.appointment_date')->whereNull('arm.appointment_date')))
                ->where(static fn (QueryBuilder $later) => $later
                    ->whereColumn('newer.occurred_at', '>', 'arm.occurred_at')
                    ->orWhere(static fn (QueryBuilder $tie) => $tie
                        ->whereColumn('newer.occurred_at', '=', 'arm.occurred_at')
                        ->whereColumn('newer.id', '>', 'arm.id')));

            $this->applyRowRules($newer, 'newer');
        });

        return $query;
    }

    /** Rules that depend on the row alone: superseded attempts and nameless backfill rows are out. */
    private function applyRowRules(QueryBuilder $query, string $alias): void
    {
        $query
            ->where(static fn (QueryBuilder $closed) => $closed
                ->whereNull("{$alias}.closed_reason")
                ->orWhereNotIn("{$alias}.closed_reason", self::HIDDEN_CLOSED_REASONS))
            ->where(static fn (QueryBuilder $source) => $source
                ->where("{$alias}.source", '<>', AppointmentReminderMessage::SOURCE_BACKFILL)
                ->orWhere(static fn (QueryBuilder $named) => $named
                    ->whereNotNull("{$alias}.patient_name")
                    ->whereRaw("TRIM({$alias}.patient_name) <> ''")));
    }

    /** A case-insensitive "contains" pattern with % and _ taken literally. */
    private function like(string $search): string
    {
        return '%'.addcslashes(mb_substr($search, 0, self::SEARCH_MAX_LENGTH), '%_\\').'%';
    }
}
