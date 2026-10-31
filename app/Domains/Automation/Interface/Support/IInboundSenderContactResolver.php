<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Support;

interface IInboundSenderContactResolver
{
    /**
     * The E.164 phone of the therapist the sender should contact: only when the sender's number
     * belongs to a patient (or their guardian) with an appointment in the last 30 days or later.
     * Null otherwise.
     */
    public function therapistPhoneFor(string $senderE164): ?string;
}
