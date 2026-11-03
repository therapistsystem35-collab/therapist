# Leftovers — dead code and files to delete

**Date:** 2026-11-03 (branch `work/from-play`, after `a1032d92 Remove Filament and Livewire`)
**How this was found:** a full scan of every tracked file:
- Blade views: a reachability walk starting from every `view()`, `Pdf::loadView`, `Route::view`, and `@include` / `<x-…>` in live code. A view counts as dead only when nothing live reaches it.
- React: an import graph from `main.tsx` and the 6 style entries. A file counts as dead when no entry reaches it.
- PHP classes: the class name appears nowhere in `app/ routes/ config/ bootstrap/ database/ resources/` except its own file.
- `public/` assets: the path or file name appears nowhere in the source, or only in dead views or in `// port of …` comments.
- Routes: `php artisan route:list --json`, checked against the URLs React calls and the route names PHP uses.
- Packages: imports and `use` statements.

**How to use it:** work through the sections in order. Each one has a checklist and a copy-paste block. After each section, run the standard check (`npx tsc --noEmit && npm run build && php artisan test --compact`) and commit that section alone.

**Status:** sections 1–8 and 10 are done. Still open: the history purge and token rotation in section 0, section 9, and the few items marked **kept** (two Blog policies, `AdminAnalyticsDailySnapshot`, three artisan commands).

Confidence tags:
- **sure**: nothing references it.
- **check**: probably dead, but look once before you delete it. For example, it may be a one-off command, or something only tests use.

---

## 0. Do this first: production data in git (security)

| ✓ | What | Why |
|---|---|---|
| partly | `theralink-prod-20260926-184725.sql` (1.4 MB) | A **production database dump** committed in `afb21588 soem docs`. It holds patient data (PHI) and activation token hashes. |
| partly | `theralink-prod-20260926-185045.json` (2 MB) | Same data as JSON. |
| partly | `.env.vps-notes` (local, git-ignored) | It holds a GitHub PAT in plain text, and its own comment says "rotate if leaked". **Rotate the token** and delete the file. |

**State:** the dumps are out of the working tree, `theralink-prod-*` is in `.gitignore`, and `work/from-play` history was rewritten without them. `.env.vps-notes` is deleted. **Still open:**
- `afb21588` is still on GitHub (`origin/main`, `origin/dev`, `origin/play`, `origin/feat/react-frontend`, `origin/fix/ci-appointment-clock-zone`, `origin/booking-appointment`, `origin/whatsapp-meta`), on the local branches `dev`, `play`, `feat/react-frontend`, `fix/ci-appointment-clock-zone`, `merge/play-into-dev`, `chore/php-8427-docker-pull`, and in `refs/stash`. Purge every branch, force-push, and have everyone re-clone.
- Confirm the GitHub PAT was rotated.

```bash
git rm --cached theralink-prod-20260926-184725.sql theralink-prod-20260926-185045.json
mv theralink-prod-2026* ~/secure-backups/   # or delete them
echo 'theralink-prod-*' >> .gitignore
rm .env.vps-notes
```

`git rm` is not enough on its own: the files stay in history. If this repo was ever pushed, purge them with `git filter-repo --path theralink-prod-20260926-184725.sql --path theralink-prod-20260926-185045.json --invert-paths`, then force-push. Everyone who has a clone must re-clone.

---

## 1. Broken code: delete or fix, do not leave it

The Filament removal deleted these views, but the code that renders them is still wired to live routes. Calling any of these throws `View [...] not found`.

