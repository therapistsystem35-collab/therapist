<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The portal access state and the activation message's recipient. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientPortalData extends Data
{
    public function __construct(
        /** A PortalAccessBadge value. */
        public string $badge,
        public bool $canSend,
        public string $phone,
        public string $recipientLabel,
        public bool $usesGuardianPhone,
        public bool $hasPriorSend,
        /** "2 days ago" */
        public ?string $lastSent,
        public ?PortalGuardianData $guardian,
    ) {}
}
