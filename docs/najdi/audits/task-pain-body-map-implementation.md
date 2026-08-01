# Pain Body Map — Phase 2 Implementation

Implements the current-state-only pain body map feature scoped in
`task-pain-body-map-recon.md`. Placement follows the confirmed decision: thumbnail in the Case
Info grid's **row 3, columns 3–4** (next to Notes), not row 2 — Diagnosis stays double-width,
unchanged.

## Files

### Schema
- `database/migrations/2026_07_31_000001_create_injury_pain_points_table.php` — `injury_pain_points`:
  `id`, `injury_id` (FK → `injuries`, cascade delete, indexed), `view` (enum: `front`/`back`),
  `x`/`y` (`decimal(5,4)`, normalized 0–1 fractions of the SVG bounding box), `severity`
  (enum: `mild`/`moderate`/`severe`), timestamps.

### Domain layer (`App\Domains\Injuries`)
- `Models/PainPoint.php` — new model, table `injury_pain_points`.
- `Models/Injury.php` — added `painPoints(): HasMany`.
- `DTO/SavePainMapData.php` — `injuryId`, `therapistUserId`, `patientUserId`, `points` (array of
  `{view, x, y, severity}`).
- `Exceptions/PainMapCannotBeSavedException.php` — `notOwned()`, `closedCase()`,
  `invalidPoint(string)`, `tooManyPoints(int)`. Follows the live `FormEntryAnswerCannotBeSavedException`/
  `TemplateCannotBeAssignedException` convention (named static factories on a `LogicException`
  subclass) rather than the deleted `PhysicalAssessmentService`'s `abort(403)`, per the corrected
  guard pattern.
- `Interface/Repositories/IPainPointRepository.php` + `Repositories/PainPointRepository.php` —
  `replaceForInjury(int $injuryId, array $points): void`, wrapped in `DB::transaction()`: delete
  all existing rows for the injury, bulk-`insert()` the new set.
- `Interface/Services/IPainMapService.php` + `Services/PainMapService.php` — `save(SavePainMapData): Injury`.
  Validates point count (≤50), `view`/`severity` enum membership, `x`/`y` bounds (0–1); ownership
  check via a direct `Injury::query()->find($injuryId)` + `therapist_id`/`user_id` comparison
  (**not** `IInjuryService::findForPatient()`, see "Deviation" below); closed-case guard via
  `CaseMutationGuard::isClosed()`.
- `Actions/SavePainMapAction.php` — calls `IPainMapService::save()`, then `IAuditLogService::log('injury.pain_map_saved', ...)`.
  Matches `CreateCaseAction`'s shape: the Action owns audit logging, the Service stays audit-free.
- `Providers/InjuryServiceProvider.php` — bound `IPainPointRepository → PainPointRepository`,
  `IPainMapService → PainMapService`.

### Eager-loading
- `Repositories/InjuryRepository.php` — added `'painPoints'` to all three relation lists
  (`findForPatient`, `updateCase`'s `fresh()`, `closeCase`'s `fresh()`).
- `Filament/Physio/Patients/Pages/PatientCaseDetail.php` — added `'painPoints'` to
  `getCaseProperty()`'s `$case->load([...])` call, so the thumbnail has data on first render.

### Livewire component (`PatientCaseDetail.php`)
New public state: `showPainMapModal`, `painMapPoints` (array). New methods: `openPainMapModal()`
(loads current points, dispatches `pain-map-opened`), `closePainMapModal()`, `addPoint(view, x, y, severity)`
(closed-case guarded), `clearPainMapPoints()` (closed-case guarded, dispatches `pain-map-cleared`),
`savePainMap()` (closed-case guarded, calls `SavePainMapAction`, catches
`PainMapCannotBeSavedException` → `notifyError`). All mutating methods reuse the existing
`assertCaseOpenForMutation()` from `GuardsClosedPhysioCase` — same guard already used by
sessions/documents on this page.

### UI
- `resources/views/filament/physio/patients/partials/pain-map-figure.blade.php` — single source
  of truth for the front/back SVG outline (`viewBox="0 0 100 200"`, thin-stroke humanoid silhouette,
  back view adds a spine line). Included by both the thumbnail and the editor — **no artwork
  duplication.**
- `resources/views/filament/physio/patients/partials/pain-map-thumbnail.blade.php` — read-only,
  ~45×60px front+back figures side by side, static dots, "Not yet assessed" label when empty,
  clickable (`wire:click="openPainMapModal"`) in both states.
- `resources/views/filament/physio/patients/partials/pain-map-modal.blade.php` — interactive
  editor: severity picker (mild/green, moderate/amber, severe/red), front/back SVGs, "Clear all" /
  "Save" actions, closed-case read-only banner. Placed via `@include` alongside the page's other
  modals (session, delete-case, export, close-case).
- `resources/views/filament/physio/patients/cases/detail.blade.php` — thumbnail included in the
  Case Info grid's row 3, columns 3–4 (a second `pcd-case-info-field--wide` div right after Notes);
  modal `@include`d near the page's other modals; new stylesheet linked.
- `public/css/filament/Physio/Patient/painMap.css` — new file, raw `@media` only (no Tailwind
  responsive utilities in the panel CSS, per project rule).

### SPA wiring (click-to-place)
Follows the Income Statement / Analytics `@script`/`wire:ignore`/`$wire` convention, with one
deliberate adjustment — see "Deviation" below. `@script` is placed **unconditionally** in
`pain-map-modal.blade.php` (outside the `@if ($showPainMapModal)` block that mounts/tears down the
teleported dialog), runs once per page load, and uses:
- Global click delegation on `document` (severity-button clicks and SVG clicks), rather than
  binding directly to the SVG/button elements.
