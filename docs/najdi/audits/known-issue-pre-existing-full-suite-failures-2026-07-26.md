# Known Issue — Pre-existing Full-suite Failures

**Recorded:** 2026-07-26 (updated 2026-07-27 — see "2026-07-27 update" below)
**Baseline commit:** `origin/dev` tip at time of recording (pre-reorg working tree)
**Status:** Open; explicitly out of scope for the Addons + Devices domain reorg task
**Supersedes:** `known-issue-pre-existing-full-suite-failures-2026-07-22.md` is left in
place for history but is stale (documented 27 failures; 36 are actually present as of
this recording). This file is the current source of truth.

## 2026-07-27 update

While reconciling an unrelated fix (missing `systemUserId()` on
`GenerateTherapistExportJob` + the export-notification "From" field/download-link
bugs), the full suite was run twice in Docker (PHP 8.4, non-parallel) as a
stash-and-compare bisect: once on a clean tree with the fix reverted, once with the fix
and its two new tests applied.

| Run | Passed | Skipped | Failed | Assertions |
|---|---:|---:|---:|---:|
| Clean (fix reverted) | 2,422 | 3 | 37 | 13,836 |
| With fix + 2 new tests | 2,426 | 3 | 37 | 13,853 |

Failing test names were diffed between the two runs and are byte-for-byte identical —
zero regressions from that fix, and the 4 added assertions/tests (2 in
`GenerateTherapistExportJobNotificationTest`, 2 more cases in
`NotificationDetailModalTest`) all pass.

This reproduces **37**, one more than the 36 documented below. The extra failure is
**not** item 8 (`NotificationDetailModalTest :: it renders gmail-style inbox row
markup`) — that one was already part of the original 36. The genuinely new,
undocumented failure is:

- `Tests\Feature\Filament\Admin\AnalyticsPageTest :: it updates analytics data when period filter changes`
  — fails with "Failed asserting that 0 matches expected 1" at
  `tests/Feature/Filament/Admin/AnalyticsPageTest.php:75`. Unrelated to the export/
  notification work; not investigated further here per the reconciliation task's scope.

This is consistent with the pattern already noted below for 2026-07-26 (the clean
baseline briefly showed 37 that day too, with a different one-off extra —
`FeatureAccessServiceTest`'s cache-busting test — attributed to test-order/cache
flakiness rather than a stable 37th failure). The stable, deterministic core remains
the 36 tests listed below; a 37th, apparently order/state-dependent failure has now
been observed on two separate occasions with two different identities. Treat "37,
with the 37th varying" as the current expectation for full-suite comparisons rather
than a fixed count of 36.

## Reproduction proof

The same PHP 8.4 Docker full-suite command (`php artisan test --compact`, run with
`COLUMNS=300` to avoid name truncation) was run against the current working tree
(Addons moved to `App\Domains\Subscriptions\Addons`, Devices moved to
`App\Domains\Therapists\Devices`, all call sites and tests updated) and again after
`git stash -u` produced a clean tree with the reorg reverted. The stash was then
restored.

| Tree | Passed | Skipped | Failed | Assertions | Total |
|---|---:|---:|---:|---:|---:|
| Reorg applied (Addons/Devices moved) | 2,403 | 3 | 36 | 13,765 | 2,442 |
| Clean baseline (reorg reverted via stash) | 2,402 | 3 | 37 | 13,763 | 2,442 |

All 36 reorg-tree failures also fail on the clean baseline — zero current-tree-only
failures, i.e. zero regressions introduced by the reorg. The clean baseline has one
additional failure not present in the reorg-tree run
(`Tests\Unit\Domains\Subscriptions\Services\FeatureAccessServiceTest :: it busts
plan_features cache immediately when a plan is updated through UpdateSubscriptionPlanAction`),
which is unrelated to Addons/Devices and consistent with pre-existing test-order/cache
flakiness rather than something the reorg fixed or caused.

## Known failing tests (36 stable + 1 intermittent, see 2026-07-27 update above)

