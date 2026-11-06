<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Models\BookingOtp;
use Carbon\CarbonImmutable;

final class BookingOtpRepository
{
    /**
     * Marks every still active code for this phone and therapist as invalidated.
     */
    public function invalidateActive(int $therapistId, string $phoneHash, CarbonImmutable $now): void
    {
        BookingOtp::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->whereNull('verified_at')
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => $this->storage($now)]);
    }

    public function create(int $therapistId, string $phoneHash, string $codeHash, CarbonImmutable $expiresAt, CarbonImmutable $now): BookingOtp
    {
        return BookingOtp::query()->create([
            'therapist_id' => $therapistId,
            'phone_hash' => $phoneHash,
            'code_hash' => $codeHash,
            'attempts' => 0,
            'expires_at' => $this->storage($expiresAt),
            'created_at' => $this->storage($now),
        ]);
    }

    /**
     * Newest code that is not verified, not invalidated and not expired, row
     * locked for the caller's transaction.
     */
    public function newestActiveForUpdate(int $therapistId, string $phoneHash, CarbonImmutable $now): ?BookingOtp
    {
        return BookingOtp::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->whereNull('verified_at')
            ->whereNull('invalidated_at')
            ->where('expires_at', '>', $this->storage($now))
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
    }

    public function save(BookingOtp $otp): void
    {
        $otp->save();
    }

    /**
     * Naive timestamp columns are stored in the app zone.
     */
    private function storage(CarbonImmutable $instant): CarbonImmutable
    {
        return $instant->setTimezone((string) config('app.timezone'));
    }
}