| ✓ | What | State | Action |
|---|---|---|---|
| [x] | `app/Domains/Appointments/Actions/ExportAppointmentsDayPdfAction.php` | Renders `filament.physio.appointments.day-print`, which no longer exists | Delete |
| [x] | `app/Domains/Appointments/Actions/ExportAppointmentsWeekPdfAction.php` | `…week-print` is gone | Delete |
| [x] | `app/Domains/Appointments/Actions/ExportAppointmentsMonthPdfAction.php` | `…month-print` is gone | Delete |
| [x] | Routes `physio-dashboard/exports/appointments/{day,week,month}` (`routes/panels.php:83-85`) | React never calls them | Delete |
| [x] | `PhysioExportController@appointmentsDay/Week/Month`, the `AppointmentsDayPdf/WeekPdf/MonthPdf` cases in `PhysioExportType`, the 3 branches and constructor params in `GeneratePhysioExportAction` | Only feed the above | Delete |
| [x] | `public/css/site/appointments-day-print.css`, `appointments-week-print.css` | CSS for the deleted print views | Delete |
| [x] | `app/Domains/Templates/Support/TemplateFillLayoutResolver.php` + `tests/Unit/Domains/Templates/Support/TemplateFillLayoutResolverTest.php` | Points at `filament.physio.templates.partials.rom-strength-fill-layout`, which is gone. Nothing calls it. | Delete |

Also update `tests/Feature/Domains/Appointments/AppointmentClockEngineTest.php` and `tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php`. Both name these classes.

---

## 2. Dead Blade views (67 files + 37 laralcn = 104)

Nothing live renders these. React replaced every one of them.

### 2.1 Whole folders: sure

| ✓ | Path | Replaced by |
|---|---|---|
| [x] | `resources/views/components/laralcn/` (37 files) | React shells (`shells/*`) |
| [x] | `resources/views/auth/` (10 files: login, activate, activate-consumed, activate-expired, confirm-password, forgot-password, reset-password, two-factor-challenge, verify-email, verify-reset-otp) | `spa-auth` + `pages/auth/*`. Fortify points at `SpaController` now. |
| [x] | `resources/views/components/ui/` (all 24 files) | `components/ui/*` |
| [x] | `resources/views/components/loading/` (8 files) | `components/loading/*` |
| [x] | `resources/views/components/admin/` (analytics-card, analytics-heatmap) | `pages/admin/Analytics.tsx` |
| [x] | `resources/views/components/physio/` (export-form, icon, push-pin) | React pages |
| [x] | `resources/views/login/login.css` | A stray CSS file inside the views folder |

### 2.2 Single files: sure

Done (`ab227b85`, together with 2.1).

```
resources/views/welcome.blade.php
resources/views/appointment-links/show.blade.php          # AppointmentLinkController renders SpaController::appointmentLink()
resources/views/public/exercise-share.blade.php           # ExerciseShareController renders the SPA
resources/views/components/admin-masked-password-field.blade.php
resources/views/components/appointment-reminder-preview.blade.php
resources/views/components/chart-js-script.blade.php
resources/views/components/confirm-modal.blade.php
resources/views/components/devices-revoke-confirm-modal.blade.php
resources/views/components/flag-searchable-select.blade.php
resources/views/components/form-field-error.blade.php
resources/views/components/form-modal.blade.php
resources/views/components/layouts/app.blade.php
resources/views/components/modal-draft-restored.blade.php
resources/views/components/nationality-select.blade.php
resources/views/components/phone-country-input.blade.php
resources/views/components/practice-timezone-input.blade.php
resources/views/components/settings-password-confirm-modal.blade.php
resources/views/components/settings-save-confirm-modal.blade.php
resources/views/components/survey-js-assets.blade.php
resources/views/components/therapist-active-toggle.blade.php
resources/views/components/timezone-searchable-select.blade.php
```

### 2.3 Tests that only test these dead views

