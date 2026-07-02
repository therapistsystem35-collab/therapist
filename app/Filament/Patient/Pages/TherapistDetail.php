<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class TherapistDetail extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $slug = 'therapist/{patientId}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.patient.pages.therapist-detail';

    protected static ?string $title = 'Therapist';

    #[Locked]
    public int $patientId = 0;

    public function mount(int $patientId): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        $patient = Patient::query()->find($patientId);
        abort_unless($patient instanceof Patient, 404);

        abort_unless(
            app(IPatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), $patientId),
            403,
        );

        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            403,
        );

        $this->patientId = $patientId;
    }

    public function getTitle(): string
    {
        $therapist = $this->patient->therapist;

        if ($therapist === null) {
            return 'Therapist';
        }

        $name = trim(collect([$therapist->first_name, $therapist->last_name])->filter()->implode(' '));

        return $name !== '' ? $name : 'Therapist';
    }

    #[Computed]
    public function patient(): Patient
    {
        $patient = Patient::query()
            ->with(['user', 'therapist.therapistProfile'])
            ->findOrFail($this->patientId);

        $patient->setRelation(
            'injuries',
            $patient->injuries()
                ->with('workoutSessions')
                ->orderByDesc('created_at')
                ->get(),
        );

        return $patient;
    }
}
