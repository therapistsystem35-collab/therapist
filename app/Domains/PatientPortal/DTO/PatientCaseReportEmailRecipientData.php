<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\DTO;

final readonly class PatientCaseReportEmailRecipientData
{
    public function __construct(
        public int $userId,
        public string $kind,
        public string $name,
        public ?string $email,
    ) {}
}
