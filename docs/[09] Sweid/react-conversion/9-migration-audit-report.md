# Filament/Livewire → React Migration Audit

Audit date: 2026-11-04. Branch: `work/from-play`. Base commit: `1cc8fbee`.

**The code migration is complete, but feature parity isn't.** Every Filament, Livewire and Blade trace is gone and all test suites pass. However, therapists lost real features along the way, including marking appointments completed, cancelled or missed. The tests stayed green because they cover the backend, and commit `73726929` deleted both the backing code and the tests for several dropped features.

I changed no code. The modified files in `git status` belong to another agent working in this folder during the audit. My only side effects are 10 `therapist_testing_audit*` test databases in Postgres and temp files.

## Checks run

| Check | Result |
|---|---|
| `tsc` (app and renderer) | Pass |
| Pest full suite | Pass: 4,958 passed, 35 skipped |
| Architecture guards | Pass: 99 |
| Real-renderer group | Pass: 77 |
| Vitest | Pass: 252 passed, 1 skipped |
| Pint | Pass |
| Production build (client bundle only, isolated) | Pass |
| **`npm run budget`** | **Fail: 5,479.7 KB against a 5,410.2 KB limit** |
| Oxlint | 169 warnings, 0 errors |
| `composer audit` | **31 advisories across 7 packages** |
| API contract: 281 call sites against 470 routes | No mismatches among the 262 with literal URLs; I traced the 19 dynamic ones by hand, a few of them less exhaustively |
| HTTP smoke (logged out) | Pass: public, login, redirect and 404 paths behave correctly |

**Not verified:**

