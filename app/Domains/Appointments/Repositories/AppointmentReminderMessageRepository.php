<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class AppointmentReminderMessageRepository implements IAppointmentReminderMessageRepository
{
    public function findOpenForJob(int $appointmentId, string $jobId): ?AppointmentReminderMessage
    {
        /** @var AppointmentReminderMessage|null */
        return AppointmentReminderMessage::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->where('job_id', $jobId)
            ->where('source', AppointmentReminderMessage::SOURCE_LIVE)
            ->whereNull('accepted_at')
            ->whereNull('closed_at')
            ->latest('id')
            ->first();
    }

    public function create(array $attributes): AppointmentReminderMessage
    {
        /** @var AppointmentReminderMessage */
        return AppointmentReminderMessage::query()->create($attributes);
    }

    public function save(AppointmentReminderMessage $message): void
    {
        $message->save();
    }

    public function withLockedByCorrelation(string $correlationId, callable $change): mixed
    {
        return $this->withLocked('correlation_id', $correlationId, $change);
    }

    public function withLockedByWamid(string $wamid, callable $change): mixed
    {
        return $this->withLocked('wamid', $wamid, $change);
    }

    public function appendEvent(AppointmentReminderMessage $message, string $dedupeKey, array $attributes): bool
    {
        if (AppointmentReminderMessageEvent::query()->where('dedupe_key', $dedupeKey)->exists()) {
            return false;
        }

        $event = new AppointmentReminderMessageEvent;
        $event->forceFill([...$attributes, 'message_id' => $message->id, 'dedupe_key' => $dedupeKey]);

        // A concurrent copy of the same webhook may insert first; the unique key keeps one.
        return DB::transaction(static function () use ($event): bool {
            $inserted = AppointmentReminderMessageEvent::query()->insertOrIgnore([
                ...$event->getAttributes(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $inserted > 0;
        });
    }

    public function insertBackfill(AppointmentReminderMessage $message): bool
    {
        return AppointmentReminderMessage::query()->insertOrIgnore([
            ...$message->getAttributes(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) > 0;
    }

    public function hasNotSent(int $appointmentId, string $reason, ?string $appointmentDate, ?string $appointmentTime): bool
    {
        $query = AppointmentReminderMessage::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->where('status', ReminderMessageStatus::NotSent)
            ->where('closed_reason', $reason);

        $appointmentDate === null ? $query->whereNull('appointment_date') : $query->whereDate('appointment_date', $appointmentDate);
        $appointmentTime === null ? $query->whereNull('appointment_time') : $query->where('appointment_time', $appointmentTime);

        return $query->exists();
    }

    public function existsNear(int $appointmentId, CarbonInterface $at, int $seconds): bool
    {
        return AppointmentReminderMessage::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->whereBetween('occurred_at', [$at->copy()->subSeconds($seconds), $at->copy()->addSeconds($seconds)])
            ->exists();
    }

    public function clearRawPayloadsBefore(CarbonInterface $cutoff): int
    {
        return AppointmentReminderMessageEvent::query()
            ->whereNotNull('raw')
            ->where('received_at', '<', $cutoff)
            ->update(['raw' => null, 'updated_at' => now()]);
    }

    /**
     * @template T
     *
     * @param  callable(AppointmentReminderMessage): T  $change
     * @return T|null
     */
    private function withLocked(string $column, string $value, callable $change): mixed
    {
        return DB::transaction(static function () use ($column, $value, $change): mixed {
            /** @var AppointmentReminderMessage|null $message */
            $message = AppointmentReminderMessage::query()
                ->where($column, $value)
                ->lockForUpdate()
                ->first();

            return $message !== null ? $change($message) : null;
        });
    }
}
