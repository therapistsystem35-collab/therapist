<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingOtp;
use Carbon\CarbonImmutable;

interface IBookingOtpRepository
{
    /**
     * Marks every still active code for this phone and therapist as invalidated.
     */
    public function invalidateActive(int $therapistId, string $phoneHash, CarbonImmutable $now): void;

    public function create(int $therapistId, string $phoneHash, string $codeHash, CarbonImmutable $expiresAt, CarbonImmutable $now): BookingOtp;

    /**
     * Newest code that is not verified, not invalidated and not expired, row
     * locked for the caller's transaction.
     */
    public function newestActiveForUpdate(int $therapistId, string $phoneHash, CarbonImmutable $now): ?BookingOtp;

    public function save(BookingOtp $otp): void;
}