- **No browser testing:** project rule 10 forbids it, so visual, responsive, RTL and console behaviour are unconfirmed.
- **Not exercised logged-in:** no workflow was clicked through.
- **Sampled only:** filter parameters on 8 list pages matched (the physio Exercises page couldn't be auto-checked). Response shapes rely on Pest.

---

## A. Migration completion

**Is it 100% complete? The technology is, the functionality isn't.**

- **Legacy code left:** none in the app. There are no Filament, Livewire, Blade or Alpine files, packages, routes or assets. Laravel's route table has no such URIs.
- **Duplicates:** no feature is implemented in both old and new.
- **Parity baseline:** I compared the UI at `9ceb42aa^` (before Filament was removed) with today.

### Critical: features lost (verified)

| Lost feature | Previously in | Current state |
|---|---|---|
| **Mark appointment completed, cancelled or missed, and restore it** | `appointment-detail-modal.blade.php` | The React modal only offers Delete ([AppointmentsPage.tsx:519](../../../resources/js/spa/pages/physio/AppointmentsPage.tsx#L519)). `AppointmentService` still has `complete`, `cancel` and `markNoShow`, but no route calls them. |
| **Template responses panel** | Template editor | No UI or route. Service deleted in `73726929`. |
| **Reset a patient's booking strikes** | Patient profile, booking requests sheet | No UI or route. Action deleted, while the strike listener and limits remain. |
| **Block time and reject affected requests** | Booking settings | Action and impact service deleted. |
| **Case report PDF** | Case detail page | Route and tests exist, but no button. |
| **Unbooked patients export** | Analysis page | Route and tests exist, but no button. |
| **Exercise program PDF** | Session panel | Export action exists, but no route or button. |
| **Resend reports-access request** | Subjective overview | Service exists, but no route. |
| **Bulk show/hide by filter** | Exercises (`exercises.js`) | Only the preview route survives, and nothing calls it. There's no apply route. |

### High: smaller losses (verified)

- **Case brief:** history can't be opened or discarded, and compare was deleted. It's now plain text ([CaseDetailPage.tsx:777](../../../resources/js/spa/pages/physio/patients/CaseDetailPage.tsx#L777)).
- **Case form:** the title, cause and injury-type data was deleted.
- **Booking hours:** "copy to all days" and weekday presets are gone.
- **Booking page status and link stats:** the backing services were deleted.

### Partial or unclear

- **Sleep pattern:** the field is encrypted and still fed to the AI context, but has no route or UI. No Blade view referenced it before the migration either, so this may predate the work.
- **Patient Reports page:** it was removed and appears merged into patient case detail. I didn't confirm full parity.

### Root cause

Commit `73726929` is titled "Delete the PHP backing for features the React panels dropped." It removed 3,282 lines, including tests, and no document records which drops were decided. So some of these may be intentional, but the repo can't show which.

---

## B. Architecture and code quality

**Clean:** no circular imports, no broken imports, no layer violations, and no `@/components/ui` imports outside the kit.

### High

- ✅ **No error handling at router level:** [router.tsx](../../../resources/js/spa/router.tsx) has no `errorElement`, ErrorBoundary or `*` route, and there's no `vite:preloadError` handler. Laravel's catch-all serves unknown panel URLs, so they'd hit React Router's default error screen. So would a render crash or a stale chunk after a deploy.
- ✅ **Failed queries show nothing or mislead:** `new QueryClient()` has no global handler, and 47 modules have no error branch. *Done: global toast handler, plus `ErrorState` on every page and section that loads data (shell, Analytics included). Left quiet on purpose: nav badges, the brief usage meter, the booking strikes card and case-form suggestions (the global toast covers them).*
  - [Settings.tsx:28](../../../resources/js/spa/pages/physio/Settings.tsx#L28) keeps showing its loader forever.
  - [DashboardPage.tsx](../../../resources/js/spa/pages/physio/DashboardPage.tsx) shows zero appointments, which looks like a real empty schedule.
- ✅ **Silent mutation failures:** these mutations have no `onError`, and 13 modules have fewer `onError` handlers than mutations:
  - all 3 in [NotificationsPage.tsx](../../../resources/js/spa/pages/shared/NotificationsPage.tsx)
  - all 3 in patient [HomePage.tsx](../../../resources/js/spa/pages/patient/HomePage.tsx), including reports-access approval
  - the delete in [MedicalHistoryPage.tsx:190](../../../resources/js/spa/pages/physio/patients/MedicalHistoryPage.tsx#L190)
- ✅ **Session expiry mid-work:** the API client has no interceptors, and `useMe` only refetches when stale. A 401 or 419 on a save won't redirect. It surfaces as a form error, if the page handles errors at all.

### Medium

- ✅ **Exports bypass the API client:** *(all panel exports now go through `lib/api/queuePanelExport.ts`)* five exports repeat raw `axios.post` setup, including [AnalysisPage.tsx:129](../../../resources/js/spa/pages/physio/AnalysisPage.tsx#L129), [Analytics.tsx:263](../../../resources/js/spa/pages/admin/Analytics.tsx#L263) and [IncomeStatementPage.tsx:88](../../../resources/js/spa/pages/physio/IncomeStatementPage.tsx#L88).
- ✅ **`any` types:** *(none left in `spa/`; Analytics payloads are typed in `analyticsTypes.ts`)* 20 of 21 are in [Analytics.tsx](../../../resources/js/spa/pages/admin/Analytics.tsx), which is also the largest page at 858 lines.
- ✅ **Lint warnings:** 33 `set-state-in-effect` and 7 `exhaustive-deps`. *(0 left; both rules are now `"error"` in `.oxlintrc.json`)*
- **Backend debt the rules already recognise:** *Not done: needs its own plan; the rules handle it as "migrate an endpoint when you touch it".*
  - 319 inline `response()->json([...])` calls
  - 23 controllers doing queries
  - [PhysioSettingsController.php](../../../app/Http/Controllers/Api/Physio/PhysioSettingsController.php) at 830 lines
- ✅ **Logic in route closures:** *(moved to `PatientReportViewController`; no route closures left)* [panels.php:119-135](../../../routes/panels.php#L119-L135), against the thin-controller rule.
- **Thin UI test coverage:** 15 SPA test files, of which only one covers a page and one a component. This is why the feature losses went unnoticed. *Partial: added tests for the error policy, query client, stale-chunk reload, `ErrorState` and the route error screens; most pages still have no test.*

### Low

- ✅ **Stale temporary hold:** *(deleted)* `TemplateManagementHold` always returns `false`.
- ✅ **Stale rules:** they name `BusyButton`, which doesn't exist; the kit uses `Button busy`.

---

## C. shadcn/ui compliance ✅

**This is the strongest area.** The kit wraps shadcn correctly, and all 37 `ui/` primitives are used.

- Pages and shells contain no native buttons, inputs, selects or textareas.
- Pages have no non-layout classes in literal `className`s.
- There's no competing UI library.
- `Select` wraps shadcn's `native-select`, which is allowed.

**Exceptions:**

- ✅ **`window.confirm` (High, breaks rule 6):** [ContactSubmissions.tsx:406](../../../resources/js/spa/pages/admin/ContactSubmissions.tsx#L406) and [ExerciseDetails.tsx:181](../../../resources/js/spa/pages/admin/ExerciseDetails.tsx#L181).
- ✅ **Local `Toggle` (Low):** [SystemSettings.tsx:320](../../../resources/js/spa/pages/admin/SystemSettings.tsx#L320) should be the kit's `Switch` or a variant.

---

## D. UI/UX consistency

### High

✅ **Unsaved changes aren't protected.** The rules describe `dirtyKey` and `beforeClose` as working and cite a reference page, but no page uses them. `DraftRestoredNote` only appears in the dev showcase. Pressing Esc or clicking the overlay discards a form with no warning.

### Medium

- ✅ **Page tables with no styling source:** `[&_table]` rules exist only inside `FormModal`, and there's no global table CSS. That leaves 5 tables in [MedicalHistoryPage.tsx](../../../resources/js/spa/pages/physio/patients/MedicalHistoryPage.tsx), 1 in [CategoriesTab.tsx](../../../resources/js/spa/pages/physio/settings/CategoriesTab.tsx) and 2 in Analytics without one.
- **Classless wrappers:** 120 bare `<div>`s across pages, led by MedicalHistory and PracticeTab at 17 each. I confirmed this in the code but haven't seen how it renders, and many of these sit safely inside `FormModal`.
- ✅ **Three confirmation styles:** `ConfirmModal`, inline row confirmation and `window.confirm`.
- **Hardcoded English:** at least 515 literals in toasts and props such as `subtitle` and `busyLabel`. `ui-debt.sh` reports `hardcoded_strings 0` because it doesn't check those props. (✅ the guard gap: the new `hardcoded_props` counter catches them, about 1,330, held at a ceiling that can only go down. The strings themselves still need converting.)

### Low

- **RTL:** portals are fixed to `ltr` and English ([SpaController.php:55-56](../../../app/Http/Controllers/Spa/SpaController.php#L55-L56)), so `lang/ar/{admin,physio,patient}.php` can't be reached. The physical classes in Sidebar and Pagination have no effect today. Public Arabic pages weren't checked visually.

---

## E. Functional issues ✅

Critical items are in section A. The rest:

| Severity | Issue |
|---|---|
| High | **Delete with no confirmation:** patient documents ([PatientProfilePage.tsx:634](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L634)), profile photo ([ProfileTab.tsx:73](../../../resources/js/spa/pages/physio/settings/ProfileTab.tsx#L73)), booking blocks ([BookingTab.tsx:129](../../../resources/js/spa/pages/physio/settings/BookingTab.tsx#L129)). |
| High | **CI budget will fail:** the limit is 5,540,000 *bytes* (5,410 KiB), but its comment records 5,480 KB measured. A fresh isolated build's JS and CSS came to 5,474 KB, also over the limit. |
| High | **Security advisories (not migration-related):** these include a critical `laravel/framework` advisory (TokenGuard bypass), plus Guzzle and PhpSpreadsheet. The app's guards use the `session` driver, so that one looks unexposed, but it should still be upgraded. |
| Medium | **Placeholder settings:** "Coming soon" toggles are disabled ([SystemSettings.tsx:247-248](../../../resources/js/spa/pages/admin/SystemSettings.tsx#L247-L248)), yet `SubscriptionExpiryService` reads `expiry_reminders`, so it enforces a setting admins can't change here. |

**Checked and clean:**

- **Blog HTML:** rendered with `html_input: strip` and unsafe links disabled, so `dangerouslySetInnerHTML` is acceptable.
- **CSRF:** the native export form sends `_token`.
- **Route names:** all `route()` names resolve.
- **Uploads:** the 20 MB rule holds.
- **Most old actions I sampled** have working replacements, including database backup, wipe, patient delete, subscription cancel and calendar move.

---

## F. Cleanup

**Safe to remove (verified unused):**

- ✅ empty folder `resources/js/app/components/physio/case`
- ✅ `TruncatedNotes.tsx`, which is dev-only and uses `mh-notes-*` classes with no CSS
- ✅ unused exports `inertiaSteps` and `useRenderContext`
- ✅ `GET /api/admin/therapists/{therapist}/export`, which nothing calls

**Hold until the parity decisions are made:**

- `POST /api/physio/exercises/active/preview`
- the `DraftRestoredNote` component and `dirtyKey`/`beforeClose` props, which are worth wiring up rather than deleting
- the `GET /patient-dashboard/exports/case|session` routes, which look replaced by POST API routes

**Stale text:**

- ✅ 58 files cite deleted plan documents.
- ✅ `.claude/settings.json:8` references a Filament path.
- ✅ Filament-era route names remain (`admin.resources.blog-posts.*`).
- ✅ The QA docs still mention the old UI.

**Keep:** all Composer and npm runtime packages I checked are in use, including `concurrently` (through the `composer dev` script).

---

## G. Final scorecard

| Category | Status | Findings |
|---|---|---|
| Legacy removal | ✅ Pass | No Filament, Livewire, Blade or Alpine left |
| Feature parity | ❌ Fail | 9 critical and 4 high losses, none documented |
| React architecture | ⚠️ Partial | Structure is clean; no error boundary or 404 route |
| Data and error states | ❌ Fail | 47 modules with no query error branch, silent mutation failures, no session-expiry handling |
| TypeScript | ⚠️ Partial | `tsc` clean; 20 `any` in Analytics |
| shadcn/ui | ✅ Pass | 2 `window.confirm` calls, 1 local toggle ✅ |
| UI/UX consistency | ⚠️ Partial | Unstyled tables and 3 confirmation styles; visuals unverified |
| Forms | ⚠️ Partial | Server errors are handled in 22 files; no unsaved-changes protection |
| Modals | ⚠️ Partial | Built on Radix; 3 deletes have no confirmation |
| Tables | ⚠️ Partial | `DataTable` on 28 pages; 8 tables have no styling source |
| Backend integration | ✅ Pass | No API mismatches; 9 sampled filter contracts line up |
| i18n and RTL | ⚠️ Partial | 515+ hardcoded strings missed by the guard; portals English only |
| Dependencies | ⚠️ Partial | No legacy packages; 31 advisories |
| Build and CI | ❌ Fail | Budget check fails |
| Tests | ⚠️ Partial | All pass, but almost no UI coverage, so parity gaps stay hidden |

---

## Recommended order

1. **Decide which dropped features were intentional**, and write that down.
2. Restore the appointment status actions first; the service methods already exist, so it needs routes and buttons.
3. Add the router error handling, global query and mutation handling, and 401/419 handling.
4. Add confirmations to the three deletes and replace the two `window.confirm` calls (✅ the `window.confirm` calls).
5. Upgrade the flagged packages and fix the budget limit.

**Open question:** which items in section A were deliberate? I can't tell from the repo, and that answer decides how much of it is rework. The appointment actions are the one I'd restore regardless.
