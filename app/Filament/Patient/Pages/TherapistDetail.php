<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class TherapistDetail extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $slug = 'therapist/{encryptedPatientId}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.patient.pages.therapist-detail';

    protected static ?string $title = 'Therapist';

    #[Locked]
    public int $patientId = 0;

    public function mount(string $encryptedPatientId): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        $decodedPatientId = EncryptedId::decode($encryptedPatientId);

        $patient = Patient::query()->find($decodedPatientId);
        abort_unless($patient instanceof Patient, 404);

        abort_unless(
            app(IPatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), $decodedPatientId),
            403,
        );

        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            403,
        );

        $this->patientId = $decodedPatientId;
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

    /**
     * @return array<string|null, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            Reports::getUrl(panel: 'patient') => 'Home',
            null => $this->getTitle(),
        ];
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
