<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use BackedEnum;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Panel;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected string $view = 'filament.patient.pages.reports';

    protected static ?string $title = 'My Files';

    protected static ?string $navigationLabel = 'My Files';

    protected static ?int $navigationSort = 1;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        app(IPatientPortalService::class)
            ->promoteNotApplicableReportsAccessForPortalViewer((int) auth()->id());
    }

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }

    #[Computed]
    public function visiblePatients(): EloquentCollection
    {
        $userId = (int) auth()->id();

        $guardianPatientIds = GuardianPatient::query()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        return Patient::query()
            ->with(['user', 'therapist.user'])
            ->where(function ($q) use ($userId, $guardianPatientIds): void {
                $q->where('user_id', $userId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->get();
    }

    /** Therapists shown on My Files — declined relationships are hidden from the patient. */
    #[Computed]
    public function displayablePatients(): Collection
    {
        return $this->visiblePatients
            ->filter(fn (Patient $patient): bool => $patient->reports_access_status !== PatientReportsAccessStatus::Declined)
            ->values();
    }

    #[Computed]
    public function connectedTherapistCount(): int
    {
        return $this->visiblePatients->count();
    }

    /**
     * Patient relationship ids with at least one open (active) injury for that therapist.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function activeRelationshipPatientIds(): array
    {
        $visible = $this->visiblePatients;

        if ($visible->isEmpty()) {
            return [];
        }

        $pairs = $visible
            ->filter(fn (Patient $patient): bool => $patient->therapist?->user !== null)
            ->map(fn (Patient $patient): array => [
                'patient_id'        => (int) $patient->id,
                'user_id'           => (int) $patient->user_id,
                'therapist_user_id' => (int) $patient->therapist->user->id,
            ])
            ->values();

        if ($pairs->isEmpty()) {
            return [];
        }

        $activePairs = Injury::query()
            ->where('status', 'active')
            ->where(function ($query) use ($pairs): void {
                foreach ($pairs as $pair) {
                    $query->orWhere(function ($inner) use ($pair): void {
                        $inner->where('user_id', $pair['user_id'])
                            ->where('therapist_id', $pair['therapist_user_id']);
                    });
                }
            })
            ->select('user_id', 'therapist_id')
            ->distinct()
            ->get()
            ->map(fn (Injury $injury): string => (int) $injury->user_id.'|'.(int) $injury->therapist_id)
            ->flip();

        return $pairs
            ->filter(fn (array $pair): bool => $activePairs->has($pair['user_id'].'|'.$pair['therapist_user_id']))
            ->pluck('patient_id')
            ->values()
            ->all();
    }

    #[Computed]
    public function activeTherapistCount(): int
    {
        return count($this->activeRelationshipPatientIds);
    }

    /** Count of patient_document rows for all clinical user ids in visible relationships. */
    #[Computed]
    public function totalFilesCount(): int
    {
        $userIds = $this->visiblePatients
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return 0;
        }

        return PatientDocument::query()
            ->whereIn('user_id', $userIds)
            ->count();
    }

    public function isRelationshipActive(Patient $patient): bool
    {
        return in_array((int) $patient->id, $this->activeRelationshipPatientIds, true);
    }

    // ─── Reports-access relationship groups ─────────────────────────────────

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function pendingPatients(): Collection
    {
        return $this->visiblePatients->filter(
            fn (Patient $patient): bool => $patient->reports_access_status === PatientReportsAccessStatus::Pending,
        )->values();
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function approvedPatients(): Collection
    {
        return $this->visiblePatients->filter(
            fn (Patient $patient): bool => $patient->reports_access_status === PatientReportsAccessStatus::Approved,
        )->values();
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function declinedPatients(): Collection
    {
        return $this->visiblePatients->filter(
            fn (Patient $patient): bool => $patient->reports_access_status === PatientReportsAccessStatus::Declined,
        )->values();
    }

    // ─── Care-team notices ────────────────────────────────────────────────────

    /**
     * @return Collection<int, array{notice: Notification, patient: Patient}>
     */
    #[Computed]
    public function pendingCareTeamNotices(): Collection
    {
        $visible = $this->visiblePatients;

        if ($visible->isEmpty()) {
            return collect();
        }

        $recipientUserIds = $visible
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->push((int) auth()->id())
            ->unique()
            ->values()
            ->all();

        return Notification::query()
            ->whereIn('to_user_id', $recipientUserIds)
            ->where('type', 'therapist_linked')
            ->where('status', 'unread')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Notification $notice) use ($visible): ?array {
                $patient = $visible->first(
                    fn (Patient $row): bool => (int) $row->therapist?->user?->id === (int) $notice->from_user_id,
                );

                if ($patient === null || $patient->care_team_notice_dismissed_at !== null) {
                    return null;
                }

                return [
                    'notice'  => $notice,
                    'patient' => $patient,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function wardPatients(): Collection
    {
        $authUserId = (int) auth()->id();

        return $this->visiblePatients->filter(
            fn (Patient $patient): bool => (int) $patient->user_id !== $authUserId,
        )->values();
    }

    #[Computed]
    public function isViewingAsGuardian(): bool
    {
        return $this->wardPatients->isNotEmpty();
    }

    #[Computed]
    public function guardedFirstName(): ?string
    {
        return $this->wardPatients->first()?->user?->first_name;
    }

    // ─── Actions ─────────────────────────────────────────────────────────────

    public function pendingCountdown(Patient $patient): ?string
    {
        if (! app(IPatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), (int) $patient->id)) {
            return null;
        }

        if ($patient->pending_since === null) {
            return null;
        }

        $expiresAt = $patient->pending_since->copy()->addDays(AutoDeclineStalePendingReportsAccessJob::STALE_AFTER_DAYS);
        $now = now();

        if ($now->greaterThanOrEqualTo($expiresAt)) {
            return 'Expired';
        }

        $diffSeconds = (int) $now->diffInSeconds($expiresAt);
        $diffMinutes = (int) ceil($diffSeconds / 60);

        if ($diffMinutes < 60) {
            return "{$diffMinutes} minute".($diffMinutes === 1 ? '' : 's').' remaining to approve';
        }

        $diffHours = (int) ceil($diffSeconds / 3600);

        if ($diffHours < 48) {
            return "{$diffHours} hour".($diffHours === 1 ? '' : 's').' remaining to approve';
        }

        $diffDays = (int) ceil($diffSeconds / 86400);

        return "{$diffDays} day".($diffDays === 1 ? '' : 's').' remaining to approve';
    }

    /**
     * @return Collection<int, Injury>
     */
    public function reportableCasesForPatient(Patient $patient): Collection
    {
        if (! app(IPatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), (int) $patient->id)) {
            return collect();
        }

        if ($patient->reports_access_status !== PatientReportsAccessStatus::Approved) {
            return collect();
        }

        return $patient->injuries()
            ->where('status', 'closed')
            ->whereNotNull('report_generated_at')
            ->orderByDesc('end_date')
            ->orderByDesc('id')
            ->get();
    }

    public function downloadCaseReport(int $injuryId): StreamedResponse
    {
        $injury = Injury::query()->find($injuryId);
        abort_unless($injury instanceof Injury, 404);

        $patient = $this->visiblePatients->first(
            fn (Patient $relationship): bool => $relationship->reports_access_status === PatientReportsAccessStatus::Approved
                && (int) $relationship->user_id === (int) $injury->user_id
                && (int) ($relationship->therapist?->user?->id ?? 0) === (int) $injury->therapist_id,
        );

        abort_unless(
            $patient !== null
            && app(IPatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), (int) $patient->id)
            && $injury->status === 'closed'
            && $injury->hasReport()
            && $this->reportableCasesForPatient($patient)->contains('id', $injury->id),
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

    public function approveAccess(int $patientId): void
    {
        app(IPatientPortalService::class)->approveReportsAccess($patientId, (int) auth()->id());

        $this->clearRelationshipCaches();

        FilamentNotification::make()
            ->title('Reports access approved')
            ->success()
            ->send();
    }

    public function declineAccess(int $patientId): void
    {
        app(IPatientPortalService::class)->declineReportsAccess($patientId, (int) auth()->id());

        $this->clearRelationshipCaches();

        FilamentNotification::make()
            ->title('Reports access declined')
            ->body('Reports from this therapist will not appear in your portal.')
            ->warning()
            ->send();
    }

    public function dismissCareTeamNotice(int $patientId): void
    {
        if (! $this->visiblePatients->contains('id', $patientId)) {
            return;
        }

        Patient::query()
            ->whereKey($patientId)
            ->whereNull('care_team_notice_dismissed_at')
            ->update(['care_team_notice_dismissed_at' => now()]);

        unset($this->visiblePatients, $this->pendingCareTeamNotices);
    }

    private function clearRelationshipCaches(): void
    {
        unset(
            $this->visiblePatients,
            $this->displayablePatients,
            $this->pendingPatients,
            $this->approvedPatients,
            $this->declinedPatients,
            $this->connectedTherapistCount,
            $this->activeRelationshipPatientIds,
            $this->activeTherapistCount,
            $this->totalFilesCount,
        );
    }
}
