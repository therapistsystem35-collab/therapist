# Patient::injuries() Data Isolation — Recon (Read-Only)

**Date:** 2026-07-23
**Scope:** Confirm the exact state of therapist-side data isolation for injuries/cases on a
patient shared between multiple therapists, before making any fix.
**Rules:** Read-only recon — no code changes.

---

## Executive summary — premise correction

The task brief states `Patient::injuries()` "currently filters only by `user_id`, not
`therapist_id`." **That is no longer true.** The relationship was fixed in two prior commits
(`5615d31`, 2026-06-14, and `2283d38`, 2026-07-02 — both already on `dev`, not part of any
in-progress work) and is already correctly scoped:

```php
// app/Domains/Patients/Models/Patient.php:128-137
public function injuries(): HasMany
{
    $relation = $this->hasMany(Injury::class, 'user_id', 'user_id');

    if ($this->exists && $this->therapist_id !== null) {
        return $relation->where('injuries.therapist_id', $this->therapist_id);
    }

    return $relation->whereColumn('injuries.therapist_id', 'patients.therapist_id');
}
```

This is exercised by a dedicated regression test,
`tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php`, covering exactly the
shared-patient / two-therapist scenario the task describes, plus `listForPatient()` in
`InjuryRepository` (also correctly double-filters `user_id` + `therapist_id`, also tested).

**The real, still-open gap is narrower and lives one layer down**, in single-record
lookup/authorization paths that bypass the therapist-scoped relationship and query the
`injuries` table by `user_id` alone. Two concrete findings:

1. **`AuthorizesPhysioPatientAccess::authorizeCaseBelongsToPatient()`** — the `abort_unless`
   ownership gate used in `PatientCaseDetail::mount()` and `PatientSessionDetail::mount()` — checks
   only `injuries.user_id`, never `therapist_id`. It currently causes **no data leak** in practice
   (see call-chain analysis below) but is a dead/misleading authorization check and a landmine for
   any future caller that doesn't get the same incidental protection.
2. **`AppointmentService`** (`create()`, `update()`, `linkSession()`) — raw `Injury::where('id',
   ...)->where('user_id', ...)->exists()` checks with **no therapist_id filter and no safety net**.
   This is a genuine, currently-exploitable isolation gap: a therapist can attach an appointment or
   workout-session link to another therapist's case on a shared patient.

Everything else that reads a patient's injuries (profile pages, exports, analytics, patient
portal) is already correctly therapist-scoped. Details below.

---

## 1. `Patient::injuries()` — confirmed current behavior

**File:** `app/Domains/Patients/Models/Patient.php:128-137` (shown above).

- Base join: `injuries.user_id = patients.user_id`.
- **Additional filter always applied**: `injuries.therapist_id = <this Patient row's therapist_id>`
  (either as a literal bound value when `$this` is a loaded model, or as a `whereColumn` when
  building the relation off an unsaved/query-builder context).
- Also used at `Patient.php:181` (`getIsActiveAttribute()` computed status) — correctly inherits
  the same scoping.
- `git blame` confirms both lines are committed history (`najdihussein2025`, 2026-06-14;
  `ali`, 2026-07-02), not uncommitted/WIP — `git diff HEAD` on this file is empty.

**Why `user_id` alone would have been unsafe:** `patients` has a unique constraint on
`(user_id, therapist_id)` (`patients_user_therapist_unique`,
`database/migrations/2026_04_29_000002_create_patients_table.php:51`) — the same patient
`user_id` can have multiple `Patient` rows, one per therapist, by design (multi-professional
sharing). `injuries.user_id` alone therefore spans every therapist who has ever opened a case for
that patient.

## 2. `Injury` model and `therapist_id` reliability

**File:** `app/Domains/Injuries/Models/Injury.php`; table `injuries`
(`database/migrations/2026_04_29_000013_create_injuries_table.php:13-34`).

- `therapist_id`: `foreignId()->constrained('users')`, **not nullable** — schema-level guarantee,
  cannot be null.
