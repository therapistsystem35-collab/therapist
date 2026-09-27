<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Events;

/**
 * Fired after a case first becomes closed with a report available.
 * PatientPortal queues the case-report email (idempotent token/lock).
 */
final readonly class CaseClosedWithReport
{
    public function __construct(
        public int $injuryId,
        public string $trigger = 'first_close',
    ) {}
}
