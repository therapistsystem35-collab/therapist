<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

/**
 * Admin Patients modal facade (create / search / unlink / hard-delete).
 *
 * Composes form state, search, create/link, and delete concerns for the
 * single runtime owner {@see \App\Filament\Admin\Livewire\AdminPatientModal}.
 *
 * Host must expose `$service` ({@see \App\Domains\Patients\Services\AdminPatientService})
 * and `$therapistUserSelectRepository`
 * ({@see \App\Domains\Therapists\Repositories\TherapistUserSelectRepository}).
 */
trait ManagesAdminPatientModal
{
    use ManagesAdminPatientCreate;
    use ManagesAdminPatientDelete;
    use ManagesAdminPatientFormState;
    use ManagesAdminPatientSearch;
}
