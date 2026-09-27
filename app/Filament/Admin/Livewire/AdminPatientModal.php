<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Filament\Admin\Concerns\ManagesAdminPatientModal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AdminPatientModal extends Component
{
    use ManagesAdminPatientModal;

    protected AdminPatientService $service;

    protected TherapistUserSelectRepository $therapistUserSelectRepository;

    public function boot(
        AdminPatientService $service,
        TherapistUserSelectRepository $therapistUserSelectRepository,
    ): void {
        $this->service = $service;
        $this->therapistUserSelectRepository = $therapistUserSelectRepository;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[On('open-admin-add-patient')]
    public function handleOpenAddPatient(): void
    {
        $this->resetAddModal();
    }

    #[On('open-admin-delete-patient')]
    public function handleOpenDeletePatient(
        string $encryptedPatientId,
        string $patientName,
        string $therapistName = '',
        int $relationshipCount = 1,
    ): void {
        $this->openDeleteModal($encryptedPatientId, $patientName, $therapistName, $relationshipCount);
    }

    #[On('open-admin-hard-delete-patient')]
    public function handleOpenHardDeletePatient(
        string $encryptedPatientId,
        string $patientName,
        string $therapistName = '',
    ): void {
        $this->openHardDeleteModal($encryptedPatientId, $patientName, $therapistName);
    }

    public function render(): View
    {
        return view('filament.admin.livewire.admin-patient-modal', [
            'therapistOptions' => $this->therapistUserSelectRepository->activeTherapistsForPatientAssignCombobox(),
        ]);
    }
}
