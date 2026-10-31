<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

use App\Domains\Booking\Support\SessionPhone;

/**
 * Where the submit reads the patient's phone from. The default reads the patient's session. A seam so
 * a process without an HTTP session (the concurrency test workers) can supply one, while normal runs
 * keep the real session. The phone never comes from the submitted form.
 */
interface ISessionPhoneResolver
{
    public function resolve(int $therapistId): ?SessionPhone;
}
