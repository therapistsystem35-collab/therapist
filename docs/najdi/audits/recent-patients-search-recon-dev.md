# Recent patients in the Physio search bar: Phase 1 recon on dev (Filament)

Date: 2026-11-04. Branch `dev` @ `96d9fbd22`, read only. No code, data or env changed. DB checks were `SELECT`s on the dev DB `therapist`. Tests ran serially on `therapist_testing` after checking it had no connections and no test process was running.

Context: `docs/najdi/audits/recent-patients-search-recon.md` (React branch). Section numbers follow the brief.

## 0. Headline differences from the React recon

| React recon said | On dev |
|---|---|
| Search is a React cmdk palette (`PanelPageSearch.tsx`) in a dialog | It's a **Blade + Alpine** inline dropdown: `resources/views/filament/shared/panel-page-search.blade.php` + `panel-page-search-scripts.blade.php` (`Alpine.data('panelPageSearch')`). No dialog, no Livewire. |
| Patient pages = React pages + JSON `show` endpoints | They're Filament full-page Livewire components under `app/Filament/Physio/Patients/Pages/`. Access is checked in `mount()`. |
| Record in GET handlers | Record in `mount()`. It runs only on the initial page GET (and on each `wire:navigate` visit, which is a fresh GET), never on `/livewire/update`. |
| Below 1024px the search returns `null` | Same result on dev: hidden below 1024px by CSS and by Alpine (section 1). |
| Search is shared with Admin | Same: **one** Blade partial, included by both the Admin and Physio shells. |

## Branch and working tree

