<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\Services\IVerifiedPhoneResolver;
use App\Domains\Booking\Support\VerifiedPhone;

final class SessionVerifiedPhoneResolver implements IVerifiedPhoneResolver
{
    public function __construct(private readonly BookingOtpService $otps) {}

    public function resolve(int $therapistId): ?VerifiedPhone
    {
        return $this->otps->isVerified($therapistId);
    }
}
