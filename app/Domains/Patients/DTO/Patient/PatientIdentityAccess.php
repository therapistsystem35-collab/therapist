<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

use App\Domains\Patients\Enums\PatientIdentityEditBasis;
use App\Domains\Patients\Enums\PatientIdentityLockReason;

/**
 * Which shared identity/contact fields one actor may change on one user, and why.
 * Built only by PatientIdentityService::editableFieldsFor().
 */
final readonly class PatientIdentityAccess
{
    /**
     * @param  array<string, PatientIdentityEditBasis>  $basisByField  editable fields only
     */
    public function __construct(
        public array $basisByField,
        public PatientIdentityLockReason $lockReason,
    ) {}

    public static function none(PatientIdentityLockReason $lockReason = PatientIdentityLockReason::Locked): self
    {
        return new self([], $lockReason);
    }

    public function canEdit(string $field): bool
    {
        return array_key_exists($field, $this->basisByField);
    }

    public function hasEditableFields(): bool
    {
        return $this->basisByField !== [];
    }

    public function basisFor(string $field): ?PatientIdentityEditBasis
    {
        return $this->basisByField[$field] ?? null;
    }

    public function lockNotice(): ?string
    {
        return $this->lockReason->notice();
    }
}
