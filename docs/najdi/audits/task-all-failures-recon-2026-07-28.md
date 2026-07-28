# All Pre-existing Full-suite Failures Recon

**Date:** 2026-07-28  
**Mode:** read-only recon; no fixes, no commit, no push  
**Environment:** Docker app container `myproject-app-1`, PHP 8.4, non-parallel Pest/Laravel full suite  
**Command:** `docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app sh -lc 'COLUMNS=300 php artisan test --compact --colors=never --log-junit=/tmp/task-all-failures-recon-run-*.xml'`

## Baseline reconciliation

The exact 2026-07-26 filename is:

- `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-26.md`

That file supersedes the 2026-07-22 doc for history, and the current suite matches its stable 36-failure core. Before each suite run I checked `docker top myproject-app-1`; when an unrelated `php artisan tinker` process was active at the start, I waited and re-checked before running tests.

| Run | Passed | Skipped | Failed | Assertions | Duration |
|---|---:|---:|---:|---:|---:|
| Initial console run | 2,493 | 3 | 36 | 14,046 | 409.98s |
| Logged confirmation A | 2,493 | 3 | 36 | 14,046 | 322.71s |
| Logged confirmation B | 2,493 | 3 | 36 | 14,046 | 351.76s |

Logged confirmation A and B have identical failing test names, identical order, and identical counts (`only_a=0`, `only_b=0`). The stable current failure list is therefore 36.

## Categorized Failures

### Addons

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Addons\ProcessAddonExpiryCommandTest :: it expires addons when renewal payment is not paid` | `tests/Feature/Addons/ProcessAddonExpiryCommandTest.php:22` | Test inserts canonical `addon_key=ai`, but migrations/seeders already create that unique row. | Test bug | Small |
| `Tests\Feature\Addons\ProcessAddonExpiryCommandTest :: it renews addon when paid renewal payment exists` | `tests/Feature/Addons/ProcessAddonExpiryCommandTest.php:63` | Same duplicate seeded `addon_key=ai` fixture collision. | Test bug | Small |
| `Tests\Unit\Domains\Addons\UpdateAddonCatalogActionTest :: it updates addon catalog price and active flag` | `tests/Unit/Domains/Addons/UpdateAddonCatalogActionTest.php:10` | Same duplicate seeded `addon_key=ai` fixture collision. | Test bug | Small |

### Contact

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Contact\ContactFormTest :: it shows no false success, preserves safe input, and logs no enquiry data on persistence failure` | `tests/Feature/Contact/ContactFormTest.php:364` | Persistence-failure logging still includes exception text that can contain submitted PII/message content. | Quick fix | Small |
| `Tests\Feature\Contact\ContactFormTest :: it renders accessible validation errors and preserves old safe input` | `tests/Feature/Contact/ContactFormTest.php:399` | Contact form validation markup no longer emits the expected field-level `aria-describedby` ids. | Quick fix | Small |

### Subscription Plans And Add-on Gating

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Domains\Batch3ValidationFixesTest :: Batch 3 - subscription plan billing periods -> it allows create via domain guard when extra days are set without billing months` | `tests/Feature/Domains/Batch3ValidationFixesTest.php:323` | Test calls removed/renamed DTO constructor arg `extraDays`; current DTO uses `durationDays` and `fromArray()` maps legacy `extra_days`. | Test bug | Small |
| `Tests\Feature\Subscriptions\LockedTherapistJobGatingTest :: it mounts ai widget only when addon access is granted` | `tests/Feature/Subscriptions/LockedTherapistJobGatingTest.php:81` | Layout mounts the persisted AI widget shell for locked users while Livewire sets `visible=false`; test expects no mount at all. | Needs decision | Medium |

### Appointments

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Domains\Batch4ValidationFixesTest :: Batch 4 - PatientProfile saveBooking rules -> it rejects malformed bookingTime on profile booking` | `tests/Feature/Domains/Batch4ValidationFixesTest.php:311` | Test mutates legacy flat `bookingTime`, but current UI composes it from hour/minute/period fields before validation. | Test bug | Small |

