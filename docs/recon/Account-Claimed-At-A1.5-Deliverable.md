# Task A1.5 — Backfill `account_claimed_at` for already-activated patients

**Date:** 2026-06-20  
**Scope:** One-time data migration closing the A1 gap before A2 identity-edit authorization ships. No authorization changes. No consolidation of `account_activated` / `activated_at`.

---

## Task 0 — Recon findings

### 1. Backfill population (dev DB, pre-migration)

| Metric | Count |
|--------|------:|
| `role = patient` AND `account_activated = true` AND `account_claimed_at IS NULL` | **1** |
| Of those, with `activated_at` set | **1** |
| Of those, with `activated_at` null (dirty / fallback candidates) | **0** |
| Total patient users | 1 |

**Conclusion:** Single `UPDATE … WHERE` is safe — no chunking needed at current scale.

### 2. Migration convention

Referenced precedent `2026_05_22_000002_backfill_gender_dob_from_patients_to_users.php` is **not present** in this repo. Closest existing pattern: data-only migrations such as `2026_06_16_000001_cleanup_orphaned_income_rent_category.php` — anonymous migration class, `declare(strict_types=1)`, Eloquent/DB facade in `up()`, irreversible or scoped `down()`.

New file follows that pattern: `2026_06_20_000003_backfill_account_claimed_at_for_activated_patients.php` (sequenced after A1 schema migration `000002`).

### 3. Dirty-row / fallback assessment

- **`activated_at` null despite `account_activated = true`:** 0 rows on dev DB (theoretical case only there).
- **Fallback to `updated_at`:** implemented and covered by test; migration logs a warning with affected user IDs when used.
- **Unbackfillable rows** (no `activated_at`, no `updated_at`): migration throws `RuntimeException` and stops — no arbitrary guess.

---

## Task 1 — Migration

**File:** `database/migrations/2026_06_20_000003_backfill_account_claimed_at_for_activated_patients.php`

**Logic:**

```sql
UPDATE users
SET account_claimed_at = COALESCE(activated_at, updated_at)
WHERE role = 'patient'
  AND account_activated = true
  AND account_claimed_at IS NULL
  AND COALESCE(activated_at, updated_at) IS NOT NULL
```

- Logs `account_claimed_at backfill completed` with row counts.
- Logs warning when any row used `updated_at` fallback (IDs included).
- Post-update guard: fails if any activated patient still has `account_claimed_at IS NULL`.

**`down()`:** Sets `account_claimed_at = NULL` for rows stamped from `activated_at` or from `updated_at` fallback (does not touch rows stamped by live A1 login with a different timestamp).

---

## Task 2 — Verify

| Check | Result |
|-------|--------|
| Dev DB post-migration gap (`account_activated = true AND account_claimed_at IS NULL`) | **0** |
| Sample row | `account_claimed_at` matches `activated_at` (`2026-06-20 11:50:41`) |
| A1 first-login stamp (`WHERE account_claimed_at IS NULL`) | Unaffected — confirmed by test |

**Rows backfilled on dev:** 1  
**Fallback cases (`updated_at`):** 0

---

## Task 3 — Tests

**File:** `tests/Feature/Auth/AccountClaimedAtBackfillTest.php`

| Case | Result |
|------|--------|
| Already-activated patient → `account_claimed_at = activated_at` | ✓ |
| `account_activated = false` → untouched (`account_claimed_at` stays null) | ✓ |
| Legacy dirty row (`activated_at` null) → `account_claimed_at = updated_at` | ✓ |
| No remaining gap after migration | ✓ |
| New patient first login still stamps via A1 (`LoginResponse`) | ✓ |

**Targeted suite:** 12 passed (43 assertions) — `AccountClaimedAtBackfillTest` + `AccountClaimedAtTest`  
**Full suite:** 1245 passed (8079 assertions)

---

## Stop conditions respected

- ✓ No authorization / identity-edit logic changed (A2 untouched)
- ✓ `account_activated` and `activated_at` still in use
- ✓ No backfill for unbackfillable rows — migration aborts with explicit IDs

---

## Post-deploy note

After this migration runs in each environment, **`account_claimed_at IS NULL` means “never logged in”** for patients/guardians, with no legacy gap for already-activated accounts. A2 may safely key therapist identity-edit rules off that predicate.
