<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class PatientPhoneDuplicateResult
{
    public function __construct(
        public bool $blocked,
        public string $message = '',
        public string $errorField = 'addForm_phone',
        public bool $shouldResetSearchState = false,
        public ?int $existingUserId = null,
    ) {}

    public static function allowed(?int $existingUserId = null): self
    {
        return new self(
            blocked: false,
            existingUserId: $existingUserId,
        );
    }

    public static function blocked(
        string $message,
        bool $shouldResetSearchState = false,
        ?int $existingUserId = null,
    ): self {
        return new self(
            blocked: true,
            message: $message,
            shouldResetSearchState: $shouldResetSearchState,
            existingUserId: $existingUserId,
        );
    }
}
