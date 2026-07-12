# Batch 2 — Validation Audit Findings (Phase 0)

**Date:** 2026-07-02  
**Scope:** Cases (`Injury`), Sessions (`WorkoutSession`), Session Exercises, Assessment panels (Physical / Lifestyle / Psychological), Exercises (Admin + Physio private)  
**Status:** Phase 1 complete — all 16 fixes implemented  
**Baseline tests (Batch 1 final):** 1455 passed, 0 failed  
**After Phase 1:** **1470 passed, 0 failed** (+15 tests)

---

## Executive Summary

Validation for Batch 2 domains is concentrated in **Filament Livewire pages** and a handful of **Request classes** (`StoreCaseRequest`, `UpdateCaseRequest`, `SavePhysicalAssessmentRequest`). Domain Actions/Services are overwhelmingly **passthrough** — field rules can be bypassed via direct Action/DTO calls.

**Highest-risk gaps:**

1. **Case (`Injury`)** — `injury_date` has no not-in-future rule; `end_date` has no `>= injury_date` coupling and no validation rule restricting it to `closed` status; close/reopen bypass Request validation entirely.
2. **Session status** — PRD/docs reference Planned/Completed/Cancelled, but **`workout_sessions` has no `status` column** and no UI — feature not implemented.
3. **Session date range** — no validation against case `injury_date` / `end_date`; sessions can be created on closed cases (UI hides button only).
4. **Session Exercises** — no rule requiring at least one of sets/reps/duration; no upper bounds on sets/reps/weight/duration; duplicate exercise per session hits DB unique constraint uncaught.
5. **Physical Assessment** — `rom_data` / `strength_data` validated as `nullable|array` only; HTML bounds (0–360°, 0–5) bypassable; service/repository has no structural guard.
6. **Lifestyle & Psychological assessments** — models + export exist; **no write UI, Request, DTO, Action, or Service** — validation gap is total absence of save path.
7. **Exercises** — Admin path accepts free-text difficulty/muscle with no enum; Physio enforces JSON whitelists; **Admin vs Physio max-length rules diverge** on same columns; no domain guard in Actions.
8. **Image upload (`ExerciseImage`)** — schema/model only; **not implemented** in exercise forms (not deferred to Storage domain).

**Schema confirmation:** `injuries` uses `user_id` + `therapist_id` (both → `users.id`). **No `patient_id` column** — correct per architecture; no erroneous `patient_id` references found in validation paths.

