<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * Summary strip counts over all leads. Not affected by the list filters.
 * contacted, interested and subscribed count leads currently in that status.
 * overdue uses the same rule as the Overdue filter.
 */
final readonly class TherapistLeadStatsData
{
    public function __construct(
        public int $total,
        public int $newThisWeek,
        public int $contacted,
        public int $interested,
        public int $subscribed,
        public int $overdue,
    ) {}
}
