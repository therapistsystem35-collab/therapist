<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** A session row on the patient's case page. */
final class PortalCaseSessionData extends Data
{
    /**
     * @param  list<string>  $exercises  the exercise names
     */
    public function __construct(
        public string $encryptedId,
        public int $ordinal,
        public string $date,
        public ?string $dateIso,
        public ?int $durationMinutes,
        public array $exercises,
        public bool $paid,
        /** neutral, red, amber or green: the pain after the session */
        public string $painDot,
        public string $viewPath,
    ) {}
}
