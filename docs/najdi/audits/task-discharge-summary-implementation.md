# Discharge Summary — Implementation

Date: 2026-08-01

## Scope

Optional free-text discharge summary captured at case closure, displayed read-only on the case
detail page once the case is closed. Property of `Injury`, same tier as `diagnose`/`notes`/`cause`.

## Step 0 findings (reported to user before implementation)

1. **`CloseCaseAction` / `InjuryService::closeCase()` is dead code, not the real close flow.**
   Only exercised by `tests/Unit/Domains/Injuries/Actions/CloseCaseActionTest.php` and
   `tests/Feature/Domains/PatientPortal/CaseClosedReportEmailTest.php`. The actual "Close case"
   button calls `PatientCaseDetail::closeCase()`, which builds an `UpdateCaseData` DTO with
   `status: 'closed'` and runs it through `UpdateCaseAction` → `InjuryService::updateCase()` —
   the same generic pipeline shared with "Edit Case" (`saveCaseInfo()`) and "Reopen Case"
   (`reopenCase()`). `CloseCaseAction` was left untouched (still dead code, unrelated to this
   feature).
2. **No audit log entry was written on the real close action.** `CloseCaseAction` is the only
   place that logged `injury.closed`; since the UI bypasses it, closing a case produced no audit
   trail in production. Decision (user): leave this pre-existing gap alone; add a narrow new
   `injury.discharge_summary_added` entry instead, scoped to this feature only.
3. **Cases can be reopened.** `PatientCaseDetail::reopenCase()` flips `status` back to `active`
   through the same `UpdateCaseData`/`UpdateCaseAction` pipeline, intentionally not gated by
   `CaseMutationGuard`. Decision (user): discharge summary persists across a reopen/re-close cycle
   until explicitly overwritten by a new close with a new value — reopening never clears it.
4. **A second UI path can also close a case.** `ManagesPatientCasesList::updateCase()` (the
   "Edit Case" quick-modal on the patient's cases list, `case-form-fields.blade.php`) has a status
   dropdown that includes `closed`, and runs through the same `UpdateCaseData`/`UpdateCaseAction`
   pipeline. Decision (user): the discharge-summary textarea is added **only** to the dedicated
   Close Case modal on the case detail page. Closing via the cases-list quick-edit continues to
   work exactly as before and simply never captures a discharge summary for that closure (the
   audit entry still fires there, with `discharge_summary_provided: false`).
5. No existing "closure reason" or similar field was found — no overlap to report.

## Design

- `dischargeSummary` on `UpdateCaseData` is `null` by default. `null` means "leave the column
  untouched" (used by `saveCaseInfo()` and `reopenCase()`, and by the cases-list quick-edit path,
  none of which reference the field). A non-null string (including `''`) means "this is what the
  close-case flow captured" — `InjuryService::updateCase()` trims it and collapses blank to `null`
  before writing. This is what makes the field write-once-per-close without a special code path
  for reopen/edit: they simply never pass a value.
- Audit logging lives in `UpdateCaseAction` (Action layer, not Livewire), gated on the actual
  open→closed transition (`! $wasClosed && $updated->status === 'closed'`), so it fires exactly
  once per real closure regardless of which of the two close-capable UI paths triggered it.

## Post-review fix: pre-fill on reopen/re-close

Found during review: `openCloseCaseModal()` always reset `closeCaseForm_discharge_summary` to
`''`. Since a non-null (even blank) `dischargeSummary` collapses to `null` in
`InjuryService::updateCase()`, re-closing a reopened case without retyping the textarea would
silently wipe a previously captured summary. Fixed by pre-filling the field from the case's
current `discharge_summary` when the modal opens:

```php
$this->closeCaseForm_discharge_summary = $this->ensureCase()->discharge_summary ?? '';
```

`resetCloseCaseForm()` (fired only on cancel/escape/overlay-click and after a successful submit —
confirmed via `resources/views/components/form-modal.blade.php`, never on open) still blanks the
field; that's correct since `openCloseCaseModal()` always re-populates it on the next open.

Added regression test:
`tests/Feature/Filament/Physio/DischargeSummaryTest.php` — describe block "Discharge summary —
reopen and re-close": closes with a summary, reopens, opens the close modal and asserts the field
is pre-filled with the existing summary, re-closes without editing it, and asserts the summary is
unchanged (not wiped).

## Files touched

