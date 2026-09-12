<?php

declare(strict_types=1);

use Tests\Unit\Architecture\Support\CrossDomainImportScanner;

/*
|--------------------------------------------------------------------------
| Cross-domain import baseline (Phase 0)
|--------------------------------------------------------------------------
|
| Source of truth:
|   docs/[01] Checkpoints/Cross-domain coupling/[01] phased-decoupling-plan.md
| Event recipe:
|   docs/[01] Checkpoints/Cross-domain coupling/[02] event-recipe.md
|
| Phase 0: freeze the tracked category-E count (must not increase).
| Phase 1: lowered baseline after patient-create Events (64 → 59).
| Phase 2: InjuryService→QueuePatientCaseReportEmailAction removed (smoke-asserted).
| Phase 3: TherapistSubscriptionGuard move (Support — not category E).
| Phase 4: Therapists→RearmTherapistUpcomingRemindersAction removed (−1 → 60).
| Phase 5: phone + PatientDocumentStorage kernel moves (Support — not category E).
| Concurrent fat-pages Action extractions raised tracked D-style repo imports
|          (scanner still counts Interface\Repositories across domains).
| Phase 6: CreateTherapistWithSubscriptionAction extracted (+1 → 62): gateway
|          appears on Action + residual TherapistService update path.
| Phase 7: IAccountActivationService allowlisted; Patients no longer import
|          PatientPortal Actions/Services (−7 → 55).
| Phase 8: document Accepted orchestrators (§6.1) — briefing/exports stay
|          tracked in baseline; do not Event them (no count change).
| Phase 9: flip to deny-list / fail on any new illegal Service|Action|Repository
|          import across domains (except accepted orchestrators + ports).
|
| D (reads) and capability ports are NOT Event work — see plan §1.
|
*/

/**
 * Frozen baseline (2026-09-12). Phase 7 activation port allowlist lowered count.
 * Lowering this number is good (decoupling). Raising it fails the test.
 */
const CROSS_DOMAIN_CATEGORY_E_BASELINE = 55;

test('tracked cross-domain category-E imports do not increase past frozen baseline', function (): void {
    $domainsRoot = dirname(__DIR__, 3).'/app/Domains';
    $scanner = new CrossDomainImportScanner;
    $tracked = $scanner->trackedCategoryEImports($domainsRoot);
    $count = count($tracked);

    expect($count)->toBeLessThanOrEqual(
        CROSS_DOMAIN_CATEGORY_E_BASELINE,
        sprintf(
            "Tracked cross-domain category-E imports grew from %d to %d.\n".
            "Do not add direct Service/Action/Repository calls across domains.\n".
            "Use Domain Events + Listeners for side effects, sync capability ports for\n".
            "yes/no gates, or an accepted orchestrator (Exports / DailyBriefing / money).\n".
            "See docs/[01] Checkpoints/Cross-domain coupling/[01] phased-decoupling-plan.md\n".
            "and [02] event-recipe.md.\n\nCurrent tracked imports:\n%s",
            CROSS_DOMAIN_CATEGORY_E_BASELINE,
            $count,
            implode("\n", array_map(
                static fn (array $row): string => sprintf(
                    '  %s → %s (%s)',
                    $row['owner'],
                    $row['import'],
                    $row['file'],
                ),
                $tracked,
            )),
        ),
    );
});

test('Phase 2–8 removed known side-effect Action/Service imports; remaining audit examples still tracked', function (): void {
    $domainsRoot = dirname(__DIR__, 3).'/app/Domains';
    $tracked = (new CrossDomainImportScanner)->trackedCategoryEImports($domainsRoot);
    $imports = array_column($tracked, 'import');
    $patientFiles = array_values(array_filter(
        $tracked,
        static fn (array $row): bool => str_starts_with($row['file'], 'Patients/'),
    ));
    $patientImports = array_column($patientFiles, 'import');
    $injuryFiles = array_values(array_filter(
        $tracked,
        static fn (array $row): bool => str_starts_with($row['file'], 'Injuries/'),
    ));
    $injuryImports = array_column($injuryFiles, 'import');
    $therapistFiles = array_values(array_filter(
        $tracked,
        static fn (array $row): bool => str_starts_with($row['file'], 'Therapists/'),
    ));
    $therapistImports = array_column($therapistFiles, 'import');
    $therapistServiceImports = array_column(
        array_values(array_filter(
            $therapistFiles,
            static fn (array $row): bool => $row['file'] === 'Therapists/Services/TherapistService.php',
        )),
        'import',
    );
    $createOrchestratorImports = array_column(
        array_values(array_filter(
            $therapistFiles,
            static fn (array $row): bool => $row['file'] === 'Therapists/Actions/CreateTherapistWithSubscriptionAction.php',
        )),
        'import',
    );
    $patientPortalActionImports = array_values(array_filter(
        $tracked,
        static fn (array $row): bool => str_contains($row['import'], '\\PatientPortal\\Actions\\'),
    ));

    expect($patientImports)->not->toContain(
        'App\\Domains\\Therapists\\Services\\PatientLimitNotificationService',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\NotifyPatientTherapistLinkedAction',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Interface\\Services\\IPatientPortalService',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\SendPatientActivationAction',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Services\\PatientPortalActivationService',
    );
    expect($injuryImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\QueuePatientCaseReportEmailAction',
    );
    expect($therapistImports)->not->toContain(
        'App\\Domains\\Appointments\\Actions\\RearmTherapistUpcomingRemindersAction',
    );

    // Phase 6: create money path isolated on the orchestrator Action
    expect($createOrchestratorImports)->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway',
    );
    expect($createOrchestratorImports)->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Repositories\\IDiscountSubscriptionPlanRepository',
    );
    expect($therapistServiceImports)->not->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Repositories\\IDiscountSubscriptionPlanRepository',
    );

    // Phase 7 Option A: no cross-domain PatientPortal Action imports; Therapists interface-only
    expect($patientPortalActionImports)->toBeEmpty();
    expect($therapistImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\SendPatientActivationAction',
    );

    // Still open for Phase 9 fail-on-new (these remain accepted orchestrator reads — §6.1)
    expect($imports)->toContain(
        'App\\Domains\\Analytics\\Interface\\Services\\IAnalyticsService',
    );
    expect($imports)->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Services\\IFeatureAccessService',
    );
    expect($imports)->toContain(
        'App\\Domains\\Analytics\\Actions\\ExportPhysioAnalyticsPdfAction',
    );
});
