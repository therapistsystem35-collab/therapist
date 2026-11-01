<?php

declare(strict_types=1);

namespace App\Domains\Patients\Presenters;

use App\Domains\Users\Models\User;

/**
 * Case, account, and contact labels for one admin patient-list row.
 * The Blade table and the JSON index both read this.
 */
final readonly class AdminPatientListStatus
{
    public function __construct(
        public bool $usesGuardianPhone,
        public ?string $contactPhone,
        public ?string $phoneKind,
        public string $caseStatus,
        public string $caseVariant,
        public string $accountStatus,
        public string $accountVariant,
    ) {}

    public static function fromUser(User $user): self
    {
        $record = $user->patients->first();
        $guardianPhone = $record?->guardianLinks->first()?->guardianUser?->phone;
        $usesGuardianPhone = blank($user->phone) && filled($guardianPhone);
        $rawPhone = $usesGuardianPhone ? $guardianPhone : $user->phone;
        $open = (bool) ($user->has_open_case ?? false);
        $active = (bool) $user->is_active;

        return new self(
            usesGuardianPhone: $usesGuardianPhone,
            contactPhone: is_scalar($rawPhone) ? (string) $rawPhone : null,
            phoneKind: $usesGuardianPhone ? 'Guardian' : null,
            caseStatus: $open ? 'Open' : 'Closed',
            caseVariant: $open ? 'warning' : 'neutral',
            accountStatus: $active ? 'Active' : 'Disabled',
            accountVariant: $active ? 'success' : 'neutral',
        );
    }
}
