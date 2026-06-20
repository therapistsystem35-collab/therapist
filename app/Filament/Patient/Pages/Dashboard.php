<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use BackedEnum;
use Filament\Panel;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

class Dashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.patient.pages.dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 1;

    /** Currently selected patients.id (scopes all stats on the page). */
    public ?int $selectedPatientId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        if ($this->selectedPatientId === null) {
            $first = $this->visiblePatients->first();
            if ($first !== null) {
                $this->selectedPatientId = (int) $first->id;
            }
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

    // ─── Computed properties ──────────────────────────────────────────────────

    /**
     * All patient rows visible to the authenticated user:
     * – their own (patients.user_id = auth user)
     * – any linked via guardian_patients where guardian_user_id = auth user
     */
    #[Computed]
    public function visiblePatients(): Collection
    {
        $userId = (int) auth()->id();

        $guardianPatientIds = GuardianPatient::query()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        return Patient::query()
            ->with(['therapist.user', 'user'])
            ->where(function ($q) use ($userId, $guardianPatientIds): void {
                $q->where('user_id', $userId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->get();
    }

    /** The currently selected patient row. */
    #[Computed]
    public function selectedPatient(): ?Patient
    {
        if ($this->selectedPatientId === null) {
            return null;
        }

        return $this->visiblePatients->firstWhere('id', $this->selectedPatientId);
    }

    /** Soonest future scheduled appointment for the selected patient. */
    #[Computed]
    public function nextAppointment(): ?AppointmentSchedule
    {
        if ($this->selectedPatient === null) {
            return null;
        }

        return AppointmentSchedule::query()
            ->where('patient_id', $this->selectedPatient->id)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereDate('date', '>=', today())
            ->orderBy('date')
            ->orderBy('time')
            ->first();
    }

    /**
     * Count of approved reports for the selected patient.
     * Always 0 until report generation is built in a future task.
     */
    #[Computed]
    public function reportsCount(): int
    {
        return 0;
    }

    /** Human-readable account status label derived from reports_access_status. */
    #[Computed]
    public function accountStatusLabel(): string
    {
        return match ($this->selectedPatient?->reports_access_status) {
            PatientReportsAccessStatus::Pending  => 'Pending approval',
            PatientReportsAccessStatus::Declined => 'Limited access',
            default                              => 'Active',
        };
    }

    /**
     * Unread in-portal notices when a new therapist joins the care team.
     *
     * @return Collection<int, Notification>
     */
    #[Computed]
    public function unreadCareTeamNotifications(): Collection
    {
        $recipientUserIds = $this->visiblePatients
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
            ->get();
    }

    /**
     * True when the authenticated user is viewing this patient as a guardian
     * (i.e. the patient's user_id is not the current user's id).
     */
    #[Computed]
    public function isViewingAsGuardian(): bool
    {
        return $this->selectedPatient !== null
            && $this->selectedPatient->user_id !== (int) auth()->id();
    }

    /**
     * First name of the child being viewed.
     * Only meaningful when isViewingAsGuardian === true.
     */
    #[Computed]
    public function guardedFirstName(): ?string
    {
        return $this->selectedPatient?->user?->first_name;
    }

    // ─── Actions ─────────────────────────────────────────────────────────────

    /** Scopes the dashboard to the given patient relationship. */
    public function selectPatient(int $patientId): void
    {
        if ($this->visiblePatients->contains('id', $patientId)) {
            $this->selectedPatientId = $patientId;
        }
    }

    /**
     * Soonest scheduled appointment for a given patient.
     * Called per card in the multi-therapist selector.
     */
    public function nextAppointmentForPatient(int $patientId): ?AppointmentSchedule
    {
        if (! $this->visiblePatients->contains('id', $patientId)) {
            return null;
        }

        return AppointmentSchedule::query()
            ->where('patient_id', $patientId)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereDate('date', '>=', today())
            ->orderBy('date')
            ->orderBy('time')
            ->first();
    }
}