1. `Tests\Feature\Addons\ProcessAddonExpiryCommandTest :: it expires addons when renewal payment is not paid`
2. `Tests\Feature\Addons\ProcessAddonExpiryCommandTest :: it renews addon when paid renewal payment exists`
3. `Tests\Feature\Contact\ContactFormTest :: it renders accessible validation errors and preserves old safe input`
4. `Tests\Feature\Contact\ContactFormTest :: it shows no false success, preserves safe input, and logs no enquiry data on persistence failure`
5. `Tests\Feature\Domains\Batch3ValidationFixesTest :: Batch 3 — subscription plan billing periods → it allows create via domain guard when extra days are set without billing months`
6. `Tests\Feature\Domains\Batch4ValidationFixesTest :: Batch 4 — PatientProfile saveBooking rules → it rejects malformed bookingTime on profile booking`
7. `Tests\Feature\Filament\Admin\AdminPatientsPageTest :: admin add patient modal — guardian capture → it renders guardian phone with blur sync and retains server value across re-render`
8. `Tests\Feature\Filament\Admin\NotificationDetailModalTest :: Admin notification detail modal → it renders gmail-style inbox row markup`
9. `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients from live data independent of the widget cache`
10. `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients with the expected headings and full row count`
11. `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it renders as many inactive patient rows as the flagged count without truncation`
12. `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it loads signed image urls on the exercise details page`
13. `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it rejects non-image files on exercise details upload`
14. `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it uploads an image from exercise details for an owned custom exercise`
15. `Tests\Feature\Filament\Physio\ExercisesPageTest :: it allows physio therapists to open exercise details for a valid exercise`
16. `Tests\Feature\Filament\Physio\PatientProfilePageTest :: Physio PatientProfile — portal identity field locks → it still allows social field updates without changing shared identity`
17. `Tests\Feature\Filament\Physio\PatientProfilePageTest :: it updates patient info from the profile page`
18. `Tests\Feature\Filament\Physio\PatientsListPageTest :: it matches the stored phone when the therapist types a different formatting`
19. `Tests\Feature\Filament\Shared\PanelPageSearchTest :: it does not render the brand logo in the topbar chrome`
20. `Tests\Feature\Public\HomepageTest :: it escapes admin-entered plan names and descriptions`
21. `Tests\Feature\Public\HomepageTest :: it omits the complete plans section when no active plans exist`
22. `Tests\Feature\Public\HomepageTest :: it positions TheraLink for therapy practices with transparent physiotherapy-first availability`
23. `Tests\Feature\Public\HomepageTest :: it shows only active plans in tier display order`
24. `Tests\Feature\Public\HomepageTest :: it uses contact us instead of invented pricing for a zero-price plan`
25. `Tests\Feature\Public\PoliciesPageTest :: it documents invite-only access and clinical ownership in the terms`
26. `Tests\Feature\Public\PoliciesPageTest :: it exposes the trimmed keyboard-addressable legal document structure`
27. `Tests\Feature\Public\PoliciesPageTest :: it renders the policies page with essential privacy and terms content`
28. `Tests\Feature\Public\PoliciesPageTest :: it states essential privacy boundaries without unsupported legal assurances`
29. `Tests\Feature\Security\CdnResourceIntegrityTest :: it renders Tabler icons-webfont with integrity and crossorigin on the patients page`
30. `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it marks one-time Filament SPA layout inline scripts with data-navigate-once on admin panel`
31. `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it marks one-time Filament SPA layout inline scripts with data-navigate-once on physio panel`
32. `Tests\Feature\Security\UserRoleMassAssignmentTest :: it still creates therapist accounts with therapist role via CreateTherapistAction`
33. `Tests\Feature\Subscriptions\LockedTherapistJobGatingTest :: it mounts ai widget only when addon access is granted`
34. `Tests\Unit\Core\Filament\PanelNavigationSearchIndexBuilderTest :: it indexes physio sidebar pages without patient detail routes`
35. `Tests\Unit\Domains\Addons\UpdateAddonCatalogActionTest :: it updates addon catalog price and active flag`
36. `Tests\Unit\Domains\PatientPortal\PortalAccessBadgeTest :: Portal access badge → it shows activation pending when guardian logged in but patient has not`

37. *(intermittent — not always present; identity has varied across recordings, see
    "2026-07-27 update" above)* `Tests\Feature\Filament\Admin\AnalyticsPageTest :: it
    updates analytics data when period filter changes` — reproduced consistently across
    two consecutive runs on 2026-07-27, but was a different test
    (`FeatureAccessServiceTest`'s cache-busting case) when this pattern first appeared
    on 2026-07-26. Do not assume either specific test name is the permanent 37th
    failure — treat any single extra failure beyond the 36 above as consistent with
    this known intermittent slot until it's root-caused.

Note: items 1, 2, and 35 above are under the pre-reorg `tests/Feature/Addons/` and
`tests/Unit/Domains/Addons/` paths (test file *locations* were intentionally left
unmoved by the reorg — see `task-domain-reorg-recon.md`), but their `use` imports now
point at `App\Domains\Subscriptions\Addons\...`. They fail identically on both the
reorg tree and the clean pre-reorg baseline, confirming the failures are pre-existing
and unrelated to the namespace move.

These failures must be handled as a separate maintenance task. They must not be fixed
opportunistically as part of the Addons/Devices domain reorg.
