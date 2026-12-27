<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** The latest session with exercises under one therapist. */
final class HomeLatestSessionData extends Data
{
    public function __construct(
        /** Y-m-d */
        public string $date,
        public string $caseId,
        public string $sessionId,
        public ?string $title,
    ) {}
}
