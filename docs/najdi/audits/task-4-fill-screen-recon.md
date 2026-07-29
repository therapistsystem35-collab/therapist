# Task 4 — Template Fill Screen (Case/Session UI): Phase 1 Recon

Date: 2026-07-29  
Scope: read-only recon before building the reachable case/session template assign + fill UI.  
Prerequisites: Task 1 removed `PatientAssessments` and orphaned assessment partials; Task 3 delivered assign API + `assigned_at` + cardinality fix.

Baseline reference (Task 3 targeted run): **124 passed, 0 failed, 0 skipped**.

---

## 1. Case Detail / Session Detail — therapist-facing ownership (re-verified)

### Patient portal vs physio panel (nailed down)

| Page | Panel | Path | Role |
|---|---|---|---|
| `App\Filament\Patient\Pages\CaseDetail` | **patient** | `/case/{encryptedInjuryId}` | Patient read-only portal view — **not** the assign/fill target |
| `App\Filament\Physio\Patients\Pages\PatientCaseDetail` | **physio** | `/patients/case?patient_id=&case_id=` | Therapist case detail — **primary target for case-level templates** |
| `App\Filament\Physio\Patients\Pages\PatientSessionDetail` | **physio** | `/patients/session?patient_id=&case_id=&session_id=` | Therapist session detail — **primary target for session-level templates** |

Prior recon references to generic “Case Detail” without panel prefix were ambiguous. **All Task 4 UI belongs on the physio pages above**, not the patient portal.

### Removed / unreachable legacy

| Artifact | Post–Task 1 status |
|---|---|
| `PatientAssessments.php` | **Deleted** — no route, no fill entry point |
| `resources/views/filament/physio/partials/assessments/*` | **Deleted** (directory empty) — prior fill/picker modals are gone |
| `PatientAssessmentsPageTest.php` | **Deleted** |

There is **zero reachable template fill UI** in the app today.

### Current physio page structure

**`PatientCaseDetail`** (`resources/views/filament/physio/patients/cases/detail.blade.php`)

Stack inside `.cd-page-stack` (top → bottom):

1. Case Info card (`#case-info-section`)
2. **Sessions** table/card (`pcd-card--table`)
3. **Physical Examination** (`@include physical-examination-card`) — uses `ManagesPhysicalExamination` trait
4. **Documents** card (`pcd-documents-card`)

Header actions: Edit Case, Export, Close/Reopen, Delete. Uses `GuardsClosedPhysioCase` — mutations blocked when case is closed (see `ClosedCaseReadOnlyTest`).

**`PatientSessionDetail`** (`resources/views/filament/physio/patients/sessions/detail.blade.php`)

Stack (top → bottom):

1. Session summary header card (date, duration, pain, payment badge)
2. **Session Info** card (read/edit inline)
3. **Exercises** card (table + mobile cards + pagination + Add Exercise modal)

Same closed-case guard via `GuardsClosedPhysioCase` (inherits case status from parent injury).

Both pages follow the safer Livewire pattern: `#[Locked]` scalar IDs (`patientId`, `caseId`, `sessionId`), models via computed properties (`getCaseProperty`, `getSessionProperty`), never public Eloquent on the snapshot.

### Recommended UI real estate (for Gate 1 approval)

| Page | Insert location | Rationale |
|---|---|---|
| **Case Detail** | New **`Assigned Templates`** section **after Physical Examination, before Documents** | Keeps clinical assessment content grouped (physical exam → structured templates → file uploads). Does not interrupt the sessions workflow at the top. |
| **Session Detail** | New **`Assigned Templates`** section **after Session Info, before Exercises** | Session-scoped forms sit next to session metadata; exercises remain a separate workflow below. |

Each section should mirror existing card chrome:

- Outer: `pcd-card` / `pcd-card--table` (case) or the session page’s white bordered card pattern
- Toolbar: `pcd-section-label` + `pcd-btn pcd-btn--secondary pcd-btn--secondary-blue` “+ Assign Template”
- List: card rows on mobile, compact table or stacked cards on desktop — same split as Sessions/Documents/Exercises

**Closed case:** list + view/fill in read-only mode (assign and edit blocked via `assertCaseOpenForMutation`, consistent with documents/exercises). Unfilled vs filled display still visible.

### Implementation shape (Phase 2 preview — not built yet)

