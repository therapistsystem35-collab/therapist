# Pain Body Map — Phase 1 Recon

Read-only recon for the new "pain body map" feature (Case Info thumbnail + modal editor).
No files were modified. All six items below are answered; **item 1 surfaces a discrepancy
between the task's assumed layout and the actual markup that needs a decision before Phase 2.**

---

## 1. Case Info card location — ⚠️ layout discrepancy found

**File:** `resources/views/filament/physio/patients/cases/detail.blade.php` (read-only variant:
lines 130–199, inside `<div id="case-info-section" class="pcd-card pcd-case-info">`)
**Backing page:** `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`
**Grid CSS:** `public/css/filament/Physio/Patient/patientCaseDetail.css:668-733` (`.pcd-case-info-grid`)

The grid is `display: grid; grid-template-columns: repeat(4, minmax(0,1fr))` at `≥768px` (2 cols
below that, plain `@media`, no Tailwind responsive utilities — consistent with project rules).
Fields are plain `<div class="pcd-case-info-field">` in document order; there is **no explicit
empty cell markup anywhere** — layout is pure CSS Grid auto-placement.

Actual field order and spans:

| Row | Cells |
|---|---|
| 1 | Status · Body area · Severity · Timeline (4× single-width) |
| 2 | Case type · Cause · **Diagnosis** (`pcd-case-info-field--wide` → `grid-column: span 2`, fills columns 3–4) |
| 3 | **Notes** (`pcd-case-info-field--wide`, fills columns 1–2) — columns 3–4 of row 3 are empty (auto-placement, not markup) |

**The task's premise is wrong on two counts:**
- Diagnosis is not a single normal cell — it's already double-width and fills what the task
  called "the empty 4th cell" of row 2. Row 2 has **zero** unused grid area.
- Notes is a field the task description didn't mention at all. It's the thing that trails into
  a new row, and *that* row (row 3, cols 3–4) is where the only true empty space exists — next to
  Notes, not next to Diagnosis/Case Type/Cause.

Same field set is duplicated in the edit-mode variant (lines 200–261): a read-only meta strip
(Status/Body area/Severity/Timeline, `pcd-case-info-grid--readonly`) plus a separate 4-col edit
grid (`pcd-case-info-grid--edit`) with Case type / Cause / Diagnosis(wide) / Notes(wide) inputs —
same wide-field pattern, same trailing empty space in edit mode too.

