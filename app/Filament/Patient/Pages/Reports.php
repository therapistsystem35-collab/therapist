<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use BackedEnum;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Panel;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.patient.pages.reports';

    protected static ?string $title = 'Home';

    protected static ?string $navigationLabel = 'Home';

    protected static ?int $navigationSort = 1;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        // Promote any NotApplicable rows for this claimed patient once per
        // browser session. LoginResponse already handles this at login-time;
        // the flag prevents a repeated write-on-read on every subsequent mount.
        $sessionKey = 'patient_portal_promoted_'.auth()->id();
        if (! session()->has($sessionKey)) {
            session()->put($sessionKey, true);
            app(PatientPortalService::class)
                ->promoteNotApplicableReportsAccessForPortalViewer((int) auth()->id());
        }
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
        return app(PatientPortalService::class)
            ->listVisiblePatientsForViewer((int) auth()->id());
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
        return app(PatientPortalService::class)
            ->activeRelationshipPatientIds($this->visiblePatients);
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
        return app(PatientPortalService::class)
            ->totalFilesCountForPatients($this->visiblePatients);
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
        return app(PatientPortalService::class)
            ->pendingCareTeamNoticesForPatients($this->visiblePatients, (int) auth()->id());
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
        if (! app(PatientPortalRepository::class)->userOwnsPatient((int) auth()->id(), (int) $patient->id)) {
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
     * One grouped query for all visible patients instead of one per card.
     *
     * @return array<int, int>  keyed by patient id
     */
    #[Computed]
    public function injuryCountsByPatientId(): array
    {
        return app(PatientPortalService::class)
            ->injuryCountsByPatientId($this->visiblePatients);
    }

    public function approveAccess(int $patientId): void
    {
        $patient = app(PatientPortalService::class)->findPatientWithUser($patientId);
        $this->authorize('updateReportsAccess', $patient);

        app(PatientPortalService::class)->approveReportsAccess($patientId, (int) auth()->id());

        $this->clearRelationshipCaches();

        FilamentNotification::make()
            ->title('Reports access approved')
            ->success()
            ->send();
    }

    public function declineAccess(int $patientId): void
    {
        $patient = app(PatientPortalService::class)->findPatientWithUser($patientId);
        $this->authorize('updateReportsAccess', $patient);

        app(PatientPortalService::class)->declineReportsAccess($patientId, (int) auth()->id());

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

        $patient = app(PatientPortalService::class)->findPatientWithUser($patientId);
        $this->authorize('updateReportsAccess', $patient);

        app(PatientPortalService::class)->dismissCareTeamNotice($patientId, (int) auth()->id());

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
            $this->injuryCountsByPatientId,
        );
    }
}