- Extract shared behavior into a **`ManagesAssignedTemplates`** trait (both pages) or a dedicated Livewire sub-component — keeps pages thin.
- Case page: `getAssignedTemplatesProperty()` → `IFormEntryService::listForCase($this->caseId)`
- Session page: `getAssignedTemplatesProperty()` → `IFormEntryService::listForSession($this->sessionId)`
- Assign picker: `ITemplateService::getAvailableTemplates($therapistId, 'case'|'session')` — already filters **`active`** templates by level (Task 2 picker split).
- Assign action: existing `AssignTemplateToCaseAction` / `AssignTemplateToSessionAction` (Task 3).

---

## 2. Autosave mechanics — survey and recommendation

### What exists today

| Pattern | Location | Persists to DB on change? |
|---|---|---|
| `wire:model.live.debounce.200–800ms` | Medical history edit forms, physical exam inputs, search fields | **No** — debounce only reduces Livewire sync traffic; explicit **Save** button persists (medical history) |
| Physical exam tab switch / pain click | `ManagesPhysicalExamination::switchExamTab()`, `setExamPainLevel()` → `savePhysicalExamination(silent: true)` | **Yes** — but only on tab switch or pain-scale click, **not** on every debounced textarea keystroke |
| Explicit submit modals | Add Exercise (`x-form-modal` + `$wire.saveExercise()`), Log Session, case info save | **Yes** — primary save mechanism |
| Alpine `runWire` + busy flag | Session detail exercise/payment modals | Prevents double-submit; not autosave |

**Conclusion:** The codebase has **no true field-level autosave-to-database** pattern yet. Debounced `wire:model.live` is used for UX/validation, not persistence. Task 4’s “autosave on change” requirement is **net-new behavior**, not an extension of an existing autosave hook.

### Options considered

| Approach | Pros | Cons |
|---|---|---|
| **A. Per-field `wire:model.live.debounce` + `updated()` → Action** | Matches Livewire conventions; minimal JS; each save is small; easy to scope to one `FormAnswer` row | One request per field per debounce window; need in-flight guard to avoid race on fast typing |
| **B. Alpine JS debounce calling `$wire.saveAllAnswers()`** | Single endpoint; can batch | More JS; harder to map validation errors per field; diverges from physio page patterns |
| **C. Physical-exam-style silent save on modal close only** | Simple | **Fails** Najdi’s “autosave on change” rule; data loss if browser closes mid-edit |

### Recommendation — **Option A (approved for Gate 1 pending Najdi)**

1. **Fill UI:** Pattern A modal (`x-form-modal` / `tl-modal-overlay` + teleported body) — same shell as Add Exercise (`add-session-exercise-modal.blade.php`).
2. **State:** `#[Locked] public ?int $fillingEntryId = null;` and `public array $fillAnswers = [];` keyed by `template_field_id` (int keys).
3. **Binding:** per active field:
   - text / number / textarea / date: `wire:model.live.debounce.600ms="fillAnswers.{fieldId}"`
   - select: `wire:model.live="fillAnswers.{fieldId}"` (immediate save on change)
   - boolean: `wire:model.live="fillAnswers.{fieldId}"` (store `'1'` / `'0'`)
4. **Persistence hook:** `updatedFillAnswers($value, $key)` (or `updated('fillAnswers.*')`) → thin page method → **`SaveFormEntryAnswerAction`** (new, Phase 2) → `FormEntryService::saveAnswer()` — **never** direct `FormAnswer::update()` in the page.
5. **First fill:** service sets `filled_at = now()` on first non-empty answer write (preserves `assigned_at` for assigned-vs-filled distinction from Task 3).
6. **In-flight guard:** skip new save if `$this->fillSaveInFlight` OR debounce naturally coalesces; optional silent success (no toast per field — physical exam uses silent saves).
7. **Modal close:** no extra submit button required; optional “Done” closes modal only. Last debounced write should have flushed — document **known limitation**: force-close tab mid-debounce may lose the last keystroke within ~600ms (acceptable; same class as any debounced autosave).

**Justification:** Aligns with existing Livewire-heavy physio pages, satisfies DDD (Action boundary), and delivers real autosave unlike physical exam’s debounce-without-persist pattern.

### Domain gap (Phase 2 prerequisite)

Task 3 stopped at assign. **No save/update answer API exists:**

- `IFormEntryService` has `createEntry`, `assignToCase`, `assignToSession`, `findWithAnswers` — **no** `saveAnswer` / upsert
- `FormEntryRepository` has `createWithAnswers`, `createAssignment` — **no** upsert

Phase 2 must add: `SaveFormEntryAnswerData` DTO, `SaveFormEntryAnswerAction`, `FormEntryService::saveAnswer()`, repository upsert, ownership guard (entry belongs to case/session + therapist), archived-field rejection.

---

## 3. Rendering the six field types

### Confirmed `template_fields.type` values

Validated in `PatientTemplates::saveTemplate()`:

