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
| Phase 9: flip to deny-list / fail on any new illegal Service|Action|Repository
|          import across domains (except accepted orchestrators + ports).
|
| D (reads) and capability ports are NOT Event work — see plan §1.
|
*/

/**
 * Frozen baseline from 2026-09-12 Phase 0 scan of app/Domains.
 * Lowering this number is good (decoupling). Raising it fails the test.
 */
const CROSS_DOMAIN_CATEGORY_E_BASELINE = 64;

test('tracked cross-domain category-E imports do not increase past Phase 0 baseline', function (): void {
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

test('Phase 0 scanner still finds the known audit coupling examples', function (): void {
    $domainsRoot = dirname(__DIR__, 3).'/app/Domains';
    $tracked = (new CrossDomainImportScanner)->trackedCategoryEImports($domainsRoot);
    $imports = array_column($tracked, 'import');

    expect($imports)->toContain(
        'App\\Domains\\Therapists\\Services\\PatientLimitNotificationService',
    );
    expect($imports)->toContain(
        'App\\Domains\\PatientPortal\\Actions\\NotifyPatientTherapistLinkedAction',
    );
    expect($imports)->toContain(
        'App\\Domains\\PatientPortal\\Actions\\QueuePatientCaseReportEmailAction',
    );
    expect($imports)->toContain(
        'App\\Domains\\Analytics\\Interface\\Services\\IAnalyticsService',
    );
    expect($imports)->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Services\\IFeatureAccessService',
    );
});
