<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use BackedEnum;
use Filament\Panel;
use Filament\Pages\Page;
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

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }
}