```php
'in:text,number,textarea,select,boolean,date'
```

Same six types in admin/physio template builder UI (`patient-templates.blade.php`).

### `option_json` shape for `select` (important inconsistency)

| Source | Stored shape | Example |
|---|---|---|
| **System templates** (`DemoLibrarySeeder`) | `{ "options": ["Improved", "Same", "Worse"] }` | Wrapped under `options` key |
| **Custom templates** (`TemplateService::createCustomTemplate`) | `["Option A", "Option B"]` | **Flat array** stored directly in `option_json` |

Phase 2 fill renderer must normalize:

```php
$options = $field->option_json['options'] ?? $field->option_json ?? [];
// if still associative non-list, fall back to []
```

Do **not** assume one shape — both exist in production seed data.

### Recommended Blade rendering switch (active fields only)

Filter: `$template->fields->filter(fn ($f) => $f->archived_at === null)->sortBy('order_indx')`.

| `type` | Control | Notes |
|---|---|---|
| `text` | `<input type="text" class="tm-input">` | Single line |
| `number` | `<input type="number" class="tm-input">` | Store string in `FormAnswer.value`; validate numeric in Action |
| `textarea` | `<textarea rows="4" class="tm-input">` | Multi-line |
| `select` | `<select class="tm-input">` + `@foreach($options as $opt)` | Single select; empty option if not required |
| `boolean` | Checkbox or two-option select | Store `'1'`/`'0'` strings in encrypted value column |
| `date` | `<input type="date" class="tm-input">` | Store `Y-m-d` string |

Pre-fill: on `openFillModal($entryId)`, load `findWithAnswers($entryId)`, map `$entry->answers->keyBy('template_field_id')` into `$fillAnswers`.

**Archived fields:** render nothing; skip save calls. If a stale answer exists for an archived field, ignore — no crash (Task 2 guard edge case).

---

## 4. `FormAnswer.value` encryption — read/update behavior

### Current model

```php
// app/Domains/Templates/Models/FormAnswer.php
'value' => 'encrypted',
```

Laravel `encrypted` cast: transparent decrypt on read, encrypt on write.

### Verified by tests

`tests/Unit/Domains/Templates/Encryption/FormAnswerEncryptionTest.php`:

- Create via `CreateFormEntryAction` → plaintext in PHP, ciphertext in DB (`eyJ…` prefix).
- Backfill command encrypts legacy plaintext without double-encrypting.
- **Re-running encrypt on already-encrypted row is idempotent.**

### Autosave implication

**Repeated Eloquent updates “just work”:**

```php
$answer = FormAnswer::query()->updateOrCreate([...], ['value' => $plaintextFromWire]);
```

No manual encrypt/decrypt in the Action. Autosave can read-decrypt-edit-save in a single upsert without special handling. No evidence of double-encryption on update in the existing test suite — Phase 2 should add one autosave-specific test (save → update same field → assert plaintext + ciphertext changed once).

---

## 5. Existing list/card patterns to reuse

Do **not** invent new markup from scratch. Closest matches:

| Pattern | File | Reuse for Assigned Templates |
|---|---|---|
| **Section card + toolbar** | Case Documents (`detail.blade.php` ~384–397), Session Exercises (~280–297) | Outer card, `pcd-section-label`, “+ Assign” button |
| **Desktop table + mobile card list** | Sessions table + `@forelse` mobile block (~340–378); Documents mobile (`pcd-documents-mobile`) | One row/card per `FormEntry` assignment |
| **Empty state** | Sessions “No sessions yet”, Documents “No documents uploaded yet” | “No templates assigned yet” |
| **Pattern A modal** | `sessions/partials/add-session-exercise-modal.blade.php` | Assign picker + Fill form modals (`x-form-modal`, `tm-*` classes, `form-modal.css`) |
| **Modal overlay (legacy physio)** | Log Session modal in case detail (`tl-modal-overlay` + `@if` mount) | Acceptable for simpler picker if not using full Pattern A — prefer Pattern A for new work per project rule |

### Assigned entry card content (recommended)

| State | Display |
|---|---|
| Not yet filled (`filled_at === null`) | Template name + badge “Not yet filled” + `assigned_at` formatted |
| Filled | Template name + short preview (first non-empty answer, ~40 chars) + “Last updated {filled_at or answer updated_at}” |

Click row → open fill modal for that `FormEntry` id.

CSS: new scoped file e.g. `public/css/filament/Physio/Patient/assigned-templates.css` with **`@media` breakpoints only** (no Tailwind responsive utilities in panel CSS, per project convention). Blade may keep existing Tailwind layout utilities already used on these pages (`md:hidden`, etc.) — new **CSS file** follows raw `@media` rule.

