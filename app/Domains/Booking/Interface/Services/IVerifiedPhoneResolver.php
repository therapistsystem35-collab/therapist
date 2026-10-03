<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

use App\Domains\Booking\Support\VerifiedPhone;

/**
 * Where the OTP verified phone comes from. The default reads the patient's
 * session. A seam so a process without an HTTP session (the concurrency test
 * workers) can supply one, while normal runs keep the real session check.
 */
interface IVerifiedPhoneResolver
{
    public function resolve(int $therapistId): ?VerifiedPhone;
}
