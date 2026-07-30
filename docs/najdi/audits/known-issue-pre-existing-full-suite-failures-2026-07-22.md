# Known Issue — Pre-existing Full-suite Failures

**Recorded:** 2026-07-22  
**Baseline commit:** `4b51412d6856e71c123024e30bc966a9af34ee40`  
**Status:** Open; explicitly out of scope for the Appointment Reminder task

## Reproduction proof

The same PHP 8.4 Docker full-suite command was run against the current working tree and
again after `git stash -u` produced a clean tree at the baseline commit. The stash was
then restored.

| Tree | Passed | Skipped | Failed | Assertions | Total |
|---|---:|---:|---:|---:|---:|
| Appointment Reminder implementation present | 2,161 | 3 | 27 | 12,658 | 2,191 |
| Clean baseline | 2,143 | 3 | 30 | 12,586 | 2,176 |
| Unchanged implementation repeat | 2,161 | 3 | 27 | 12,658 | 2,191 |

All 27 current-tree failures also fail on the clean baseline. There are zero
current-tree-only failures. The clean baseline has three additional date-sensitive
appointment fixture failures which are corrected in the current tree.

The Appointment Reminder test file passed all 14 tests with 61 assertions on both
current-tree runs.

## Known failing tests

1. `Tests\Feature\DashboardTest :: physio dashboard renders refreshed UI copy and semantic classes`
2. `Tests\Feature\Domains\Batch3ValidationFixesTest :: Batch 3 — subscription plan billing periods → it allows create via domain guard when extra days are set without billing months`
3. `Tests\Feature\Filament\Admin\NotificationDetailModalTest :: Admin notification detail modal → it renders gmail-style inbox row markup`
4. `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients with the expected headings and full row count`
5. `Tests\Feature\Filament\Physio\ClosedCaseReadOnlyTest :: Closed case read-only — case detail → it applies export scope flags in a single Livewire call`
6. `Tests\Feature\Filament\Physio\ClosedCaseReadOnlyTest :: Closed case read-only — case detail → it still allows export form reset on a closed case`
7. `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it loads signed image urls on the exercise details page`
8. `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it rejects non-image files on exercise details upload`
9. `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it uploads an image from exercise details for an owned custom exercise`
10. `Tests\Feature\Filament\Physio\ExercisesPageTest :: it allows physio therapists to open exercise details for a valid exercise`
11. `Tests\Feature\Filament\Shared\PanelPageSearchTest :: it does not render the brand logo in the topbar chrome`
12. `Tests\Feature\Public\HomepageTest :: it escapes admin-entered plan names and descriptions`
13. `Tests\Feature\Public\HomepageTest :: it omits the complete plans section when no active plans exist`
14. `Tests\Feature\Public\HomepageTest :: it positions TheraLink for therapy practices with transparent physiotherapy-first availability`
15. `Tests\Feature\Public\HomepageTest :: it shows only active plans in tier display order`
16. `Tests\Feature\Public\HomepageTest :: it uses contact us instead of invented pricing for a zero-price plan`
17. `Tests\Feature\Public\PoliciesPageTest :: it documents invite-only access and clinical ownership in the terms`
18. `Tests\Feature\Public\PoliciesPageTest :: it exposes the trimmed keyboard-addressable legal document structure`
19. `Tests\Feature\Public\PoliciesPageTest :: it renders the policies page with essential privacy and terms content`
20. `Tests\Feature\Public\PoliciesPageTest :: it states essential privacy boundaries without unsupported legal assurances`
21. `Tests\Feature\Security\CdnResourceIntegrityTest :: it renders Tabler icons-webfont with integrity and crossorigin on the patients page`
22. `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it marks one-time Filament SPA layout inline scripts with data-navigate-once on admin panel`
23. `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it marks one-time Filament SPA layout inline scripts with data-navigate-once on physio panel`
24. `Tests\Unit\Core\Filament\PanelNavigationSearchIndexBuilderTest :: it indexes physio sidebar pages without patient detail routes`
25. `Tests\Unit\Domains\PatientPortal\PortalAccessBadgeTest :: Portal access badge → it shows activation pending when guardian logged in but patient has not`
26. `Tests\Unit\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTOTest :: it produces a persistable flat array`
27. `Tests\Unit\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTOTest :: it produces a persistable flat array`

These failures must be handled as a separate maintenance task. They must not be fixed
opportunistically as part of Appointment Reminder or Session Exercises modal work.
