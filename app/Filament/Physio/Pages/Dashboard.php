<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Presenters\UserNamePresenter;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Carbon\Carbon;
use Filament\Panel;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

class Dashboard extends Page
{
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.physio.pages.dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 10;

    protected static string|\UnitEnum|null $navigationGroup = 'Clinical';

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
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return new Collection();
        }

        return app(IPatientRepository::class)
            ->recentForTherapist($therapistUserId, 5);
    }

    /**
     * Six rows are fetched so the dashboard remains bounded while preserving one
     * sentinel row for a future full-list treatment. The Blade renders the first five.
     */
    public function getPendingFollowUpsProperty(): SupportCollection
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return collect();
        }

        return app(IPatientRepository::class)
            ->findPendingFollowUpsForTherapist($therapistUserId, 6);
    }

    public function getPendingFollowUpsPreviewProperty(): SupportCollection
    {
        return $this->pendingFollowUps->take(5);
    }

    /**
     * Open-case count for the "Open cases" stat card.
     */
    public function getOpenCaseCountProperty(): int
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        return app(IPhysioPatientListService::class)->countOpenCasesForTherapist($therapistUserId);
    }

    /**
     * Every appointment on today's date — shares the 30s cache key with the
     * Appointments page stat card (`countForDate` semantics).
     */
    public function getTodayAppointmentCountProperty(): int
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        $today   = Carbon::now()->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$therapistUserId}:appt_today_count",
            Carbon::now()->addSeconds(30),
            fn (): int => app(IAppointmentRepository::class)->countForDate($therapistUserId, $today),
        );
    }

    /**
     * Scheduled appointments from today through Saturday (matches calendar week).
     */
    public function getRemainingWeekCountProperty(): int
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        $today = Carbon::now()->format('Y-m-d');
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$therapistUserId}:appt_remaining_week",
            Carbon::now()->addSeconds(30),
            fn (): int => app(IAppointmentRepository::class)->countForRange(
                therapistId: $therapistUserId,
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
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        $weekStart = Carbon::now()->startOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        $weekEnd   = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$therapistUserId}:appt_missed_week",
            Carbon::now()->addSeconds(30),
            fn (): int => app(IAppointmentRepository::class)->countByStatusForWeek(
                therapistId: $therapistUserId,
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
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return new Collection();
        }

        return app(IAppointmentRepository::class)->getForDate(
            therapistId: $therapistUserId,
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

    public function getNextTodayAppointmentProperty(): ?AppointmentSchedule
    {
        $time = Carbon::now()->format('H:i:s');

        return $this->todaySchedule->first(
            fn (AppointmentSchedule $appointment): bool => $appointment->status === AppointmentStatus::Scheduled
                && (string) $appointment->time >= $time,
        );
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

        $fullName = trim(UserNamePresenter::format(auth()->user()));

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
