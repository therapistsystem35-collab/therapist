<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaseDetail extends Page
{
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

        $therapistProfileId = TherapistProfile::query()
            ->where('user_id', $injury->therapist_id)
            ->value('id');

        $patient = Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $therapistProfileId)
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
            ->with(['therapist.user'])
            ->findOrFail($this->patientId);
    }

    public function downloadCaseReport(): StreamedResponse
    {
        $injury = $this->injury;

        abort_unless(
            $injury->status === 'closed' && $injury->hasReport(),
            403,
        );

        $pdf = app(RenderPatientCaseReportAction::class)->execute($injury);

        app(IAuditLogService::class)->log('patient.case_report_downloaded', $injury);

        $filename = 'case-report-'.$injury->id.'-'.now()->format('Y-m-d').'.pdf';

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function downloadSessionReport(int $sessionId): StreamedResponse
    {
        $session = WorkoutSession::query()->with('injury')->find($sessionId);
        abort_unless($session instanceof WorkoutSession, 404);

        abort_unless((int) $session->injury_id === $this->injuryId, 403);

        $pdf = app(RenderPatientSessionReportAction::class)->execute($session);

        app(IAuditLogService::class)->log('patient.session_report_downloaded', $session);

        $filename = 'session-report-'.$session->id.'-'.now()->format('Y-m-d').'.pdf';

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
