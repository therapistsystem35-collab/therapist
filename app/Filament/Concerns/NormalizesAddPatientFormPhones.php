<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Users\Support\PhoneE164Normalizer;

/**
 * Shared phone normalisation for Admin ↔ Physio add-patient modals.
 *
 * Host must expose `addForm_phone`, `addForm_hasGuardian`, and
 * `addForm_guardian*` props (same Alpine field grammar).
 */
trait NormalizesAddPatientFormPhones
{
    private function syncGuardianFieldsWithCheckbox(): void
    {
        if ($this->addForm_hasGuardian) {
            return;
        }

        $this->addForm_guardianFirstName = '';
        $this->addForm_guardianLastName = '';
        $this->addForm_guardianPhone = '';
        $this->addForm_guardianRelationship = '';
    }

    private function normalizeAddFormPhonesForValidation(): void
    {
        $normalizer = app(PhoneE164Normalizer::class);

        $this->addForm_phone = $normalizer->formatOrBlank($this->addForm_phone) ?? '';

        if ($this->addForm_hasGuardian) {
            $this->addForm_guardianPhone = $normalizer->format($this->addForm_guardianPhone) ?? '';
        }
    }
}
