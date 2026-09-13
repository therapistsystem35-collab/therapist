<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

/**
 * Add Patient modal facade for Physio patients list (Phase 19).
 *
 * Composes form state, search, and create/link concerns so
 * {@see \App\Filament\Physio\Livewire\PhysioPatientModal} (production)
 * and {@see \App\Filament\Physio\Pages\PatientsList} (Pest bridge) keep a
 * single `use ManagesAddPatientModal` import.
 *
 * Domain create / phone-duplicate work stays in Application Actions —
 * these Concerns only orchestrate Livewire state and notifications.
 */
trait ManagesAddPatientModal
{
    use ManagesAddPatientFormState;
    use ManagesAddPatientSearch;
    use ManagesAddPatientCreate;
}
