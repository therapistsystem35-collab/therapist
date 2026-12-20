<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\DTO;

/** Whether the physio patient profile offers "Send" or "Resend activation link", and to which phone. */
final readonly class PatientActivationFlagsData
{
    public function __construct(
        public bool $canSend,
        public bool $canResend,
        public string $phone,
    ) {}
}