### Admin Patients And Notifications

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Filament\Admin\AdminPatientsPageTest :: admin add patient modal - guardian capture -> it renders guardian phone with blur sync and retains server value across re-render` | `tests/Feature/Filament/Admin/AdminPatientsPageTest.php:278` | Guardian phone Livewire state persists, but rendered custom phone input does not show the server value after render/refresh. | Quick fix | Small |
| `Tests\Feature\Filament\Admin\NotificationDetailModalTest :: Admin notification detail modal -> it renders gmail-style inbox row markup` | `tests/Feature/Filament/Admin/NotificationDetailModalTest.php:134` | Test asserts old inbox CSS hooks/markup (`notif-item__subject`, filter dropdown classes) after notification UI changed. | Test bug | Small |

### Analytics And Exports

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it renders as many inactive patient rows as the flagged count without truncation` | `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php:104` | Component no longer exposes the expected `inactivePatients` array shape, returning null to the test. | Needs decision | Medium |
| `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients with the expected headings and full row count` | `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php:133` | `Analysis` component no longer has public method `exportInactivePatients`; export API/UX moved or was removed. | Needs decision | Medium |
| `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients from live data independent of the widget cache` | `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php:158` | Same stale inactive-patient widget/export contract as the two related analytics failures. | Needs decision | Medium |

### Exercises

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it uploads an image from exercise details for an owned custom exercise` | `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php:64` | Test targets legacy `ExerciseImage` detail-upload flow; current exercise attachments appear to use the document/attachment flow instead. | Test bug | Small |
| `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it rejects non-image files on exercise details upload` | `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php:162` | Same stale detail-image upload contract; no validation error is produced on the legacy property/method path. | Test bug | Small |
| `Tests\Feature\Filament\Physio\ExerciseDetailsImageUploadTest :: it loads signed image urls on the exercise details page` | `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php:206` | Same stale `images` property/`ExerciseImage` expectation after attachment model changes. | Test bug | Small |
| `Tests\Feature\Filament\Physio\ExercisesPageTest :: it allows physio therapists to open exercise details for a valid exercise` | `tests/Feature/Filament/Physio/ExercisesPageTest.php:236` | Test expects old detail-page copy (`Summary`/`Description`) while current page renders revised exercise-detail content. | Test bug | Small |

### Patients

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Filament\Physio\PatientProfilePageTest :: it updates patient info from the profile page` | `tests/Feature/Filament/Physio/PatientProfilePageTest.php:91` | `savePatientInfo` validates/normalizes untouched phone fields from the fixture and now errors on invalid `profileForm.phone`. | Test bug | Small |
| `Tests\Feature\Filament\Physio\PatientProfilePageTest :: Physio PatientProfile - portal identity field locks -> it still allows social field updates without changing shared identity` | `tests/Feature/Filament/Physio/PatientProfilePageTest.php:397` | Same invalid untouched phone fixture leaking into social-field save validation. | Test bug | Small |
| `Tests\Feature\Filament\Physio\PatientsListPageTest :: it matches the stored phone when the therapist types a different formatting` | `tests/Feature/Filament/Physio/PatientsListPageTest.php:360` | Search normalizes entry as a full E.164 phone first, so short partial variants like `30521` now fail `addForm_phone` validation before search. | Needs decision | Medium |
| `Tests\Unit\Domains\PatientPortal\PortalAccessBadgeTest :: Portal access badge -> it shows activation pending when guardian logged in but patient has not` | `tests/Unit/Domains/PatientPortal/PortalAccessBadgeTest.php:41` | Service returns `AwaitingFirstLogin` for enabled/unclaimed patient; test expects guardian-token state to map to `ActivationPending`. | Needs decision | Small |