- Branch: `dev`. Nothing in the working tree is mine. Every modified or untracked file belongs to the other two sessions:
  - **WhatsApp Reminders / appointments chain:** the `Appointments` and `Automation` domain files, `WhatsAppReminders` page, `PatientAppointmentsChain.php`, `appointments-chain.blade.php`, `patientAppointmentsChain.css`, `app/Http/Controllers/Api/`, `config/appointments.php`, `config/whatsapp_reminder_log.php`, `AppServiceProvider`, `AdminStyleRegistry`, `routes/console.php`, docker-compose files, and their tests.
  - **Identity lock** (now in Phase 2; files appeared after this morning's snapshot): the `Therapists` domain files, the migration `2026_11_04_000001_…`, `ManagesSubjectiveOverview.php`, `SupportsSubjectivePortalIdentity.php`, `_portal-identity-fields.blade.php`, `overview-body.blade.php`, new `_portal-identity-locked-value.blade.php`, and in `app/Domains/Patients`: **`Providers/PatientsServiceProvider.php` (M)**, `Services/PatientIdentityService.php` (M), `Interface/IPatientIdentityAccessRepository.php`, `Repositories/PatientIdentityAccessRepository.php`, `DTO/Patient/PatientIdentityAccess.php`, `Enums/PatientIdentityEditBasis.php`, `Enums/PatientIdentityLockReason.php`, `Services/PatientContactUniquenessService.php`, `Services/PatientIdentityAuditService.php`.
- `stash@{0}` (work/from-play WIP) is untouched.

## 1. Search bar

**What renders it.** It's not Filament global search and not a Livewire component.

- Markup: `resources/views/filament/shared/panel-page-search.blade.php`. The root is `<div class="panel-page-search" x-data="panelPageSearch({ pages })" wire:ignore>` (`:14-20`), with an `<input type="search" placeholder="Search pages…">` (`:26-41`) and a dropdown `<ul role="listbox">` of `<a wire:navigate>` rows (`:55-93`).
- Script: `resources/views/filament/shared/panel-page-search-scripts.blade.php`, an inline nonce'd `<script data-navigate-once>` registering `Alpine.data('panelPageSearch')`. It's injected with the `SCRIPTS_AFTER` render hook by all three panel providers (`PhysioPanelProvider.php:175`, `AdminPanelProvider.php:140`, `PatientPanelProvider.php:153`).
- CSS: `public/css/filament/shared/panel-page-search.css`, linked from each panel's `styles.blade.php`.
- Included by `resources/views/filament/physio/laralcn/shell-open.blade.php:177` and `resources/views/filament/admin/laralcn/shell-open.blade.php:132`. Both pass `pages` and `panelId`. **The Patient shell doesn't include the partial**, so the Patient panel has no search (it only loads the unused script).
- The shell is the `LAYOUT_START` hook (`PhysioPanelProvider.php:170`). It re-renders on every page GET, including `wire:navigate`. Only the sidebar is `@persist`ed (`shell-open.blade.php:106`), so the search's Alpine state starts fresh on every page.

**What it searches.** Pages only. `PanelNavigationSearchIndexBuilder::build()` turns the current panel's Filament navigation into `PanelSearchPageData` (label, url, group, icon), sorted by label. It doesn't search patients.

**Empty/focused state.** Focus or input calls `openDropdown()`. With nothing typed, `filteredPages` returns the **first 8 pages** alphabetically (`scripts:30-32`). The dropdown shows when `open && (filteredPages.length > 0 || query !== '')` (`blade:57`). The "No pages match" empty state shows only when the filter returns nothing.

**Keyboard.**
- Ctrl/Cmd+K focuses and opens it, except while typing in an input, textarea or contenteditable (`scripts:109-127`).
- Up and Down wrap through `filteredPages` (`moveActive`). Mouse hover sets the active row.
- Enter calls `navigateActive()`, which uses `Livewire.navigate(url)` and falls back to `location.href`. A click uses `<a wire:navigate>`.
- Escape and click-outside call `close()`, which also clears the query.

**Phone and iPad.** Hidden below 1024px:
- CSS `@media (max-width: 1023px) { .panel-page-search { display: none !important } }` (`panel-page-search.css:183-187`);
- Alpine `mobileCollapsed` (`matchMedia('(max-width: 1023px)')`) makes `openDropdown`, `moveActive`, `navigateActive` and the shortcut no-ops.

Phones and iPad portrait have no search. iPad landscape (≥1024) has it. Per approved decision 7, the recent list lives only where the bar exists, with no new mobile button.

**Recommended place for the recent section.** Inside the shared dropdown, gated by a Physio-only parameter:
- Physio `shell-open` passes `'recentPatientsUrl' => route('physio.api.recent-patients')`. Admin passes nothing, so the default is `null`.
- The shared blade includes a new Physio partial (`filament/physio/laralcn/_search-recent-patients.blade.php`) only when that URL is set. The partial holds the section markup plus its scoped `<style>` (classes prefixed `panel-page-search__recent-*`, raw `@media`).
- The shared Alpine component gains optional `recentPatientsUrl`. When it's `null` (Admin), nothing changes. When it's set, every `openDropdown()` with an empty query fetches the list fresh. The recent rows go first in the keyboard order, followed by the page rows, so the arrow keys and Enter work across both lists.

How the data arrives is decision N1.

## 2. Patient pages

All are under `app/Filament/Physio/Patients/Pages/`. Each reads `?patient_id=` with `DecryptsRouteIds::decryptPatientId()` (`app/Core/Support/Traits/DecryptsRouteIds.php:11-17`), which aborts 404 on blank or bad input. The case pages also read `case_id`. Every page starts with `abort_unless(isPhysioTherapist(), 403)`.

| Page (slug) | Loads or redirects | Access in `mount()` | Safe record point (after access is confirmed) | Other session? |
|---|---|---|---|---|
| `PatientProfile` (`patients/profile`) | Loads | `:64-79`: ownership → `findForTherapist` 404 → `authorize('view')` | after `:78` | no |
| `PatientSubjectiveInfo` (`patients/subjective-info`) | Loads | `:55-70`: same | after `:69` | Page class **no**. Its sections (`SubjectiveOverviewSection` + identity Concerns) are identity lock's, but I don't touch them. |
| `PatientMedicalHistory` (`patients/medical-history`) | Loads | `:100-115`: same | after `:115` | no |
| `PatientCaseDetail` (`patients/case`) | Loads (sessions render inside it) | `:145-171`: ownership → patient 404 → case belongs to patient 403 → case 404 | after the case null check (`:169-171`) | no |
| `PatientCaseDocuments` (`patients/case-documents`) | Loads | `:61-87`: same as case detail | after `:85-87` | no |
| `PatientAppointmentsChain` (`patients/appointments`) | Loads | `:83-97`: ownership → 404 → `authorize('view')` | after `:96` | **Yes, the WhatsApp/chain session (modified).** Decision N2. |
| `PatientCases` (`patients/cases`) | **Redirects** to `profile#section-cases` (`:55`) after a full access check | — | none: the profile it lands on records | no |
| `PatientSessionDetail` (`patients/session`) | **Redirects** to `case?…` (`:43`), no access check of its own | — | none: the case page records | no |

**Not patient pages:**
- `Physio/Pages/Appointments.php` uses `patient_id` only as appointment data;
- `ExerciseDetails` doesn't take `patient_id` on dev;
- the Livewire islands under `Patients/Livewire/` (sections, modals, `CaseSessionPanel`) are children of the pages above, and their `mount()`s must **not** record.

**Recommended recording list:** the 6 loading pages. A single-line `app(RecordRecentPatientAction::class)->execute($patientId)` at each record point above, with no change to the access code before it.

Why `mount()` is safe:
- Livewire 3.8.2 calls `mount()` only on the initial render. `/livewire/update` (polling, `wire:model`, saves, `loadTab`, modal opens) runs `hydrate`/`boot`, never `mount()`.
- A `wire:navigate` visit is a new GET, so it re-mounts and records. That's the wanted behaviour, because it counts as opening the patient.

## 3. Access

The chain is the same in every page `mount()`:
1. `AuthorizesPhysioPatientAccess::authorizePatientOwnership` (`app/Core/Support/Traits/AuthorizesPhysioPatientAccess.php:16`) → `PhysioCaseSessionGuard::authorizePatientOwnership` (`app/Domains/Injuries/Services/PhysioCaseSessionGuard.php:21-27`) → `PatientRepository::therapistOwnsPatient` (`app/Domains/Patients/Repositories/PatientRepository.php:88-98`): `patients.id = ? AND therapist_id = ?`, 403 otherwise.
2. `PatientService::findForTherapist` (`PatientService.php:504`, request-memoised) → `PatientRepository::findForTherapist` (`:36-43`): the same `therapist_id` filter, `with('user')`, 404 if null.
3. `PatientPolicy::view` (`app/Domains/Patients/Policies/PatientPolicy.php:18-26`): a physio needs `therapist_id === user id`.

What blocks opening:

| State | Blocks? | Why |
|---|---|---|
| Patients row soft-deleted (`deleted_at`) | **Yes** | `Patient` uses `SoftDeletes` (`Patient.php:22`), so both queries exclude it. Unlink soft-deletes the row. |
| Another therapist's row | **Yes** | `therapist_id` filter (403 or 404) |
| `patients.is_active = false` (deactivated) | **No** | Nothing checks it. The patient stays openable and stays in the list. |
| Patient's `users` row soft-deleted | Not blocked by the checks: the patients row is found, `user` is `null` | Decision N4 |

The panel middleware runs before any page. `EnsureUserIsPhysioTherapist` covers role, suspended (logs out) and subscription lockout (redirect, or a JSON 403 when `expectsJson`). A JSON route in the existing `physio-api` group (`routes/web.php:154`, `['web','auth', EnsureUserIsPhysioTherapist::class]`) gets the same middleware.

**Rule for `findOpenableByIds`:** `patients.id IN (…) AND patients.therapist_id = ? AND patients.deleted_at IS NULL`. That's the same as steps 1–3. Narrow columns: `patients.id`, `patients.file_no`, `users.first_name`, `middle_name`, `last_name`. None of these is encrypted; `address` and the clinical columns are, and aren't selected. Display uses `User::fullName()` and `User::initials()` (`User.php:185-205`).

Dev data: 0 inactive live rows, 0 soft-deleted rows, 0 live rows with a soft-deleted user.

## 4. Encrypted patient_id

- `App\Core\Support\EncryptedId` (`app/Core/Support/EncryptedId.php`): `Crypt::encryptString((string) $id)`; `decode` aborts 404 on a bad payload or a non-positive int.
- It uses a random IV, so **every encode gives a different token** for the same patient. Dedupe must use the decoded int `id`. The session stores ints only.
- `DecryptsRouteIds::encryptedPatientIdFromRequest` reuses the request's token when one is present. That's fine for links on the page, but the list builds a fresh one.
- **URL helper:** there's no dedicated helper. The standard form, used in 12 places (e.g. `BuildsPhysioPatientBreadcrumbs.php:33`, `ManagesAddPatientCreate.php:109`, `PatientCases.php:56`), is `PatientProfile::getUrl(['patient_id' => EncryptedId::encode($id)], panel: 'physio')`.

## 5. Session

- **Driver:** `redis` (`config/session.php`, `.env:29`). Lifetime `SESSION_LIFETIME=30` minutes idle. `encrypt=false` on dev; prod and staging must be `true` (`.env.example:89`).
- **Logout:**
  - Filament's `LogoutController` calls `logout()`, then `session()->invalidate()` (flushes all data, new id), then `regenerateToken()`.
  - The `Logout` listener (`AppServiceProvider.php:400-409`) also runs `RevokeUserSessionsAction`, which destroys every stored session of that user.
  - The suspended path (`EnsureUserIsPhysioTherapist.php:36-38`), `FilamentRedirectToLogin` and `RejectSoftDeletedAuthenticatedUser` also `invalidate()`.
- **Login:** Fortify's `PrepareAuthenticatedSession` calls `session()->regenerate()`, which keeps the data and only changes the id. Login routes are `guest:web`, so the session carried into login is a guest session or a fresh one after logout or expiry, and holds no physio keys. With the key scoped as `physio.recent_patients.{userId}`, a second therapist on the same browser can never read the first one's list, even in an unexpected flow. **No Login listener is needed.** A test covers logout → login as another therapist.
- **Existing keys to avoid:** `login.id`, `password_reset_user_id` / `password_reset_input` (`PasswordRecoveryController`), the `ContactFormProtection::SESSION_KEY`, the Patient `Reports.php:42` key, plus Laravel's `_token`, `_flash`, `_previous`, `url.intended`, `password_hash_web`. Nothing uses a `physio.` prefix today.
- **Livewire updates carry the session (confirmed).** Livewire 3.8.2 registers `/livewire/update` with `->middleware('web')` (`vendor/livewire/livewire/src/Mechanisms/HandleRequests/HandleRequests.php:23`) and re-applies the page's persistent panel middleware. The session is available there, but this feature never writes from updates.

## 6. Existing "recent" logic

- The Dashboard's "Recent patients" card: `Dashboard::getRecentPatientsProperty` (`app/Filament/Physio/Pages/Dashboard.php:52`) → `PhysioPatientListRepository::recentForTherapist` (`app/Domains/Patients/Repositories/PhysioPatientListRepository.php:267`). It means the **5 most recently created** patients (`orderByDesc('id')`), shown in `dashboard.blade.php:219-234` and tested in `tests/Feature/DashboardTest.php`.
- **Keep it separate.** I won't touch it or reuse its name. The new classes are `RecentPatients*` in their own files, and the session key is `physio.recent_patients.*`.
- No other "last viewed" or "recently opened" logic exists.

## 7. Tests

`docker exec -e PEST_DB_DATABASE=therapist_testing myproject-app-1 php artisan test <file>`, one file at a time. Before running, `pg_stat_activity` showed no connections on `therapist_testing%` and no `artisan test`, pest or paratest process was running in the app container.

| File | Result |
|---|---|
| `tests/Feature/Filament/Shared/PanelPageSearchTest.php` (Admin + Physio render) | 3 passed |
| `tests/Unit/Core/Filament/PanelNavigationSearchIndexBuilderTest.php` | 2 passed |
| `tests/Feature/Security/CspAndAssetUrlFixesTest.php` (includes the search script nonce) | 13 passed |
| `tests/Feature/Filament/Physio/PatientProfilePageTest.php` | **10 passed, 4 failed** (see below) |
| `tests/Feature/Filament/Physio/BreadcrumbComponentTest.php` | 3 passed |
| `tests/Feature/Filament/Physio/CaseDocumentsAndTemplatesPagesTest.php` | 5 passed |
| `tests/Feature/Filament/Physio/CaseSessionEmbedTest.php` | 11 passed |
| `tests/Feature/Filament/Physio/ClinicalTabsDeferredMountTest.php` | 2 passed |
| `tests/Feature/Filament/Physio/PatientCasesSearchTest.php` | 2 passed |
| `tests/Feature/Filament/Physio/PatientMobileFlowTest.php` | 5 passed |
| `tests/Feature/Filament/Physio/PatientSubjectiveInfoBookingTest.php` | 4 passed |
| `tests/Feature/Filament/Physio/PatientMedicalHistoryDocumentsTest.php` | 11 passed |
| `tests/Feature/Security/CrossTenantIdorProtectionTest.php` | 7 passed |
| `tests/Feature/DashboardTest.php` (dashboard "Recent patients" card) | 4 passed |
| **Total** | **82 passed, 4 failed** |

**About the 4 failures.** All 4 are in the `Physio PatientSubjectiveInfo - portal identity field locks` block, and they expect the old notice "Already set". The identity-lock session is replacing that copy right now: `SupportsSubjectivePortalIdentity.php`, `overview-body.blade.php` and `_portal-identity-fields.blade.php` are modified, and `_portal-identity-locked-value.blade.php` is new. The same file passed 14/14 in this morning's identity-lock recon. Nothing in this feature causes them, and I won't touch them.

I skipped `PatientAppointmentsChainBreakdownTest.php`: it's the other session's untracked test.

## 8. Phase 2 plan

1. **Config:** a new `config/physio.php` holding `'recent_patients' => ['limit' => 5]`. No existing Physio or patients config fits: `therapist.php` holds roles and types, and `appointments.php` is the other session's.
2. **Domain** (`app/Domains/Patients`, flat `Interface/IX.php` as in Booking):
   - `Interface/IRecentPatientsRepository` + `Repositories/RecentPatientsRepository::findOpenableByIds(array $ids, int $therapistId)`: one query, `patients` join `users`, the section 3 rule, narrow columns.
   - `Interface/IRecentPatientsService` + `Services/RecentPatientsService`, reading and writing the session through Laravel's `Session` contract:
     - `record(int $patientId)`: move to the front, dedupe, trim to `config('physio.recent_patients.limit')`, no write if nothing changed;
     - `list()`: read the ids, call the repository, keep session order, write back the pruned list if anything was dropped, map to DTOs.
   - `DTO/RecentPatientData`: `id`, `displayName`, `initials`, `fileNo`, `profileUrl`. The URL comes from `PatientProfile::getUrl(…)` with a fresh `EncryptedId::encode`, built in the Action layer so the Service doesn't depend on Filament.
   - `Actions/RecordRecentPatientAction`, `Actions/ListRecentPatientsAction`.
   - Bindings in `PatientsServiceProvider::register()` (decision N3).
3. **Record calls:** one line at each record point in section 2. That's 5 pages, plus `PatientAppointmentsChain` once N2 is cleared.
4. **Endpoint:** `GET /physio-api/recent-patients` in the existing `physio-api` group in `routes/web.php`. An invokable `App\Http\Controllers\Patients\RecentPatientsJsonController` calls `ListRecentPatientsAction` and returns `{ data: [...] }`. It's Physio-only by middleware, and Admin never calls it.
5. **UI:**
   - the shared blade gets an optional `recentPatientsUrl` (default `null`), passed only by the Physio `shell-open`;
   - a new Physio partial holds the "Recent patients" section with an initials avatar, full name and file number, plus its scoped `<style>`;
   - the Alpine changes are additive:
     - `fetch` on each empty-query open, aborting the previous request;
     - the section shows only when the query is empty and the list isn't empty;
     - the arrow keys and Enter cover recent rows, then page rows;
     - a click or Enter uses `Livewire.navigate`.
   - Nothing changes when `recentPatientsUrl` is `null`, so Admin is untouched. Typing hides the section and shows the normal results.
6. **Tests (Pest)** as listed in the brief:
   - service: order, dedupe, trim, per-user key;
   - access pruning: soft-deleted and another therapist's patients are dropped and removed from the session; inactive patients are kept;
   - recording: a mount records once, and Livewire `call`/`set` and saves on the same page don't re-record;
   - logout → login as another therapist gives an empty list;
   - the endpoint returns 403 for Admin and Patient users;
   - the Physio shell renders the recent hook and the Admin shell doesn't;
   - the jsdom/Alpine harness covers the dropdown states (empty query with a list, typing, empty list) and the keyboard;
   - playwright-verify on the local dev DB, with screenshots gitignored and deleted afterwards.
7. Scoped test runs as I go. I'll stop and ask before the two final full-suite runs.

## 9. Decisions that are new because of dev

- **N1. How the list reaches the search bar.** The search is Alpine inside `wire:ignore` in a shell that renders at `LAYOUT_START`, before the page's `mount()`. So a server-rendered list would always miss the patient just opened.
  - (a) **Recommended:** a JSON `GET /physio-api/recent-patients` in the existing `physio-api` group, fetched by Alpine on each empty-query open. It follows the existing `physio.api.exercises` precedent and is Physio-only by middleware. It needs a small edit to `routes/web.php`, which no other session has touched.
  - (b) A Livewire island in the Physio header. That means a new component inside a `wire:ignore` block, which is awkward, and gives no real gain.
- **N2. `PatientAppointmentsChain.php` is in the WhatsApp/chain session's set** (modified now). Recording on that page needs one line after `:96`.
  - (a) You let me add that one line now.
  - (b) I skip that page until their work lands and add it afterwards (recommended if they're still editing `mount()`).
- **N3. `PatientsServiceProvider.php` is now modified by the identity-lock session.** It added the `IPatientIdentityAccessRepository` binding today. The brief puts my two bindings there.
  - (a) **Recommended:** I append two `bind` lines in `register()` and touch nothing else, so the conflict risk is low.
  - (b) I wait until their Phase 2 lands.
- **N4. Patient whose `users` row is soft-deleted** but whose patients row is live. The pages still open it today with `user = null`. **Recommendation:** drop it from the list as well (`users.deleted_at IS NULL` in the same join), because a nameless row is useless. It's 0 rows on dev.
- **N5. Shared search files.** The section has to sit inside the shared dropdown, so `panel-page-search.blade.php` and `panel-page-search-scripts.blade.php` change. The changes are additive and gated on `recentPatientsUrl`; Admin's markup and behaviour stay identical, and a test checks that. The new styles go in a scoped `<style>` in the Physio partial, not in `panel-page-search.css`. Tell me if you'd rather keep the shared files completely untouched. The alternative is a Physio-only copy of the search, which is more code and drifts over time.

**STOP: waiting for your approval before Phase 2.**

## Appendix (added 2026-11-04, Phase 2, read only): `theralinkModalDraftMixin` on `wire:navigate`

I didn't change any code here. I checked these points with Playwright on the local dev app, logged in as therapist 4: the same pages loaded fully, and then reached by `Livewire.navigate` from the dashboard.

**Where it's defined.** `window.theralinkModalDraftMixin` is assigned in `public/js/filament/filament/modal-draft.js:111`. The same file defines `theralinkFindLivewireByName` and `theralinkAppointmentBookingWire`. It's a plain static file, not part of the Vite bundle.

**How it's loaded.** `resources/views/filament/physio/partials/modal-draft-js.blade.php` outputs `<script data-navigate-once src="…/modal-draft.js?v=…">` inline at the include site, inside `@once`. Pages that include it:
- patient pages: `patients/profile.blade.php:5`, `folders/subjective-info.blade.php:5`, `folders/medical-history.blade.php:2`, `cases/detail.blade.php:2`, `folders/appointments-chain.blade.php:19`;
- other pages: `pages/patients`, `appointments`, `analysis`, `exercises`, `exercise-details`, `finance/income-statement`, `settings`, `subscription`, and `partials/exercises-js`.

**Why `wire:navigate` hits it before it exists.** The Physio panel runs in SPA mode (`PhysioPanelProvider.php:141`, `->spa()`). On a navigate, Livewire 3.8.2 does the following (`swapCurrentPageWithNewHtml` / `prepNewBodyScriptTagsToRun`, `vendor/livewire/livewire/dist/livewire.js:8610-8638`):
1. It swaps in the new `<body>` and re-creates each body `<script>` with `createElement` (`cloneScriptTag`, `:8705`). An inline script runs at once. A `src` script is only queued and loads asynchronously.
2. It starts Alpine on the new body straight away, without waiting for body `src` scripts (it only waits for remote scripts in `<head>`).
3. So the page's `x-data` `init()` runs `Object.assign(this, window.theralinkModalDraftMixin({…}))` before `modal-draft.js` has loaded. The mixin is still `undefined`, and `init()` throws `TypeError: window.theralinkModalDraftMixin is not a function`.
4. `data-navigate-once` doesn't help on the **first** visit, because the script hasn't been seen yet. After it loads, later navigates in the same tab find it defined.

The partial's own comment (`modal-draft-js.blade.php:6-10`) moved it inline from `@pushOnce` to narrow this race, but the async load still loses to Alpine.

Probe results (first navigate from the dashboard, compared with a full load):

| Page | Full load | First `wire:navigate` |
|---|---|---|
| Profile | mixin OK; **separate error**, see below | `theralinkModalDraftMixin is not a function` |
| Subjective info | clean | same error (still `undefined` 800 ms later) |
| Medical history | clean | same error |
| Case detail | clean | same error |
| Appointments chain | clean | same error |

**Features that depend on it.** It **isn't** the unsaved-changes warning. That's a separate `Alpine.store('unsavedChanges')`, registered inline by `resources/views/filament/physio/panel-scripts.blade.php` through the panel's `SCRIPTS_AFTER` hook on every page, and `modal-draft.js` never references it.

The mixin is the in-memory **modal draft keeper**:
- it snapshots a modal's Livewire fields into `Alpine.store('formDrafts')` (`panel-scripts.blade.php:13`), with a 400 ms debounce;
- it restores them when the same modal is reopened, and shows a "draft restored" note;
- it handles accidental close versus cancel;
- `livewire:navigating` clears the drafts.

When `init()` throws, everything after the throw is skipped, and every `*Draft*` member the markup calls is undefined. On the profile that means:
- `newCaseDraft*`, `editCaseDraft*` and `bookingDraft*`, i.e. `QueueSave`, `Cancel`, `AccidentalClose`, `PrepareOpen`, `HandleSaved` and `Restore` (`profile.blade.php`, `partials/create-case-modal`, `edit-case-list-modal`, `booking-appointment-form-modal`, `case-form-fields`). They're used by the **New case**, **Edit case** and **Schedule (booking)** modals.
- The `infoOpen`/`casesOpen` preference restore and persist code at the end of `init()`, which never runs.

The other pages break the same way for their own modals: case detail (edit case, session panels), medical history, the subjective-info booking host, and the chain booking. I saw the thrown error in each case. I didn't click through every modal, so the list of broken controls is inferred from the markup references.

Some callers already guard with `typeof window.theralinkModalDraftMixin === 'function'` and apply it later: `pages/patients.blade.php` (`applyAddPatientDraftMixin`), `livewire/session-payment-modal` and `livewire/session-exercise-log-modal`. These callers don't guard: `profile`, `cases/detail`, `folders/medical-history`, `folders/appointments-chain`, `partials/appointment-booking-host-alpine` (subjective info, analysis), `pages/appointments`, `livewire/case-session-panel` and `livewire/session-assigned-templates`.

**Every entry point that navigates into an unguarded page** (anything that reaches it by `wire:navigate` or `Livewire.navigate` on the first visit in a tab):
- **Recent patients rows** (new): `<a wire:navigate>` plus Enter via `Livewire.navigate`, into the profile.
- **Page search** results via `Livewire.navigate`: Appointments, a page that's unguarded and includes the mixin.
- **Breadcrumbs:** `x-laralcn.breadcrumb.link` adds `wire:navigate` automatically (`components/laralcn/breadcrumb/link.blade.php:14`). The patient crumb on the sub-pages goes to the profile (`BuildsPhysioPatientBreadcrumbs.php:33`).
- **Mobile patient cards:** `patients/partials/patients-list-mobile-card.blade.php:34,76`, into the profile.
- **Mobile record nav tabs:** `patients/partials/mobile-record-nav.blade.php:18`, into profile, subjective info, medical history and chain.
- **Profile → appointments chain:** `profile.blade.php:346` and `patient-info-summary.blade.php:199,235`. On a full-loaded profile the mixin is already defined, so this path only breaks if the profile itself was reached by navigate before the script loaded.
- **Cases list rows:** `cases-list-section.blade.php:80-82,159,210-212,266`, into case detail (`Livewire.navigate` and `wire:navigate`).
- **Case detail → case documents:** `cases/detail.blade.php:781,883`. Case documents doesn't call the mixin itself.
- **Analytics patient table:** `pages/partials/analytics-patient-table.blade.php:39`, into the profile.
- **Sidebar and mobile nav:** `x-laralcn.sidebar.menu-button` and `menu-sub-button` add `wire:navigate`, and so does `laralcn/mobile-nav.blade.php:42,71`. They reach Appointments (unguarded) and Patients (guarded).
- **`PatientCases` redirect** with `navigate: true` (`PatientCases.php:55-58`), into the profile.
- **Unsaved-changes "leave" flow:** `panel-scripts.blade.php:95,106` calls `Livewire.navigate(url)` to whatever link was pending.

Not affected:
- the dashboard's "Recent patients" card and "View case" links (plain `href`, full load);
- `PatientSessionDetail` (redirects with `navigate: false`).

**Separate existing issue (seen in the same probe, not the mixin).** A **full load** of the profile logs `Refused to execute inline script … Content Security Policy` and then `theralinkCatalogTypeahead is not defined` / `matches is not defined`. The cause is the `@once <script>` in `patients/partials/case-form-fields.blade.php:3-5`, which has no `nonce`, so the CSP `script-src 'nonce-…'` blocks it. It affects the case title, cause and injury-type typeaheads in the profile's create and edit case modals. I've reported it only and didn't touch it.
