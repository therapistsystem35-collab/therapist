# Task 3 — Template Assignment + `form_entries` Schema Fix: Phase 1 Recon

Date: 2026-07-29  
Scope: read-only recon before building assignment mechanism and fixing
`form_entries` cardinality. Task 1 removed `injuries.template_id`; Task 2 added
`templates.is_active` and field archival guards.

Baseline reference (Task 2 targeted run): **46 passed, 0 failed, 0 skipped**.

---

## 1. Current `form_entries` unique constraint

### Migration source

File: `database/migrations/2026_04_29_000031_create_form_entries_table.php`

```php
$table->unique('injury_id');  // line 23
```

### Constraint name

Laravel names this **`form_entries_injury_id_unique`** (table + column + `_unique` suffix).
No later migration alters this index.

### What it enforces today

- For any **non-null** `injury_id`, at most **one** `form_entries` row may exist with that value.
- **`template_id` is not part of the constraint** — a case cannot have a second entry even for a different template.
- **`session_id` has no unique constraint** — many entries per session are already allowed at the DB level.
- PostgreSQL allows **multiple rows with `injury_id IS NULL`** under a single-column unique index (NULLs do not collide).

### Current column shape (unchanged since creation)

| Column | FK / notes |
|---|---|
| `template_id` | → `templates`, nullable, `nullOnDelete()` |
| `patient_user_id` | → `users`, nullable, `nullOnDelete()` |
| `injury_id` | → `injuries`, nullable, **`cascadeOnDelete()`**, **unique** |
| `session_id` | → `workout_sessions`, nullable, `nullOnDelete()` |
| `therapist_id` | → `users`, nullable, `nullOnDelete()` |
| `filled_at` | nullable timestamp |
| `timestamps` | |

### Code/tests that rely on “one FormEntry per case”

| Location | Relies on one-per-case? | Notes |
|---|---|---|
| `FormEntryRepository::listForCase()` | **No** — returns `where('injury_id', $id)->get()`; already supports a collection | Would benefit from multiple rows once constraint drops |
| `FormEntryRepository::createWithAnswers()` | **No** — plain `create()` | No upsert / `firstOrCreate` |
| `FormEntryService::createEntry()` | **No** — always creates; sets `filled_at => now()` | Couples “create” with “filled now”; no second row attempted |
| `CreateFormEntryAction` / tests | **No** — patient-level tests use `injury_id: null`; case tests never create two rows for same injury | |
| `FormEntryRepositoryTest` “does not list case entries when listing for a different case” | **No** — one entry on `case1`, asserts `case2` is empty | Still valid with many entries per case |
| `DemoClinicalSeeder` | **Incidental** — creates **one** case-level entry per demo injury | Still valid; does not assert uniqueness |
| `ExportPatientRecordAction` | **No** — loads all `FormEntry` rows for patient | More rows = more export data, not a break |
| `PatientProfile::$assessmentsCount` | **No** — counts all entries for patient | |
| Upsert / `firstOrCreate` on `form_entries` | **None found** in `app/` or `tests/` | |

**Conclusion:** Loosening the constraint is **not expected to break existing tests or application logic**. Nothing encodes one-per-case as intentional product behavior — it is a **schema accident** that has never been exercised as a second-insert guard in PHP (because no code path assigns twice to the same case today).

**Implicit blocker:** Any future “assign again” call would currently fail at the DB with a unique violation on `form_entries_injury_id_unique` — not caught by tests because that path does not exist yet.

---

## 2. Recommended new constraint shape

### Rejected options (explicit)

| Option | Verdict | Why |
|---|---|---|
| **`UNIQUE (template_id, injury_id)`** | **Reject** | Blocks filling the **same template twice on the same case** over time (e.g. weekly pain check-ins). Conflicts directly with “same template many times” requirement. |
| **`UNIQUE (template_id, session_id)`** | **Reject** | Same problem for sessions. |
| **`UNIQUE (template_id, injury_id, DATE(filled_at))`** or similar time-bucket | **Reject** | Still blocks multiple intentional same-day re-assignments; couples uniqueness to fill time rather than assignment intent; hard to define correctly for unfilled rows (`filled_at` null). |
| **Composite unique “same request” dedup** | **Reject for DB** | No stable request-id column exists; accidental double-click dedup belongs in **application/idempotency** layer (Task 4 UI), not a permanent uniqueness rule that blocks legitimate re-fills. |

