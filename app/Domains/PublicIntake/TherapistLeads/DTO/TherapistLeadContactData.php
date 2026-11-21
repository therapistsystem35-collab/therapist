<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * Normalized contact fields of a lead. At least one of phone, instagramHandle or email is set.
 */
final readonly class TherapistLeadContactData
{
    public function __construct(
        public ?string $phone,
        public ?string $phoneDigits,
        public ?string $instagramHandle,
        public ?string $website,
        public ?string $email = null,
    ) {}
}
