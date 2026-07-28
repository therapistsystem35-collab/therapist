# Batch 1 Quick Fixes Report

Date: 2026-07-28

## Scope

Implemented the approved Batch 1 quick application fixes only. No commits or pushes were made.

Batch 1 removed six failures from the full-suite baseline:

- `Tests\Feature\Contact\ContactFormTest :: it logs persistence failures without reporting a false success`
- `Tests\Feature\Contact\ContactFormTest :: it returns accessible validation errors for invalid contact submissions`
- `Tests\Feature\Filament\Admin\AdminPatientsPageTest :: it renders a guardian phone country selector from the stored relationship phone`
- `Tests\Feature\Security\CdnResourceIntegrityTest :: it serves the Tabler icons webfont stylesheet from the approved local asset manifest`
- `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it renders nonce protected one-time Filament SPA layout inline scripts on the admin panel`
- `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it renders nonce protected one-time Filament SPA layout inline scripts on the physio panel`

## Changes

| Area | Files | Change |
|---|---|---|
| Contact logging | `app/Http/Controllers/PublicSite/ContactController.php` | Stopped logging the raw exception message for contact persistence failures because exception messages can include submitted enquiry text. The log context now records the exception class as the sanitized message summary. |
| Contact validation accessibility | `resources/views/public/contact.blade.php` | Updated invalid contact fields to point `aria-describedby` at the active field error id, while valid fields continue to point at their hint text. |
| Guardian phone rendering | `resources/views/components/phone-country-input.blade.php` | Added the server-rendered hidden input `value` so Livewire/HTML assertions can see the stored E.164 phone value before Alpine hydrates. |
| Physio patients Tabler stylesheet | `app/Providers/Filament/PhysioPanelProvider.php`, `resources/views/filament/shared/tabler-icons-webfont.blade.php` | Added a physio panel styles render hook for `/physio-dashboard/patients*` that renders the local `tabler_icons_webfont` asset through the existing external stylesheet component. The existing shared partial now supports both pushed and immediate output. |
| Filament collapsed groups CSP script | `app/Providers/Filament/AdminPanelProvider.php`, `app/Providers/Filament/PhysioPanelProvider.php`, `resources/views/filament/shared/laralcn/collapsed-groups-script.blade.php` | Added shared admin/physio `SCRIPTS_AFTER` hooks that render the collapsed navigation bootstrap script with the CSP nonce and `data-navigate-once`. |

## Verification

Before each test run, `docker top myproject-app-1 | grep artisan` was checked and no concurrent artisan process was active.

Targeted Batch 1 verification:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app sh -lc 'php artisan test --colors=never tests/Feature/Contact/ContactFormTest.php tests/Feature/Filament/Admin/AdminPatientsPageTest.php tests/Feature/Security/CdnResourceIntegrityTest.php tests/Feature/Security/CspAndAssetUrlFixesTest.php --filter="no false success|accessible validation|guardian phone|Tabler icons-webfont|one-time Filament SPA layout inline scripts"'
```

Result:

- `6 passed`
- `52 assertions`

Full-suite verification run 1:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app sh -lc 'COLUMNS=300 php artisan test --compact --colors=never --log-junit=/tmp/task-batch1-quick-fixes-final2-full-run-1.xml'
```

Result:

- `2499 passed`
- `30 failing tests total: 22 failures, 8 errors`
- `3 skipped`
- `14058 assertions`

Full-suite verification run 2:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app sh -lc 'COLUMNS=300 php artisan test --compact --colors=never --log-junit=/tmp/task-batch1-quick-fixes-final2-full-run-2.xml'
```

Result:

- `2499 passed`
- `30 failing tests total: 22 failures, 8 errors`
- `3 skipped`
- `14058 assertions`

The two full-suite runs are identical by sorted failure roster:

- `same_sorted=yes`
- `only_run1=0`
- `only_run2=0`

One earlier full-suite attempt exited with code 137 while the app container was being recreated. That run was discarded and not treated as a valid baseline measurement.

## Remaining Baseline Failures

The remaining 30 failures are unchanged non-Batch-1 baseline items:

- `Tests\Feature\Addons\ProcessAddonExpiryCommandTest :: it expires addons when renewal payment is not paid`
- `Tests\Feature\Addons\ProcessAddonExpiryCommandTest :: it renews addon when paid renewal payment exists`
- `Tests\Feature\Domains\Batch3ValidationFixesTest :: Batch 3 - subscription plan billing periods -> it allows create via domain guard when extra days are set without billing months`
- `Tests\Feature\Domains\Batch4ValidationFixesTest :: Batch 4 - PatientProfile saveBooking rules -> it rejects malformed bookingTime on profile booking`
- `Tests\Feature\Filament\Admin\NotificationDetailModalTest :: Admin notification detail modal -> it renders gmail-style inbox row markup`
- `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients from live data independent of the widget cache`
- `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients with the expected headings and full row count`
- `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it renders as many inactive patient rows as the flagged count without truncation`
- `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it loads signed image urls on the exercise details page`
- `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it rejects non-image files on exercise details upload`
- `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it uploads an image from exercise details for an owned custom exercise`
- `Tests\Feature\Filament\Physio\ExercisesPageTest :: it allows physio therapists to open exercise details for a valid exercise`
- `Tests\Feature\Filament\Physio\PatientProfilePageTest :: Physio PatientProfile - portal identity field locks -> it still allows social field updates without changing shared identity`
- `Tests\Feature\Filament\Physio\PatientProfilePageTest :: it updates patient info from the profile page`
- `Tests\Feature\Filament\Physio\PatientsListPageTest :: it matches the stored phone when the therapist types a different formatting`
- `Tests\Feature\Filament\Shared\PanelPageSearchTest :: it does not render the brand logo in the topbar chrome`
- `Tests\Feature\Public\HomepageTest :: it escapes admin-entered plan names and descriptions`
- `Tests\Feature\Public\HomepageTest :: it omits the complete plans section when no active plans exist`
- `Tests\Feature\Public\HomepageTest :: it positions TheraLink for therapy practices with transparent physiotherapy-first availability`
- `Tests\Feature\Public\HomepageTest :: it shows only active plans in tier display order`
- `Tests\Feature\Public\HomepageTest :: it uses contact us instead of invented pricing for a zero-price plan`
- `Tests\Feature\Public\PoliciesPageTest :: it documents invite-only access and clinical ownership in the terms`
- `Tests\Feature\Public\PoliciesPageTest :: it exposes the trimmed keyboard-addressable legal document structure`
- `Tests\Feature\Public\PoliciesPageTest :: it renders the policies page with essential privacy and terms content`
- `Tests\Feature\Public\PoliciesPageTest :: it states essential privacy boundaries without unsupported legal assurances`
- `Tests\Feature\Security\UserRoleMassAssignmentTest :: it still creates therapist accounts with therapist role via CreateTherapistAction`
- `Tests\Feature\Subscriptions\LockedTherapistJobGatingTest :: it mounts ai widget only when addon access is granted`
- `Tests\Unit\Core\Filament\PanelNavigationSearchIndexBuilderTest :: it indexes physio sidebar pages without patient detail routes`
- `Tests\Unit\Domains\Addons\UpdateAddonCatalogActionTest :: it updates addon catalog price and active flag`
- `Tests\Unit\Domains\PatientPortal\PortalAccessBadgeTest :: Portal access badge -> it shows activation pending when guardian logged in but patient has not`

## Notes

- Existing unrelated worktree changes were left untouched.
- The known-issue baseline documents were not modified.
- No commit was created.
