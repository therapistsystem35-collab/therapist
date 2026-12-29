<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** What the patient paid on the session's day, in the therapist's currency. */
final class SessionPaymentData extends Data
{
    public function __construct(
        public string $total,
        public int $count,
    ) {}
}
