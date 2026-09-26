<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

/**
 * Add Patient modal facade for Physio (Phase 19).
 *
 * Composes form state, search, and create/link concerns for the single
 * runtime owner {@see \App\Filament\Physio\Livewire\PhysioPatientModal}.
 * {@see \App\Filament\Physio\Pages\PatientsList} owns filters/table only.
 *
 * Domain create / phone-duplicate work stays in Application Actions —
 * these Concerns only orchestrate Livewire state and notifications.
 */
trait ManagesAddPatientModal
{
    use ManagesAddPatientCreate;
    use ManagesAddPatientFormState;
    use ManagesAddPatientSearch;
}
