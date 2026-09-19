<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\PatientPortal\Support\PortalCaseDetailLimits;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\PainProgressionService;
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

    #[Locked]
    public ?int $viewingExercisesSessionId = null;

    public function mount(string $encryptedInjuryId): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        $injuryId = EncryptedId::decode($encryptedInjuryId);
        $portal = app(PatientPortalService::class);

        $injury = $portal->findInjuryById($injuryId);
        abort_unless($injury instanceof Injury, 404);

        $patient = $portal->findPatientForInjuryRelationship(
            (int) $injury->user_id,
            (int) $injury->therapist_id,
        );

        abort_unless($patient instanceof Patient, 404);

        abort_unless(
            app(PatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), (int) $patient->id),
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
        return app(PatientPortalService::class)
            ->findInjuryForPortalCaseDetail($this->injuryId);
    }

    #[Computed]
    public function patient(): Patient
    {
        return app(PatientPortalService::class)
            ->findPatientForPortalDetail($this->patientId);
    }

    /**
     * Session Fees payment flags keyed by session date (Y-m-d).
     * Matches physio fees via patient_id + session_date.
     *
     * @return array<string, bool>
     */
    #[Computed]
    public function sessionPaymentPaidByDate(): array
    {
        $patient = $this->patient;
        $therapistId = (int) $patient->therapist_id;

        if ($therapistId <= 0 || (int) $patient->id <= 0) {
            return [];
        }

        $dates = $this->injury->workoutSessions
            ->map(static fn ($session): ?string => $session->session_date?->format('Y-m-d'))
            ->filter()
            ->unique()
            ->values();

        if ($dates->isEmpty()) {
            return [];
        }

        return app(TransactionService::class)->sessionPaymentPaidFlagsByDates(
            $therapistId,
            (int) $patient->id,
            $dates->all(),
        );
    }

    public function exerciseDocumentUrl(int $documentId, bool $download = true): string
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        return app(ExerciseDocumentService::class)->temporaryUrlForPatient(
            documentId: $documentId,
            authenticatedUserId: (int) auth()->id(),
            patientId: $this->patientId,
            injuryId: $this->injuryId,
            download: $download,
        );
    }

    public function openSessionExercises(int $sessionId): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);
        abort_unless($sessionId > 0, 404);

        $belongsToListedCase = $this->injury->workoutSessions
            ->contains(static fn (WorkoutSession $session): bool => (int) $session->id === $sessionId);

        abort_unless($belongsToListedCase, 404);

        $session = app(PatientPortalService::class)
            ->findSessionForPortalExercisesModal($sessionId, $this->injuryId);

        abort_unless($session instanceof WorkoutSession, 404);

        $this->viewingExercisesSessionId = $sessionId;
    }

    public function closeSessionExercises(): void
    {
        $this->viewingExercisesSessionId = null;
    }

    #[Computed]
    public function viewingExercisesSession(): ?WorkoutSession
    {
        if ($this->viewingExercisesSessionId === null) {
            return null;
        }

        return app(PatientPortalService::class)
            ->findSessionForPortalExercisesModal(
                $this->viewingExercisesSessionId,
                $this->injuryId,
            );
    }

    /**
     * Pain-progression chart payload for the patient progress summary block.
     * Delegates to PainProgressionService so the gate logic (≥2 sessions with
     * any pain value) is kept in one place — see PainProgressionService.
     *
     * Uses the capped portal session list (newest {@see PortalCaseDetailLimits::MAX_SESSIONS}).
     *
     * @return array{
     *     hasChart: bool,
     *     points: list<array{label: string, ordinal: int, before: int|null, after: int|null, progression: string|null}>,
     *     totalSessions: int,
     *     sessionsWithPainData: int,
     * }
     */
    #[Computed]
    public function painProgressionPayload(): array
    {
        return app(PainProgressionService::class)
            ->buildChartPayload($this->injury->workoutSessions);
    }
}
