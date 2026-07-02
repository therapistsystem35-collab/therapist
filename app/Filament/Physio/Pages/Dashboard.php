<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use BackedEnum;
use Carbon\Carbon;
use Filament\Panel;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;

class Dashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.physio.pages.dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 1;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Patient::class);
    }

    /**
     * Five most-recent patients for the dashboard "Recent Patients"
     * panel. Calls the repository directly (rather than chaining
     * ->take(5) on the full list) so the LIMIT is pushed down to
     * PostgreSQL and only 5 rows are ever hydrated — important once a
     * therapist's roster grows past a few hundred patients.
     */
    public function getRecentPatientsProperty(): Collection
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return new Collection();
        }

        return app(IPatientRepository::class)
            ->recentForTherapist($therapistProfileId, 5);
    }

    /**
     * Active patient count for the "Active Patients" stat card.
     *
     * Uses the raw `is_active` flag scoped to this therapist's profile —
     * a single indexed scan, never a relationship traversal. Fast at any
     * patient volume.
     */
    public function getActivePatientCountProperty(): int
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return 0;
        }

        return app(IPatientRepository::class)->countActiveForTherapist($therapistProfileId);
    }

    /**
     * Every appointment on today's date — shares the 30s cache key with the
     * Appointments page stat card (`countForDate` semantics).
     */
    public function getTodayAppointmentCountProperty(): int
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return 0;
        }

        $today = Carbon::now()->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$therapistProfileId}:appt_today_count",
            Carbon::now()->addSeconds(30),
            fn (): int => app(IAppointmentRepository::class)->countForDate($therapistProfileId, $today),
        );
    }

    /**
     * Scheduled appointments from today through Saturday (matches calendar week).
     */
    public function getRemainingWeekCountProperty(): int
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return 0;
        }

        $today   = Carbon::now()->format('Y-m-d');
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$therapistProfileId}:appt_remaining_week",
            Carbon::now()->addSeconds(30),
            fn (): int => app(IAppointmentRepository::class)->countForRange(
                therapistId: $therapistProfileId,
                start:       $today,
                end:         $weekEnd,
                status:      AppointmentStatus::Scheduled->value,
            ),
        );
    }

    /**
     * Missed appointments in the current Sun–Sat week (cached for dashboard parity).
     */
    public function getMissedWeekCountProperty(): int
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return 0;
        }

        $weekStart = Carbon::now()->startOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        $weekEnd   = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$therapistProfileId}:appt_missed_week",
            Carbon::now()->addSeconds(30),
            fn (): int => app(IAppointmentRepository::class)->countByStatusForWeek(
                therapistId: $therapistProfileId,
                status:      AppointmentStatus::Missed,
                start:       $weekStart,
                end:         $weekEnd,
            ),
        );
    }

    /**
     * Today's appointments for the schedule panel — live query, not cached
     * (same pattern as recentForTherapist: small bounded list per request).
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function getTodayScheduleProperty(): Collection
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return new Collection();
        }

        return app(IAppointmentRepository::class)->getForDate(
            therapistId: $therapistProfileId,
            date:        Carbon::now()->format('Y-m-d'),
        );
    }

    /**
     * First five rows for the dashboard schedule preview.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function getTodaySchedulePreviewProperty(): Collection
    {
        return $this->todaySchedule->take(5);
    }

    public function getTodayScheduleHasMoreProperty(): bool
    {
        return $this->todaySchedule->count() > 5;
    }

    public function getRecentPatientsHasMoreProperty(): bool
    {
        return $this->recentPatients->isNotEmpty();
    }

    public function getGreetingProperty(): string
    {
        $lastName = trim((string) (auth()->user()?->last_name ?? ''));

        if ($lastName !== '') {
            return "Welcome back, Dr. {$lastName}";
        }

        $fullName = trim((string) (auth()->user()?->fullName() ?? ''));

        if ($fullName !== '') {
            return "Welcome back, {$fullName}";
        }

        return 'Welcome back';
    }

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): ?string
    {
        return null;
    }
}
