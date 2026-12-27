<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Core\Support\RequestMemo;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Events\CaseClosedWithReport;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Repositories\InjuryRepository;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Injuries\Support\CaseUpdateDataBuilder;
use App\Domains\Notifications\Events\Clinical\CaseClosed;
use App\Domains\Notifications\Events\Clinical\CaseOpened;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Support\AdminPatientListCacheInvalidator;
use App\Domains\Patients\Support\PhysioPatientListCacheInvalidator;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class InjuryService
{
    public function __construct(
        private readonly InjuryRepository $injuryRepository,
        private readonly NotificationService $notificationService,
    ) {}

    public function createForPatient(CreateCaseData $data): Injury
    {
        $therapistUserId = (int) auth()->id();

        $severity = $this->normalizeAndAssertSeverity($data->severity);
        $this->assertBodyArea($data->bodyArea, required: true);
        $this->assertInjuryDate($data->injuryDate, required: true);
        $this->assertStatus($data->status);

        $caseData = new CreateCaseData(
            patientUserId: $data->patientUserId,
            therapistUserId: $therapistUserId,
            title: $data->title,
            diagnose: $data->diagnose,
            injuryType: $data->injuryType,
            bodyArea: $data->bodyArea,
            severity: $severity,
            cause: $data->cause,
            injuryDate: $data->injuryDate,
            notes: $data->notes,
            status: $data->status,
        );

        $injury = $this->injuryRepository->createForPatient($caseData);

        $this->forgetPatientStatusCountCache($injury);

        $this->notifyCaseOpened($injury);

        return $injury;
    }

    public function listForPatient(int $patientUserId, int $therapistUserId): Collection
    {
        return $this->injuryRepository->listForPatient($patientUserId, $therapistUserId);
    }

    /**
     * Every column of this therapist's cases for the patient profile, active first, then on hold, then closed.
     *
     * @return Collection<int, Injury>
     */
    public function listForPatientProfile(int $patientUserId, int $therapistUserId): Collection
    {
        return $this->injuryRepository->listForPatientProfile($patientUserId, $therapistUserId)
            ->sortBy(static fn (Injury $case): int => CaseStatus::tryFrom((string) $case->status)?->sortOrder() ?? 3)
            ->values();
    }

    public function listCaseSummariesForPatient(int $patientUserId, int $therapistUserId): Collection
    {
        return $this->injuryRepository->listCaseSummariesForPatient($patientUserId, $therapistUserId);
    }

    public function findCaseSummaryForTherapist(
        int $injuryId,
        int $patientUserId,
        int $therapistUserId,
    ): ?Injury {
        return $this->injuryRepository->findCaseSummaryForTherapist(
            $injuryId,
            $patientUserId,
            $therapistUserId,
        );
    }

    public function findOwnedCaseForTherapist(
        int $injuryId,
        int $patientUserId,
        int $therapistUserId,
    ): ?Injury {
        $memoKey = "injury.findOwnedCaseForTherapist.{$injuryId}.{$patientUserId}.{$therapistUserId}";

        return RequestMemo::remember($memoKey, function () use ($injuryId, $patientUserId, $therapistUserId): ?Injury {
            if (! $this->injuryRepository->caseBelongsToPatientAndTherapist(
                $injuryId,
                $patientUserId,
                $therapistUserId,
            )) {
                return null;
            }

            return $this->injuryRepository->findOwnedCaseForTherapist(
                $injuryId,
                $patientUserId,
                $therapistUserId,
            );
        });
    }

    public function findOwnedCaseRowForTherapist(
        int $injuryId,
        int $patientUserId,
        int $therapistUserId,
    ): ?Injury {
        $memoKey = "injury.findOwnedCaseRowForTherapist.{$injuryId}.{$patientUserId}.{$therapistUserId}";

        return RequestMemo::remember($memoKey, function () use ($injuryId, $patientUserId, $therapistUserId): ?Injury {
            if (! $this->injuryRepository->caseBelongsToPatientAndTherapist(
                $injuryId,
                $patientUserId,
                $therapistUserId,
            )) {
                return null;
            }

            return $this->injuryRepository->findOwnedCaseRowForTherapist(
                $injuryId,
                $patientUserId,
                $therapistUserId,
            );
        });
    }

    public function findForPatient(int $injuryId, int $patientUserId): ?Injury
    {
        $therapistUserId = (int) auth()->id();
        $memoKey = $this->findForPatientMemoKey($injuryId, $patientUserId, $therapistUserId);

        return RequestMemo::remember(
            $memoKey,
            fn (): ?Injury => $this->injuryRepository->findForPatient($injuryId, $patientUserId, $therapistUserId),
        );
    }

    private function findForPatientMemoKey(int $injuryId, int $patientUserId, int $therapistUserId): string
    {
        return "injury.findForPatient.{$injuryId}.{$patientUserId}.{$therapistUserId}";
    }

    private function forgetFindForPatientMemo(Injury $injury): void
    {
        RequestMemo::forget($this->findForPatientMemoKey(
            (int) $injury->id,
            (int) $injury->user_id,
            (int) $injury->therapist_id,
        ));
    }

    public function updateCase(Injury $injury, UpdateCaseData $data): Injury
    {
        $severity = $data->severity !== null
            ? $this->normalizeAndAssertSeverity($data->severity)
            : null;

        if ($data->bodyArea !== null) {
            $this->assertBodyArea($data->bodyArea, required: true);
        }

        if ($data->injuryDate !== null) {
            $this->assertInjuryDate($data->injuryDate, required: true);
        }

        if ($data->status !== null) {
            $this->assertStatus($data->status);
            $this->assertStatusEndDateCoupling($data->status, $data->endDate);
        }

        $this->assertCaseDateOrder($data->injuryDate ?? $injury->injury_date?->format('Y-m-d'), $data->endDate);

        $attributes = [
            'title' => $data->title,
            'diagnose' => $data->diagnose,
            'injury_type' => $data->injuryType,
            'body_area' => $data->bodyArea,
            'severity' => $severity,
            'cause' => $data->cause,
            'injury_date' => $data->injuryDate,
            'notes' => $data->notes,
            'discharge_summary' => $data->dischargeSummary,
            'status' => $data->status,
            'end_date' => $data->endDate,
        ];

        $wasClosed = CaseMutationGuard::isClosed($injury);
        $hadReport = $injury->hasReport();
        $previousStatus = (string) $injury->status;

        $updated = $this->injuryRepository->updateCase($injury, $attributes);
        $this->forgetFindForPatientMemo($updated);

        if (! $wasClosed && $data->status === CaseStatus::Closed->value) {
            $this->notifyCaseClosed($updated);

            if (! $hadReport && $updated->hasReport()) {
                event(new CaseClosedWithReport(
                    injuryId: (int) $updated->id,
                    trigger: 'first_close',
                ));
            }
        }

        // Open/closed list COUNT + admin stats only change when status changes.
        if ($previousStatus !== (string) $updated->status) {
            $this->forgetPatientStatusCountCache($updated);
        }

        return $updated;
    }

    /**
     * Closes an open case. Defaults the end date to today when the caller does not pass one.
     */
    public function closeCase(Injury $injury, ?string $endDate = null): Injury
    {
        if (CaseMutationGuard::isClosed($injury)) {
            throw new InvalidCaseStateException('Case is already closed.');
        }

        return $this->updateCase($injury, CaseUpdateDataBuilder::fromInjury($injury, [
            'status' => CaseStatus::Closed->value,
            'endDate' => $endDate ?? now()->format('Y-m-d'),
        ]));
    }

    public function updateReferralBackground(Injury $injury, UpdateCaseReferralBackgroundData $data): Injury
    {
        $attributes = [
            'referred_by_dr' => $this->normalizeOptionalString($data->referredByDr),
            'date_of_referral' => $this->normalizeOptionalDate($data->dateOfReferral),
            'chief_complaint' => $this->normalizeOptionalString($data->chiefComplaint),
            'past_medical_history' => $this->normalizeOptionalString($data->pastMedicalHistory),
            'general_health_status' => $this->normalizeOptionalString($data->generalHealthStatus),
            'activities_personal' => $this->normalizeOptionalString($data->activitiesPersonal),
            'activities_work' => $this->normalizeOptionalString($data->activitiesWork),
            'activities_leisure' => $this->normalizeOptionalString($data->activitiesLeisure),
            'activities_devices' => $this->normalizeOptionalString($data->activitiesDevices),
            'referral_diagnosis' => $this->normalizeOptionalString($data->referralDiagnosis),
            'family_history' => $this->normalizeOptionalString($data->familyHistory),
            'referral_medication' => $this->normalizeOptionalString($data->referralMedication),
        ];

        $updated = $this->injuryRepository->updateReferralBackground($injury, $attributes);
        $this->forgetFindForPatientMemo($updated);

        return $updated;
    }

    private function assertBodyArea(?string $bodyArea, bool $required): void
    {
        if ($bodyArea === null || trim($bodyArea) === '') {
            if ($required) {
                throw new InvalidCaseStateException('Body area is required.');
            }

            return;
        }

        if (! in_array($bodyArea, CaseBodyAreas::values(), true)) {
            throw new InvalidCaseStateException('Body area is not a valid option.');
        }
    }

    private function normalizeOptionalString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeOptionalDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function assertInjuryDate(?string $injuryDate, bool $required): void
    {
        if ($injuryDate === null || trim($injuryDate) === '') {
            if ($required) {
                throw new InvalidCaseStateException('Case start date is required.');
            }

            return;
        }

        $date = Carbon::parse($injuryDate)->startOfDay();

        if ($date->gt(Carbon::today()->startOfDay())) {
            throw new InvalidCaseStateException('Case start date cannot be in the future.');
        }
    }

    private function normalizeAndAssertSeverity(?string $severity): ?string
    {
        if ($severity === null || trim($severity) === '') {
            return null;
        }

        $normalized = CaseSeverity::tryFromLoose($severity);

        if ($normalized === null) {
            throw new InvalidCaseStateException('Severity must be mild, moderate, or severe.');
        }

        return $normalized->value;
    }

    private function assertStatus(?string $status): void
    {
        if ($status === null || trim($status) === '') {
            throw new InvalidCaseStateException('Case status is required.');
        }

        if (CaseStatus::tryFrom($status) === null) {
            throw new InvalidCaseStateException('Case status must be active, on_hold, or closed.');
        }
    }

    private function assertStatusEndDateCoupling(?string $status, ?string $endDate): void
    {
        $closing = $status === CaseStatus::Closed->value;

        if ($closing && ($endDate === null || trim($endDate) === '')) {
            throw new InvalidCaseStateException('End date is required when closing a case.');
        }

        if ($status !== null && ! $closing && $endDate !== null && trim($endDate) !== '') {
            throw new InvalidCaseStateException('End date may only be set when the case is closed.');
        }
    }

    private function assertCaseDateOrder(?string $injuryDate, ?string $endDate): void
    {
        if ($injuryDate === null || $endDate === null || trim($endDate) === '') {
            return;
        }

        $start = Carbon::parse($injuryDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if ($end->lt($start)) {
            throw new InvalidCaseStateException('End date must be on or after the case start date.');
        }
    }

    private function forgetPatientStatusCountCache(Injury $injury): void
    {
        // Admin Patients Open/Closed cards share admin:patients:stats.
        AdminPatientListCacheInvalidator::forget();

        $therapistUserId = (int) ($injury->therapist_id ?? 0);

        if ($therapistUserId === 0) {
            $therapistUserId = (int) (auth()->user()?->id ?? 0);
        }

        if ($therapistUserId === 0) {
            $therapistUserId = (int) Patient::query()
                ->where('user_id', $injury->user_id)
                ->value('therapist_id');
        }

        if ($therapistUserId === 0) {
            return;
        }

        Cache::forget(PatientCaseMetricsRepository::openCaseCountKey($therapistUserId));
        Cache::forget(PatientCaseMetricsRepository::closedCaseCountKey($therapistUserId));
        PhysioPatientListCacheInvalidator::forgetForTherapist($therapistUserId);
    }

    private function notifyCaseOpened(Injury $injury): void
    {
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $patient = $this->resolvePatientForInjury($injury);

        if ($patient === null) {
            return;
        }

        $this->notificationService->notify(new CaseOpened(
            therapistUserId: (int) $injury->therapist_id,
            fromUserId: $fromUserId,
            patientName: $patient?->fullName() ?? '',
            caseTitle: $injury->title,
        ));
    }

    private function notifyCaseClosed(Injury $injury): void
    {
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $patient = $this->resolvePatientForInjury($injury);

        if ($patient === null) {
            return;
        }

        $this->notificationService->notify(new CaseClosed(
            therapistUserId: (int) $injury->therapist_id,
            fromUserId: $fromUserId,
            patientName: $patient?->fullName() ?? '',
            caseTitle: $injury->title,
        ));
    }

    private function resolvePatientForInjury(Injury $injury): ?Patient
    {
        return Patient::query()
            ->where('user_id', (int) $injury->user_id)
            ->where('therapist_id', (int) $injury->therapist_id)
            ->with('user')
            ->first();
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
