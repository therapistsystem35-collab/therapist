<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class CaseDetail extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $slug = 'case/{encryptedInjuryId}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.patient.pages.case-detail';

    protected static ?string $title = 'Case';

    #[Locked]
    public int $injuryId = 0;

    #[Locked]
    public int $patientId = 0;

    public function mount(string $encryptedInjuryId): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        $injuryId = EncryptedId::decode($encryptedInjuryId);

        $injury = Injury::query()->find($injuryId);
        abort_unless($injury instanceof Injury, 404);

        $patient = Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $injury->therapist_id)
            ->first();

        abort_unless($patient instanceof Patient, 404);

        abort_unless(
            app(IPatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), (int) $patient->id),
            403,
        );

        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            403,
        );

        $this->injuryId = $injuryId;
        $this->patientId = (int) $patient->id;
    }

    public function getTitle(): string
    {
        return $this->injury->title ?: 'Case';
    }

    /**
     * @return array<string|null, string>
     */
    public function getBreadcrumbs(): array
    {
        $patient = $this->patient;
        $therapist = $patient->therapist;
        $therapistName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
        $therapistName = $therapistName !== '' ? $therapistName : 'Therapist';

        return [
            Reports::getUrl(panel: 'patient') => 'Home',
            TherapistDetail::getUrl([
                'encryptedPatientId' => EncryptedId::encode($patient->id),
            ], panel: 'patient') => $therapistName,
            null => $this->getTitle(),
        ];
    }

    #[Computed]
    public function injury(): Injury
    {
        return Injury::query()
            ->with([
                'user',
                'therapist',
                'workoutSessions' => fn ($q) => $q->orderBy('session_date')->orderBy('id'),
                'workoutSessions.sessionExercises.exercise',
                'workoutSessions.sessionExercises.exercise.documents' => static fn ($q) => $q
                    ->orderBy('created_at')
                    ->orderBy('id'),
            ])
            ->findOrFail($this->injuryId);
    }

    #[Computed]
    public function patient(): Patient
    {
        return Patient::query()
            ->with(['therapist.therapistProfile'])
            ->findOrFail($this->patientId);
    }

    public function exerciseDocumentUrl(int $documentId, bool $download = true): string
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        return app(IExerciseDocumentService::class)->temporaryUrlForPatient(
            documentId: $documentId,
            authenticatedUserId: (int) auth()->id(),
            patientId: $this->patientId,
            injuryId: $this->injuryId,
            download: $download,
        );
    }
}
