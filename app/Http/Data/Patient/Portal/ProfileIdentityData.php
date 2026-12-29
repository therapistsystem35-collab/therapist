<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** A person whose profile the account may open: itself or a ward. */
final class ProfileIdentityData extends Data
{
    public function __construct(
        public string $patientId,
        public string $userId,
        public ?string $name,
        public string $initials,
        public string $personKey,
        public bool $selected,
        public bool $isSelf,
    ) {}
}
