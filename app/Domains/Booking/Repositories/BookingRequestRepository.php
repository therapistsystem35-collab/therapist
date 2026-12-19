<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class BookingRequestRepository implements IBookingRequestRepository
{
    public function create(array $attributes): BookingRequest
    {
        return BookingRequest::query()->create($attributes);
    }

    public function findByIdempotencyKey(string $storedKey): ?BookingRequest
    {
        return BookingRequest::query()->where('idempotency_key', $storedKey)->first();
    }

    public function findById(int $id): ?BookingRequest
    {
        return BookingRequest::query()->find($id);
    }

    public function findByTokenHash(string $tokenHash): ?BookingRequest
    {
        return BookingRequest::query()->where('manage_token_hash', $tokenHash)->first();
    }

    public function findForUpdate(int $id): ?BookingRequest
    {
        return BookingRequest::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function save(BookingRequest $request): BookingRequest
    {
        $request->save();

        return $request;
    }

    public function countLivePendingForPhone(int $therapistId, string $phoneHash, CarbonImmutable $now): int
    {
        return $this->livePending($therapistId, $now)->where('phone_hash', $phoneHash)->count();
    }

    public function countLivePendingForTherapist(int $therapistId, CarbonImmutable $now): int
    {
        return $this->livePending($therapistId, $now)->count();
    }

    public function countUpcomingOnlineForPhone(int $therapistId, string $phoneHash, CarbonImmutable $nowLocal): int
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            // Counted for whoever holds the appointment now: the requester, or the patient the clinic moved
            // it to (holder_changed_at set, keyed by that patient's phone, none when they have no phone).
            ->where(function (Builder $who) use ($phoneHash): void {
                $who->where(fn (Builder $own) => $own->whereNull('holder_changed_at')->where('phone_hash', $phoneHash))
                    ->orWhere(fn (Builder $moved) => $moved->whereNotNull('holder_changed_at')->where('holder_phone_hash', $phoneHash));
            })
            ->where('status', BookingRequestStatus::Accepted->value)
            ->whereHas('appointmentSchedule', function (Builder $q) use ($nowLocal): void {
                $q->where('status', AppointmentStatus::Scheduled->value)
                    ->where('source', AppointmentSource::OnlineBooking->value)
                    ->where(function (Builder $when) use ($nowLocal): void {
                        $when->whereDate('date', '>', $nowLocal->toDateString())
                            ->orWhere(function (Builder $today) use ($nowLocal): void {
                                $today->whereDate('date', $nowLocal->toDateString())
                                    ->where('time', '>', $nowLocal->format('H:i:s'));
                            });
                    });
            })
            ->count();
    }

    public function countUpcomingOnlineForPatient(int $therapistId, int $patientId, CarbonImmutable $nowLocal): int
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->where('status', BookingRequestStatus::Accepted->value)
            ->whereHas('appointmentSchedule', function (Builder $q) use ($patientId, $nowLocal): void {
                $q->where('patient_id', $patientId)
                    ->where('status', AppointmentStatus::Scheduled->value)
                    ->where('source', AppointmentSource::OnlineBooking->value)
                    ->where(function (Builder $when) use ($nowLocal): void {
                        $when->whereDate('date', '>', $nowLocal->toDateString())
                            ->orWhere(function (Builder $today) use ($nowLocal): void {
                                $today->whereDate('date', $nowLocal->toDateString())
                                    ->where('time', '>', $nowLocal->format('H:i:s'));
                            });
                    });
            })
            ->count();
    }

    public function countCreatedBetween(int $therapistId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $zone = (string) config('app.timezone');

        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->where('created_at', '>=', $from->setTimezone($zone))
            ->where('created_at', '<', $to->setTimezone($zone))
            ->count();
    }

    public function countPublicLinkOutcomesBetween(int $therapistId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $zone = (string) config('app.timezone');

        $rows = BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->where('source', BookingRequestSource::PublicLink->value)
            ->whereIn('status', [
                BookingRequestStatus::Accepted->value,
                BookingRequestStatus::Pending->value,
                BookingRequestStatus::TimeProposed->value,
                BookingRequestStatus::Declined->value,
                BookingRequestStatus::Rejected->value,
                BookingRequestStatus::Expired->value,
            ])
            ->where('created_at', '>=', $from->setTimezone($zone))
            ->where('created_at', '<', $to->setTimezone($zone))
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Past its expiry but not yet swept is no longer waiting.
        $lapsed = BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->where('source', BookingRequestSource::PublicLink->value)
            ->whereIn('status', BookingRequestStatus::openValues())
            ->where('created_at', '>=', $from->setTimezone($zone))
            ->where('created_at', '<', $to->setTimezone($zone))
            ->where('expires_at', '<=', CarbonImmutable::now()->setTimezone($zone))
            ->count();

        return [
            'bookings' => (int) ($rows[BookingRequestStatus::Accepted->value] ?? 0),
            'waiting' => (int) ($rows[BookingRequestStatus::Pending->value] ?? 0) + (int) ($rows[BookingRequestStatus::TimeProposed->value] ?? 0) - $lapsed,
            'declined' => (int) ($rows[BookingRequestStatus::Rejected->value] ?? 0) + (int) ($rows[BookingRequestStatus::Expired->value] ?? 0) + (int) ($rows[BookingRequestStatus::Declined->value] ?? 0) + $lapsed,
        ];
    }

    /**
     * expires_at is a naive timestamp stored in the app zone, so compare in that zone.
     * Expired but not yet swept rows do not count, the same rule the engine uses.
     *
     * @return Builder<BookingRequest>
     */
    private function livePending(int $therapistId, CarbonImmutable $now): Builder
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->whereIn('status', BookingRequestStatus::openValues())
            ->where('expires_at', '>', $now->setTimezone((string) config('app.timezone')));
    }
}
