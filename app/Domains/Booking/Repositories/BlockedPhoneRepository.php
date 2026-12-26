<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The blocked numbers of online booking, per phone hash. A row with no therapist blocks every therapist.
 */
final class BlockedPhoneRepository
{
    public function isBlocked(int $therapistId, string $phoneHash): bool
    {
        return $phoneHash !== '' && $this->covering($therapistId)->where('phone_hash', $phoneHash)->exists();
    }

    /**
     * Idempotent: a number already blocked in this scope stays as it is.
     *
     * @return array{0: BookingBlockedPhone, 1: bool} the row and whether it was added now
     */
    public function add(?int $therapistId, string $phoneHash, ?string $hint, ?string $phone, ?string $reason, ?int $blockedBy, CarbonImmutable $at): array
    {
        $row = BookingBlockedPhone::query()->firstOrCreate(
            ['therapist_id' => $therapistId, 'phone_hash' => $phoneHash],
            [
                'phone_hint' => $hint,
                'phone' => $phone,
                'reason' => $reason,
                'blocked_by' => $blockedBy,
                'created_at' => $at->setTimezone((string) config('app.timezone')),
            ],
        );

        return [$row, $row->wasRecentlyCreated];
    }

    /**
     * The appointments, of the given ids, that came from a booking whose number is blocked for this therapist.
     * Blocking leaves them in place, so the calendar flags them.
     *
     * @param  list<int>  $appointmentIds
     * @return list<int>
     */
    public function blockedAppointmentIds(int $therapistId, array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        return BookingRequest::query()
            ->whereIn('appointment_schedule_id', $appointmentIds)
            ->whereIn('phone_hash', $this->covering($therapistId)->select('phone_hash'))
            ->pluck('appointment_schedule_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function find(int $id): ?BookingBlockedPhone
    {
        return BookingBlockedPhone::query()->find($id);
    }

    public function remove(BookingBlockedPhone $row): void
    {
        $row->delete();
    }

    /**
     * What one therapist sees: their own rows and the rows that block everyone.
     *
     * @return Collection<int, BookingBlockedPhone>
     */
    public function listFor(int $therapistId): Collection
    {
        return $this->covering($therapistId)->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    /**
     * Every block, newest first, for the admin page.
     *
     * @return Collection<int, BookingBlockedPhone>
     */
    public function all(): Collection
    {
        return BookingBlockedPhone::query()
            ->with(['therapist:id,first_name,last_name', 'blocker:id,first_name,last_name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Builder<BookingBlockedPhone>
     */
    private function covering(int $therapistId): Builder
    {
        return BookingBlockedPhone::query()->where(
            fn (Builder $q) => $q->where('therapist_id', $therapistId)->orWhereNull('therapist_id'),
        );
    }
}