**Decision needed before Phase 2:** place the thumbnail in row 3, columns 3–4 (next to Notes,
matching the true empty grid area), or restructure the grid (e.g. shrink Diagnosis back to
single-width so a literal 4th cell opens up in row 2, matching the task's original visual intent).
Both are viable; the row-3 placement requires no grid restructuring, but visually sits under
Notes rather than under Diagnosis/Timeline as the task sketch implied.

---

## 2. Injury model, relations, `CaseMutationGuard`

**Model:** `app/Domains/Injuries/Models/Injury.php` (`App\Domains\Injuries\Models\Injury`)
Relations: `patient()` (BelongsTo), `user()` (BelongsTo), `therapist()` (BelongsTo, `therapist_id`),
`formEntries()` (HasMany), `workoutSessions()` (HasMany), `documents()` (HasMany
`InjuryDocument`), `lifestyles()` (HasMany `InjuryLifestyle`), `psychologicalRecords()` (HasMany
`InjuryPsychological`). `diagnose`/`notes`/`cause` are `encrypted` casts. No physical-assessment
relation remains (removed in `e11b5260`) — the sibling pattern to copy for `painPoints()` is
`lifestyles()`/`psychologicalRecords()`.

**`CaseMutationGuard`:** `app/Domains/Injuries/Support/CaseMutationGuard.php`
```php
final class CaseMutationGuard
{
    public static function isClosed(Injury $case): bool
    {
        return $case->status === 'closed';
    }

    public static function assertOpen(Injury $case, string $message): void
    {
        if (self::isClosed($case)) {
            throw new InvalidCaseStateException($message);
        }
    }
}
```
Call pattern to reuse verbatim: `CaseMutationGuard::assertOpen($injury, 'Cannot modify pain map on a closed case.');`
Throws `App\Domains\Injuries\Exceptions\InvalidCaseStateException` (plain `RuntimeException`).
`status` is a plain string column (`active` / `on_hold` / `closed`).

---

## 3. Ownership guard pattern

`PhysicalAssessmentService` no longer exists (deleted in `e11b5260`), but its ownership idiom is
still the live convention — confirmed active today in `app/Domains/Templates/Services/FormEntryService.php`,
which is the **more current** reference (post-refactor) and should be followed over the deleted
class:

```php
if ($injury === null || (int) $injury->therapist_id !== $data->therapistUserId) {
    throw TemplateCannotBeAssignedException::caseNotOwned();
}
```

Same idiom repeats throughout that file (`sessionNotOwned()`, `notOwned()` for form entries) and
in `app/Domains/Finance/Services/TransactionService.php:164,188`.

**Important correction to the old recon expectation:** the deleted `PhysicalAssessmentService`
used `abort(403)` on ownership failure, but the live `FormEntryService` convention uses a
**dedicated exception class with static named factory methods** (`TemplateCannotBeAssignedException::caseNotOwned()`).
`PainMapService` should follow the live pattern: a `PainMapCannotBeSavedException` (or similar)
with `notOwned()` / `closedCase()` static factories, not `abort(403)`.

Lookup source: `IInjuryService::findForPatient(int $injuryId, int $patientUserId): ?Injury` →
`app/Domains/Injuries/Repositories/InjuryRepository.php:41-53`.

---

## 4. SPA interactive-component pattern (`@script`/`wire:ignore`)

Confirmed convention, used consistently and documented as the required standard in
`docs/najdi/audits/livewire-health-recon.md` and `docs/najdi/audits/ai-assistant-recon.md`.
Reference implementations: `resources/views/filament/physio/pages/finance/income-statement.blade.php`
and `resources/views/filament/admin/pages/analytics.blade.php`.

Pattern:
- Container (canvas/svg/JSON payload) carries `wire:ignore`:
  `<canvas id="..." wire:ignore></canvas>`
- JS lives inside `@script` … `@endscript`, with `nonce="{{ $cspNonce }}"` on the `<script>` tag
  (CSP middleware `AssignCspNonce` is active on these panels — the pain-map editor script must
  carry the same nonce).
- PHP → JS: component dispatches a browser event (`$this->dispatch('...')`), JS listens via
  `$wire.on('event-name', function () { ... })`.
- JS → PHP: direct call/write via the Alpine `$wire` proxy — `$wire.set('property', value)` or
  calling a public method directly (`$wire.methodName(args)`), equivalent to `$wire.call(...)`.
- Chart instances are cached on a `window.__...` global so they survive Livewire's morph/re-render
  without leaking.

Why (per `ai-assistant-recon.md`): Filament's `CONTENT_START`/`CONTENT_END` render-hook region is
morphed/torn down on every SPA navigation, so plain `<script>`/`DOMContentLoaded` init does not
survive `wire:navigate`; only `@script` (re-executed by Livewire on each mount) reliably re-inits.

Applied to the pain-map editor: wrap the SVG container in `wire:ignore`, put the click handler in
`@script`/`@endscript` with the nonce, compute the SVG-relative `x`/`y` on click and call
`$wire.addPoint(view, x, y, severity)` directly, and listen for a `$wire.on('pain-map-updated', ...)`
event dispatched after save to resync state — mirroring the `finance-charts-updated` /
`admin-analytics-updated` round trip.

---

## 5. `PatientCaseDetail` mount / eager-loading

`mount()` (`PatientCaseDetail.php:143-176`) does auth/decrypt only, no eager-load. The actual
eager-load site is the `getCaseProperty()` computed property (lines 214-239), which fetches via
`IInjuryService::findForPatient()` then does `$case->load([...])`:

```php
$case->load([
    'documents',
    'lifestyles',
    'psychologicalRecords',
]);
```

Root eager-load (used by `findForPatient()` itself) is in
`app/Domains/Injuries/Repositories/InjuryRepository.php:41-53`:
```php
Injury::query()
    ->with([
        'workoutSessions.therapist',
        'documents.uploader',
        'lifestyles',
        'psychologicalRecords',
    ])
    ->whereKey($injuryId)
    ->where('user_id', $patientUserId)
    ->first();
```
Same relation list is repeated in `updateCase()` and `closeCase()` via `$injury->fresh([...])`.

**For `painPoints`:** add `'painPoints'` to all three eager-load sites (`InjuryRepository::findForPatient`,
`updateCase`, `closeCase`) plus the `$case->load([...])` call in `PatientCaseDetail::getCaseProperty()`
— matching exactly how `lifestyles`/`psychologicalRecords` are wired, so the thumbnail has data on
first render without a separate lazy fetch.

**Confirmed:** `physicalAssessments` and all related symbols are fully removed (zero matches
codebase-wide) — replaced by the generic `formEntries`/template system. No stale references to
clean up for this feature.

---

## 6. Migrations directory / naming convention

Directory: `database/migrations/`. Convention: `{Y_m_d}_{sequence}_{snake_case_description}.php`,
sequence is a 6-digit counter per day starting `000001` (occasionally a HHMMSS-style value for
same-day multiple, e.g. `2026_07_23_120001_...`). Most recent entries:
```
2026_07_30_000001_add_is_active_to_form_entries_table.php
2026_07_30_000002_drop_injury_physical_assessments_table.php
```
New migration should follow: `2026_07_31_000001_create_injury_pain_points_table.php` (today's
date per session context; bump sequence if another migration lands first same day).

---

## Supporting confirmations

- **DDD chain template to copy:** `CreateCaseAction` → `InjuryService`/`IInjuryService` →
  `InjuryRepository`/`IInjuryRepository` → `CreateCaseData` DTO → `Injury` model, bound in
  `app/Providers/InjuryServiceProvider.php::register()` (two `$this->app->bind(...)` lines per
  interface pair — same file/pattern to extend for `IPainMapRepository`/`IPainMapService`).
- **`AuditLogService`:** `app/Domains/System_Loggings/Services/AuditLogService.php`, interface
  `IAuditLogService::log(string $action, ?Model $target, ?int $actorId, array $old, array $new, ...)`.
  Only `AuditLogService` itself calls `AuditLog::create()`. Call site pattern, from
  `CreateCaseAction::execute()`:
  ```php
  $this->auditLogService->log('injury.opened', $injury, auth()->id(), [], [...]);
  ```
  `PainMapService`/`SavePainMapAction` should inject `IAuditLogService` and log e.g.
  `'pain_map.saved'` the same way — never `AuditLog::create()` inline.
- **`LogRedactor`:** `app/Core/Logging/LogRedactor.php`. Static helpers `maskContact()`,
  `maskEmail()`, `maskPhone()`, `maskSensitiveSubstrings()`, `exceptionContext()`. Any log call
  that might include free text derived from user input/exceptions must go through
  `maskSensitiveSubstrings()` first (example: `GenerateTherapistExportJob.php:124`).
- **No-cache posture confirmed:** the only `Cache::` usage in the Injuries domain
  (`InjuryService.php:272-273`) is invalidating aggregate open/closed *case count* keys — no
  clinical/PHI field content is ever cached. `PainMapService`/`PainPointRepository` should not
  introduce any caching, consistent with how `lifestyles`/`psychologicalRecords`/`formEntries`
  (ROM/Strength-adjacent clinical data) are handled today: always a fresh query, no Redis layer.
- **"Case" vs `Injury` terminology:** confirmed the "Case Info" card renders an `Injury` Eloquent
  instance directly (`$case = $this->case;` in Blade, backed by `getCaseProperty(): ?Injury`).
  "Case" is a UI/naming-layer synonym only; the pain-map feature's domain code should live under
  `App\Domains\Injuries\*` alongside `Injury`, matching every other Injury-adjacent feature.
- **Case creation (Phase 2e):** no separate "assign" step needed — every `Injury` row is eligible;
  thumbnail should render the empty-state outline automatically for zero `injury_pain_points` rows,
  exactly as Diagnosis/Notes already render `—` placeholders when blank. No new state to seed on
  case creation.

---

## Open decision for Phase 2 (blocking)

Item 1 above is a real blocker, not a nitpick: the task's assumed "row 2, empty 4th cell" does not
exist in the current markup. Please confirm placement before Phase 2 starts:
1. **Row 3, columns 3–4** (next to Notes) — zero grid restructuring, but sits visually apart from
   Diagnosis/Timeline.
2. **Restructure row 2** — shrink Diagnosis to single-width (breaking its current wide/legible
   layout) to free a literal 4th cell next to it, matching the task sketch exactly.

Everything else in this recon is unblocked and ready for Phase 2 once placement is confirmed.
