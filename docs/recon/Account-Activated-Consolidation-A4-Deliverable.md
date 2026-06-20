# Task A4 — Consolidate `account_activated` / `activated_at` → `account_claimed_at`

**Date:** 2026-06-20  
**Status:** Complete (Task 1 + Task 2)

---

## Summary

Replaced all application reads and writes of `users.account_activated` and `users.activated_at` with `users.account_claimed_at`. Merged the former split first-login path in `LoginResponse` into a single guarded first-claim block. Dropped the legacy columns via migration `2026_06_20_000004`.

**End-state model:** `account_claimed_at !== null` means the patient/guardian has logged in at least once. `is_active` and `portal_enabled_at` are unchanged.

---

## Task 1 — Rewire reads + merge first-login block

### Landmine fix (approved in recon)

**Before:** `claimAccountIfUnclaimed()` and `activatePatientOnFirstLogin()` were separate try/catch blocks. A successful claim stamp followed by a failed activation step could leave `account_claimed_at` set without the reports-access flip or `patient.portal_activated` audit.

**After:** One method `claimPortalAccountOnFirstLogin()` — guarded `account_claimed_at` update; if `$affected === 1`, run all side effects in the same block:

1. `patient.account_claimed` audit
2. Reports `not_applicable → pending` flip for non-first relationships
3. `patient.portal_activated` audit (action name unchanged; payload uses `account_claimed_at`)
4. Temporary-password welcome flash

### Application changes

| Area | Change |
|------|--------|
| `LoginResponse.php` | Merged first-claim block (see above) |
| `User.php` | Added `hasClaimedAccount(): bool` |
| `PatientPortalService.php` | Idempotency/resend guards use `hasClaimedAccount()` |
| `PatientService.php` | Removed create write; `resolveInitialReportsAccessStatus()` uses `hasClaimedAccount()` |
| `AdminCreatePatientAction.php` | Same |
| `GuardianService.php` | Removed create write |
| `PatientDetail.php` | View key `has_claimed_account` |
| `profile.blade.php` (physio) | Badge uses `$portalUser->hasClaimedAccount()` |
| `patient-detail.blade.php` (admin) | Badge/buttons use `$account['has_claimed_account']` |
| `PatientSeeder.php` | Demo patient: `account_claimed_at => now()` |

### Tests updated

- `ActivationScaffoldingTest.php` — first-login block rewritten for single claim path
- `AccountClaimedAtTest.php` — first-login cases use null `account_claimed_at` before login
- `ReportsAccessApprovalTest.php`, `AutoDeclineReportsAccessTest.php`
- `PhoneLoginTest.php`, `PatientDashboardTest.php`, `PatientPortalSecurityPassTest.php`
- `PatientActivateDeactivateTest.php`, `GuardianPatientLinkTest.php`
- `UnlinkPatientFromTherapistActionTest.php`
- `PatientProfilePageTest.php` — identity lock assertions (A3)

---

## Task 2 — Drop legacy columns

**Migration:** `database/migrations/2026_06_20_000004_drop_account_activated_and_activated_at_from_users_table.php`

- Drops `account_activated` and `activated_at` from `users`
- `down()` restores both columns for rollback

**Model cleanup:** Removed both fields from `User::$fillable` and `casts()`.

**Test retired:** `tests/Feature/Auth/AccountClaimedAtBackfillTest.php` **deleted** — backfill migration remains historical; test cannot run on fresh schema after drop.

**Historical migrations kept (unchanged):**

- `0001_01_01_000000_create_users_table.php` — original column creation
- `2026_06_20_000003_backfill_account_claimed_at_for_activated_patients.php` — A1.5 backfill

---

## Grep-clean gate

Post-Task 2, zero matches in `app/`, `resources/`, `tests/`, `database/seeders/`, `database/factories/` for `account_activated` or `activated_at`.

Remaining references: historical migrations, prior recon/deliverable docs, architecture docs (optional follow-up).

---

## Badge logic (user-facing)

| `portal_enabled_at` | `account_claimed_at` | Badge (physio + admin) |
|--------------------|----------------------|-------------------------|
| null | any | Portal not enabled |
| set | null | Activation pending |
| set | set | Portal active |

Semantically identical to pre-A4 table substituting `account_activated` → `account_claimed_at !== null`.

---

## Audit actions

| Action | Change |
|--------|--------|
| `patient.account_claimed` | Unchanged (A1) |
| `patient.portal_activated` | **Name kept**; payload `old_values`/`new_values` now keyed on `account_claimed_at` (null → ISO timestamp) |

---

## Verification

```bash
docker compose exec app php artisan migrate --force
docker compose exec app php artisan test
```

**Result:** 1241 tests passed (5 fewer than pre-A4 due to deleted backfill test file).

---

## Out of scope (unchanged)

- `is_active` / suspension flow
- `portal_enabled_at` / SMS activation
- Identity-edit authorization (A2/A3)
- Architecture doc updates under `docs/Main/` (still mention legacy columns)