- `database/migrations/2026_08_01_000001_add_discharge_summary_to_injuries_table.php` — new
  nullable `text` column on `injuries`.
- `app/Domains/Injuries/Models/Injury.php` — `discharge_summary` added to `$fillable` and to the
  `encrypted` cast list, alongside `diagnose`/`notes`/`cause`.
- `app/Domains/Injuries/DTO/UpdateCaseData.php` — added `?string $dischargeSummary = null`.
- `app/Domains/Injuries/Services/InjuryService.php` — `updateCase()` conditionally sets
  `discharge_summary` in the attributes array only when `$data->dischargeSummary !== null`,
  trimming and collapsing blank to `null`.
- `app/Domains/Injuries/Actions/UpdateCaseAction.php` — now injects `IAuditLogService`; on an
  open→closed transition, logs `injury.discharge_summary_added` with
  `{'discharge_summary_provided': bool}` only — never the summary text.
- `app/Domains/System_Loggings/Support/ActivityLabels.php` — added
  `injury.discharge_summary_added => 'Case Closed'`.
- `app/Domains/System_Loggings/Services/ActivityDescriptionResolver.php` — added a description
  branch for `injury.discharge_summary_added` ("... closed ... with/without a discharge
  summary.").
- `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` — added
  `closeCaseForm_discharge_summary` property, reset in `openCloseCaseModal()` /
  `resetCloseCaseForm()`, validated (`nullable|string|max:5000`) and passed through in
  `closeCase()`.
- `resources/views/filament/physio/patients/partials/close-case-modal.blade.php` — added the
  optional textarea, placeholder "Optional discharge summary…".
- `resources/views/filament/physio/patients/partials/discharge-summary-card.blade.php` — new
  partial, `id="discharge-summary-card"`, renders only when
  `status === 'closed' && filled($case->discharge_summary)`.
- `resources/views/filament/physio/patients/cases/detail.blade.php` — includes the new partial
  after the Case Info / Pain Map row, before the Sessions card.

## Tests added

- `tests/Unit/Domains/Injuries/Encryption/InjuryEncryptionTest.php` — 1 new test: discharge
  summary is stored encrypted.
- `tests/Unit/Domains/Injuries/Actions/UpdateCaseActionTest.php` — 6 new tests: persists on close
  with a value; stays null on close without one; audit entry written without leaking content;
  audit entry correctly flags "not provided"; value survives a reopen; a plain field update never
  sets it.
- `tests/Feature/Filament/Physio/DischargeSummaryTest.php` — new file, 8 tests: display card
  shown/hidden across open, closed+empty, closed+filled cases; persistence and null-handling
  through the real close-case Livewire flow; audit entry via the real flow without content leak;
  value untouched by `saveCaseInfo()` after a reopen; cases-list quick-edit close path cannot set
  it.

## Test suite results (Docker PHP 8.4 container, `php artisan test`)

| Run | Result |
|---|---|
| Baseline (pre-change, stashed working tree) | 2732 passed, 3 skipped, 0 failed (14923 assertions) |
| Run 1 (post-implementation) | 2747 passed, 3 skipped, 0 failed (14970 assertions) |
| Run 2 (post-implementation) | 2747 passed, 3 skipped, 0 failed (14970 assertions) |
| Run 1 (post pre-fill fix) | 2748 passed, 3 skipped, 0 failed (14978 assertions) |
| Run 2 (post pre-fill fix) | 2748 passed, 3 skipped, 0 failed (14978 assertions) |

16 new tests total (2748 − 2732: 15 from the initial implementation, 1 more added as a regression
test for the pre-fill fix), all passing identically across both final consecutive runs. No
pre-existing test was modified in behavior; the 3 skipped tests are unrelated and unchanged.

## Not done / out of scope (by explicit decision)

- The pre-existing missing `injury.closed` audit entry on the real close flow was left as-is.
- The discharge-summary textarea was not added to the cases-list quick-edit "Edit Case" modal.

---

## Revision (2026-08-01, same day): make it a normal field, not a Close-Case-only textarea

Direction changed: `discharge_summary` is no longer captured through a dedicated Close Case modal
field with write-once/null-means-untouched semantics. It is now a normal, always-editable Case
Info field — same tier and same treatment as `notes` — settable any time the case is open, through
either Edit Case form. It locks once the case is closed purely because the standard
`CaseMutationGuard`-driven Edit Case restrictions already do that for every other field; no
field-specific guard code exists or is needed.

### Step 0 re-confirmation

Re-read every file the original implementation touched immediately before editing. Everything was
exactly where the previous session left it — `closeCaseForm_discharge_summary` on
`PatientCaseDetail`, the textarea in `close-case-modal.blade.php`, the conditional
"null-means-untouched" block in `InjuryService::updateCase()`, and the
`injury.discharge_summary_added` audit call in `UpdateCaseAction`. No drift since the last session.

Also re-confirmed the shape of the second Edit Case path: `case-form-fields.blade.php` is shared
between the Create Case modal (`showStatus` omitted/false) and the cases-list quick-edit "Edit
Case" modal (`showStatus: true`). Notes/Diagnosis are unconditional in that partial (visible on
both Create and Edit); Status/End-date are gated behind `@if ($showStatus ?? false)` (Edit only).
`CreateCaseData`/`InjuryService::createForPatient()` have no discharge-summary concept and were not
touched — so the field could not simply be added unconditionally to the shared partial without
either (a) silently no-op'ing on Create (confusing — a visible field that does nothing on submit),
or (b) growing `CreateCaseData` beyond what this task asked for. Placed it inside the existing
`showStatus` conditional instead, alongside Status/End-date — same file, edit-only visibility,
zero new Blade/Livewire plumbing pattern introduced.

