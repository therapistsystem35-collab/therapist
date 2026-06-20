<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use RuntimeException;

class PatientHasClinicalDataException extends RuntimeException
{
    public function __construct(
        public readonly ?RelationshipClinicalDataCounts $counts = null,
        ?string $message = null,
    ) {
        parent::__construct(
            $message ?? $counts?->toBlockingMessage() ?? 'This patient has clinical records and cannot be removed.',
        );
    }
}