**Typo-column cross-check:** `diagnose`, `target_munscle`, `difficulety_klevel` used correctly in rules/DTO mapping. `eequipment` stored via Livewire property `exerciseForm_equipment` → DTO `equipment` → DB `eequipment` (Livewire key intentionally not typo'd). No rules reference `diagnosis`, `target_muscle`, `difficulty_level`, or `equipment` as DB column keys that would silently no-op.

---

## Validation Layer Map

| Area | Presentation | Request / Rules | DTO | Action | Service guard |
|------|-------------|-----------------|-----|--------|---------------|
| Case create (list) | `PatientCases.php` + modals | `StoreCaseRequest` | `CreateCaseData` | `CreateCaseAction` | `InjuryService` — therapist override only |
| Case edit (list modal) | `PatientCases.php` | `UpdateCaseRequest` + imperative end_date logic | `UpdateCaseData` | `UpdateCaseAction` | None |
| Case create (profile) | `PatientProfile.php` | `StoreCaseRequest` | `CreateCaseData` | `CreateCaseAction` | Same |
| Case inline edit (detail) | `PatientCaseDetail.php` | Inline rules (diagnose/type/cause/notes only) | `UpdateCaseData` | `UpdateCaseAction` | None |
| Case close / reopen | `PatientCaseDetail.php` | **None** | — | `CloseCaseAction` / `UpdateCaseAction` | `InjuryRepository::withReportAvailabilityFlag()` |
| Session create | `PatientCaseDetail.php` | Inline `$this->validate()` | `CreateSessionData` | `CreateSessionAction` | None |
| Session edit | `PatientSessionDetail.php` | Inline `$this->validate()` | `UpdateSessionData` | `UpdateSessionAction` | None |
| Session exercise CRUD | `PatientSessionDetail.php` | Inline `$this->validate()` | `AddExerciseToSessionData` | Add/Update/Remove Actions | None |
| Physical assessment | `PatientCaseDetail.php` + `ManagesPhysicalExamination` | `SavePhysicalAssessmentRequest` | `UpdatePhysicalAssessmentData` | `SavePhysicalAssessmentAction` | `PhysicalAssessmentService::ensureInjuryOwnedByTherapist()` |
| Lifestyle assessment | — | **None** | **None** | **None** | **None** |
| Psychological assessment | — | **None** | **None** | **None** | **None** |
| Exercise (Admin) | `Exercises.php`, `ExerciseDetails.php` | `HandlesAdminExercisePayload` trait | `Create/UpdateExerciseData` | Create/Update Actions | `ExercisePolicy` (read scope) |
| Exercise (Physio) | `Exercises.php`, `ExerciseDetails.php` | `HandlesPhysioExerciseWrite` trait | Same DTOs | Same Actions | `ExercisePolicy::isOwnedByTherapist()` |

---

## Findings Table

Severity key: **High** = missing required/uniqueness/length caps risking bad data, security bypass, or encrypted-column bloat. **Medium** = business-rule or consistency gaps. **Low** = minor / UX / doc drift.

### 1. Case Creation / Edit (`Injury`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `StoreCaseRequest.php` | `caseForm.title` | `required`, `max:255` | None at Livewire | — |
| `StoreCaseRequest.php` | `caseForm.body_area` | `required`, `max:100` | UI `<select>` whitelist (Neck…Other) but **no server `Rule::in`** — wire tampering accepts any string ≤100 | Medium |
| `StoreCaseRequest.php` | `caseForm.injury_type` | `nullable`, `max:255` | None | — |
| `StoreCaseRequest.php` | `caseForm.severity` | `nullable`, `in:mild,moderate,severe` | **No domain guard** — `CreateCaseActionTest` stores `'Moderate'` (wrong casing). Not a PHP enum | Medium |
| `UpdateCaseRequest.php` | `caseForm.status` | `required`, `in:active,on_hold,closed` | Edit modal only; **close/reopen bypass** Request | Medium |
| `StoreCaseRequest.php` | `caseForm.injury_date` | `nullable`, `date` | **Not required**; **no `before_or_equal:today`** — future start dates allowed. UI label "Start date" | **High** |
| `UpdateCaseRequest.php` | `caseForm.end_date` | `nullable`, `date` | **No `after_or_equal:caseForm.injury_date`**; **no `required_if:status,closed`**; **no `prohibited_unless:status,closed`**. `PatientCases::updateCase()` clears end_date when not closed (imperative only) | **High** |
| `StoreCaseRequest.php` | `caseForm.diagnose` | `nullable`, `max:5000` | Encrypted TEXT; cap at UI ✅. Typo column `diagnose` used correctly | — |
| `StoreCaseRequest.php` | `caseForm.cause` | `nullable`, `max:255` | Encrypted TEXT; cap ✅ | — |
| `StoreCaseRequest.php` | `caseForm.notes` | `nullable`, `max:5000` | Encrypted TEXT; cap ✅ | — |
| `PatientCaseDetail.php` | `caseEdit_*` (inline) | diagnose/type/cause/notes only | Title, body_area, severity, dates, status **not editable** on detail page (by design) | — |
| `PatientCaseDetail.php` | `closeCase()` | **No validate()** | Always sets `end_date = now()` via repository; user cannot set end date on close | Medium |
| `PatientCaseDetail.php` | `reopenCase()` | **No validate()** | Sets `status: active`, `endDate: null`; **does not clear `report_generated_at`** — reopen leaves report flag set | Medium |
| `InjuryService.php` / Actions | All fields | Passthrough | Direct Action calls skip all Livewire rules | **High** (bypass) |
| `Injury.php` / migration | `user_id`, `therapist_id` | FK NOT NULL | **No `patient_id`** — confirmed correct | — |
| DB `injuries` | `title`, `body_area` | Nullable at DB | Livewire required but DB allows null if bypassed | Medium |

### 2. Session Creation / Edit (`WorkoutSession`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PatientCaseDetail.php` | `sessionForm_date` | `required`, `date` | No `before_or_equal:today`; **no range vs case `injury_date`/`end_date`** | **High** |
| `PatientSessionDetail.php` | `sessionEdit_date` | Same | Same on edit | **High** |
| `PatientCaseDetail.php` | `sessionForm_duration` | `nullable`, `integer`, `min:1`, `max:480` | Matches appointment bounds; **optional** (appointments require duration). `0` coerced to null | Low |
| `PatientCaseDetail.php` | `sessionForm_pain_before/after` | `nullable`, `integer`, `min:0`, `max:10` | Always optional; **no status gating** (status field absent). DB `unsignedTinyInteger` allows 0–255 | Medium |
| — | `status` | **Not in schema** | PRD §4.6 lists Planned/Completed/Cancelled; **column, DTO, UI, validation all missing** | **High** (requires migration + UI) |
| `PatientCaseDetail.php` | `createSession()` | Inline validate only | **No server block when case `status === 'closed'`** — UI hides "+ New Session" only | Medium |
| `SessionService` / Actions | All fields | Passthrough | Bypass allows arbitrary dates, pain=99, etc. | **High** (bypass) |
| `workout_sessions` migration | `session_date` | NOT NULL | DB enforces date presence | — |
| Blade session forms | duration, pain | HTML min/max | **No `@error` for duration/pain** — Livewire errors not displayed | Medium |

### 3. Session Exercises (`session_exercise` pivot)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PatientSessionDetail.php` | `exerciseForm_exercise_id` | `required`, `integer`, `exists:exercise,id` | No `is_active` filter; no duplicate-per-session check before insert | Medium |
| `PatientSessionDetail.php` | `exerciseForm_sets` | `nullable`, `integer`, `min:1` | **No max**; can save with sets/reps/duration **all null** (meaningless row) | Medium |
| `PatientSessionDetail.php` | `exerciseForm_reps` | `nullable`, `integer`, `min:1` | **No max** | Medium |
| `PatientSessionDetail.php` | `exerciseForm_weight` | `nullable`, `numeric`, `min:0` | **No max**; decimal OK (`decimal(8,2)` in DB) | Low |
| `PatientSessionDetail.php` | `exerciseForm_duration_seconds` | `nullable`, `integer`, `min:1` | **No max** | Low |
| `PatientSessionDetail.php` | `exerciseForm_equipment` | `nullable`, `string`, `max:255` | Maps to DB **`eequipment`** via `SessionExerciseService` ✅. Livewire key `equipment` (not typo) — correct pattern | — |
| `PatientSessionDetail.php` | `exerciseForm_notes` | `nullable`, `string`, `max:1000` | Plain TEXT | — |
| `PatientSessionDetail.php` | `updateExercise()` | Same rules + `abort_unless(session_id match)` | Duplicate exercise change hits DB unique `(session_id, exercise_id)` uncaught | Medium |
| `SessionExerciseService` | All fields | Passthrough to `eequipment` column | No domain guard | **High** (bypass) |
| Migration | `eequipment` | `string` nullable | Typo column preserved ✅ | — |

### 4. Physical Assessment (`InjuryPhysicalAssessment`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `SavePhysicalAssessmentRequest.php` | `examPainLevel` | `nullable`, `integer`, `min:0`, `max:10` | UI 0–10 scale ✅; **not re-checked in service** on direct calls | Low |
| `SavePhysicalAssessmentRequest.php` | `examInspection` | `nullable`, `max:3000` | Encrypted; **no Blade `maxlength`** | Medium |
| `SavePhysicalAssessmentRequest.php` | `examPalpation` | `nullable`, `max:3000` | Encrypted; no maxlength | Medium |
| `SavePhysicalAssessmentRequest.php` | `examFunctionalLimitations` | `nullable`, `max:2000` | Encrypted; no maxlength | Medium |
| `SavePhysicalAssessmentRequest.php` | `romData` | `nullable`, `array` | **No nested validation**; `cleanNumericArray()` allows non-numeric strings; HTML 0–360 bypassable; extra keys persisted | **High** |
| `SavePhysicalAssessmentRequest.php` | `strengthData` | `nullable`, `array` | Same; HTML 0–5 bypassable | **High** |
| `SavePhysicalAssessmentRequest.php` | `examMedicationsForProblem` | `nullable`, `max:1000` | Plain text | — |
| `SavePhysicalAssessmentRequest.php` | `examSensoryMotorReflexes` | `nullable`, `max:1000` | Plain text | — |
| `SavePhysicalAssessmentRequest.php` | `examErgoGait` | `nullable`, `max:1000` | Plain text | — |
| `ManagesPhysicalExamination.php` | Save path | `SavePhysicalAssessmentRequest` + `PatientPolicy::update` | `PhysicalAssessmentService::ensureInjuryOwnedByTherapist()` ✅ | — |
| `PhysicalAssessmentRepository` | upsert | None | Direct repository calls bypass all rules (`PhysicalAssessmentTest.php`) | Medium |

### 5. Lifestyle Assessment (`InjuryLifestyle`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| — | **All fields** | **None — no write path** | Models + export only; PRD §4.6.2 panel **not implemented** on case detail | **High** (requires new UI stack) |
| `injury_lifestyles` migration | `physical_activities_level`, `work_type`, `sleep_quality`, `diet_quality`, `smoking`, `alcohol` | `string` nullable | No enum definitions; no `Rule::in` anywhere | **High** (when implemented) |
| Migration | `notes` | `text` encrypted | No length cap | Medium (when implemented) |
| `Injury.php` | `lifestyles()` | `HasMany` | Multiple rows possible; no upsert logic defined | Medium |

### 6. Psychological Assessment (`InjuryPsychological`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| — | **All fields** | **None — no write path** | Same as Lifestyle — export-only | **High** (requires new UI stack) |
| Migration | `stress_level`, `motivation_level` | `unsignedTinyInteger` nullable | **No 0–10 validation**; DB allows 0–255 | **High** (when implemented) |
| Migration | `mental_barriers`, `notes` | `text` encrypted | No length cap | Medium |
| Migration | `compliance_level` | `text` plain | Enum vs free text undefined | Medium |

### 7. Exercises — Admin Library

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `HandlesAdminExercisePayload.php` | `name` | `required`, `min:1`, `max:120` | None at Admin layer | — |
| `HandlesAdminExercisePayload.php` | `target_munscle` | `nullable`, `max:255` | **No enum** — free text (e.g. `'Rhomboids'`) | Medium |
| `HandlesAdminExercisePayload.php` | `difficulety_klevel` | `nullable`, `max:255` | **No enum** — accepts `'Intermediate'` etc. Typo key ✅ | **High** |
| `HandlesAdminExercisePayload.php` | `equipment_needed` | `nullable`, `max:150` | Free text; no whitelist | Low |
| `HandlesAdminExercisePayload.php` | `desc` | `nullable`, `max:1000` | Physio allows 5000 on same column | Medium |
| `HandlesAdminExercisePayload.php` | `instructions` (PRD "Notes") | `nullable`, `max:4000` | Physio allows 65000 | Medium |
| — | `ExerciseImage` / upload | **Not implemented** | Schema exists; no file input, no type/size rules | — (out of scope until feature built) |
| `CreateExerciseAction.php` | All fields | Passthrough | Bypass accepts any values | **High** (bypass) |

### 8. Exercises — Physio "My Exercises"

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `HandlesPhysioExerciseWrite.php` | `name` | `required`, `max:255` | Admin max 120 on same DB column | Medium |
| `HandlesPhysioExerciseWrite.php` | `target_munscle` | `required`, `in:` JSON presets + `"Not specified"` | Typo key ✅; lowercase slugs from `exercise-target-muscles.json` | — |
| `HandlesPhysioExerciseWrite.php` | `difficulety_klevel` | `required`, `in:` JSON + `"Not specified"` | **5 values** (`beginner,easy,intermediate,advanced,expert`) vs PRD **3** (Beginner/Intermediate/Advanced) | Medium |
| `HandlesPhysioExerciseWrite.php` | `equipment_needed` | `nullable`, `max:255` | Admin max 150 | Low |
| `HandlesPhysioExerciseWrite.php` | `body_area` | `required`, `in:` JSON presets | Admin: free text | Medium |
| `exercises.js` | Client validation | Length + required selects | **No enum whitelist** on client — server `in:` is authoritative | Low |
| `ExercisePolicy.php` | Ownership | `user_id === auth id` for private exercises | ✅ on policy; create sets `userId = auth()->id()` | — |

---

## Typo Column Cross-Check

| Known typo column | Used in validation keys? | DTO/service mapping? | Wrong spelling in rules? |
|-------------------|-------------------------|----------------------|--------------------------|
| `diagnose` (injuries) | ✅ `caseForm.diagnose`, `caseEdit_diagnose` | ✅ `CreateCaseData::$diagnose` | ❌ No `diagnosis` in case rules |
| `eequipment` (session_exercise) | Livewire: `exerciseForm_equipment` (UI property) | ✅ DTO `equipment` → service `'eequipment'` | ❌ No rule key `eequipment` (correct — validates UI property) |
| `target_munscle` (exercise) | ✅ Admin + Physio payload rules | ✅ DTO `targetMuscle` → Action maps to typo column | ❌ No `target_muscle` in rules |
| `difficulety_klevel` (exercise) | ✅ Admin + Physio payload rules | ✅ DTO `difficultyLevel` → Action | ❌ No `difficulty_level` in rules |

**Note:** Patient profile field `profileForm.diagnosis` is unrelated to case `diagnose` — separate table/column.

---

## Cross-Cutting Ownership Checks

| Path | Pattern | Gap |
|------|---------|-----|
| Case list CRUD | `PatientPolicy::update` + `IInjuryService::findForPatient()` (therapist-scoped) | ✅ Normal path |
| Case detail mount | `authorizeCaseBelongsToPatient()` — checks `injuries.user_id` only | Effective protection via `findForPatient()` elsewhere |
| Session create/edit | `AuthorizesPhysioPatientAccess` trait chain on mount + `ensureCase()`/`ensureSession()` | ✅ Presentation layer |
| Session exercise edit/delete | `abort_unless(session_id === $this->sessionId)` | ✅ Defence-in-depth |
| Physical assessment save | `PatientPolicy::update` + `ensureInjuryOwnedByTherapist()` | ✅ |
| Exercise (Physio) | `ExercisePolicy` — therapist owns `user_id` | ✅ |
| Domain Actions (Case/Session/Exercise) | **No ownership checks** | Expected DDD if presentation always gates; **bypass risk** on direct calls |

---

## Requires Migration (Do Not Fix in Phase 1)

| Item | Reason |
|------|--------|
| `workout_sessions.status` (Planned/Completed/Cancelled) | Column does not exist — PRD feature not implemented |
| DB CHECK constraints (case date ordering, session-in-case-range, exercise row non-empty) | Global stop condition: no schema changes |
| Enum columns for lifestyle/psychological categorical fields | Schema decision needed before validation |

---

## Requires New UI Stack (Not Validation-Only — Skip Phase 1)

| Item | Reason |
|------|--------|
| Lifestyle assessment save path | No Livewire form, Request, DTO, Action, or Service — cannot patch validation alone |
| Psychological assessment save path | Same |
| Exercise image upload | No form field exists; `ExerciseImage` table unused in CRUD UI |

Per global stop conditions: **no new Livewire components or form fields** in Phase 1 — these items are deferred beyond validation-only fixes.

---

## Admin vs Physio Exercise Rule Divergence

| Field | Admin max / rule | Physio max / rule |
|-------|------------------|-------------------|
| `name` | 120 | 255 |
| `target_munscle` | free text, max 255 | required, JSON enum |
| `difficulety_klevel` | free text, max 255 | required, JSON enum (5 slugs) |
| `equipment_needed` | max 150 | max 255 |
| `desc` | max 1000 | max 5000 |
| `instructions` | max 4000 | max 65000 |

---

## Suggested Phase 1 Fix Order — **Done**

| # | Fix | Status | Tests |
|---|-----|--------|-------|
| 1 | Case — `injury_date` required + `before_or_equal:today` | ✅ Done | `Batch2ValidationFixesTest` (future date) |
| 2 | Case — `end_date` coupling rules in `UpdateCaseRequest` + `PatientCases::updateCase()` pre-validate | ✅ Done | `Batch2ValidationFixesTest` (end_date ordering, required/prohibited) |
| 3 | Case — domain guards in `InjuryService` (`InvalidCaseStateException`, severity normalize) | ✅ Done | `Batch2ValidationFixesTest` (severity normalize/reject), `CreateCaseActionTest` |
| 4 | Case — `body_area` server whitelist (`CaseBodyAreas`) | ✅ Done | Covered via `StoreCaseRequest` + service guard |
| 5 | Session — case date range validation (Livewire) | ✅ Done | `SessionFormRules`, `Batch2ValidationFixesTest` |
| 6 | Session — block creation on closed case (server-side) | ✅ Done | `PatientCaseDetail::createSession()`, `Batch2ValidationFixesTest` |
| 7 | Session — domain guards in `SessionService` | ✅ Done | `Batch2ValidationFixesTest` (date range, closed case, pain bounds) |
| 8 | Session exercise — completeness + bounds + duplicate check (Livewire) | ✅ Done | `SessionFormRules`, `PatientSessionDetail` duplicate check |
| 9 | Session exercise — domain guard in `SessionExerciseService` | ✅ Done | `Batch2ValidationFixesTest`, `AddExerciseToSessionActionTest` |
| 10 | Physical — ROM/strength JSON structure (Request + service) | ✅ Done | `PhysicalAssessmentMetrics`, `Batch2ValidationFixesTest` (ROM 400°) |
| 11 | Physical — `pain_level` re-check in service | ✅ Done | `PhysicalAssessmentService` |
| 12 | Admin exercise — `difficulety_klevel` enum (JSON presets) | ✅ Done | `Batch2ValidationFixesTest` (invalid difficulty) |
| 13 | Admin exercise — `target_munscle` enum (JSON presets) | ✅ Done | `HandlesAdminExercisePayload`, `AdminExercisesPageTest` |
| 14 | Exercise Actions — domain guards (`ExerciseFieldGuard`) | ✅ Done | `Batch2ValidationFixesTest` (blank name), unit action tests updated |
| 15 | Case close/reopen — `UpdateCaseAction` path + clear `report_generated_at` on reopen | ✅ Done | `Batch2ValidationFixesTest` (reopen clears report flag) |
| 16 | Align Admin/Physio length limits | ✅ Done | `HandlesAdminExercisePayload` (255/5000/65000/255), `AdminExercisesPageTest` |

**Deferred (not Phase 1 validation-only):** Session `status` column, Lifestyle/Psychological panels, Exercise image upload.

---

## Deferred — Product Decision Needed

| Item | Gap | Why deferred |
|------|-----|--------------|
| `workout_sessions.status` (Planned/Completed/Cancelled) | No column, DTO, UI, or validation — PRD feature absent | Requires migration + new UI (global stop condition) |
| Lifestyle assessment save path | Models + export only; no Request/DTO/Action/Service/UI | Requires new UI stack (global stop condition) |
| Psychological assessment save path | Same as Lifestyle | Requires new UI stack (global stop condition) |

---

## Test Coverage Notes (Phase 0)

| Area | Existing tests | Gaps |
|------|----------------|------|
| Case create (profile) | `PatientProfilePageTest.php` — rejects empty title/body_area | No future-date, end_date ordering, close/reopen tests |
| Case Actions | `CreateCaseActionTest.php`, `UpdateCaseActionTest.php`, `CloseCaseActionTest.php` | Allow wrong-case severity, null body_area |
| Session Actions | Unit tests only — happy path | No Livewire validation feature tests |
| Session exercises | `AddExerciseToSessionActionTest.php` — `eequipment` mapping | No validation failure tests |
| Physical assessment | `PhysicalAssessmentTest.php` — repository/encrypt | No Request validation, no ROM bounds tests |
| Lifestyle / Psychological | **None** | Full gap |
| Admin exercises | `AdminExercisesPageTest.php` — name/desc limits | No invalid enum tests |
| Physio exercises | `ExercisesPageTest.php` — name limits, Not specified | No invalid `in:` value tests |

---

**Phase 1 complete.**

### New / updated test files

- `tests/Feature/Domains/Batch2ValidationFixesTest.php` — 14 targeted tests
- Updated: `CreateCaseActionTest`, `CreateSessionActionTest`, `AddExerciseToSessionActionTest`, `CreateExerciseActionTest`, `UpdateExerciseActionTest`, `AdminExercisesPageTest`, `AdminExerciseDetailsPageTest`
