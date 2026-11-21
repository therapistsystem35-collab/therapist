<?php

declare(strict_types=1);

namespace App\Filament\Admin\Support;

use App\Filament\Admin\Pages\Admins;
use App\Filament\Admin\Pages\AiUsage;
use App\Filament\Admin\Pages\Analytics;
use App\Filament\Admin\Pages\Billing;
use App\Filament\Admin\Pages\CaseBriefLimits;
use App\Filament\Admin\Pages\CompanyExpenses;
use App\Filament\Admin\Pages\ContactSubmissions;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Pages\ExerciseDetails;
use App\Filament\Admin\Pages\ExerciseLibraryImport;
use App\Filament\Admin\Pages\Exercises;
use App\Filament\Admin\Pages\Leads;
use App\Filament\Admin\Pages\Notifications;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Admin\Pages\Patients;
use App\Filament\Admin\Pages\PlanDetails;
use App\Filament\Admin\Pages\Seeds;
use App\Filament\Admin\Pages\Storage\StoragePage;
use App\Filament\Admin\Pages\SubscriptionPlans;
use App\Filament\Admin\Pages\SubscriptionPlansViewMode;
use App\Filament\Admin\Pages\SystemActivity;
use App\Filament\Admin\Pages\SystemErrors;
use App\Filament\Admin\Pages\SystemSettings;
use App\Filament\Admin\Pages\Templates;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use App\Filament\Admin\Pages\Therapist\Therapists;
use App\Filament\Admin\Pages\WhatsAppMessages;
use App\Filament\Admin\Pages\WhishPay;

/**
 * Page-scoped Admin head stylesheets (mirrors PhysioStyleRegistry).
 *
 * Never ships Physio patientCaseDetail.css — Admin only needs the shared
 * PCD button/icon extract. Dashboard chrome (badges/stats) is limited to
 * pages that render admin-dashboard__* markup.
 */
final class AdminStyleRegistry
{
    /**
     * Pattern A chrome is panel-global (N4 accepted): body-end + page modals
     * share one tm-* stylesheet; scoping it per page risks unstyled overlays.
     */
    private const FORM_MODAL_CSS = 'css/filament/form-modal.css';

    private const BUNDLE_DASHBOARD = 'dashboard';

    private const BUNDLE_PCD = 'pcd';

    private const BUNDLE_MODALS = 'modals';

    private const BUNDLE_BLOG = 'blog';

    /**
     * @return list<string> Public asset paths relative to /public (no leading slash).
     */
    public static function resolve(mixed $livewire): array
    {
        $bundles = is_object($livewire)
            ? self::bundlesFor($livewire)
            : self::defaultBundles();

        return array_values(array_unique(self::pathsForBundles($bundles)));
    }

    /**
     * @param  list<string>  $bundles
     * @return list<string>
     */
    private static function pathsForBundles(array $bundles): array
    {
        $paths = [];

        foreach ($bundles as $bundle) {
            $path = self::pathForBundle($bundle);

            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * @return list<string>
     */
    private static function bundlesFor(object $livewire): array
    {
        if (str_starts_with($livewire::class, 'App\\Filament\\Admin\\Resources\\Blog')) {
            return [self::BUNDLE_PCD, self::BUNDLE_MODALS, self::BUNDLE_BLOG];
        }

        return match ($livewire::class) {
            // Dashboard chrome (stats/badges) — keep stable across list ↔ detail hops.
            Dashboard::class,
            Therapists::class,
            TherapistDetails::class,
            Patients::class,
            PatientDetail::class,
            SubscriptionPlans::class,
            SubscriptionPlansViewMode::class,
            Billing::class => [
                self::BUNDLE_DASHBOARD,
                self::BUNDLE_PCD,
                self::BUNDLE_MODALS,
            ],
            // PCD buttons / modals only — no admin-dashboard.css.
            Analytics::class,
            AiUsage::class,
            Admins::class,
            CaseBriefLimits::class,
            CompanyExpenses::class,
            ContactSubmissions::class,
            Exercises::class,
            ExerciseDetails::class,
            ExerciseLibraryImport::class,
            Leads::class,
            Notifications::class,
            PlanDetails::class,
            Seeds::class,
            StoragePage::class,
            SystemActivity::class,
            SystemErrors::class,
            SystemSettings::class,
            Templates::class,
            WhatsAppMessages::class,
            WhishPay::class => [
                self::BUNDLE_PCD,
                self::BUNDLE_MODALS,
            ],
            default => self::defaultBundles(),
        };
    }

    /**
     * @return list<string>
     */
    private static function defaultBundles(): array
    {
        return [
            self::BUNDLE_PCD,
            self::BUNDLE_MODALS,
        ];
    }

    private static function pathForBundle(string $bundle): ?string
    {
        return match ($bundle) {
            self::BUNDLE_DASHBOARD => 'css/filament/Admin/Pages/admin-dashboard.css',
            self::BUNDLE_PCD => 'css/filament/Physio/physio-pcd-components.css',
            self::BUNDLE_MODALS => self::FORM_MODAL_CSS,
            self::BUNDLE_BLOG => 'css/filament/Admin/Pages/blog.css',
            default => null,
        };
    }
}
