<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class UpdatePatientSleepPatternData
{
    public function __construct(
        public ?string $sleepPattern,
    ) {}
}