### Recommendation — **drop the unique index; add non-unique indexes only**

**Phase 2 migration:**

1. `dropUnique(['injury_id'])` — removes `form_entries_injury_id_unique`.
2. Add **non-unique** indexes for query paths (if not already covered by FK indexes):
   - `index('injury_id')` — list assignments for case
   - `index('session_id')` — list assignments for session
   - Optional composite: `index(['injury_id', 'template_id'])` and `index(['session_id', 'template_id'])` for listing/filtering only (**not unique**)

**Cardinality after change:**

- Many `form_entries` per case (many templates, many repeats of same template).
- Many `form_entries` per session (already true in practice).
- Patient-level entries unchanged (`injury_id` and `session_id` both null).

**Optional application rule (not DB):** Enforce mutual exclusivity of scope in the service layer when assigning — case assignment sets `injury_id`, `session_id = null`; session assignment sets `session_id`, `injury_id = null` (matches existing repository filters: `listForCase` uses `whereNull('session_id')`).

---

## 3. `WorkoutSession` model — `formEntries()` relation

### Re-verified (post–Task 1)

File: `app/Domains/Sessions/Models/WorkoutSession.php` (83 lines)

**Existing relations:** `injury()`, `therapist()`, `documents()`, `sessionExercises()`, `exercises()`.

**Missing:** any reference to `FormEntry` or `formEntries()`.

**FK already exists:** `form_entries.session_id` → `workout_sessions.id` (`nullOnDelete()`).

**Mirror of `Injury`:**

```php
// Injury.php lines 74–77 (exists today)
public function formEntries(): HasMany
{
    return $this->hasMany(FormEntry::class);
}

// WorkoutSession — to add in Phase 2
public function formEntries(): HasMany
{
    return $this->hasMany(FormEntry::class, 'session_id');
}
```

Requires: `use App\Domains\Templates\Models\FormEntry;` on `WorkoutSession`.

Note: `WorkoutSession` currently lacks `declare(strict_types=1);` — out of scope for Task 3 unless touched for other reasons; adding the relation only is sufficient.

---

## 4. Assignment representation — Option A vs Option B

### Target requirements (from brief)

- Assign template to **Case** or **Session**.
- Same template **many times** across cases/sessions (trend history).
- Per assignment: **one evolving record** — autosaved, editable (Task 4); not versioned.
- **Multiple templates** per case/session simultaneously.

### Option A — `form_entries` row **is** the assignment record

**Model:** One `FormEntry` row = one assignment instance. Distinction:

| State | Suggested columns |
|---|---|
| Assigned, not yet filled | `filled_at = null`, optional new `assigned_at = now()` |
| Filled / in progress | `filled_at` set on first save; `FormAnswer` rows created/updated on same entry (Task 4) |

**Pros**

- Reuses existing table, model, repository list methods (`listForCase`, `listForSession`, `listForPatient`).
- Natural fit for “one editable record per assignment” — the row ID is the stable handle for autosave.
- Same template twice on same case = **two rows** (two assignment instances) once unique constraint is dropped.
- Aligns with Task 2: inactive templates hidden from picker but existing rows still load by ID.

**Cons**

- “Assignment” and “first fill” share one table — requires clear `filled_at` / `assigned_at` semantics and separate **assign** vs **save answers** service methods (today `createEntry()` always sets `filled_at => now()` and creates answers in one shot).
- Patient-level entries use the same table (both FKs null) — scope rules must stay explicit in assign methods.

### Option B — separate assignment table + `FormEntry` on first save

**Model:** e.g. `template_assignments` with `template_id`, nullable `injury_id`, nullable `session_id`, `assigned_at`, `therapist_id`, optional `form_entry_id` once filled.

**Pros**

