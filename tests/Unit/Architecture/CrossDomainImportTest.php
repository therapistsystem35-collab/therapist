<?php

declare(strict_types=1);

use Tests\Unit\Architecture\Support\CrossDomainImportScanner;

/*
|--------------------------------------------------------------------------
| Cross-domain import guard (Phase 9 — fail on new)
|--------------------------------------------------------------------------
|
| Source of truth:
|   docs/[01] Checkpoints/Cross-domain coupling/[01] phased-decoupling-plan.md
| Event recipe:
|   docs/[01] Checkpoints/Cross-domain coupling/[02] event-recipe.md
|
| Phase 0–8: snapshot baseline (count must not increase).
| Phase 9: every tracked category-E import must appear on the frozen allowlist
|          in Support/cross-domain-category-e-allowlist.php. New illegal
|          Service/Action/Repository imports across domains fail this test.
|
| Allowed exceptions live in plan §6 / §6.1 (hubs, ports, orchestrators) and
| are either scanner-excluded or listed explicitly on the allowlist.
|
| To remove debt: delete the coupling AND remove the matching allowlist line.
| To accept a new coupling: document in §6 / §6.1, then add the allowlist line.
|
*/

/**
 * @return list<string>
 */
function crossDomainCategoryEAllowlist(): array
{
    /** @var list<string> $allowlist */
    $allowlist = require __DIR__.'/Support/cross-domain-category-e-allowlist.php';

    return $allowlist;
}

/**
 * @param  list<array{owner: string, target: string, import: string, file: string}>  $tracked
 * @return list<string>
 */
function crossDomainCategoryEKeys(array $tracked): array
{
    return array_map(
        static fn (array $row): string => $row['owner'].'|'.$row['import'].'|'.$row['file'],
        $tracked,
    );
}

test('no new cross-domain category-E imports outside the Phase 9 allowlist', function (): void {
    $domainsRoot = dirname(__DIR__, 3).'/app/Domains';
    $tracked = (new CrossDomainImportScanner)->trackedCategoryEImports($domainsRoot);
    $keys = crossDomainCategoryEKeys($tracked);
    $allowlist = crossDomainCategoryEAllowlist();
    $allowlistSet = array_fill_keys($allowlist, true);

    $illegal = array_values(array_filter(
        $keys,
        static fn (string $key): bool => ! isset($allowlistSet[$key]),
    ));

    expect($illegal)->toBeEmpty(
        sprintf(
            "New cross-domain category-E imports are not on the Phase 9 allowlist.\n".
            "Do not add direct Service/Action/Repository calls across domains.\n".
            "Use Domain Events + Listeners for side effects, sync capability ports,\n".
            "or an accepted orchestrator (see plan §6 / §6.1).\n".
            "If intentional, document then add the key to\n".
            "tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php.\n\n".
            "Illegal imports:\n%s",
            implode("\n", array_map(
                static fn (string $key): string => '  '.$key,
                $illegal,
            )),
        ),
    );
});

test('Phase 9 allowlist has no duplicate keys', function (): void {
    $allowlist = crossDomainCategoryEAllowlist();

    expect($allowlist)->toHaveCount(count(array_unique($allowlist)));
});

test('Phase 2–9 removed known side-effect Action/Service imports; remaining audit examples still tracked', function (): void {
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
        'App\\Domains\\PatientPortal\\Services\\PatientPortalService',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Interface\\Services\\PatientPortalService',
    );
    expect($patientImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\AccountActivationService',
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

    // Phase 6: money paths isolated on orchestrator Actions (not TherapistService)
    expect($createOrchestratorImports)->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway',
    );
    expect($createOrchestratorImports)->toContain(
        'App\\Domains\\Subscriptions\\Repositories\\DiscountSubscriptionPlanRepository',
    );
    expect($therapistServiceImports)->not->toContain(
        'App\\Domains\\Subscriptions\\Repositories\\DiscountSubscriptionPlanRepository',
    );
    expect($therapistServiceImports)->not->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Repositories\\DiscountSubscriptionPlanRepository',
    );
    expect($therapistServiceImports)->not->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway',
    );
    expect($therapistServiceImports)->not->toContain(
        'App\\Domains\\Subscriptions\\Repositories\\SubscriptionRepository',
    );

    $applySubscriptionImports = array_column(
        array_values(array_filter(
            $therapistFiles,
            static fn (array $row): bool => $row['file'] === 'Therapists/Actions/ApplyTherapistSubscriptionChangesAction.php',
        )),
        'import',
    );
    expect($applySubscriptionImports)->toContain(
        'App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway',
    );
    expect($applySubscriptionImports)->toContain(
        'App\\Domains\\Subscriptions\\Repositories\\SubscriptionRepository',
    );

    // Phase 7 Option A: PatientPortal Action imports stay on the accepted Exports orchestrator only.
    expect(array_values(array_unique(array_column($patientPortalActionImports, 'file'))))
        ->toBe(['Exports/Actions/GeneratePatientExportAction.php']);
    expect($therapistImports)->not->toContain(
        'App\\Domains\\PatientPortal\\Actions\\AccountActivationService',
    );

    // Phase 8 accepted orchestrators remain tracked (allowlisted) until further ports
    expect($imports)->toContain(
        'App\\Domains\\Analytics\\Physio\\Services\\AnalyticsService',
    );
    expect($imports)->toContain(
        'App\\Domains\\Subscriptions\\Services\\FeatureAccessService',
    );
    expect($imports)->toContain(
        'App\\Domains\\Analytics\\Physio\\Actions\\ExportPhysioAnalyticsPdfAction',
    );
});
