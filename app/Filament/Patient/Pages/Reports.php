<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected string $view = 'filament.patient.pages.reports';

    protected static ?string $slug = 'files';

    protected static ?string $title = 'My Files';

    protected static ?string $navigationLabel = 'My Files';

    protected static ?int $navigationSort = 2;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function pendingPatients(): Collection
    {
        $userId = (int) auth()->id();

        $guardianPatientIds = GuardianPatient::query()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        return Patient::query()
            ->with(['user', 'therapist.user'])
            ->where('reports_access_status', PatientReportsAccessStatus::Pending->value)
            ->where(function ($q) use ($userId, $guardianPatientIds): void {
                $q->where('user_id', $userId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->get();
    }

    /**
     * Relationships with approved access — show reports (empty for now) without
     * "Waiting for therapist" language.
     *
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function approvedPatients(): Collection
    {
        $userId = (int) auth()->id();

        $guardianPatientIds = GuardianPatient::query()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        return Patient::query()
            ->with(['user', 'therapist.user'])
            ->where('reports_access_status', PatientReportsAccessStatus::Approved->value)
            ->where(function ($q) use ($userId, $guardianPatientIds): void {
                $q->where('user_id', $userId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->get();
    }

    /**
     * Relationships the patient has explicitly declined — show a dismissed-state
     * row so the patient has a record and isn't confused by a missing therapist.
     *
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function declinedPatients(): Collection
    {
        $userId = (int) auth()->id();

        $guardianPatientIds = GuardianPatient::query()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        return Patient::query()
            ->with(['user', 'therapist.user'])
            ->where('reports_access_status', PatientReportsAccessStatus::Declined->value)
            ->where(function ($q) use ($userId, $guardianPatientIds): void {
                $q->where('user_id', $userId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->get();
    }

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

    public function approveAccess(int $patientId): void
    {
        app(IPatientPortalService::class)->approveReportsAccess($patientId, (int) auth()->id());

        unset($this->pendingPatients, $this->approvedPatients, $this->declinedPatients);

        Notification::make()
            ->title('Reports access approved')
            ->success()
            ->send();
    }

    public function declineAccess(int $patientId): void
    {
        app(IPatientPortalService::class)->declineReportsAccess($patientId, (int) auth()->id());

        unset($this->pendingPatients, $this->approvedPatients, $this->declinedPatients);

        Notification::make()
            ->title('Reports access declined')
            ->body('Reports from this therapist will not appear in your portal.')
            ->warning()
            ->send();
    }
}
