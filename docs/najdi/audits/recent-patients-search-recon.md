# Recent patients in the Physio search bar: Phase 1 recon

Date: 2026-11-04 · Branch: `work/from-play` @ `70e94e0b9` · Read only, no code changed.

## 0. Headline: the brief assumes a stack that is gone

The panels are no longer Filament/Livewire. `composer.json` has no Filament or Livewire. The Physio panel is a React 19 SPA (react-router, TanStack Query, shadcn/Radix, Tailwind v4) served by `SpaController`, talking to JSON endpoints under `/api/physio/*` (Sanctum `statefulApi`).

What that means for the brief's rules:

| Brief rule / wording | Reality | Proposed reading |
|---|---|---|
| Rule 5: Filament scoped `<style>`, raw `@media` | No Filament views. The shell is Tailwind classes + kit components. | Use the existing kit (`CommandPalette`, `Avatar`). No new CSS expected. |
| "Not on every Livewire update or polling request" | No Livewire. Equivalent: React Query refetches (window focus, invalidation after mutations). No patient page polls (no `refetchInterval`). | Record only in GET handlers. A repeat GET for the patient already at the front is a no-op. Mutations never record. |
| "Patient page class" | React page component + JSON `show` endpoint per page | See §2 |

## 1. Search bar

**What renders it.** A React component, not a global-search engine:

