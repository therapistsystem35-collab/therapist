<?php

declare(strict_types=1);

namespace App\Filament\Physio\Support;

use App\Filament\Physio\Pages\Analysis;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Pages\ExerciseDetails;
use App\Filament\Physio\Pages\Exercises;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Pages\Notifications;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Pages\Reminders;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Pages\Subscription;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Patients\Pages\PatientAppointmentsChain;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCaseDocuments;
use App\Filament\Physio\Patients\Pages\PatientCases;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSessionDetail;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use App\Filament\Physio\Templates\EditTemplate;

final class PhysioStyleRegistry
{
    private const DAILY_BRIEFING_CSS = 'css/filament/Physio/daily-briefing.css';

    /**
     * Pattern A chrome is panel-global (N4 accepted): BODY_END modals
     * (referral gift, expiry notice) render on every page, so form-modal.css
     * must stay in the head rather than page-scoped.
     */
    private const FORM_MODAL_CSS = 'css/filament/form-modal.css';

    private const BUNDLE_DASHBOARD = 'dashboard';

    private const BUNDLE_PCD = 'pcd';

    private const BUNDLE_MODALS = 'modals';

    /** List/profile/folder chrome — PCD + mobile patient journey (not case layout). */
    private const BUNDLE_MOBILE_FLOW = 'mobile-flow';

    private const BUNDLE_CASE_FULL = 'case-full';

    /** Full-page plan feature lock (filament.physio.partials.feature-lock-screen). */
    private const BUNDLE_FEATURE_LOCK = 'feature-lock';

    /**
     * @return list<string> Public asset paths relative to /public (no leading slash).
     */
    public static function resolve(mixed $livewire): array
    {
        $paths = [self::DAILY_BRIEFING_CSS];

        if (! is_object($livewire)) {
            return array_values(array_unique([
                ...$paths,
                ...self::pathsForBundles(self::defaultBundles()),
                self::FORM_MODAL_CSS,
            ]));
        }

        $bundles = self::bundlesFor($livewire);

        $resolved = array_values(array_unique([
            ...$paths,
            ...self::pathsForBundles($bundles),
            self::FORM_MODAL_CSS,
        ]));

        if (in_array(self::BUNDLE_CASE_FULL, $bundles, true)) {
            $resolved[] = 'css/filament/Physio/Patient/case-agent-brief.css';
        }

        return array_values(array_unique($resolved));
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
        $pageClass = $livewire::class;

        return match ($pageClass) {
            Dashboard::class => [
                self::BUNDLE_DASHBOARD,
            ],
            Analysis::class => [
                self::BUNDLE_PCD,
            ],
            // Thin patient chrome: list → profile → folders share PCD + mobile-flow
            // without paying for ~68KB case-detail layout until a case is opened.
            PatientsList::class,
            PatientProfile::class,
            PatientCases::class,
            PatientSubjectiveInfo::class,
            PatientMedicalHistory::class,
            PatientAppointmentsChain::class => self::patientChromeBundles(),
            // Case workspace: full case layout + agent brief (stable across case hops).
            PatientCaseDetail::class,
            PatientCaseDocuments::class,
            PatientSessionDetail::class => [
                ...self::patientChromeBundles(),
                self::BUNDLE_CASE_FULL,
            ],
            Appointments::class,
            Settings::class,
            Exercises::class,
            ExerciseDetails::class,
            TemplatesList::class,
            Subscription::class,
            IncomeStatement::class,
            EditTemplate::class,
            Notifications::class => [
                self::BUNDLE_PCD,
                self::BUNDLE_MODALS,
            ],
            // As Income Statement, plus the lock screen a plan without reminders sees.
            Reminders::class => [
                self::BUNDLE_PCD,
                self::BUNDLE_MODALS,
                self::BUNDLE_FEATURE_LOCK,
            ],
            default => self::defaultBundles(),
        };
    }

    /**
     * Shared styles for the Physio patient journey (list/profile/folders/case).
     *
     * @return list<string>
     */
    private static function patientChromeBundles(): array
    {
        return [
            self::BUNDLE_PCD,
            self::BUNDLE_MODALS,
            self::BUNDLE_MOBILE_FLOW,
        ];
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
            self::BUNDLE_DASHBOARD => 'css/filament/Physio/Pages/dashboard.css',
            self::BUNDLE_PCD => 'css/filament/Physio/physio-pcd-components.css',
            self::BUNDLE_MODALS => self::FORM_MODAL_CSS,
            self::BUNDLE_MOBILE_FLOW => 'css/filament/Physio/Patient/mobile-flow.css',
            self::BUNDLE_CASE_FULL => 'css/filament/Physio/Patient/patientCaseDetail.css',
            self::BUNDLE_FEATURE_LOCK => 'css/filament/Physio/feature-lock-screen.css',
            default => null,
        };
    }
}
