<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class TherapistFiles extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $slug = 'files/{patient}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.patient.pages.therapist-files';

    protected static ?string $title = 'Therapist files';

    #[Locked]
    public int $patientId = 0;

    public function mount(int $patient): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        $userId = (int) auth()->id();

        $guardianPatientIds = GuardianPatient::query()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        $record = Patient::query()
            ->where('id', $patient)
            ->where('reports_access_status', PatientReportsAccessStatus::Approved->value)
            ->where(function ($q) use ($userId, $guardianPatientIds): void {
                $q->where('user_id', $userId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->first();

        if ($record === null) {
            abort(404);
        }

        $this->patientId = (int) $record->id;
    }

    public function getTitle(): string
    {
        $therapist = $this->patientRelationship->therapist?->user;

        if ($therapist === null) {
            return 'Therapist files';
        }

        $name = trim(collect([$therapist->first_name, $therapist->last_name])->filter()->implode(' '));

        return $name !== '' ? $name : 'Therapist files';
    }

    #[Computed]
    public function patientRelationship(): Patient
    {
        return Patient::query()
            ->with(['user', 'therapist.user'])
            ->findOrFail($this->patientId);
    }
}
