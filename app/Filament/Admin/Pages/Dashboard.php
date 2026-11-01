<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Domains\Subscriptions\Support\AdminDashboardMetricFormatter;
use App\Domains\Therapists\Services\TherapistService;
use App\Domains\Users\Repositories\AdminUserRepository;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class Dashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = null;

    protected string $view = 'filament.admin.pages.dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Admin Dashboard';

    protected ?string $subheading = 'Central control center for therapists, patients, billing, storage, and platform health.';

    protected static ?int $navigationSort = 1;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        // The admin portal home is the React shell while the preview is on.
        // Other admin URLs stay on Filament until each page is migrated.
        if (config('theralink.react_preview') && SpaController::previewAllowsUser(request())) {
            $this->redirect('/next/admin-dashboard', navigate: false);
        }
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<array{id: int, name: string, role: string, is_you: bool}>
     */
    public function resolveOnlineAccounts(array $ids = []): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        return app(AdminUserRepository::class)->listOnlineAccountsByIds(
            $ids,
            (int) auth()->id(),
        );
    }

    /**
     * @return array{
     *     therapistStats: array{total: int, active: int, expiring_soon: int},
     *     patientStats: array{total: int, active: int, disabled: int},
     *     systemStats: array{total_used_bytes: int, at_limit_count: int, near_limit_count: int, total_therapists: int},
     *     subscriptionStats: array{active_count: int, expiring_seven_days: int},
     *     monthlyRevenue: array{
     *         current_amount: float,
     *         prior_amount: float,
     *         current_label: string,
     *         prior_label: string,
     *         has_prior_data: bool,
     *         change_label: string|null,
     *         change_positive: bool,
     *     },
     *     attentionStats: array{
     *         expired_subscriptions: int,
     *         payment_alerts: int,
     *         high_storage_users: int,
     *         pending_activations: int,
     *     },
     *     whatsappStats: array{activation: int, reminders: int, total: int},
     *     recentActivity: list<array{
     *         text: string,
     *         meta: string,
     *         time: string,
     *         badge_label: string,
     *         badge_variant: string,
     *     }>,
     *     storageLabels: array{
     *         total: string,
     *         average: string,
     *     },
     * }
     */
    protected function getViewData(): array
    {
        $systemStats = app(StorageService::class)->getSystemStats();
        $totalUsedBytes = (int) ($systemStats['total_used_bytes'] ?? 0);
        $totalTherapists = (int) ($systemStats['total_therapists'] ?? 0);

        return [
            'therapistStats' => app(TherapistService::class)->stats(),
            'patientStats' => app(AdminPatientService::class)->stats(),
            'systemStats' => $systemStats,
            'subscriptionStats' => app(TherapistService::class)->subscriptionDashboardStats(),
            'monthlyRevenue' => app(AdminBillingService::class)->monthlyRevenueDashboardStats(),
            'attentionStats' => app(AdminDashboardService::class)->attentionStats(),
            'whatsappStats' => app(AdminDashboardService::class)->whatsappMessagesLast24h(),
            'recentActivity' => app(AdminDashboardService::class)->recentActivity(),
            'storageLabels' => [
                'total' => AdminDashboardMetricFormatter::formatStorage($totalUsedBytes),
                'average' => AdminDashboardMetricFormatter::formatAverageStoragePerTherapist(
                    $totalUsedBytes,
                    $totalTherapists,
                ),
            ],
        ];
    }
}