- No global scopes on `Injury` (no `booted()` / `addGlobalScope`) — all isolation is ad hoc per
  query site, which is exactly why the two gaps below exist.
- `Injury::patient()` (`belongsTo(Patient::class, 'user_id', 'user_id')`) matches on `user_id`
  only — resolving this relation on a shared patient can return the wrong therapist's `Patient`
  row. Not currently invoked anywhere that matters for authorization (spot-checked call sites),
  but worth knowing if it's used later.
- `User::patientInjuries()` (`app/Domains/Users/Models/User.php:325-328`,
  `hasMany(Injury::class, 'user_id')`) is also unscoped by therapist — not currently called from
  any therapist-facing controller/page (grep found no call sites in `app/Filament` or
  `app/Http/Controllers`), so out of live scope, but flagging for awareness.

**Population path (confirmed reliable):**
`app/Domains/Injuries/Services/InjuryService.php:41-71` `createForPatient()` sets
`$therapistUserId = (int) auth()->id()` unconditionally — the DTO's therapist id is not
caller-controlled at this layer. `InjuryRepository::createForPatient()`
(`app/Domains/Injuries/Repositories/InjuryRepository.php:14-29`) persists that value directly.
Every production request-path creation goes through this service. Seeders/factories
(`PatientSeeder.php`, `InjuryFactory.php`, etc.) set `therapist_id` explicitly and are test/demo
data only, not a production bypass.

**Conclusion:** `injuries.therapist_id` is trustworthy data to filter on.

## 3. Call-site map for injuries/cases reads

### Already correctly therapist-scoped (no action needed)

| Site | Mechanism |
|---|---|
| `Patient::injuries()` / `is_active` (`Patient.php:128,181`) | relationship filter, §1 |
| `InjuryRepository::listForPatient()` (`InjuryRepository.php:31-39`) | `where('user_id', ...)->where('therapist_id', ...)` |
| `InjuryService::findForPatient()` (`InjuryService.php:78-88`) | see §3a below — wraps the unscoped repo method with a therapist-membership check |
| `AnalyticsRepository::injuriesForTherapist()` (`AnalyticsRepository.php:622-624`) | joins `injuries`→`patients`, filters `patients.therapist_id` |
| `PatientRepository::describeRelationshipClinicalData()` (`PatientRepository.php:762-763`) | filters `user_id` + `therapist_id` |
| `ExportPatientRecordAction` (`:72`), patient portal `TherapistDetail`, `Reports.php`, `PatientPortalService.php:52` | all go through `$patient->injuries()` on an already-therapist/patient-scoped `Patient` row, or the patient's own portal view (not a therapist-isolation concern) |
| `PhysicalAssessmentService::save()` / `findByInjury()` (`:28,44-49`) | calls `IInjuryService::findForPatient()` **and** independently re-checks `(int) $injury->therapist_id !== $therapistUserId` before use — double-guarded |

### 3a. Why `IInjuryService::findForPatient()` is safe despite the repo method being unscoped

```php
// app/Domains/Injuries/Services/InjuryService.php:78-88
public function findForPatient(int $injuryId, int $patientUserId): ?Injury
{
    $caseBelongsToTherapist = $this->injuryRepository
        ->listForPatient($patientUserId, (int) auth()->id())
        ->contains(fn (Injury $injury): bool => (int) $injury->id === $injuryId);

    if (! $caseBelongsToTherapist) {
        return null;
    }

    return $this->injuryRepository->findForPatient($injuryId, $patientUserId);
}
```

Every therapist-facing consumer (`PatientCaseDetail.php:155,197`, `PatientSessionDetail.php:179,230`,
`PatientCases.php:419` via `findOwnedCase()`) calls `app(IInjuryService::class)->findForPatient(...)`
— i.e. this service method, **not** `InjuryRepository::findForPatient()` directly (confirmed via
`grep -rn "findForPatient"` — the repository method's only caller is this service method, and the
service always pre-checks membership via `listForPatient()`, which is therapist-scoped). So a
therapist requesting another therapist's case id for a shared patient gets `null` → the calling
`mount()`/method does `abort(404)`. **No case data is returned.**

