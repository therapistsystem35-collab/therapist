<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected string $view = 'filament.patient.pages.reports';

    protected static ?string $title = 'My Reports';

    protected static ?int $navigationSort = 2;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function pendingPatients(): Collection
    {
        $userId = (int) auth()->id();

        $guardianPatientIds = GuardianPatient::query()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        return Patient::query()
            ->with(['user', 'therapist.user'])
            ->where('reports_access_status', PatientReportsAccessStatus::Pending->value)
            ->where(function ($q) use ($userId, $guardianPatientIds): void {
                $q->where('user_id', $userId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->get();
    }

    public function approveAccess(int $patientId): void
    {
        app(IPatientService::class)->approveReportsAccess($patientId, (int) auth()->id());

        unset($this->pendingPatients);

        Notification::make()
            ->title('Reports access approved')
            ->success()
            ->send();
    }

    public function declineAccess(int $patientId): void
    {
        app(IPatientService::class)->declineReportsAccess($patientId, (int) auth()->id());

        unset($this->pendingPatients);

        Notification::make()
            ->title('Reports access declined')
            ->body('Reports from this therapist will not appear in your portal.')
            ->warning()
            ->send();
    }
}