| ✓ | Test | What it tests |
|---|---|---|
| [x] | `tests/Feature/Components/PhoneCountryInputSyncTest.php` | `<x-phone-country-input>`, which is Livewire-era |
| [x] | `tests/Unit/Views/SystemActivityPresentationTest.php` | `<x-ui.system-activity-event>` |
| [x] | `tests/Feature/Components/FlagCdnAndNationalitySelectTest.php` | Only the Blade-component part. Keep the CSP `flagcdn` assertions and move them into a CSP test. |
| [x] | `tests/Unit/Architecture/EmptyStateComponentGuardTest.php` | Guards `components/ui/empty-state.blade.php` |
| [x] | `tests/Unit/Architecture/InlineStylesGuardTest.php` | Remove `welcome.blade.php` and the deleted components from its lists |

Done. The CSP `img_src` check moved into `tests/Feature/Security/ContentSecurityPolicyTest.php`. The checks for code that is still live (the `<x-phone-country-input-static>` render, the static script's E164 sync, and the flag-image fallback in `public/js/shared/flag-searchable-select.js`, used by the contact and waiting-list pages) moved into `tests/Feature/Components/PhoneCountryInputStaticTest.php`.

```bash
git rm -r resources/views/components/laralcn resources/views/auth resources/views/login \
  resources/views/components/ui resources/views/components/loading \
  resources/views/components/admin resources/views/components/physio
git rm resources/views/welcome.blade.php resources/views/appointment-links/show.blade.php \
  resources/views/public/exercise-share.blade.php \
  resources/views/components/{admin-masked-password-field,appointment-reminder-preview,chart-js-script,confirm-modal,devices-revoke-confirm-modal,flag-searchable-select,form-field-error,form-modal,modal-draft-restored,nationality-select,phone-country-input,practice-timezone-input,settings-password-confirm-modal,settings-save-confirm-modal,survey-js-assets,therapist-active-toggle,timezone-searchable-select}.blade.php \
  resources/views/components/layouts/app.blade.php
git rm tests/Feature/Components/PhoneCountryInputSyncTest.php tests/Unit/Views/SystemActivityPresentationTest.php \
  tests/Unit/Architecture/EmptyStateComponentGuardTest.php
```

> `appointment-reminder-preview` is listed in plan 8 (Phase 8.2) as "becomes a kit component". It is already unused, so delete it now. Plan 8 can build the React version from scratch.

---

## 3. Dead `public/` assets

### 3.1 `public/js/`: old Alpine/Filament scripts (sure)

Everything below is either referenced by nothing, or referenced only by a dead view (section 2) or a `/* React port of … */` comment.

| ✓ | Path | Note |
|---|---|---|
| [x] | `public/js/filament/` **except** `public/` (`about-connection-map.js`, `contact.js`, `public-nav.js`) and `web-vitals-rum.js` | 47 files: Filament vendor bundles (forms, tables, schemas, widgets, notifications, actions, support), panel scripts (`filament/filament/*`, `admin/*`, `Therapist/*`, `physio/*`, `shared/*`), `form-modal-validation.js`, `loading-actions.js`, `physio-ui-prefs.js`, `public/home-connected.js`, `home-interactions.js`, `policies.js` |
| [x] | `public/js/awcodes/` | Curator plugin for Filament |
| [x] | `public/js/auth-submit.js` | Only used by the dead `auth/*` views |
| [x] | `public/js/login.js` | Only used by the dead `auth/login`. `LoginPage.tsx` mentions it in a comment only. |
| [x] | `public/js/shared/geolocate.js`, `public/js/shared/name-capitalize.js` | 0 references |
| [x] | `public/js/vendor/` (chart.js 4.4.1 + survey-js 3.0.2, about 3 MB) | React imports `chart.js` and `survey-core` from npm. Only dead views and one unused line in `csp-bootstrap` point here. |

**Keep:** `public/js/filament/public/{about-connection-map,contact,public-nav}.js`, `public/js/filament/web-vitals-rum.js`, `public/js/blog.js`, `public/js/public-home.js`, `public/js/shared/flag-searchable-select.js`. The marketing, blog, and booking Blade pages still use them (they go in plan 8).

### 3.2 `public/css/` (sure)

| ✓ | Path |
|---|---|
| [x] | `public/css/site/surveyjs-physio.css` (only the dead `survey-js-assets` uses it; React has `components/survey/surveyjs-physio.css`) |
| [x] | `public/css/site/appointments-day-print.css`, `appointments-week-print.css` (section 1) |

**Keep:** `public/css/site/manrope.css`. `public/css/errors.css` imports it for the error pages.

### 3.3 `public/fonts/` and `public/Images/` (sure)

| ✓ | Path | Note |
|---|---|---|
| [x] | `public/fonts/filament/` (21 files) | Filament's Inter webfont |
| [x] | `public/fonts/literata/` | 0 refs |
| [x] | `public/Images/black%20icon.png`, `public/Images/white%20icon.png` | URL-encoded duplicates of `black icon.png` / `white icon.png` |
| [x] | `public/Images/black-logo.png`, `icon-png-preview.png`, `icon-svg-preview.png`, `icon.svg`, `start-today-fill.svg` | 0 refs |

**Keep:** `public/Images/spin-images/*`. `public/home.blade.php` loads them by a dynamic name (`'spin-images/'.$feature['image']`).

```bash
cd public/js/filament && git rm -r Therapist actions admin filament forms notifications physio schemas shared support tables widgets \
  form-modal-validation.js loading-actions.js physio-ui-prefs.js public/home-connected.js public/home-interactions.js public/policies.js && cd -
git rm -r public/js/awcodes public/js/vendor public/fonts/filament public/fonts/literata
git rm public/js/auth-submit.js public/js/login.js public/js/shared/geolocate.js public/js/shared/name-capitalize.js
git rm public/css/site/surveyjs-physio.css public/css/site/appointments-{day,week}-print.css
git rm "public/Images/black%20icon.png" "public/Images/white%20icon.png" public/Images/{black-logo.png,icon-png-preview.png,icon-svg-preview.png,icon.svg,start-today-fill.svg}
```

Then (all done):
- [x] delete `config/vendor-assets.php`
- [x] remove the `chartJs:` line from `resources/views/components/csp-bootstrap.blade.php` (React never reads it)
- [x] update `tests/Unit/Architecture/DeadVendorAssetGuardTest.php`

---

## 4. Old Vite entries and `resources/js` outside the SPA (sure)

| ✓ | Path | Why |
|---|---|---|
| [x] | `resources/js/filament/appointments-calendar.js` | A Vite entry that no view loads. React has `components/calendar/Calendar.tsx`. |
| [x] | `resources/js/filament/filament-realtime.js` | A Vite entry that no view loads. React has `lib/realtime/*`. `CspAndAssetUrlFixesTest` already asserts it is **not** on the page. |
| [x] | `resources/js/filament/physio/template-survey-preview.js` | Only used by the dead `survey-js-assets` component |
| [x] | Those 3 lines in `vite.config.js` `input` | |
| [x] | `resources/css/public-exercise-share.css` and its `vite.config.js` line | See the note below |

**Keep for now:** `resources/js/booking-public.js`, `resources/css/booking-public.css`, `resources/css/public-exercise-share.css`. `booking/layout.blade.php` and the booking tests still use them. They go in plan 8, Phase 3.

> Is `resources/css/public-exercise-share.css` still loaded? Only the deleted `public/exercise-share.blade.php` used it. Once that view is gone, remove the CSS file and its `vite.config.js` line too. **sure**

```bash
git rm -r resources/js/filament resources/css/public-exercise-share.css
# then remove the 4 matching lines from vite.config.js input[]
```

---

## 5. Dead React files and exports

### 5.1 Files no entry reaches (sure)

| ✓ | File | Note |
|---|---|---|
| [x] | `resources/js/spa/components/form/Form.tsx` | The only user of `react-hook-form` |
| [x] | `resources/js/spa/components/survey/SurveyCreator.tsx` | 11-line stub, never imported |
| [x] | `resources/js/spa/components/ui/AnimatedCover.tsx` | Never imported |
| [x] | `resources/js/spa/lib/i18n/index.ts` | Never imported (`isRtl`, `Locale`) |
| [x] | `resources/js/spa/lib/styles/usePageStyles.ts` | Never imported. It was the old per-page CSS loader. |
| [x] | `resources/js/spa/lib/uiPrefs/uiPrefs.ts` | Never imported. Only its sibling `firstLetterCapitalize.ts` is used. |
| [x] | 7 × `.gitkeep` in `pages/{admin,auth,booking,patient,physio,physio/patients,public}/` | The folders have files now |

### 5.2 Exports nothing uses (sure, remove the function)

| ✓ | Symbol | File |
|---|---|---|
| [x] | `panelHref` | `lib/navigation/PanelLink.tsx` |
| [x] | `joinOnline` | `lib/realtime/echo.ts` |
| [x] | `SETTINGS_ICONS` | `pages/physio/settings/types.ts` |

(Exported `…Props` types nothing imports are fine. Leave them.)

### 5.3 Stale "port of" comments

About 15 TSX files start with `/* React port of resources/views/… + public/js/filament/… */`. Once sections 2–4 are done, those paths no longer exist. Shorten the comments to say what the component does. Find them with:

```bash
grep -rn "port of\|public/js/filament\|resources/js/filament\|\.blade\.php" resources/js/spa | grep -v node_modules
```

Done. 6 matches remain, and each one names a file that still exists (`spa.blade.php`, the theme-bootstrap partials, `logo-loader.blade.php`, `web-vitals-rum.js`, `flag-searchable-select.js`), so they are accurate.

```bash
git rm resources/js/spa/components/form/Form.tsx resources/js/spa/components/survey/SurveyCreator.tsx \
  resources/js/spa/components/ui/AnimatedCover.tsx resources/js/spa/lib/i18n/index.ts \
  resources/js/spa/lib/styles/usePageStyles.ts resources/js/spa/lib/uiPrefs/uiPrefs.ts
git rm resources/js/spa/pages/{admin,auth,booking,patient,physio,physio/patients,public}/.gitkeep
```

---

## 6. Dead PHP classes

### 6.1 Referenced nowhere, not even in tests (sure)

```
app/Console/Support/ExpiryQaAccountProvisioner.php
app/Core/AgenticAi/Requests/StoreCaseAgentBriefLimitRules.php
app/Core/Export/ExportResponse.php
app/Core/Support/Traits/AuthorizesPhysioPatientAccess.php
app/Core/Support/Traits/DecryptsRouteIds.php
app/Domains/Appointments/Exceptions/AppointmentNotEditableException.php
app/Domains/Blog/Actions/DeleteBlogImageAction.php
app/Domains/Blog/Actions/UploadBlogImageAction.php
app/Domains/Blog/Policies/BlogCategoryPolicy.php          # never registered in AppServiceProvider
app/Domains/Blog/Policies/BlogPostPolicy.php              # never registered
app/Domains/Blog/Services/BlogTranslationService.php
app/Domains/Contact/Actions/SendContactSubmissionAction.php
app/Domains/Exercises/Actions/AssertExerciseAssignableAction.php
app/Domains/Finance/Exceptions/SystemCategoryNotFoundException.php
app/Domains/Patients/Models/MonthlyNeglectedCasesReportDelivery.php   # check: the table may still be used by raw queries
app/Domains/Subscriptions/Addons/Actions/CancelTherapistAddonAction.php
app/Domains/Subscriptions/Addons/Actions/MarkAddonPaymentPaidAction.php
app/Domains/Subscriptions/Addons/Actions/PurchaseTherapistAddonAction.php
app/Domains/Therapists/Actions/CreateTherapistLocationAction.php
app/Domains/Therapists/Actions/DeleteTherapistLocationAction.php
app/Domains/Therapists/Actions/SetDefaultTherapistLocationAction.php
app/Domains/Therapists/Actions/UpdateTherapistLocationAction.php
app/Domains/Therapists/Devices/Support/IpAddressMasker.php
app/Domains/Therapists/Interface/Repositories/ITherapistLocationRepository.php
app/Http/Middleware/RejectContactHoneypot.php
```

Done, except `BlogCategoryPolicy` and `BlogPostPolicy`. They are **kept** and still unregistered. Every sensitive model needs a registered policy, so register them with `Gate::policy()` rather than deleting them.

### 6.2 Only their own tests use them (check)

Production code never calls these. Delete the class **and** its test. The exception is when the class is a feature you meant to wire up and never did. Then wire it instead.

| ✓ | Class | Its test |
|---|---|---|
| [x] | `Core/AgenticAi/Actions/CompareCaseAgentBriefAction` | `tests/Unit/Core/AgenticAi/CompareCaseAgentBriefActionTest.php` |
| [x] | `Core/Audit/Services/ActivityDescriptionResolver` | used inside `PatientAppointmentRemindersTest` |
| [x] | `Core/Logging/FilterApplyDebugLogger` (+ `filter_debug_logging` in `config/app.php`, `FILTER_DEBUG_LOGGING` env) | `FilterApplyDebugLoggerTest`. It was built for "Filament list screens". |
| kept | `Domains/Analytics/Admin/Models/AdminAnalyticsDailySnapshot` | `AdminAnalyticsSnapshotTest` (**check**: the capture command may write the table without the model) |
| [x] | `Domains/Automation/Support/PortalPasswordGenerator` | `ActivationScaffoldingTest` |
| [x] | `Domains/Booking/Actions/CreateBlockAndRejectRequestsAction` | `BookingRequestsSheetTest` |
| [x] | `Domains/Booking/Actions/ResetStrikesAction` | `StrikesTest` |
| [x] | `Domains/Booking/Services/BookingLinkStatsService` | only the architecture allowlist |
| [x] | `Domains/Booking/Services/BookingPageStatusService` | `BookingPageStatusTest` |
| [x] | `Domains/Finance/Support/TransactionsTableDateRangeResolver` | `IncomeStatementPeriodResolverTest` |
| [x] | `Domains/Injuries/Actions/CloseCaseAction` | `CloseCaseActionTest`, `CaseClosedReportEmailTest`. **check**: does the React close (`PhysioCaseDetailController@close`) still send the case-closed email? |
| [x] | `Domains/Injuries/Services/PhysioSessionOwnershipContext` | `PhysioSessionOwnershipContextTest` |
| [x] | `Domains/Injuries/Support/PhysiotherapyCaseCauses`, `PhysiotherapyCaseTitles`, `PhysiotherapyInjuryTypes` (+ `database/data/case-causes.json`, `physiotherapy_case_titles.json`, `physiotherapy_injury_types.json` if nothing else reads them) | one test each |
| [x] | `Domains/Patients/Requests/PatientSleepPatternRules` | `PatientMedicalHistoryRulesTest` |
| [x] | `Domains/Patients/Support/SectionPaginationHelper` | `SectionPaginationHelperTest` |
| [x] | `Domains/Subscriptions/Addons/Services/AddonAccessService` | `AddonAccessServiceTest` |
| [x] | `Domains/Templates/Services/TemplateResponseService` | `TemplateResponseServiceTest` |
| [x] | `Domains/Therapists/Actions/CheckTherapistDeletableAction` | `CheckTherapistDeletableActionTest` |
| [x] | `Domains/Appointments/Actions/ResolveAppointmentPatientSelectionAction` | its own test + allowlist |

After this section, remove the deleted names from `tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php`.

### 6.3 Legacy JSON endpoints React never calls (sure)

| ✓ | What |
|---|---|
| [x] | The `physio-api/*` and `admin-api/*` route groups (`routes/web.php:164-192`, 4 routes) |
| [x] | `app/Http/Controllers/Exercises/ExerciseLibraryJsonController.php`, `ExerciseSessionUsageJsonController.php`, and the `exercises-api` rate limiter. The `ExerciseApiPanel` enum stays: the React exercise controllers and Actions use it. `ExerciseRateLimitTest` now covers the `api` throttle on `/api/{physio,admin}/exercises`. |
| [x] | `POST api/physio/exercises/active/filter` → `PhysioExerciseController@activeFiltered` |
| kept | `POST physio-dashboard/exports/case-report` and `/exports/unbooked-patients` → `PhysioExportController@caseReport/@unbookedPatients`. React does not post to them yet, but plan 8 keeps the case-report PDF, so the endpoints stay until the React buttons are decided. |
| [x] | The `/next/{panel}-dashboard/{path?}` and `/next/{path?}` redirects (`routes/web.php`) and their tests. Old `/next` bookmarks now 404. |

### 6.4 One-off artisan commands (check)

Not scheduled and not called anywhere. If they already ran in production, delete them.

```
BackfillAdminAnalyticsSnapshotsCommand   BackfillCaseReferralDataCommand
BackfillLeadingZeroPhoneNumbers          BackfillNameMetaphoneCommand
BackfillPhoneNormalizedCommand           BackfillTherapistLeadLinksCommand
EncryptExistingPatientData               MigratePhoneToUsers
NormalizeInjuryDocumentPaths             ReconcilePatientLimitNotificationsCommand
BlogDemoClearCommand                     BookingRegenerateCodesCommand
```

Done for 9 of the 12. **Kept:** `BackfillAdminAnalyticsSnapshotsCommand` (`AdminAnalyticsSnapshotTest`), `BackfillTherapistLeadLinksCommand` (`AdminAnalyticsCaptureTest`), and `BlogDemoClearCommand` (`BlogDemoSeederTest`, `scripts/check-one-off-commands.php`). Delete them with their tests once you confirm they ran in production.

---

## 7. Packages

| ✓ | Package | Why | Confidence |
|---|---|---|---|
| [x] | composer `safi/laralcn-ui` (dev) + `config/laralcn-ui.php` | Its Blade components are deleted in section 2. It also points at `resources/css/laralcn-tokens.css`, which does not exist. | sure |
| [x] | composer `gehrisandro/tailwind-merge-laravel` | Only the dead laralcn and `ui/comparison-table` views use it | sure |
| [x] | npm `react-hook-form` | Only the dead `Form.tsx` uses it | sure |
| [x] | npm `@hookform/resolvers` | 0 imports | sure |
| [x] | npm `zod` | 0 imports. Plan 8 will add it back for the renderer. | sure (re-add later) |
| [x] | npm `autoprefixer` | There is no PostCSS config. Tailwind v4 does its own prefixing. | sure |
| [x] | composer `laravel/sail` (dev) | You run your own `docker-compose*.yml`, not Sail | check |

**Keep:** `blade-ui-kit/blade-heroicons` (public and booking Blade still use it), `barryvdh/laravel-dompdf` and `khaled.alshamaa/ar-php` (PDFs until plan 8 Phase 9), `maatwebsite/excel`, `chillerlan/php-qrcode`, `helgesverre/toon`, `predis`, `sanctum`, and `concurrently` (used by `composer dev`).

```bash
composer remove gehrisandro/tailwind-merge-laravel && composer remove --dev safi/laralcn-ui
npm uninstall react-hook-form @hookform/resolvers zod autoprefixer
git rm config/laralcn-ui.php
```

---

## 8. Repo-root and infra junk

| ✓ | Path | Why | Confidence |
|---|---|---|---|
| [x] | `logbull-data/` (empty, root-owned), `logbull-override/start-wrapper.sh` | No compose file or Dockerfile mentions logbull | sure |
| [x] | `bin/` (empty, untracked) | Empty | sure |
| [x] | `env/.env.example`, `env/.env.testing.example` | A second copy of the root `.env.example`, and it differs from it. Keep one place. | check |
| [x] | `docker/nginx/host-8080.conf`, `docker/fix-wsl-port-8080.sh`, `docker/SETUP.txt` | Referenced nowhere. A one-time WSL workaround. | check |
| [x] | `scripts/trace-logo-dashboards-svg.mjs`, `scripts/regenerate-favicons.php` | One-off asset scripts with 0 refs | check |
| [x] | `skills-lock.json` | 0 refs. Keep it only if a tool you use reads it. | check |
| kept | `.claude/settings.json`, `.cursor/*` | Tracked even though `.gitignore` ignores both folders. Untrack them with `git rm --cached` (or remove them from `.gitignore` if you want them shared). Now tracked on purpose: `80729259` stopped ignoring the shared agent config. | check |
| [x] | `database/scripts/` (tinker seed scripts + `seed-patient-export-demo.php`) | Not referenced. The seeders and `admin/26-seeds` already cover this. | check |

---

## 9. Docs clean-up

| ✓ | Path | Why |
|---|---|---|
| [ ] | `docs/temp/` (`play-to-dev-staging.md`, `prod-release-from-dev.md`, `section/UnifiedSection.tsx`, `section/unified-section.css`) | "temp" by name. A `.tsx` and a `.css` in docs drift from the real kit. |
| [ ] | `docs/[09] Sweid/react-conversion/pages/**` (60+ per-page files) + `inspect-page.sh` | Per-page conversion notes. The conversion is done, so archive or delete them. |
| [ ] | `docs/[09] Sweid/react-conversion/1-…`, `5-phase-7-checklist.md`, `6-design-system-plan.md`, `6-design-system-violations.md` | Finished plans. Keep `7-` (until Stage 11) and `8-` (not started). |
| [ ] | `docs/[08] najdi/` | Empty folder. The real one is `docs/najdi/`. |

---

## 10. Still live: wait for plan 8, do not delete now

So nobody deletes these by mistake. They look old, but live code still uses them:

- `resources/views/spa*.blade.php`, `spa/partials/*`, `partials/*`, `components/csp-bootstrap`, `heartbeat-loader`, `logo-loader`, `blog-*`, `public/**`, `booking/**`, `errors/**`, `exports/**`, `mail/**`
- `public/css/errors.css`, `heartbeat-loader.css`, `logo-loader.css` (React imports it), `public-home.css`, `public/css/site/{about,blog,contact,home,manrope,policies,waiting-list}.css`, `public/css/public/contact-phone-picker.css`
- `resources/js/booking-public.js`, `resources/css/booking-public.css`
- `config/dompdf.php`, `public/fonts/amiri`, `public/fonts/inter` (PDF fonts)
- `public/fonts/manrope` (SPA `app.css`, booking, error pages), `public/fonts/ibm-plex-sans-arabic` (home and booking)
- `lang/*`: every group is still used
- Done: the 79 panel route names dropped their `filament.` prefix (`filament.physio.pages.settings` → `physio.pages.settings`). URLs did not change. Before that, they were 79 route **names** that still started with `filament.` (for example `filament.physio.pages.settings`). These are not dead. They are a naming leftover. Rename them in one pass later, together with every `route('filament.…')` and `routeIs('filament.…')`.

---

## Tally

| Section | Files |
|---|---|
| 0. Prod dumps | 2 (+ 1 local) |
| 1. Broken PDF exports | 6 classes/CSS + routes |
| 2. Blade | 104 |
| 3. public/ | about 95 |
| 4. Old Vite entries | 4 |
| 5. React | 13 |
| 6. PHP | 25 sure + about 22 check + 2 controllers + 12 commands |
| 7. Packages | 6 |
| 8–9. Root, infra, docs | about 80 |