### What was removed

- `PatientCaseDetail.php`: `closeCaseForm_discharge_summary` property; its pre-fill in
  `openCloseCaseModal()`; its reset in `resetCloseCaseForm()`; its validation rule and DTO argument
  in `closeCase()`.
- `close-case-modal.blade.php`: the discharge-summary textarea field entirely — closing a case is
  back to just the end-date confirmation.
- `InjuryService::updateCase()`: the `if ($data->dischargeSummary !== null) { trim/collapse-blank
  }` conditional block. `discharge_summary` is now an unconditional key in the `$attributes` array,
  written exactly like `notes` every time.
- `UpdateCaseAction.php`: the `IAuditLogService` dependency and the open→closed audit-logging
  branch for `injury.discharge_summary_added`. The action is back to a one-line passthrough to the
  service, matching its pre-feature shape.
- `ActivityLabels.php` / `ActivityDescriptionResolver.php`: the `injury.discharge_summary_added`
  entries (action string no longer exists anywhere).
- The `UpdateCaseData::$dischargeSummary` default of `null` — it's now a required constructor
  argument like every sibling field, forcing every call site to state explicitly what it means for
  this update (a real value, or a pass-through of the current one), the same discipline already
  applied to `title`/`diagnose`/`notes`/etc.

Confirmed via grep: no other audit logging exists for `notes`/`diagnose` edits (`InjuryService`
has none, only notification events and report-email queuing) — so removing the discharge-summary
audit call doesn't leave a gap relative to how its sibling fields are already treated; case edits
are simply not audited today, discharge summary included.

### What replaced it

- `UpdateCaseData::$dischargeSummary` is a required `?string` (no default). Every
  `new UpdateCaseData(...)` call site now explicitly passes it — either a real edited value (the
  two intentional edit sites) or `$case->discharge_summary` as a pass-through (every site that
  isn't editing it: `closeCase()`, `reopenCase()`, and the two pre-existing test helpers in
  `CaseClosedReportEmailTest.php` / `Batch2ValidationFixesTest.php`), exactly the same pattern
  already used there for `notes`/`diagnose`/`cause`.
- `PatientCaseDetail.php`: new `caseEdit_discharge_summary` property, populated in
  `initCaseEditFields()`, validated (`nullable|string|max:5000`, identical to `caseEdit_notes`) and
  passed through in `saveCaseInfo()`.
- `detail.blade.php`: a "Discharge Summary" textarea added to the inline edit-mode Case Info grid
  (`pcd-case-info-grid--edit`), positioned directly after Notes, same markup/classes as the Notes
  field. **Also added a matching read-only "Discharge Summary" row to the view-mode Case Info grid**
  (next to the existing read-only Notes row) — a judgment call to fully honor "treat it exactly
  like Notes," since Notes itself is visible in both view and edit mode, not edit mode alone. This
  means on a closed case the value now appears twice: once as a normal Case Info field (like every
  other field) and once more in the dedicated `discharge-summary-card.blade.php` below. That
  duplication is intentional per the task's own framing — quietly present among the other fields
  throughout the case, then given a distinct "here's how this case ended" spotlight once closed.
  Flagging this explicitly in case the duplication isn't wanted.