---

## 6. Test coverage plan

### Existing patterns (confirmed fit)

Physio Filament tests use **`Livewire::withQueryParams([...])->test(Page::class)`** with encrypted IDs — see:

- `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php` (case + session detail)
- `tests/Feature/Filament/Physio/SessionPaymentQuickEntryTest.php`

This is the right fit for Task 4. No Filament `visit()` browser tests required for core flows.

### New test files (proposed)

| File | Scope |
|---|---|
| `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | Case detail: assign → fill → reload → persist; edit filled entry; duplicate template → two independent entries; picker excludes session-level templates; closed case blocks assign/edit; archived field not rendered |
| `tests/Feature/Filament/Physio/SessionTemplateFillTest.php` | Session detail: parallel session-level scenarios; picker excludes case-level templates |
| `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php` | Domain: upsert, `filled_at` set on first answer, encryption round-trip, ownership guard, archived field reject |

### Extend / regression

| Path | Why |
|---|---|
| `tests/Unit/Domains/Templates/Services/FormEntryAssignmentTest.php` | Assignment API unchanged but listed assignments feed UI |
| `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php` | Add assertions for template assign/fill blocked on closed case |
| `tests/Unit/Domains/Templates/` (existing) | Guard against fill changes breaking create/encrypt paths |

### Targeted test command (Phase 2)

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Templates/ \
  tests/Feature/Filament/Physio/CaseTemplateFillTest.php \
  tests/Feature/Filament/Physio/SessionTemplateFillTest.php \
  tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php \
  tests/Unit/Domains/Injuries/ \
  tests/Unit/Domains/Sessions/
```

Full suite still deferred per standing direction.

### Required scenarios (from brief → explicit tests)

1. Assign → fill → reload → data persists
2. Edit already-filled entry → updated value persists
3. Same template assigned twice → two independently fillable entries
4. Case picker never offers session-level template (and vice versa)
5. Archived field not rendered even if template active
6. Inactive template not in picker (already domain-guarded; UI should not surface it)

---

## Phase 2 preview (pending Gate 1 approval)

Upon approval of UI location, autosave mechanism, and field rendering below:

1. **Domain:** `SaveFormEntryAnswerData`, `SaveFormEntryAnswerAction`, `FormEntryService::saveAnswer()`, repository upsert, ownership + archived-field guards, first-answer `filled_at` touch.
2. **Trait:** `ManagesAssignedTemplates` shared by `PatientCaseDetail` + `PatientSessionDetail`.
3. **Views:** assigned-templates section partial + assign picker modal + fill form modal (Pattern A).
4. **CSS:** `assigned-templates.css` (scoped, `@media` only).
5. **Tests:** files listed in §6.
6. Append **Phase 2 — Result** to this file with exact pass/fail/skip counts.

**Out of scope:** Task 5 field-type parity, Task 6 admin builder, patient-level fill (patient portal), git commits.

---

## STOP GATE 1

**Phase 2 is blocked** until Najdi approves:

1. **UI location:** Assigned Templates section **case** = after Physical Examination / before Documents; **session** = after Session Info / before Exercises (physio pages only).
2. **Autosave mechanism:** **Option A** — per-field `wire:model.live.debounce.600ms` + `updatedFillAnswers()` → `SaveFormEntryAnswerAction`; first answer sets `filled_at`; silent saves (no per-field toast).
3. **Fill surface:** **Pattern A modal** (`x-form-modal` / teleported) for assign picker and fill form — not a new route/page.
4. **Field rendering:** six-type Blade switch per §3 with `option_json` normalization for `select`.

Upon approval, implement Phase 2 and append **Phase 2 — Result** to this file.

---

## Phase 2 — Result

**Status:** Complete — Gate 1 approved with four Phase 2 additions implemented.

### Targeted test run

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Templates/ \
  tests/Feature/Filament/Physio/CaseTemplateFillTest.php \
  tests/Feature/Filament/Physio/SessionTemplateFillTest.php \
  tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php \
  tests/Unit/Filament/Physio/Support/FormEntryAnswerSaveQueueTest.php \
  tests/Unit/Domains/Injuries/ \
  tests/Unit/Domains/Sessions/