`InjuryRepository::findForPatient()` being unscoped is intentional-by-convention here (it's a raw
fetch used only after the service has already authorized), and is tested as such —
`tests/Unit/Domains/Injuries/Repositories/InjuryRepositoryTest.php` explicitly tests
cross-*patient* isolation on this method but not cross-*therapist*, matching its actual contract.

### 3b. Confirmed gap #1 — dead ownership check (no current leak, but should be fixed)

`app/Core/Support/Traits/AuthorizesPhysioPatientAccess.php:30-39`:

```php
protected function authorizeCaseBelongsToPatient(int $caseId, int $patientUserId): void
{
    abort_unless(
        DB::table('injuries')->where('id', $caseId)->where('user_id', $patientUserId)->exists(),
        403
    );
}
```

Called in `PatientCaseDetail::mount()` (`:152`) and `PatientSessionDetail::mount()` (`:176`),
**before** the safe `findForPatient()` call. Today: passes for another therapist's case on a
shared patient (no `therapist_id` filter) → falls through to `findForPatient()` → returns `null`
→ `abort(404)`. Net effect is correct (no data disclosure), but:
- The 403-vs-404 inconsistency is a minor info-disclosure/UX smell (this check is supposed to be
  the 403 gate per the codebase's own established pattern, and currently never fires for this
  case).
- It is fragile defense-in-depth — it does its job in name only; the actual protection lives
  entirely in `InjuryService::findForPatient()`'s incidental `auth()->id()` check, which is a
  hidden coupling a future refactor could easily break without any test catching it (no test
  exercises `authorizeCaseBelongsToPatient()` for cross-therapist same-patient directly — see §5).

### 3c. Confirmed gap #2 — live, unguarded (`AppointmentService`)

`app/Domains/Appointments/Services/AppointmentService.php` — three raw checks, **not** using
`IInjuryService` at all, so no safety net:

- `create()` (`:47-53`): `Injury::where('id', $data->injuryId)->where('user_id', $patient->user_id)->exists()`.
- `update()` (`:99-109`): same pattern, `$patientUserId` fetched separately from `Patient`.
- `linkSession()` (`:260-273`): compares `Injury`'s `user_id` (via `injury_id` on the session) to
  the appointment's patient `user_id` — again `user_id`-only, no `therapist_id` anywhere in this
  method.

`$patient` in `create()`/`update()` **is** already confirmed to belong to the requesting
therapist (`Patient::where('id', ...)->where('therapist_id', $therapistId)`), but the injury-id
check that follows only re-uses `$patient->user_id`, not `$data->therapistId`/`$therapistId`. On a
shared patient, a therapist can supply another therapist's `injury_id` and it will validate as
"belongs to patient" — allowing an appointment/workout-session to be linked to a case the
requesting therapist doesn't own. This domain (Appointments) is adjacent to, not literally inside,
`Patient`/`Injury` — flagging for a scope decision at the phase gate rather than assuming it's
in-scope.

### 3d. Adjacent, out-of-scope-for-now observations

- `SessionService::resolveCase()` (`:103-109`) and `SessionExerciseService` do unscoped
  `Injury::query()->find($injuryId)` with no ownership check at that layer — relies entirely on
  the caller (Livewire mount, already-validated `caseId`) having authorized first. Given
  `PatientCaseDetail`'s `#[Locked]` properties (see §4) and the mount()-time authorization, this
  is currently safe in practice for the request paths inspected, but it's a "trust the caller"
  pattern worth knowing about, not something this task's scope requires touching.
- Patient portal (`app/Filament/Patient/Pages/CaseDetail.php:36-64`) is unaffected — it's the
  patient's own view, uses a different (already-correct) compound check, and per the task is out
  of scope unless overlap is found (none was).

