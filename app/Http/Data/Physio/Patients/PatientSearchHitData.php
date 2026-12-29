<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Patients;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An existing account the add-patient lookup matched (PatientSearchService::buildResultPayload). */
#[MapName(SnakeCaseMapper::class)]
final class PatientSearchHitData extends Data
{
    public function __construct(
        public string $encryptedUserId,
        public string $fullName,
        public string $initials,
        public ?string $phone,
        public ?string $phoneDisplay,
        public ?string $email,
        /** "M d, Y" */
        public ?string $dob,
        /** Already one of this therapist's patients: the card links to the profile instead. */
        public bool $alreadyMine,
        public ?string $profileUrl,
    ) {}
}
