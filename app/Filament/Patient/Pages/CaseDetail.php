<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Filament\Concerns\RequestsQueuedExport;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class CaseDetail extends Page
{
    use RequestsQueuedExport;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $slug = 'case/{injuryId}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.patient.pages.case-detail';

    protected static ?string $title = 'Case';

    #[Locked]
    public int $injuryId = 0;

    #[Locked]
    public int $patientId = 0;

    public function mount(int $injuryId): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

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

    #[Computed]
    public function injury(): Injury
    {
        return Injury::query()
            ->with([
                'user',
                'therapist',
                'workoutSessions' => fn ($q) => $q->orderBy('session_date')->orderBy('id'),
                'workoutSessions.sessionExercises.exercise',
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

    public function downloadCaseReport(): void
    {
        $injury = $this->injury;

        abort_unless(
            $injury->status === 'closed' && $injury->hasReport(),
            403,
        );

        $this->queueExport(ExportKind::PatientCaseReportPdf, [
            'injuryId' => $this->injuryId,
        ]);
    }

    public function downloadSessionReport(int $sessionId): void
    {
        $session = WorkoutSession::query()->with('injury')->find($sessionId);
        abort_unless($session instanceof WorkoutSession, 404);

        abort_unless((int) $session->injury_id === $this->injuryId, 403);

        $this->queueExport(ExportKind::PatientSessionReportPdf, [
            'sessionId' => $sessionId,
        ]);
    }
}