## 4. Livewire tamper-surface check

Both `PatientCaseDetail` and `PatientSessionDetail` mark `patientId`/`caseId` (and
`deletingDocumentId`) `#[Locked]`, set only in `mount()` after authorization. `PatientCases`
likewise locks `patientId`. This means the client cannot rewrite these ids between requests to
smuggle a different case/patient into a later action call — the only attack surface is the
initial `mount()` authorization itself (§3b/3c), not a wire-payload tamper after the fact.

## 5. Patient-linking flow — no separate "accepted" gate needed

`app/Domains/Patients/Services/PatientService.php:47-196` `createForTherapist()`: when linking an
existing user (`$existingUserId !== null`), a new `patients` row is created **synchronously and
immediately active** — no draft/pending state gates the link itself. The only pending/accepted
status in this flow, `reports_access_status` (`Pending`/`Approved`/`Declined`/`NotApplicable`,
gated via `abort_unless` in `app/Filament/Patient/Pages/CaseDetail.php:57-60`), governs **only**
whether the patient-portal user allows that therapist to see report PDFs/emails — it has no
bearing on whether the *therapist* can see the patient's injuries, and nothing in the
therapist-facing pages (`PatientCaseDetail.php`, `PatientCases.php`) reads it.

**Answer to the recon question:** a newly-linked therapist is already correctly prevented from
seeing a previously-linked therapist's injuries — not because of any pending/accepted gate, but
structurally, because `Patient::injuries()` (§1) and `listForPatient()`/`InjuryService::findForPatient()`
(§3a) scope by the *new* therapist's own `therapist_id`, which has no rows for the old therapist's
cases regardless of link/accept status. No additional gating is needed here.

## 6. Test coverage inventory (files that will be affected by any fix)

**Directly on the fix surface:**
- `tests/Unit/Domains/Injuries/Repositories/InjuryRepositoryTest.php` — tests `findForPatient()`
  (cross-*patient* only) and `listForPatient()` (cross-*therapist*, already correct). If
  `findForPatient()`'s signature changes to add `$therapistUserId`, every test/call site here and
  in `PhysicalAssessmentService`, `PatientCaseDetail`, `PatientSessionDetail`, `PatientCases`,
  `InjuryService` needs updating (see full caller list in §3a).
- `tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php` — existing regression
  precedent for the shared-patient scenario; a fix should not need to change this file, only add
  siblings for the single-record paths.

**No test currently exercises `authorizeCaseBelongsToPatient()` or `AppointmentService`'s
injury-ownership checks for the cross-therapist-same-patient scenario** — confirmed via grep, no
hits combining two `therapist_id`s + shared `user_id` + `authorizeCaseBelongsToPatient` or
`AppointmentService` in the same test file. This is the coverage gap Phase 3 needs to close.

**Broader files referencing `Injury`/injuries** (for blast-radius awareness, not all directly
affected): `CreateCaseActionTest`, `CloseCaseActionTest`, `DeleteCaseActionTest`,
`UpdateCaseActionTest`, `DeleteInjuryDocumentActionTest`, `UploadInjuryDocumentActionTest`,
`InjuryEncryptionTest`, `InjuryDocumentRepositoryTest`, `ComputedPatientStatusTest`,
`PatientActiveStatusTest`, `PatientListPaginationTest`, `PendingFollowUpTest`,
`ClosedCaseReadOnlyTest`, `PatientCasesSearchTest`, `PatientProfilePageTest`,
`PhysioPatientsSplitFilterTest`, `AnalysisInactivePatientsTest`, `AppointmentsPageTest`,
`ExercisesPageTest`, `CaseDetailExerciseAttachmentsTest`, `PatientCaseReportDownloadTest`,
`PatientDashboardTest`, `PatientReportViewTest`, `PatientSessionReportDownloadTest`,
`AdminExerciseDetailsPageTest`, `AdminPatientsPageTest`, `AdminPatientsSplitFilterTest`,
`AdminTherapistDeleteGuardTest`, `Batch2ValidationFixesTest`, `ClosedCaseMutationGuardTest`,
`PatientActivateDeactivateTest`, `UnlinkPatientPhaseCTest`, `CaseClosedReportEmailTest`,
`SendMonthlyNeglectedCasesReportCommandTest`, `EncryptExistingPatientDataCommandTest`,
`DirectExportTest`, `AnalyticsRepositoryTest`, `AppointmentScheduleModelTest`,
`AppointmentRepositoryTest`, `AppointmentServiceTest`, `CreateSessionActionTest`,
`DeleteSessionActionTest`, `SessionRepositoryTest`, `FormEntryRepositoryTest`,
`CheckTherapistDeletableActionTest`, `FuzzyNameSearchTest`. Only `AppointmentServiceTest` and
`InjuryRepositoryTest` are expected to need actual changes if §3b/3c are fixed; the rest are
listed because they touch the same models and should simply be re-run for regressions.