- `case-form-fields.blade.php`: "Discharge Summary" textarea added inside the existing
  `@if ($showStatus ?? false)` block (Edit Case quick-modal only, not Create Case), positioned
  after End Date.
- `ManagesPatientCasesList.php`: `discharge_summary` added to `resetCaseForm()`'s defaults,
  `openEditCase()`'s population, and `updateCase()`'s `UpdateCaseData` construction (via the
  existing `emptyCaseFormValue()` helper — same treatment as `notes`).
- `UpdateCaseRequest.php`: added `'caseForm.discharge_summary' => ['nullable', 'string',
  'max:5000']` (Edit-only rule set, matching where the field is actually exposed).
- `discharge-summary-card.blade.php`: **unchanged**, per the task's explicit instruction — still
  renders only when `status === 'closed' && filled($case->discharge_summary)`.

### Tests

- `tests/Unit/Domains/Injuries/Actions/UpdateCaseActionTest.php` — the 6 close-flow-specific tests
  and the `closeCaseUpdateData()` helper were removed. Replaced with a `updateCaseDataFor()` helper
  (builds a full pass-through `UpdateCaseData` from a case with named overrides) and 5 tests
  treating the field like `notes`: persists a value written through a normal update (and is
  encrypted); overwrites an existing value; clears to `null` when the payload sends `null`;
  persists when set in the same call that closes the case; survives a reopen when passed through
  unchanged (mirroring how `reopenCase()` actually calls it now, not a special "preserved by
  omission" mechanism).
- `tests/Unit/Domains/Injuries/DTO/UpdateCaseDataTest.php` — both existing tests updated to pass
  `dischargeSummary` explicitly (now required), one asserting a real value round-trips, one
  asserting `null` round-trips.
- `tests/Feature/Domains/PatientPortal/CaseClosedReportEmailTest.php` and
  `tests/Feature/Domains/Batch2ValidationFixesTest.php` — their `UpdateCaseData` construction sites
  updated to pass `dischargeSummary: $injury->discharge_summary` / `$case->discharge_summary`
  (pass-through), required now that the constructor argument has no default. No behavioral change
  to these tests otherwise.
- `tests/Feature/Filament/Physio/DischargeSummaryTest.php` — rewritten. Kept the 3 display-card
  tests unchanged (still valid — the card's own logic didn't change). Removed the "capture on
  close" and "reopen and re-close" describe blocks (behaviors that no longer exist) and inverted
  the old "write-once guard" block, which used to assert the field *couldn't* be set outside the
  Close Case modal — now asserts the opposite: settable through `saveCaseInfo()` while open,
  settable through the cases-list quick-edit `updateCase()` while open (standalone and in the same
  submission that closes the case), locked via `saveCaseInfo()` once closed (mirrors the existing
  `ClosedCaseReadOnlyTest.php` pattern for `assertCaseOpenForMutation()`), locked via
  `openEditCase()` once closed (mirrors the existing `ClosedCaseReadOnlyTest.php` cases-list
  pattern), and survives a reopen unchanged.

### Test results

Per standing project preference, scoped test runs only (not a full-suite baseline/comparison) —
see [[feedback_test_scope]]. Ran everything touched or directly adjacent to this revision, in the
Docker PHP 8.4 container:

| File | Result |
|---|---|
| `UpdateCaseActionTest.php` | 7 passed |
| `UpdateCaseDataTest.php` | 2 passed |
| `InjuryEncryptionTest.php` | 4 passed |
| `DischargeSummaryTest.php` | 10 passed |
| `ClosedCaseReadOnlyTest.php` | 5 passed |
| `CaseClosedReportEmailTest.php` | 4 passed |
| `Batch2ValidationFixesTest.php` | 13 passed |
| `PatientProfilePageTest.php` (Physio) | 9 passed |
| **Total** | **54 passed, 0 failed** |

A full two-run whole-suite comparison against the last confirmed baseline (2748 passed / 3 skipped)
was not performed this round, per explicit user instruction during this session ("just run updated
features not everything") overriding the task doc's default full-suite instruction. If a full
regression run is wanted before this is considered final, ask for it explicitly.

### Not done / out of scope (this revision)

- No full-suite run (see above — scoped tests only, by explicit instruction this round).
- Did not reconsider or touch the Create Case modal — discharge summary remains absent there by
  design (see Step 0 re-confirmation above).
