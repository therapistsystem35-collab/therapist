<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Support;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;

final readonly class CaseAgentOwnedCase
{
    public function __construct(
        public Patient $patient,
        public Injury $case,
    ) {}
}