- [PanelPageSearch.tsx:15-67](../../../resources/js/spa/shells/shared/PanelPageSearch.tsx#L15-L67): a `Button` labelled "Search pages…" that opens a dialog.
- [CommandPalette.tsx](../../../resources/js/spa/components/common/CommandPalette.tsx): a cmdk `Command` inside a Radix `Dialog`. `shouldFilter={false}`; it does its own "label or group contains" filter (line 41) so the order stays fixed.
- Mounted by [AppShell.tsx:132](../../../resources/js/spa/shells/shared/AppShell.tsx#L132) when `showSearch` is set. **Both** [PhysioShell.tsx:37](../../../resources/js/spa/shells/PhysioShell.tsx#L37) and [AdminShell.tsx:8](../../../resources/js/spa/shells/AdminShell.tsx#L8) set it. The component is shared with Admin. The Patient panel has no search.

**What it searches.** Pages only. The data is `shell.search`, built server-side by [SpaShellBuilder.php:108-130](../../../app/Core/Spa/SpaShellBuilder.php#L108-L130) from the sidebar navigation (non-ghost items, no `{param}` URLs, sorted by label). No patients.

**How the data arrives.** `GET /api/physio/shell` ([routes/api.php:97](../../../routes/api.php#L97)), cached by `useShell` with `staleTime: Infinity` ([useShell.ts:12](../../../resources/js/spa/lib/shell/useShell.ts#L12)). It is loaded once per page load, so the recent list **cannot** ride on the shell payload. It needs its own fetch when the palette opens.

**Empty/focused state.** When the query is empty the palette shows **every page**, grouped by nav group. No other empty state exists. `CommandEmpty` shows "No pages match…" only when a typed query has no matches.

**Keyboard today.**
- Ctrl/Cmd+K opens it, except while typing in an input, textarea or contenteditable ([PanelPageSearch.tsx:30-41](../../../resources/js/spa/shells/shared/PanelPageSearch.tsx#L30-L41)).
- Up/Down move and Enter selects (cmdk). Escape closes (Radix Dialog). The query resets on close (`change(false)`, CommandPalette line 51).
- Selecting navigates through react-router for migrated paths, otherwise `location.href`.

**Responsive. ⚠️** Below **1024px the component returns `null`** ([PanelPageSearch.tsx:13,43](../../../resources/js/spa/shells/shared/PanelPageSearch.tsx#L13)). Phones and iPad portrait (768–1023) have no search bar at all. iPad landscape (≥1024) has it. See question Q1.

## 2. Patient pages

**Page routes.** SPA paths are registered in [routes/panels.php:92-99](../../../routes/panels.php#L92-L99). Each React page reads `?patient_id=` and calls a JSON endpoint:

| SPA page (`/physio-dashboard/patients/…`) | React component | Data endpoint (GET) | Records? |
|---|---|---|---|
| `profile?patient_id=` | `PatientProfilePage.tsx:109-114` | `/api/physio/patients/{p}/profile`, [api.php:318](../../../routes/api.php#L318) | **Yes** |
| `medical-history?patient_id=` | `MedicalHistoryPage.tsx:64-69` | `…/{p}/medical-history`, api.php:331 | **Yes** |
| `subjective-info?patient_id=` (tab "Intake") | `SubjectiveInfoPage.tsx:90-95` | `…/{p}/subjective`, api.php:328 | **Yes** |
| `appointments?patient_id=` (tab "Visits") | `AppointmentsChainPage.tsx:150-163` | `…/{p}/appointments`, api.php:376 | **Yes** |
| `case?patient_id=&case_id=` (also renders sessions) | `CaseDetailPage.tsx:101-137` | `…/{p}/cases/{c}`, api.php:351 | **Yes** |
| `case-documents?patient_id=&case_id=` | `CaseDocumentsPage.tsx:60-67` | `…/{p}/cases/{c}/documents`, api.php:372 | **Yes** |
| `cases?patient_id=` | `PatientCasesPage.tsx` | none, redirects to `profile#section-cases` | Via profile |
| `session?patient_id=…` | `PatientSessionPage.tsx` | none, redirects to `case?…` | Via case |

All carry the **same** `patient_id` scheme. The tab bar is [PatientRecordNav.tsx:23-26](../../../resources/js/spa/pages/physio/patients/PatientRecordNav.tsx#L23-L26).

**Exercises.** `/physio-dashboard/exercises/details` takes `patient_id` only as an optional **filter** on an exercise report. It is not a patient page, so it does not count.

**Recommendation.** I agree with your default: any of the six data-loading pages counts. The two redirect pages are covered by where they land. The session sub-fetch (`…/sessions/{s}`) and the case "brief" sub-fetch are not hooked, because the case page they live in already records.

Side effect worth knowing: the profile page's booking modal also calls `GET …/{p}/appointments` ([PatientProfilePage.tsx:720](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L720)). Same patient, so it changes nothing.

**Encryption.** [EncryptedId.php](../../../app/Core/Support/EncryptedId.php) uses `Crypt::encryptString` / `decryptString`; decode aborts 404 on bad input. There is no route-model binding; every controller decodes `string $patient` itself.

`encryptString` uses a random IV, so **the same patient gets a different token on every encode**. Dedupe must use the decoded int id, never the token. There is no URL helper on the PHP side. The SPA builds the URL inline in about 10 places (e.g. `Patients.tsx:212`, `DashboardPage.tsx:129`) as `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(id)}`.

## 3. Access rules

**Enforcement chain** (every patient endpoint):

1. Route group `auth:sanctum` + `EnsureUserIsPhysioTherapist` ([api.php:103,251-253](../../../routes/api.php#L251-L253)).
2. Each controller has its own private resolver doing the same three steps:
   - decode the id
   - `PhysioCaseSessionGuard::authorizePatientOwnership`, which runs `PatientRepository::therapistOwnsPatient` and checks `patients.therapist_id = auth id` (403)
   - `PatientService::findForTherapist`, which is request-memoised; it runs `PatientRepository::findForTherapist` (same `therapist_id` check, 404) and then the `PatientPolicy` `view`/`update` check (403)

   The six copies:
   - Profile [:553-563](../../../app/Http/Controllers/Api/Physio/PhysioPatientProfileController.php#L553-L563)
   - MedicalHistory [:501-510](../../../app/Http/Controllers/Api/Physio/PhysioMedicalHistoryController.php#L501-L510)
   - Subjective [:159-162](../../../app/Http/Controllers/Api/Physio/PhysioSubjectiveInfoController.php#L159)
   - AppointmentsChain [:224-231](../../../app/Http/Controllers/Api/Physio/PhysioAppointmentsChainController.php#L224-L231)
   - CaseDetail [:560-567](../../../app/Http/Controllers/Api/Physio/PhysioCaseDetailController.php#L560)
   - CaseDocuments [:152-157](../../../app/Http/Controllers/Api/Physio/PhysioCaseDocumentsController.php#L152)
3. [PatientPolicy.php:18-41](../../../app/Domains/Patients/Policies/PatientPolicy.php#L18-L41): a physio may view a patient only when `therapist_id` matches.

**States that make a patient unsuitable:**

| State | How it's stored | Does the profile still open today? |
|---|---|---|
| Soft-deleted / unlinked | `patients.deleted_at` (`SoftDeletes`). Unlink deletes the row ([UnlinkPatientFromTherapistAction.php:66](../../../app/Domains/Patients/Actions/Patient/UnlinkPatientFromTherapistAction.php#L66)). | No (404) |
| Another therapist's patient | `patients.therapist_id`. One row per (user, therapist); the same person can have rows under several therapists. | No (403) |
| Inactive | `patients.is_active = false` + `users.is_active = false`, set **only from Admin** via `PatientService::deactivatePatient` ([PatientService.php:590-626](../../../app/Domains/Patients/Services/PatientService.php#L590-L626)) | **Yes.** `findForTherapist` and the physio list ignore `is_active`. ⚠️ See Q2. |
| Archived | No such concept for patients | n/a |
| Transferred | No transfer feature exists. A new therapist gets a new `patients` row. | n/a |
| Therapist locked out (subscription) | `EnsureUserIsPhysioTherapist.php:52-65` returns 403 JSON for non-allowlisted endpoints | All patient pages are blocked; the recent endpoint would be too, so the UI treats 403 as an empty list |

**Impersonation.** None. No "impersonat" anywhere in app, routes, config or SPA, so there is nothing to handle.

## 4. Session

- **Driver:** `redis` in `config/session.php:21` default, `.env`, `.env.example`, `.env.production.example`, `.env.staging.example` and all docker-compose files. Tests: `array` ([phpunit.xml:42](../../../phpunit.xml#L42)). `SESSION_LIFETIME=30` (idle minutes). Encrypted in prod/staging.
- **Logout** (`POST /physio-dashboard/logout`, [panels.php:82](../../../routes/panels.php#L82)) uses Fortify `AuthenticatedSessionController::destroy`, which calls `guard->logout()`, `session()->invalidate()` and `regenerateToken()`. All data is wiped. ✅
- **Login** runs Fortify `PrepareAuthenticatedSession`, which calls `session()->regenerate()`. This **keeps** session data and only rotates the id. Logout already wipes the data, but a session that was never logged out would carry data into the next login. The user-id-scoped key from your Phase 2 spec closes that gap, so it is necessary, not just nice to have.
- **API requests and session.** `statefulApi()` ([bootstrap/app.php:81](../../../bootstrap/app.php#L81)) starts the session only for requests from a Sanctum stateful domain. In production the SPA is same-origin, so it works. **In tests**, plain `actingAs()->getJson()` (the pattern every physio API test uses) runs **without a session**. Recording must check `$request->hasSession()`, and recording tests must send a stateful `Referer`/`Origin` (see `SpaBedrockTest`).
- **Existing session keys** (no collision with a `physio.recent_patients.{userId}` key):
  - `booking.otp…`, prefix in `BookingOtpService::sessionKey`
  - password-recovery `password_reset_*`
  - `contact_success`, `contact_error`, plus the `ContactFormProtection::SESSION_KEY` value
  - `whish_flash`, `whish_admin_flash`
  - `url.intended`, `login.id`
  - one patient-home key in `PatientHomeController.php:94`
- **Consequence to accept:** the list is lost on logout and after 30 minutes idle, so a therapist starts each login with an empty list. That fits "lose their place within a working session". It does not cover "yesterday's patients" (that would need a table, which rule 3 rules out unless you ask).

## 5. Existing "recent" logic

- [PhysioPatientListRepository::recentForTherapist](../../../app/Domains/Patients/Repositories/PhysioPatientListRepository.php#L268-L278): the **newest created** patients (`orderByDesc('id')`) for the dashboard card ([PhysioDashboardController.php:54](../../../app/Http/Controllers/Api/Physio/PhysioDashboardController.php#L54)). This is a different meaning ("recently added", not "recently opened"). I will leave it alone and not reuse its name.
- Its `LIST_COLUMNS` / `LIST_USER_COLUMNS` constants (lines 43-70) deliberately avoid encrypted `patients` columns. `PhysioPatientListSelectDisciplineTest` enforces this. The new repository query should select the same narrow columns.
- No "last viewed" or "visited" tracking anywhere else.

## 6. Tests

**Existing coverage:**
- Search data: [SpaShellTest.php:67](../../../tests/Feature/Api/SpaShellTest.php#L67) (shape) and `tests/Unit/Core/Spa/PanelNavigationSearchIndexBuilderTest.php` (contents).
- Profile: `tests/Feature/Api/PatientProfileTest.php`, `tests/Feature/Api/PhysioTemplatesPatientsProfileTest.php`.
- No test renders `PanelPageSearch`/`CommandPalette`. vitest is Node-only and runs pure `lib/**` units ([vitest.config.ts](../../../vitest.config.ts)). phpunit.xml has only Unit and Feature suites; **there is no Browser suite any more** (the memory note about `--exclude-testsuite=Browser` is stale).

**Counts: ⛔ blocked, not run.** `php artisan test` in the `app` container dies at boot with `Class "Laravel\Sanctum\Sanctum" not found`. `vendor/` (host and container share it) dates from Oct 31 and has no `laravel/sanctum`, while `composer.lock` (changed in `70e94e0b9`, Nov 3) requires it. Fix: `docker compose exec app composer install`. I didn't run it because this phase is read-only and it rewrites `vendor/`. See Q5.

## 7. Phase 2 plan (short)

**Backend** (new `app/Domains/Patients/RecentPatients/…`, or inside Patients following Booking's `Interface/` layout):

1. `config/physio.php` → `recent_patients.limit = 5`. There is no physio panel config today (`config/therapist.php` is roles and profile types).
2. `RecentPatientsServiceInterface` + `RecentPatientsService` (session key `physio.recent_patients.{userId}`, int ids only).
   - `record(int $patientId)`: move to front, dedupe, trim; no write if unchanged.
   - `list()`: list of `RecentPatientData` (int id, name, initials, file_no, profile URL with a freshly encoded id).
3. `RecentPatientsRepositoryInterface::findOwnedByIds(array $ids, int $therapistId)`: **one** query.
   - `whereIn` ids, `therapist_id` matches, not soft-deleted, `user` eager-loaded with narrow columns. `is_active` rule per Q2.
   - The service re-orders by session order and writes back the pruned list.
4. `RecordRecentPatientAction` and `ListRecentPatientsAction`. Bindings go in `PatientsServiceProvider`.
5. Record: one line in each of the 6 `show()` methods (§2), **after** the controller's resolver returns, i.e. after access is confirmed. Only GET `show`; no mutation endpoints.
6. Read: `GET /api/physio/recent-patients` in the physio API group, so Admin and Patient panels never see it.

**Frontend:**

7. `CommandPalette` gets an optional `pinned` section (heading + rows with leading `Avatar` and secondary text) rendered only while the query is empty, above the existing groups. With no prop, Admin behaves exactly as today.
8. `PanelPageSearch` gets an opt-in `recentPatients` flag, passed only by `PhysioShell`. When the palette opens, it fetches `/physio/recent-patients` with React Query (no cache across opens). An error or empty result hides the section.
9. Keyboard is inherited from cmdk/Radix (arrows, Enter, Escape, Ctrl/Cmd+K). Rows wrap and truncate for narrow widths.

**Tests (Pest):**
- service (order/dedupe/trim/user scope)
- repository/access (deleted, other therapist, inactive per Q2; pruned from session)
- recording (GET show records once; repeat GET is a no-op; PUT/POST don't record; no session → no error)
- endpoint (logout → login as another therapist → empty; admin gets 403)
- UI: see Q4
- full suite twice, after Q5

## 8. Questions to settle before Phase 2

- **Q1. Mobile/iPad portrait:** the search bar doesn't exist below 1024px. (a) Keep it desktop/iPad-landscape only; "responsive" then just means the rows behave at 1024px+. (b) Add a mobile search entry (icon button in the top bar), which is new UI and affects Admin unless gated. **Recommend (a).**
- **Q2. Inactive patients** (admin-deactivated) still open normally for the therapist. Drop them from the recent list as the brief says, or keep them to match what the profile allows? **Recommend drop**, as briefed, but flagging the inconsistency.
- **Q3. Interface naming:** the only precedent is Booking's `Interface/IFooService.php`. Use your names (`RecentPatientsServiceInterface`) or match Booking (`IRecentPatientsService`)?
- **Q4. UI tests:** Pest can't run React, and there is no DOM test runner. Options:
  - (a) put the palette's item-building in a pure `lib/shell/` function tested by vitest, plus a Playwright check using `playwright-verify` (screenshots deleted afterwards)
  - (b) re-add a Pest Browser suite (`pest-plugin-browser` is installed)

  **Recommend (a).**
- **Q5. May I run `composer install` in the app container** to restore Sanctum, so baseline and final suite counts can run?
- **Q6. Six duplicated patient resolvers** (§3). Rule 8 says clean up what I touch. I'll only add one line per `show()`. Do you also want them folded into one shared resolver, or is that out of scope?