- Explicit “attached but empty” lifecycle.
- Could enforce assignment metadata without touching `form_entries` shape.

**Cons**

- New table, model, repository, migrations, and join queries for Task 4 fill screen.
- “One evolving record” still needs a `FormEntry` anyway for answers — assignment row becomes mostly a pointer.
- Duplicates the dual-FK pattern already on `form_entries`.
- More moving parts for duplicate-template-over-time (assignment row + entry row per instance).

### Recommendation — **Option A**

**Justification:** The target flow’s unit of work is “one assigned template instance you keep editing” — that maps 1:1 to a `FormEntry` primary key plus `FormAnswer` children. Option B adds a parallel entity without removing complexity from `form_entries`. Task 1 already removed the erroneous `injuries.template_id` single-FK; **`form_entries.injury_id` / `session_id` are the intentional assignment anchors** — they just need cardinality fixed and an explicit assign API.

**Phase 2 shape (Option A) — suggested additions**

| Piece | Purpose |
|---|---|
| Migration: drop unique + optional `assigned_at` on `form_entries` | Record when template was attached; `filled_at` remains “first save / last meaningful fill” (Task 4 can refine) |
| `AssignTemplateToCaseAction` / DTO | Creates `FormEntry` with `injury_id`, `session_id = null`, `filled_at = null`, validates template `is_active` + level |
| `AssignTemplateToSessionAction` / DTO | Creates row with `session_id`, `injury_id = null` |
| `FormEntryService::assignToCase()` / `assignToSession()` | Service guards: template exists, `is_active === true`, template level matches scope, therapist/case ownership (policy/service checks) |
| List methods | Reuse `listForCase` / `listForSession` (possibly rename alias `listAssignmentsForCase` in service for Task 4 clarity) |
| Inactive template | **New assign:** reject if `!$template->is_active`. **Existing row:** still loadable via `findWithAnswers($id)` (Task 2 picker vs direct-ID split) |

**Trade-off acknowledged:** Option A conflates “assigned” and “filled” in one table; mitigated by nullable `filled_at` + dedicated assign method that creates **zero** `FormAnswer` rows until Task 4 save/autosave runs.

---

## 5. Regression test inventory

### Must re-run after Phase 2 (targeted)

| File | FormEntry relevance | Expected impact |
|---|---|---|
| `tests/Unit/Domains/Templates/Repositories/FormEntryRepositoryTest.php` | Direct | **Pass unchanged** — no one-per-case assertion; add new tests for multiple entries same case |
| `tests/Unit/Domains/Templates/Actions/CreateFormEntryActionTest.php` | Direct | **Pass unchanged** — patient-level creates only |
| `tests/Unit/Domains/Templates/Encryption/FormAnswerEncryptionTest.php` | Uses `CreateFormEntryAction` | **Pass unchanged** |
| `tests/Unit/Domains/Templates/Services/TemplateServiceGuardTest.php` | Uses `CreateFormEntryAction` for answered-data fixtures | **Pass unchanged** |
| `tests/Unit/Domains/Templates/Actions/DeleteCustomTemplateActionTest.php` | Creates FormEntry+answers for guard test | **Pass unchanged** |

### Checked — no FormEntry usage

| File | Result |
|---|---|
| `tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php` | **No** `FormEntry` / `form_entries` references |
| `tests/Unit/Domains/Sessions/**` | **No** `FormEntry` references; session cardinality tests are for `WorkoutSession` / `SessionExercise`, not form entries |

### Feature / integration tests touching FormEntry (secondary)

| File | Notes |
|---|---|
| `tests/Feature/Domains/Patients/UnlinkPatientPhaseCTest.php` | Creates one FormEntry; asserts still exists after unlink — unaffected |
| `tests/Feature/Console/EncryptExistingPatientDataCommandTest.php` | Single FormEntry fixture — unaffected |
| `tests/Feature/Exports/DirectExportTest.php` | Passes empty `formEntries` collection — unaffected |

### New tests required in Phase 2 (from brief)

- Assign same template twice to same case → **two rows**, independent IDs.
- Assign different templates to same case → succeeds.
- Assign to session independent of case.
- Inactive template → assign throws; existing assigned row still resolvable by ID.

