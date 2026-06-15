<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Therapists\Services\TherapistService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use UnitEnum;

class Dashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = 'MAIN';

    protected string $view = 'filament.admin.pages.dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Admin Dashboard';

    protected ?string $subheading = 'Central control center for therapists, patients, billing, storage, and platform health.';

    protected static ?int $navigationSort = 1;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }

    /**
     * @return array{
     *     therapistStats: array{total: int, active: int, expiring_soon: int},
     *     patientStats: array{total: int, active: int, disabled: int},
     *     systemStats: array{total_used_bytes: int, at_limit_count: int, near_limit_count: int, total_therapists: int},
     * }
     */
    protected function getViewData(): array
    {
        return [
            'therapistStats' => app(TherapistService::class)->stats(),
            'patientStats'   => app(AdminPatientService::class)->stats(),
            'systemStats'    => app(StorageService::class)->getSystemStats(),
        ];
    }
}
