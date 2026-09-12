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
| Phase 9: flip to deny-list / fail on any new illegal Service|Action|Repository
|          import across domains (except accepted orchestrators + ports).
|
| D (reads) and capability ports are NOT Event work — see plan §1.
|
*/

/**
 * Frozen baseline from Phase 2 (2026-09-12).
 * Phase 2 removed Injuries→QueuePatientCaseReportEmailAction (asserted separately).
 * Live tracked count remains 59 — do not raise this number.
 * Lowering this number is good (decoupling). Raising it fails the test.
 */
const CROSS_DOMAIN_CATEGORY_E_BASELINE = 59;

test('tracked cross-domain category-E imports do not increase past Phase 1 baseline', function (): void {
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

test('Phase 2 removed InjuryService→QueuePatientCaseReportEmailAction; remaining audit examples still tracked', function (): void {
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

    expect($patientImports)->not->toContain(
        'App\\Domains\\Therapists\\Services\\PatientLimitNotificationService',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\NotifyPatientTherapistLinkedAction',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Interface\\Services\\IPatientPortalService',
    );
    expect($injuryImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\QueuePatientCaseReportEmailAction',
    );

    // Still open for later phases
    expect($imports)->toContain(
        'App\\Domains\\Analytics\\Interface\\Services\\IAnalyticsService',
    );
    expect($imports)->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Services\\IFeatureAccessService',
    );
});