### Filament Chrome And Navigation

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Filament\Shared\PanelPageSearchTest :: it does not render the brand logo in the topbar chrome` | `tests/Feature/Filament/Shared/PanelPageSearchTest.php:44` | Topbar/sidebar DOM changed enough that the regex region under test no longer captures a stable topbar-only slice. | Test bug | Small |
| `Tests\Unit\Core\Filament\PanelNavigationSearchIndexBuilderTest :: it indexes physio sidebar pages without patient detail routes` | `tests/Unit/Core/Filament/PanelNavigationSearchIndexBuilderTest.php:45` | Search index builder no longer sees expected physio navigation labels under the current Filament/Laralcn shell setup. | Quick fix | Medium |

### Public Pages

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Public\HomepageTest :: it shows only active plans in tier display order` | `tests/Feature/Public/HomepageTest.php:37` | Homepage was redesigned and active-plan section/copy/order assertions are stale against the new markup. | Test bug | Small |
| `Tests\Feature\Public\HomepageTest :: it uses contact us instead of invented pricing for a zero-price plan` | `tests/Feature/Public/HomepageTest.php:81` | Same stale homepage pricing/plan-card copy assertions after redesign. | Test bug | Small |
| `Tests\Feature\Public\HomepageTest :: it omits the complete plans section when no active plans exist` | `tests/Feature/Public/HomepageTest.php:139` | Same stale homepage plan-section/copy assertions after redesign. | Test bug | Small |
| `Tests\Feature\Public\HomepageTest :: it escapes admin-entered plan names and descriptions` | `tests/Feature/Public/HomepageTest.php:153` | Same stale homepage plan rendering path; needs either restored dynamic plan output or updated expectations. | Needs decision | Medium |
| `Tests\Feature\Public\HomepageTest :: it positions TheraLink for therapy practices with transparent physiotherapy-first availability` | `tests/Feature/Public/HomepageTest.php:214` | Same stale homepage content assertions after redesign; current copy partially overlaps but no longer matches full expected positioning. | Test bug | Small |
| `Tests\Feature\Public\PoliciesPageTest :: it renders the policies page with essential privacy and terms content` | `tests/Feature/Public/PoliciesPageTest.php:16` | Policies page content has expanded/reverted from the trimmed legal copy this test expects. | Needs decision | Medium |
| `Tests\Feature\Public\PoliciesPageTest :: it states essential privacy boundaries without unsupported legal assurances` | `tests/Feature/Public/PoliciesPageTest.php:32` | Same legal-copy drift; current page includes sections/placeholders the trimmed-policy tests intentionally excluded. | Needs decision | Medium |
| `Tests\Feature\Public\PoliciesPageTest :: it documents invite-only access and clinical ownership in the terms` | `tests/Feature/Public/PoliciesPageTest.php:41` | Same legal-copy drift around terms language. | Needs decision | Medium |
| `Tests\Feature\Public\PoliciesPageTest :: it exposes the trimmed keyboard-addressable legal document structure` | `tests/Feature/Public/PoliciesPageTest.php:74` | Same legal IA drift; current page includes `cookies`/overview/change sections the trimmed structure test forbids. | Needs decision | Medium |

### Security And CSP

| Test | File:line | Root cause (one line) | Category | Effort |
|---|---|---|---|---|
| `Tests\Feature\Security\CdnResourceIntegrityTest :: it renders Tabler icons-webfont with integrity and crossorigin on the patients page` | `tests/Feature/Security/CdnResourceIntegrityTest.php:99` | Patients page no longer renders/pushes the Tabler webfont stylesheet expected by the security regression test. | Quick fix | Small |
| `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it marks one-time Filament SPA layout inline scripts with data-navigate-once on admin panel` | `tests/Feature/Security/CspAndAssetUrlFixesTest.php:145` | Sidebar `collapsedGroups` script exists in vendor override, but is absent from rendered admin dashboard HTML. | Quick fix | Small |
| `Tests\Feature\Security\CspAndAssetUrlFixesTest :: it marks one-time Filament SPA layout inline scripts with data-navigate-once on physio panel` | `tests/Feature/Security/CspAndAssetUrlFixesTest.php:163` | Same missing rendered sidebar `collapsedGroups` script on physio dashboard. | Quick fix | Small |
| `Tests\Feature\Security\UserRoleMassAssignmentTest :: it still creates therapist accounts with therapist role via CreateTherapistAction` | `tests/Feature/Security/UserRoleMassAssignmentTest.php:81` | Test fixture generates invalid Lebanese phone (`+9617` plus 6 digits, only 7 local digits). | Test bug | Small |

