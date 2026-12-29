<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** The case on the patient's case page. Day labels are English `M j, Y`; the `*Iso` twin (`Y-m-d`) is what Arabic reprints. */
final class PortalCaseSummaryData extends Data
{
    public function __construct(
        public ?string $title,
        /** active, on_hold or closed; only a closed case has a case report */
        public string $status,
        public ?string $injuryDate,
        public ?string $injuryDateIso,
        public ?string $endDate,
        public ?string $endDateIso,
    ) {}
}