### Suggested targeted test command (Phase 2)

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Templates/ \
  tests/Unit/Domains/Injuries/ \
  tests/Unit/Domains/Sessions/ \
  tests/Feature/Filament/Physio/TemplatesListPageTest.php \
  tests/Feature/Filament/Admin/TemplatesPageTest.php
```

---

## Phase 2 preview (pending Gate 1 approval)

If Option A + “drop unique only” are approved:

1. Migration: drop `form_entries_injury_id_unique`; add non-unique indexes; optional `assigned_at`.
2. `WorkoutSession::formEntries()`.
3. Assign DTOs + Actions + `FormEntryService` assign methods with `is_active` guard.
4. Tests listed above + new assignment cardinality tests.
5. **Do not** build Filament fill UI (Task 4).

---

## STOP GATE 1

**Phase 2 is blocked** until Najdi approves:

1. **Constraint shape:** drop `form_entries_injury_id_unique` only; no replacement unique on `(template_id, injury_id)` or similar.
2. **Assignment representation:** **Option A** (`form_entries` as assignment record with nullable `filled_at` / optional `assigned_at`).

Upon approval, implement Phase 2 and append **Phase 2 — Result** to this file.

---

## Phase 2 — Result

**Status:** Complete — Gate 2 ready for review.

**Targeted test run:**

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Templates/ \
  tests/Unit/Domains/Injuries/ \
  tests/Unit/Domains/Sessions/ \
  tests/Feature/Filament/Physio/TemplatesListPageTest.php \
  tests/Feature/Filament/Admin/TemplatesPageTest.php
```

**Result:** **124 passed, 0 failed, 0 skipped** (342 assertions).

---

### Schema migration

File: `database/migrations/2026_07_29_000003_fix_form_entries_assignment_schema.php`

- Dropped `form_entries_injury_id_unique` — many entries per case now allowed.
- Added **`assigned_at`** (NOT NULL after backfill from `COALESCE(filled_at, created_at)`).
- Added non-unique indexes: `injury_id`, `session_id`, `(injury_id, template_id)`, `(session_id, template_id)`.

---

### Assignment API (Option A)

| Piece | Path |
|---|---|
| DTOs | `AssignTemplateToCaseData`, `AssignTemplateToSessionData` |
| Actions | `AssignTemplateToCaseAction`, `AssignTemplateToSessionAction` |
| Exception | `TemplateCannotBeAssignedException` |
| Service | `FormEntryService::assignToCase()`, `assignToSession()` |
| Repository | `FormEntryRepository::createAssignment()` |

**Assign row shape:**

| Column | Case assign | Session assign |
|---|---|---|
| `template_id` | from DTO | from DTO |
| `injury_id` | from DTO | **null** (hard guard) |
| `session_id` | **null** (hard guard) | from DTO |
| `patient_user_id` | derived from `injury.user_id` | derived from `session.injury.user_id` |
| `therapist_id` | acting therapist (`therapistUserId`) | acting therapist |
| `assigned_at` | `now()` — **required** | `now()` — **required** |
| `filled_at` | null (unfilled until Task 4) | null |

**Guards enforced in service + repository:**

1. Template exists and `is_active === true` (inactive → throw; existing rows still load via `findWithAnswers`).
2. Level match: `TemplateLevel::Case` for case, `TemplateLevel::Session` for session.
3. Ownership: `injury.therapist_id === therapistUserId` / `session.therapist_id === therapistUserId`.
4. Mutual exclusivity: repository refuses both `injury_id` and `session_id` non-null.

**`createEntry()` (patient/filled path):** now sets `assigned_at` alongside `filled_at` for filled-at-create entries.

**Model:** `FormEntry` — `assigned_at` added to fillable + casts.

**Relation:** `WorkoutSession::formEntries()` added (mirrors `Injury::formEntries()`).

---

### New tests

File: `tests/Unit/Domains/Templates/Services/FormEntryAssignmentTest.php` (12 cases)

