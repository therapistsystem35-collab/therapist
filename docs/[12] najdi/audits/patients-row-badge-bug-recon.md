# Physio Patients Row Badge Bug — Recon (Phase 1)

**Date:** 2026-07-20  
**Scope:** Row status column on `/physio-dashboard/patients` — read-only.  
**Status:** STOP GATE — no fix applied.

---

## 1. Where badges are rendered

| Surface | File | Lines |
|---------|------|-------|
| Desktop table | `resources/views/filament/physio/pages/patients.blade.php` | ~286–337 |
| Mobile cards | Same file | ~395–412 |

No ViewModel/DTO per row — badges are inline in the `@forelse ($this->patients as $patient)` loop.

---

## 2. Case badge data source (intended)

```php
$hasOpenCase = (bool) ($patient->has_open_case ?? false);
// ...
{{ $hasOpenCase ? 'Open' : 'Closed' }}
```

Account badge uses `$patientUser->is_active` (correct — `users.is_active`).

**Not** using `$patient->is_active` for the case badge (good — that accessor is active-injury-only).

**Not** logic-inverted in Blade — ternary is correct (`true` → Open).

---

## 3. Root cause classification

### **Wrong / missing data source** (not inversion)

`has_open_case` is **never hydrated** on list rows.

**Evidence (tinker, local Docker):**

```text
listForTherapist(...)->first()
  has_open_case = null
  attrs contains has_open_case = false
```

Patient with `active` injury; Open Cases stat = 1; `case=open` filter returns the row — predicates are fine.

**Mechanism:** In `PatientRepository::listForTherapist()`:

```php
return $this->buildFilteredPatientQuery(...)
    ->with('user')
    ->withExists([
        'injuries as has_open_case' => fn ($q) => $q->whereIn('status', OPEN_INJURY_STATUSES),
    ])
    ->select('patients.*')   // ← overwrites SELECT; drops exists subquery
    ->orderBy('patients.id')
    ->cursorPaginate(...);
```

Laravel: `select('patients.*')` **after** `withExists()` replaces the entire SELECT list. The `has_open_case` exists column is omitted. Blade falls back to `?? false` → always **Closed**.

**Verification:**

| Query order | `has_open_case` on row |
|-------------|------------------------|
| `withExists` then `select('patients.*')` | MISSING (bug) |
| `select('patients.*')` then `withExists` (with join) | `true` ✓ |
| `withExists` only (no trailing select) | `true` ✓ |

`select('patients.*')` exists to prevent `users.id` overwriting `patients.id` when joining `users` in `buildFilteredPatientQuery()` — that rule must stay.

**Admin contrast:** `AdminPatientRepository` applies `withExists(['patientInjuries as has_open_case' => ...])` on a `User` query **without** a trailing `select('users.*')` that clobbers it — Admin row badges work (see `AdminPatientsSplitFilterTest`).

---

## 4. Proposed fix (one-line core)

**File:** `app/Domains/Patients/Repositories/PatientRepository.php` — `listForTherapist()` only.

**Change:** Move `->select('patients.*')` **before** `->withExists(...)`, or remove trailing select and add `select('patients.*')` at the start of the chain after the join builder returns.

Example:

```php
return $this->buildFilteredPatientQuery($therapistUserId, $filters)
    ->select('patients.*')
    ->with('user')
    ->withExists([
        'injuries as has_open_case' => static fn (Builder $injuryQuery) => $injuryQuery
            ->whereIn('status', self::OPEN_INJURY_STATUSES),
    ])
    ->orderBy('patients.id')
    ->cursorPaginate(...);
```

This is **hydration order only** — no predicate, DTO, service, or filter/count changes.

**Regression test to add (Phase 2):** assert `listForTherapist` row with active injury has `(bool) $row->has_open_case === true`.

---

## 5. Profile page badge (Sarah Demo top-right)

**File:** `resources/views/filament/physio/patients/profile.blade.php` ~212–221

```blade
@if ($patient->is_active)
    <span class="pp-badge-active">Active</span>
@else
    <span class="pp-badge-inactive">Inactive</span>
@endif
```

**Same bug?** **No** — different binding.

| | List case badge | Profile header badge |
|--|-----------------|----------------------|
| Source | `$patient->has_open_case` (broken hydration) | `$patient->is_active` accessor |
| Semantics | Open = `active` + `on_hold` | “Active” = at least one `active` injury only |
| Sarah (1 active + 1 closed) | Shows Closed (bug) | Shows Active (matches accessor) |

Profile badge is **legacy case-ish labeling** (“Active/Inactive”), not account status and not Open/Closed. For Sarah it is **consistent with the accessor** but **misleading** vs the new list vocabulary (Open/Closed + Account Active/Disabled).

**Recommendation:** Treat profile badge as **separate follow-up** unless Phase 2 scope includes aligning profile header to dual Open/Closed + Account badges. Not required to fix the list row bug.

---

## 6. Badge labeling clarity

Current list UI:

- Two stacked pills: “Open/Closed” and “Active/Disabled”
- Dimension only on `title` tooltip (`Case status` / `Account status`)
- Filter bar already labels dimensions; row does not

**Risk:** “Active” on account badge vs “Open” on case badge is clear to engineers but ambiguous to therapists (both sound “patient is in treatment”).

**Proposed approach (Phase 2, if approved):**

- Add a visible micro-label per badge (matches filterbar uppercase style), e.g.:
  - `CASE` + Open/Closed pill
  - `ACCOUNT` + Active/Disabled pill
- Or prefix text inside pill: `Case · Open` / `Account · Active`
- Style via existing `physio-patients-status-badge` classes in `patients.css` — no Tailwind responsive prefixes

Admin patients table uses dual badges with tooltip only — Physio can go slightly clearer without changing Admin.

---

## 7. Test baseline (pre-fix)

```bash
docker exec myproject-app-1 php artisan test \
  tests/Feature/Filament/Physio/PhysioPatientsSplitFilterTest.php \
  tests/Feature/Filament/Physio/PatientsListPageTest.php
```

**Result:** 64 passed, 0 failed, 0 skipped (no test currently asserts `has_open_case` on Physio list rows).

---

## STOP GATE summary

| Question | Answer |
|----------|--------|
| Root cause | **Missing data** — `has_open_case` stripped by `select()` after `withExists`; not inversion |
| File/lines to change | `PatientRepository.php` `listForTherapist()` ~130–137 (select/withExists order); Blade logic OK |
| Profile “Active” badge | **Unrelated** binding (`is_active` accessor); fine for active-only semantics; relabel/align is optional follow-up |
| Labeling tweak | Recommended: visible Case/Account dimension labels on row badges |

**Awaiting approval before Phase 2.**

---

## Phase 2 — completed (2026-07-20)

- Fixed `listForTherapist()` select/`withExists` ordering so `has_open_case` hydrates.
- Added visible **Case** / **Account** micro-labels on list row badges.

**Deferred follow-up:** Align physio patient profile header badge (`profile.blade.php` ~212–221, `$patient->is_active` accessor) to Open/Closed + Account semantics — separate task; do not conflate with list row fix.
