<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class SavePatientPortalIdentityWithHandoffResult
{
    public function __construct(
        public bool $requiresHandoffConfirmation,
        public bool $saved,
        public ?string $activationRateLimitMessage = null,
    ) {}

    public static function needsHandoffConfirmation(): self
    {
        return new self(
            requiresHandoffConfirmation: true,
            saved: false,
        );
    }

    public static function saved(?string $activationRateLimitMessage = null): self
    {
        return new self(
            requiresHandoffConfirmation: false,
            saved: true,
            activationRateLimitMessage: $activationRateLimitMessage,
        );
    }
}