## 7. Quiet-tree / baseline verification

- `git status --short` confirms none of the files in this recon's fix surface (`Patient.php`,
  `Injury.php`, `InjuryRepository.php`, `IInjuryRepository.php`, `InjuryService.php`,
  `IInjuryService.php`, `AuthorizesPhysioPatientAccess.php`, `PatientCaseDetail.php`,
  `PatientSessionDetail.php`, `PatientCases.php`, `AppointmentService.php`) are touched by the
  concurrent subscription/AI-addon work. The one Patients-domain file already modified,
  `MonthlyNeglectedCasesReportService.php`, only adds a feature-access/lockout gate to a monthly
  mailer — unrelated to injury data scoping (diff inspected directly).
- **A `php artisan test` process was actively running in the `app` container at the time recon
  started** (PID 81978/81983/82003, `docker compose exec -T app php artisan test`), started by the
  concurrent task. It finished mid-recon (377s run). Its two output files
  (`/tmp/baseline-second-full-suite.txt` and `-complete.txt`, ~90s apart) **disagree with each
  other** — 45 failed/3 skipped/2300 passed (13210 assertions) vs. 28 failed/3 skipped/2317 passed
  (13311 assertions) — indicating the tree was still being actively edited during that window.
  **Neither file was used as this task's baseline.**
- Confirmed the working tree was static (`git status --short` diffed identically across a 3s
  window) before starting a fresh baseline run.
- Kicked off my own full-suite run (`docker compose exec -T app php artisan test --colors=never`)
  once the concurrent process had exited and the tree was confirmed static; result will be
  reported alongside a second consecutive run before Phase 2 starts, so the fix has a trustworthy
  pre-change reference (the two pre-existing files above are not reliable enough to use).

---

## Recommended fix scope (for phase-gate discussion, not yet implemented)

1. **In scope, minimal:** thread `$therapistUserId` into `AuthorizesPhysioPatientAccess::authorizeCaseBelongsToPatient()`
   and `InjuryRepository::findForPatient()` / `IInjuryRepository` / `InjuryService::findForPatient()` /
   `IInjuryService`, so the repo-level check matches `listForPatient()`'s existing
   `user_id` + `therapist_id` pattern, and the trait's `abort_unless` actually enforces what its
   name claims. Update all confirmed call sites (§3a caller list).
2. **Flagged, needs your call:** `AppointmentService` create/update/linkSession — real gap, but a
   different domain (Appointments, not Injuries). Task's exclusion list doesn't name this file, and
   it's not a "duplicate/parallel query path" of `Patient::injuries()` in the strict sense so much
   as a related consumer of `injuries.user_id`. Recommend fixing it in the same pass since it's the
   only *currently exploitable* gap found, but confirming with you first since it's arguably outside
   "Patient/Injury data scoping" as literally scoped.
3. **Not needed:** no change to `therapist_id` population logic (§2), no change to the
   patient-linking/accept flow (§5) — both already correct.

**STOP — awaiting review before Phase 2.**