| Test | Covers |
|---|---|
| Same template twice on same case | Two independent rows |
| Different templates same case | Both listed |
| Session assign independent of case | Scope separation |
| Inactive template rejected | New assign blocked; existing row loadable |
| Session template → case | Level mismatch (session→case) |
| Case template → session | Level mismatch (case→session) |
| Both FKs set | Mutual exclusivity hard guard |
| Case assign | `patient_user_id` + `therapist_id` populated, `assigned_at` set, `filled_at` null |
| Session assign | Same derivation from session's injury |
| Intruder on case | Ownership guard |
| Intruder on session | Ownership guard |
| `WorkoutSession::formEntries()` | Relation wired |

**Fixture updates:** all direct `FormEntry::create()` calls in tests/seeder now include `assigned_at`.

---

### Explicit recon-to-implementation notes (five Gate 1 additions)

1. **`assigned_at` required** — NOT NULL column; assign methods always set it; repository throws if missing.
2. **Case/session mutual exclusivity** — hard guard in `createAssignment()`; assign methods never set both FKs.
3. **Level matching** — explicit tests both directions (case→session and session→case rejection).
4. **`patient_user_id` / `therapist_id`** — always populated on assign; patient derived from owning case/session injury, therapist from acting user (not left null).
5. **Ownership guard** — explicit intruder tests for case and session; same therapist-scoping pattern as Task 2 deactivate ownership.

---

### Not in scope (deferred)

- ~~Task 4 fill UI / autosave~~ → **Task 4 Phase 2 complete** (see `task-4-fill-screen-recon.md`)
- Git commits

---

## Task 3 close-out — `createEntry()` audit (requested post-Phase 2)

**Question:** Is `createEntry()` only ever called with `injury_id` / `session_id` null (patient-level), never as a back-door bypass of `createAssignment()`'s guards?

**Answer: Confirmed — re-verified against the current codebase (2026-07-29).**

### Search performed (current repo)

```bash
rg -n "CreateFormEntryAction|createEntry\(" /home/user/myproject --glob '*.php'
ls app/Filament/Physio/Patients/Pages/   # PatientAssessments.php absent
```

### Production callers today: **none**

`PatientAssessments.php` was **deleted in Task 1** (confirmed: file absent from `app/Filament/Physio/Patients/Pages/`; `PatientAssessmentsPageTest.php` also absent). It is **not** a current production caller.

The only live call chain is infrastructure:

| Symbol | Role |
|---|---|
| `CreateFormEntryAction::execute()` | Thin wrapper |
| `FormEntryService::createEntry()` | Implementation + hard guard |
| `IFormEntryService::createEntry()` | Interface |

Nothing under `app/Filament/`, `app/Http/`, or other presentation layers invokes `CreateFormEntryAction` or `FormEntryService::createEntry()` today.

Case/session assignment in production goes exclusively through `assignToCase()` / `assignToSession()` → `createAssignment()`.

### Test callers only (all patient-level: `injuryId: null`, `sessionId: null`)

| File | Usage |
|---|---|
| `tests/Unit/Domains/Templates/Actions/CreateFormEntryActionTest.php` | Happy-path patient-level create; explicit rejection when FKs non-null |
| `tests/Unit/Domains/Templates/Encryption/FormAnswerEncryptionTest.php` | Patient-level fixtures for encryption round-trip |
| `tests/Unit/Domains/Templates/Services/TemplateServiceGuardTest.php` | `makeAnsweredCustomTemplate()` helper — patient-level only |
| `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php` | Guard test via `FormEntryService::createEntry()` (expects `LogicException` on non-null FKs) |

**No test or production caller** invokes `createEntry()` with a non-null `injuryId` or `sessionId`.

### Hard guard (Phase 2)

`FormEntryService::createEntry()` throws `LogicException` if either FK is non-null, preventing future bypass even if a caller is added incorrectly.

### Stale note corrected

An earlier draft of this close-out incorrectly listed `PatientAssessments::saveAssessment()` as a production caller. That was carried over from pre–Task 1 recon without re-checking the filesystem. **PatientAssessments no longer exists; the prior citation was wrong.**
