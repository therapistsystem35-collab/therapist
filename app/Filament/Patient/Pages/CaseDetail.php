<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\Sessions\Interface\Services\IPainProgressionService;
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
            ->with(['user', 'therapist.therapistProfile'])
            ->findOrFail($this->patientId);
    }

    /**
     * Session Fees payment flags keyed by session date (Y-m-d).
     * Matches physio description-linked payments (patient name + calendar day).
     *
     * @return array<string, bool>
     */
    #[Computed]
    public function sessionPaymentPaidByDate(): array
    {
        $patient = $this->patient;
        $therapistId = (int) $patient->therapist_id;
        $patientName = $patient->fullName();

        if ($therapistId <= 0 || $patientName === '') {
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

        $transactionService = app(ITransactionService::class);
        $paidByDate = [];

        foreach ($dates as $date) {
            $summary = $transactionService->sumSessionPayments(
                $therapistId,
                $patientName,
                $date,
            );
            $paidByDate[$date] = (int) ($summary['count'] ?? 0) > 0;
        }

        return $paidByDate;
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

    /**
     * Pain-progression chart payload for the patient progress summary block.
     * Delegates to PainProgressionService so the gate logic (≥2 sessions with
     * any pain value) is kept in one place — see IPainProgressionService.
     *
     * Zero new queries: injury.workoutSessions is already eager-loaded.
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
        return app(IPainProgressionService::class)
            ->buildChartPayload($this->injury->workoutSessions);
    }
}