## Cross-cutting Root Causes

1. **Seeded singleton data colliding with tests** resolves 3 failures:
   `ProcessAddonExpiryCommandTest` x2 and `UpdateAddonCatalogActionTest`. Use the existing seeded `ai` row or `updateOrCreate()` instead of `create()`.

2. **Public-page redesign/content drift** accounts for at least 9 failures:
   all 5 homepage tests and all 4 policies tests. Homepage plan-rendering may need a product call before updating assertions because one test specifically covers escaping admin-entered plan content.

3. **Exercise attachment model/API drift** resolves 4 failures:
   the 3 `ExerciseDetailsImageUploadTest` failures plus the stale exercise detail copy assertion in `ExercisesPageTest`.

4. **Patient phone validation tightening** resolves 4 failures:
   two `PatientProfilePageTest` failures, `PatientsListPageTest` partial-phone search, and `UserRoleMassAssignmentTest`. Three are likely fixture/assertion updates; partial-phone search needs a product decision.

5. **Filament/Laralcn shell rendering drift** resolves 4 failures:
   panel search index, topbar logo DOM slicing, and two CSP `collapsedGroups` checks all depend on the current shell/sidebar render path.

6. **Inactive-patient analytics/export contract drift** resolves 3 failures:
   the component property and export method expected by tests no longer exist in the same shape.

## Recommended Phase 2 Batch Order

1. **Quick app fixes with low design risk**
   - Contact PII-safe failure logging and validation accessibility markup.
   - Admin guardian phone custom input value hydration.
   - Tabler webfont integrity render on patients page.
   - Filament `collapsedGroups` script render path on both panels.
   - Panel navigation search index if the current shell should still expose these labels.

2. **Pure test-fixture/test-drift cleanup**
   - Addon singleton fixture collisions.
   - Subscription plan DTO `extraDays` named arg.
   - PatientProfile booking time legacy field.
   - Notification inbox markup assertion.
   - Exercise attachment/detail-page stale tests.
   - PatientProfile invalid phone fixtures and role mass-assignment phone fixture.
   - Topbar logo regex/DOM-region assertion.
   - Homepage stale content assertions that do not require product confirmation.

3. **Najdi decisions before implementation**
   - AI widget locked users: should the widget shell not mount at all, or is hidden `visible=false` acceptable?
   - Inactive-patient analytics/export: restore `inactivePatients`/`exportInactivePatients` contract, or update tests to the new UX/API?
   - Patients search: should therapists be allowed to search by partial phone digits, or require full valid phone input?
   - Portal badge: should guardian-linked unclaimed patients show `ActivationPending` or `AwaitingFirstLogin`?
   - Homepage plans: should the redesigned homepage still render active admin-managed plans publicly and prove escaping?
   - Policies page: keep expanded legal/cookie/proposed sections, or return to the trimmed legal document from the tests?

4. **Known limitations excluded from fix target**
   - None of the current 36 failures clearly map to the documented Phase 2 known limitations such as Clinical Notes/Assessments UI, Financial Analytics, or Whish payment integration. Do not classify any current row as "leave forever" without a specific Najdi decision.

## Stop Point

No fixes were made. Wait for Najdi approval on the batch plan before Phase 2 implementation.
