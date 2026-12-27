<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use Spatie\LaravelData\Data;

/** A patient on the home's recent patients card. */
final class DashboardRecentPatientData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $initials,
    ) {}
}