```

**Result: 139 passed, 0 failed, 0 skipped (371 assertions). Duration: ~13.5s.**

---

### Domain layer (new / updated)

| Path | Purpose |
|---|---|
| `app/Domains/Templates/DTO/SaveFormEntryAnswerData.php` | Save DTO |
| `app/Domains/Templates/Actions/SaveFormEntryAnswerAction.php` | Thin action delegating to service |
| `app/Domains/Templates/Exceptions/FormEntryAnswerCannotBeSavedException.php` | Validation / guard failures |
| `app/Domains/Templates/Services/FormEntryService.php` | `saveAnswer()`, `normalizeSelectOptions()`, **`createEntry()` guard** (throws if `injuryId` or `sessionId` non-null) |
| `app/Domains/Templates/Repositories/FormEntryRepository.php` | `upsertAnswer()`, `touchFilledAt()`; case/session list order `assigned_at` desc |
| `app/Domains/Templates/Interface/Services/IFormEntryService.php` | Matching interface |
| `app/Domains/Templates/Interface/Repositories/IFormEntryRepository.php` | Matching interface (imports `FormAnswer` model) |

---

### Presentation layer (new / updated)

| Path | Purpose |
|---|---|
| `app/Filament/Physio/Patients/Support/FormEntryAnswerSaveQueue.php` | **Mandatory** in-flight / sequencing guard per field |
| `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php` | Shared trait: assign, fill modal, autosave, inline errors, ownership |
| `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` | Case-level wiring |
| `app/Filament/Physio/Patients/Pages/PatientSessionDetail.php` | Session-level wiring |
| `resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php` | Assigned Templates section |
| `resources/views/filament/physio/patients/partials/assign-template-modal.blade.php` | Pattern A assign picker |
| `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php` | Pattern A fill form (six-type switch + `option_json` normalization) |
| `public/css/filament/Physio/Patient/assigned-templates.css` | Scoped section styles (`@media` only) |
| `resources/views/filament/physio/patients/cases/detail.blade.php` | Section + modals + CSS include |
| `resources/views/filament/physio/patients/sessions/detail.blade.php` | Section + modals + CSS include |

---

### Tests (new / updated)

| Path | Cases | Covers |
|---|---|---|
| `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php` | 6 | Upsert, `filled_at`, encryption, number validation, archived field, `option_json` shapes |
| `tests/Unit/Domains/Templates/Actions/CreateFormEntryActionTest.php` | +1 | `createEntry` rejects case/session scope |
| `tests/Unit/Filament/Physio/Support/FormEntryAnswerSaveQueueTest.php` | 2 | In-flight chaining; last pending value wins |
| `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | 7 | Assign/fill/reload, rapid-edit sequencing, sibling field isolation on error, duplicate assign, picker level, archived field hidden, closed case |
| `tests/Feature/Filament/Physio/SessionTemplateFillTest.php` | 4 | Session assign/fill, session picker, **closed parent case blocks assign/fill on session detail**, duplicate unfilled entries |
| `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php` | extended | Template assign/fill blocked on closed case + session under closed case |

---

### Gate 1 additions — implementation notes

1. **Silent success, visible failure** — `fillFieldErrors[fieldId]` set on `FormEntryAnswerCannotBeSavedException`; cleared on next successful save. No per-field success toast. Test: invalid number on one field does not block sibling field save (`CaseTemplateFillTest`).
2. **Mandatory in-flight guard** — `FormEntryAnswerSaveQueue` is required (not debounce-only). Pending value coalesces to last edit; while loop drains queue after each in-flight save. Tests: `FormEntryAnswerSaveQueueTest` + `CaseTemplateFillTest::it persists the last rapid edit to the same field`.
3. **Closed-session via parent case** — `SessionTemplateFillTest::it blocks assign and fill on a session whose parent case is closed` + `ClosedCaseReadOnlyTest` session-detail assertions. Guards in `ManagesAssignedTemplates::persistFillAnswer()` and assign paths respect `GuardsClosedPhysioCase`.
4. **Duplicate unfilled entries from double-click Assign** — **Intentional accepted behavior.** Same template may be assigned many times; each row is independently fillable. No dedup guard. Documented here so it is not mistaken for an oversight.

---

### Field rendering

Six-type Blade switch keyed on **`template_fields.type`** (DB values): `text`, `textarea`, `number`, `select` (with flat-array / `{options: [...]}` normalization via `FormEntryService::normalizeSelectOptions()`), `boolean`, `date`. Archived fields excluded from fill modal.

**Note on `boolean`:** The DB type is `boolean` (same enum as builder validation: `in:text,number,textarea,select,boolean,date`). The fill UI renders it as a **Yes/No `<select>`** (stores `'1'` / `'0'`), not a separate `checkbox` type and not an HTML checkbox control — recon §3 allowed "checkbox or two-option select"; implementation chose the select variant.

---

### Out of scope (unchanged)

Task 5 field-type parity, Task 6 admin builder, patient portal fill, git commits.
