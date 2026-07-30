# Batch 2 Fixture Cleanup Recon

Date: 2026-07-28

Source: `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-28.md`

## Scope

Phase 1 read-only recon for the 19 Batch 2 test-side failures. No test or app behavior files were edited in this phase.

I ran the Batch 2 target set once for evidence:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app sh -lc 'COLUMNS=240 php artisan test --compact --colors=never --log-junit=/tmp/task-batch2-recon-targeted.xml tests/Feature/Addons/ProcessAddonExpiryCommandTest.php tests/Unit/Domains/Addons/UpdateAddonCatalogActionTest.php tests/Feature/Domains/Batch3ValidationFixesTest.php tests/Feature/Domains/Batch4ValidationFixesTest.php tests/Feature/Filament/Admin/NotificationDetailModalTest.php tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php tests/Feature/Filament/Physio/ExercisesPageTest.php tests/Feature/Filament/Physio/PatientProfilePageTest.php tests/Feature/Security/UserRoleMassAssignmentTest.php tests/Feature/Filament/Shared/PanelPageSearchTest.php tests/Unit/Core/Filament/PanelNavigationSearchIndexBuilderTest.php tests/Feature/Public/HomepageTest.php'
```

Result: `101 passed, 1 skipped, 20 failed, 398 assertions`.

The extra failure is the explicitly excluded homepage escaping test, so it should stay out of Batch 2.

## Findings

| Failure cluster | Tests | Recon result | Recommended Phase 2 test-side fix | Blast radius |
|---|---|---|---|---|
| Addon singleton fixture collisions | `ProcessAddonExpiryCommandTest` x2, `UpdateAddonCatalogActionTest` x1 | Confirmed. All three tests insert `addon_key=ai`; DB already has the canonical seeded `ai` row, so inserts fail on `addon_catalog_addon_key_unique`. | Fetch the seeded `ai` catalog row or use `updateOrCreate(['addon_key' => 'ai'], ...)` in these tests. | Low. Keep changes local to the three tests. |
| Subscription plan DTO renamed arg | `Batch3ValidationFixesTest` line 323 | Confirmed. Test passes removed named arg `extraDays`; `CreateSubscriptionPlanDTO` now accepts `durationDays`, while `fromArray()` still maps legacy `extra_days`. | Prefer `CreateSubscriptionPlanDTO::fromArray([... 'extra_days' => 30])` if the test intent is legacy input mapping; otherwise pass `durationDays: 30`. | Low. One test only. |
| Appointment booking legacy field | `Batch4ValidationFixesTest` line 311 | Confirmed stale field path, but with nuance. `saveBooking()` now calls `syncBookingTimeFromFields()` before validation, so direct `bookingTime='abc'` is overwritten from hour/minute/period fields and no error is produced. Invalid hour/minute values are also normalized before validation. Invalid period still validates on `bookingTimePeriod`. | Update the test to target current field validation, likely by setting `bookingTimePeriod` to an invalid value and asserting `bookingTimePeriod`, or retire the malformed legacy `bookingTime` assertion. Do not change app behavior under this batch. | Low. One test, but expected error key changes from `bookingTime` to current field key. |
| Notification inbox markup assertion | `NotificationDetailModalTest` line 134 | Confirmed stale assertions. Current row still preserves gmail-style behavior via `.notif-item`, `.notif-item__subject`, `.notif-item__preview`, and `openNotificationDetail(...)`. Old filter classes `notif-filters-dropdowns`, `notif-filter-select`, and `notif-filter-tabs` are stale; current filters are `.notif-toolbar` and `.notif-period-pills` pill groups. | Keep assertions for row subject/preview/open-detail behavior. Replace old filter dropdown/tab assertions with current toolbar/pill classes and relevant accessible labels such as `Notification filters`, `Type`, and `Period`. | Low. One test only. |
| Exercise attachment/detail-page drift | `ExerciseDetailsImageUploadTest` x3, `ExercisesPageTest` x1 | Confirmed. Tests target legacy `ExerciseImage`, `uploadImage`, `uploadExerciseImage`, `images`, and old detail copy `Summary`. Current page uses unified `ExerciseDocument` attachments and `uploadDocument` / `uploadExerciseDocument`; gallery copy says `Attachments`, `Upload attachment`, and `Exercise overview`. | Rewrite upload test to set `uploadDocument`, call `uploadExerciseDocument`, assert an `ExerciseDocument` row with `file_path`, `category=image`, `uploaded_by`, and R2 existence. Rewrite non-image validation to assert `uploadDocument` errors and no `ExerciseDocument`. Rewrite signed URL test to create `ExerciseDocument`, put file in R2, assert `documents` array and `Attachments` copy. Rewrite detail page copy test to assert `Exercise overview` and `Description`, not `Summary`. | Medium. Four tests, shared helper may be useful, but keep it inside the exercise test file unless repeated elsewhere. |
| Patient phone validation fixture drift | `PatientProfilePageTest` x2, `UserRoleMassAssignmentTest` x1 | Confirmed. `makePatient()` currently generates `+961` plus 7 digits; profile saves fail on existing `profileForm.phone`. `UserRoleMassAssignmentTest` generates `+9617` plus 6 digits, also only 7 local digits. App expects Lebanese E.164 numbers to have exactly 8 digits after `+961`. | In `PatientProfilePageTest`, override the patient user phone in these tests with valid examples such as `+96171110088` before saving, or update the shared `makePatient()` helper to generate 8 local digits if approved. In `UserRoleMassAssignmentTest`, generate `+9617` plus 7 digits. | Medium if changing `makePatient()` globally because many tests use it. Lowest blast radius is local overrides in the two failing PatientProfile tests plus local phone fixture fix in security test. |
| Topbar logo DOM-region assertion | `PanelPageSearchTest` line 44 | Confirmed stale DOM target. Admin/physio now use the custom LaralCN shell; the old Filament sidebar logo class `fi-sidebar-header-logo-ctn` is no longer present. Current sidebar brand uses `laralcn-sidebar-brand-logo`; current topbar/header region is `admin-laralcn-shell__header`. | Slice the current `admin-laralcn-shell__header` region and assert it does not contain `laralcn-sidebar-brand-logo` or `fi-logo`; separately assert the sidebar brand exists outside the header via `laralcn-sidebar-brand-logo`. | Low. One test only. |
| Navigation search index labels | `PanelNavigationSearchIndexBuilderTest` line 45 | Fixture/runtime setup drift, not an app bug. Direct invocation after `Filament::setCurrentPanel()` returns an empty index, even with a therapist profile, because the Filament serving lifecycle has not populated navigation. Actual HTTP render of `/physio-dashboard` with a therapist profile produced a populated `panelPageSearch` payload containing `Dashboard`, `Appointments`, `Income Statement`, `Notifications`, and no patient detail routes. | Update the unit test setup to simulate the Filament serving lifecycle, or convert this assertion to an HTTP-rendered payload test that extracts the `panelPageSearch` JSON. Also create a therapist profile in the fixture for parity with real physio access. | Medium. Prefer HTTP payload test if lifecycle simulation is brittle. |
| Homepage active plan filtering and order | `HomepageTest` line 37 | Confirmed stale copy. Dynamic plan cards still render through `partials.public-subscription-plans`, active-only payload, paid tiers sorted by price then zero-price last. Section heading is now `A plan for the size of your practice.`, not `Plans designed around the way your practice works.` | Assert current heading and the same `Alpha`, `Zulu`, `Conversation` order; continue asserting inactive plan absence. | Low. One test. |
| Homepage zero-price copy | `HomepageTest` line 81 | Confirmed stale copy. Zero-price plan now renders `Contact us`, `Capacity and storage tailored to your clinic.`, and shared feature bullets. Old copy `Custom-built for clinics`, separate patient/storage tailored lines are gone. | Assert `Conversation Plan`, `Contact us`, `Capacity and storage tailored to your clinic.`, and no `$0`; drop stale separate tailored-copy assertions. | Low. One test. |
| Homepage no active plans copy | `HomepageTest` line 139 | Confirmed stale hero copy. No active plan section still omits `id="plans"`, but fallback hero copy is now `Run your practice. Keep care connected.` and `TheraLink brings appointments...`, not `Bring your therapy practice workflow into one clear space.` | Keep `assertDontSee('id="plans"', false)` and update the positive public-page copy assertion to current hero/support copy. | Low. One test. |
| Homepage positioning copy | `HomepageTest` line 214 | Confirmed stale copy. Current hero still includes `For modern therapy practices` and `Launching first with physiotherapy, with more therapy disciplines to follow.` The longer platform expansion sentence is gone. | Assert current positioning copy and keep negative CTA/product assertions (`Start free trial`, `Register`, `Create account`, `Buy now`). | Low. One test. |

## Exercise Attachment Flow Map

Current physio exercise detail upload flow:

1. Page: `App\Filament\Physio\Pages\ExerciseDetails`.
2. View: `resources/views/filament/physio/pages/exercise-details.blade.php`.
3. Gallery partial: `resources/views/filament/physio/pages/partials/exercise-details-gallery.blade.php`.
4. Upload fields:
   - `uploadDocument`
   - `uploadCategory`, default `image`
5. Primary method: `uploadExerciseDocument()`.
6. Compatibility bridge: `uploadExerciseImage()` copies `uploadImage` to `uploadDocument`, sets category `image`, and then calls `uploadExerciseDocument()`.
7. Validation:
   - Livewire page rule: `uploadDocument` required file, mimes `pdf,jpg,jpeg,png,webp`, max `25600`.
   - Domain action also calls `DocumentUploadValidator::validate($data->file)`.
8. Authorization:
   - Authenticated user must be a physio therapist.
   - Therapist can manage attachments only for their own custom exercises; default library exercises are not therapist-editable.
9. Persistence:
   - `UploadExerciseDocumentFileAction` creates `ExerciseDocument`, not `ExerciseImage`.
   - Stored columns include `file_path`, `file_name`, `file_type`, `file_size`, `formatted_file_size`, `file_hash`, `category`, and `uploaded_by`.
   - Storage uses `PatientDocumentStorage::disk()` with private objects.
10. UI state:
   - `refreshDocuments()` maps `ExerciseDocument` rows through `IExerciseDocumentService::temporaryUrl()`.
   - Page public state is `documents`, not `images`.
   - Image documents render as `<img>`; non-image documents render as document cards.
   - Copy uses `Attachments`, `Images, PDFs, and supporting documents (up to 5).`, and `Upload attachment`.

## Navigation Search Finding

This should remain in Batch 2 as fixture/runtime drift, not an application fix.

Evidence:

- Direct test-style invocation returned an empty label list, both with and without a therapist profile.
- An actual HTTP render of `/physio-dashboard` with an active therapist and profile returned a populated `panelPageSearch` payload containing:
  - `Analytics`
  - `Appointments`
  - `Billing & Usage`
  - `Dashboard`
  - `Exercises`
  - `Income Statement`
  - `Notifications`
  - `Patients`
  - `Settings`
  - `Subscription`
  - `Templates`
- The payload did not include patient detail/profile placeholder routes.

Recommended Phase 2 direction: make the test exercise the rendered page payload or explicitly bootstrap the Filament serving lifecycle before calling `PanelNavigationSearchIndexBuilder::build()`.

## Exclusions

Leave this failure untouched in Batch 2:

- `Tests\Feature\Public\HomepageTest :: it escapes admin-entered plan names and descriptions`

Reason: the Batch 2 brief explicitly assigns this to a later product decision about whether homepage plans should still render admin-managed dynamic descriptions.

## Phase 2 Target Count

If approved and implemented as test-side cleanup only, Batch 2 should remove 19 failures from the current 30-failure baseline, leaving 11 expected baseline failures before later batches.

Stop point: wait for Najdi approval before editing tests.