- `$wire.on('pain-map-cleared', ...)` to remove client-drawn dots when "Clear all" is clicked.
- `$wire.on('pain-map-opened', ...)` to reset the severity picker to "mild" each time the modal opens.
- Direct `$wire.addPoint(view, x, y, severity)` call on SVG click, matching the task's example.
- `window.__painMapEditorInitialized` guard against double-binding, matching the project's
  existing `window.__adminAnalyticsChartInstances`-style idiom.

## Deviations from the recon-confirmed plan (both deliberate, both verified by tests)

1. **Ownership check bypasses `IInjuryService::findForPatient()`.** Recon confirmed this method
   as the reuse target, but implementing against it surfaced a hidden coupling: `InjuryService::findForPatient()`
   resolves ownership internally against `auth()->id()`, not the `patientUserId`/`therapistUserId`
   arguments passed to it. Using it in `PainMapService` would have made the service silently depend
   on global auth state instead of its own explicit DTO fields — caught by two unit tests failing
   with an ownership error where a closed-case error was expected, before either code path had a
   chance to touch the database incorrectly. Fixed by querying `Injury::query()->find($injuryId)`
   directly and comparing `therapist_id`/`user_id` explicitly, matching the *other* live convention
   already flagged in recon (`FormEntryService`'s direct-lookup ownership idiom), which has no such
   coupling. No user-facing behavior change — in the real Livewire flow `therapistUserId` is always
   `auth()->id()` of the acting user, so this was invisible outside of tests, but the service is now
   correctly self-contained.
2. **`@script` placed outside the modal's `@if` block, using event delegation instead of direct
   element binding.** The existing `@script`/`wire:ignore` precedents (Income Statement, Analytics)
   all wire up canvases that are permanently present in the DOM. This modal is conditionally
   mounted/torn down (`x-teleport` + `@if ($showPainMapModal)`), and there's no existing precedent
   in this codebase for interactive `@script` JS inside a conditionally-teleported subtree, so
   binding listeners directly to the SVG/button elements risked a timing race against Alpine's
   teleport. Event delegation on `document` sidesteps that: listeners only need the target elements
   to exist at click time, not at script-mount time.

## Tests

New:
- `tests/Unit/Domains/Injuries/Repositories/PainPointRepositoryTest.php` (5) — replace-all
  semantics, cross-injury isolation, empty-set clearing, and a rollback test that forces a DB
  enum-constraint violation mid-insert and confirms the original points survive untouched (no
  mixed state).
- `tests/Unit/Domains/Injuries/Services/PainMapServiceTest.php` (12) — valid save, replace (not
  append) on a second save, point-count limit (51 rejected / 50 accepted), invalid `view`/`severity`,
  `x`/`y` out-of-bounds (both directions) and boundary values (0/1 accepted), ownership mismatch
  (therapist and patient), closed-case guard.
- `tests/Unit/Domains/Injuries/Actions/SavePainMapActionTest.php` (1) — confirms
  `SavePainMapAction` writes an `AuditLog` row via `IAuditLogService` (action `injury.pain_map_saved`).
- `tests/Feature/Filament/Physio/PainMapTest.php` (9) — thumbnail empty/populated states; full
  open → add points → save → close → reopen-fresh-component round trip confirming the same points
  render; clear-all not persisting until save; invalid point rejected through the real error path
  (not silent); modal still opens read-only on a closed case; `addPoint`/`clearPainMapPoints`/`savePainMap`
  all blocked on a closed case via `assertNotified()`, not a silent no-op.
- `tests/Feature/Domains/ClosedCaseMutationGuardTest.php` (+1) — added a `PainMapService` case to
  the project's canonical closed-case guard suite, alongside the existing session/exercise/document/
  form-entry cases.

28 new tests total.

### Runs (Docker PHP 8.4, scoped to the feature + its blast radius — `tests/Unit/Domains/Injuries`,
`tests/Feature/Filament/Physio`, `tests/Feature/Domains/ClosedCaseMutationGuardTest.php` — per
standing instruction to test only the changed area, not the full suite)

- Run 1: **583 passed, 0 failed, 0 skipped** (2103 assertions)
- Run 2: **583 passed, 0 failed, 0 skipped** (2103 assertions)

Identical counts both runs. This scope was not run before the feature existed (baseline skipped
per instruction), so "before/after" is: 28 new tests added, all passing, zero regressions observed
in the ~555 pre-existing tests covering the same directories (Injuries domain unit tests, all
Physio Filament feature tests, and the closed-case guard suite — the full blast radius of the
files this change touched: `Injury.php`, `InjuryRepository.php`, `InjuryServiceProvider.php`,
`PatientCaseDetail.php`).

## Artwork consistency

Confirmed no drift: `pain-map-thumbnail.blade.php` and `pain-map-modal.blade.php` both
`@include('filament.physio.patients.partials.pain-map-figure', ['view' => ...])` for the outline —
neither file contains its own copy of the SVG path data. Dot placement math is identical in both
(`cx = x * 100`, `cy = y * 200` against the shared `viewBox="0 0 100 200"`), so a point saved via
the editor renders at the same relative position in the thumbnail.

## Not done / explicitly out of scope

- No case-creation step needed (confirmed in recon and unchanged): thumbnail renders the
  empty-state outline automatically for any case with zero `injury_pain_points` rows.
- No caching introduced anywhere in this feature, consistent with the rest of the Injuries domain.
- No individual point removal in the editor — task only specified "Clear all" and "Save"; adding
  per-point delete would be scope creep beyond what was asked.
