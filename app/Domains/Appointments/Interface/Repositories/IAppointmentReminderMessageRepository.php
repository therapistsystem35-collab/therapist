<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Models\AppointmentReminderMessage;
use Carbon\CarbonInterface;

/**
 * Writes of the WhatsApp reminder log. Rows are only ever created and moved forward and events are
 * only ever appended; the retention prune is the one thing that removes them.
 */
interface IAppointmentReminderMessageRepository
{
    /** The reminder job's row that Meta has not accepted and that is not closed, if any. */
    public function findOpenForJob(int $appointmentId, string $jobId): ?AppointmentReminderMessage;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): AppointmentReminderMessage;

    public function save(AppointmentReminderMessage $message): void;

    /**
     * Runs $change on the row with this correlation id (or wamid), locked for update, inside one
     * transaction. Null when there is no such row.
     *
     * @template T
     *
     * @param  callable(AppointmentReminderMessage): T  $change
     * @return T|null
     */
    public function withLockedByCorrelation(string $correlationId, callable $change): mixed;

    /**
     * @template T
     *
     * @param  callable(AppointmentReminderMessage): T  $change
     * @return T|null
     */
    public function withLockedByWamid(string $wamid, callable $change): mixed;

    /**
     * Appends one timeline event. False when an event with this dedupe key exists already (a
     * repeated webhook delivery), and nothing is written.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function appendEvent(AppointmentReminderMessage $message, string $dedupeKey, array $attributes): bool;

    /**
     * Inserts a backfill row unless one with its backfill key or wamid exists. Never updates.
     * Returns false when nothing was inserted.
     */
    public function insertBackfill(AppointmentReminderMessage $message): bool;

    /**
     * True when the log already has a not-sent row closed for $reason for this appointment at this
     * date and time snapshot.
     */
    public function hasNotSent(int $appointmentId, string $reason, ?string $appointmentDate, ?string $appointmentTime): bool;

    /** True when the log has a reminder for this appointment within $seconds of $at. */
    public function existsNear(int $appointmentId, CarbonInterface $at, int $seconds): bool;

    /** Clears the raw Meta objects received before $cutoff. Returns how many events lost theirs. */
    public function clearRawPayloadsBefore(CarbonInterface $cutoff): int;
}
