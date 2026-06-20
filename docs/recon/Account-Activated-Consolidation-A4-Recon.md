# Task A4 — Recon: Consolidate `account_activated` / `activated_at` → `account_claimed_at`

**Date:** 2026-06-20  
**Status:** Task 0 complete — **no code written.** Awaiting review before Task 1.

---

## Executive summary

| Metric | Count |
|--------|------:|
| Files with references (excl. `storage/`, prior recon docs) | **31** |
| Application PHP files requiring rewire (Task 1) | **8** |
| Blade views requiring rewire | **2** |
| Test files requiring update | **12** |
| Historical migrations (keep; do not edit) | **2** |
| Documentation-only (update optionally post-drop) | **5** |

**End-state model:** `account_claimed_at !== null` means "patient/guardian has logged in at least once." `is_active` and `portal_enabled_at` are untouched.

**Timestamp equivalence:** `activated_at` is **never read** in application code (write-only from `LoginResponse`). A1.5 backfilled `account_claimed_at` from `COALESCE(activated_at, updated_at)` for legacy rows. On new first logins, A1 stamps `account_claimed_at` in the same request as the old `activated_at` write (microseconds apart, no business logic consumes the delta).

---

## Divergence check (critical)

| Scenario | Can diverge today? | After A1.5 + live A1 | Post-consolidation risk |
|----------|-------------------|----------------------|-------------------------|
| `account_activated=true`, `account_claimed_at=null` | Was possible pre-A1.5 | **0 rows** on dev (A1.5 closed gap) | Eliminated when column dropped |
| `account_claimed_at` set, `account_activated=false` | Possible if `claimAccountIfUnclaimed` succeeds but `activatePatientOnFirstLogin` throws | Theoretically yes (try/catch on both) | **Must merge first-login side effects into claim path** so reports flip + audit don't depend on a second write |
| Boolean "has logged in" | `account_activated` vs `account_claimed_at` | Equivalent for all backfilled + new logins | Single column removes drift |

**First-login ordering today (`LoginResponse::toResponse`):**

1. `claimAccountIfUnclaimed()` — guarded update `account_claimed_at` (A1)
2. `activatePatientOnFirstLogin()` — if `!account_activated`: writes both old fields + **reports_access flip** + `patient.portal_activated` audit + welcome flash

**Task 1 recommendation:** Do **not** delete the first-login hook entirely. Refactor so reports-access flip, `patient.portal_activated` audit, and welcome flash run **once on first claim** (when `account_claimed_at` transitions null → timestamp). Remove writes to `account_activated` / `activated_at`. Change gate from `!$user->account_activated` to "this login was the first claim" (e.g. return value from claim step, or re-read fresh user before/after).

---

## Full enumeration table

### Application layer (Task 1 — must rewire)

| File | Line(s) | Current use | Proposed replacement |
|------|---------|-------------|----------------------|
| `app/Core/Auth/Responses/LoginResponse.php` | 112 | Gate: `!$user->account_activated` → call `activatePatientOnFirstLogin` | Gate on first claim (see divergence section); e.g. only run side-effects when claim step stamped |
| `app/Core/Auth/Responses/LoginResponse.php` | 162–172 | **Write** `account_activated=true`, `activated_at=now()` | **Remove writes**; timestamp already in `account_claimed_at` |
| `app/Core/Auth/Responses/LoginResponse.php` | 174–191 | Reports `not_applicable → pending` for non-first relationships | **Keep** — move under first-claim gate |
| `app/Core/Auth/Responses/LoginResponse.php` | 193–202 | Audit `patient.portal_activated` with `old_values/new_values` keyed on `account_activated` | **Keep action name**; change payload to `account_claimed_at` null → ISO timestamp (audit continuity) |
| `app/Core/Auth/Responses/LoginResponse.php` | 206–211 | Temp-password welcome flash | **Keep** unchanged |
| `app/Domains/Users/Models/User.php` | 58–59, 92–93 | `$fillable` + `casts` for both columns | **Remove** (Task 2, after grep-clean) |
| `app/Domains/PatientPortal/Services/PatientPortalService.php` | 77 | `enablePortalAccess` idempotency: skip if already logged in | `$user->account_claimed_at !== null` |
| `app/Domains/PatientPortal/Services/PatientPortalService.php` | 105 | `resendActivation` guard: refuse if portal live | `$user->account_claimed_at !== null` |
| `app/Domains/Patients/Services/PatientService.php` | 85 | **Write** `account_activated => false` on new user create | **Remove** (column gone; `account_claimed_at` defaults null) |
| `app/Domains/Patients/Services/PatientService.php` | 425 | `resolveInitialReportsAccessStatus`: second therapist → Pending if activated | `$patientUser->account_claimed_at !== null` |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` | 63 | **Write** `account_activated => false` | **Remove** |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` | 195 | Same reports-access rule as PatientService | `$patientUser->account_claimed_at !== null` |
| `app/Domains/Patients/Services/GuardianService.php` | 51 | **Write** `account_activated => false` on new guardian | **Remove** |
| `app/Filament/Admin/Pages/PatientDetail.php` | 283 | Passes `'account_activated' => (bool) $user->account_activated` to view | `'has_claimed_account' => $user?->account_claimed_at !== null` (rename key; update blade) |

**Optional accessor (repo convention):** Add `User::hasClaimedAccount(): bool` returning `$this->account_claimed_at !== null` to DRY boolean checks — not required if inline null checks are preferred.

---

### Presentation layer (Task 1 — must rewire)

| File | Line(s) | Current use | Proposed replacement |
|------|---------|-------------|----------------------|
| `resources/views/filament/physio/patients/profile.blade.php` | 275 | `$portalActivated = (bool) $portalUser?->account_activated` | `$portalUser?->account_claimed_at !== null` |
| `resources/views/filament/physio/patients/profile.blade.php` | 282–296 | Badge: active / pending / not activated | **Logic unchanged** — only `$portalActivated` source changes; `$portalEnabled = portal_enabled_at !== null` untouched |
| `resources/views/filament/admin/pages/patient-detail.blade.php` | 358 | Portal badge "Active" if `$account['account_activated']` | `$account['has_claimed_account']` (or inline `account_claimed_at !== null`) |
| `resources/views/filament/admin/pages/patient-detail.blade.php` | 400 | Show Enable/Resend portal buttons if `!$account['account_activated']` | `!$account['has_claimed_account']` |

**Badge logic confirmation (unchanged semantics after rewire):**

| State | Condition | Badge / copy |
|-------|-----------|--------------|
| Portal active (logged in) | `account_claimed_at !== null` | "Portal active" / admin "Active" |
| Activation pending | `account_claimed_at === null` AND `portal_enabled_at !== null` | "Activation pending" / admin "Activation pending" |
| Not activated | both null | "Portal not activated" / admin "Not activated" |

---

### Database layer

| File | Line(s) | Current use | Task |
|------|---------|-------------|------|
| `database/migrations/0001_01_01_000000_create_users_table.php` | 33–34 | Creates columns | **Keep** (historical) |
| `database/migrations/2026_06_20_000003_backfill_account_claimed_at_for_activated_patients.php` | 15–77 | A1.5 backfill reads `account_activated` / `activated_at` | **Keep** (historical; runs before drop on fresh migrate) |
| *(Task 2 — new)* | — | — | `2026_06_20_000004_drop_account_activated_and_activated_at_from_users_table.php` |

---

### Seeders & factories

| File | Line(s) | Current use | Proposed replacement |
|------|---------|-------------|----------------------|
| `database/seeders/PatientSeeder.php` | 34–35 | Sets `account_activated=true`, `activated_at=now()` for demo patient | `'account_claimed_at' => now()` only |
| `database/factories/UserFactory.php` | — | No reference | No change |

---

### Tests (Task 1 rewire + Task 3 regression)

| File | References | What to change |
|------|------------|----------------|
| `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` | 54, 376, 436, 570, 580, 601–677 | Replace `account_activated` factory/setup with `account_claimed_at`; rename describe "account_activated flip" → first-login / claim; assert `account_claimed_at` + `activated_at` removal |
| `tests/Feature/Auth/AccountClaimedAtTest.php` | 26, 49, 82, 165 | Remove `account_activated => true` setup noise; use `account_claimed_at => now()` where "already logged in" needed |
| `tests/Feature/Auth/AccountClaimedAtBackfillTest.php` | 29–136 | **Historical A1.5 tests** — keep until drop migration lands; after Task 2, either delete file or mark as testing archived migration only (columns won't exist post-fresh-migrate for direct user creates with `account_activated`) |
| `tests/Feature/Auth/PhoneLoginTest.php` | 14, 31, 47 | `account_activated => true` → `account_claimed_at => now()` |
| `tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php` | 468 | `account_activated => false` → omit / `account_claimed_at => null` |
| `tests/Feature/Filament/Patient/PatientDashboardTest.php` | 353, 555 | `account_activated => true` → `account_claimed_at => now()` |
| `tests/Feature/Domains/Patients/ReportsAccessApprovalTest.php` | 92–552 (many) | `update(['account_activated' => true])` → `update(['account_claimed_at' => now()])`; assertions on `account_activated` → `account_claimed_at !== null` |
| `tests/Feature/Domains/Patients/AutoDeclineReportsAccessTest.php` | 31, 122, 161 | Same pattern |
| `tests/Feature/Domains/Patients/PatientActivateDeactivateTest.php` | 121 | `account_activated => true` → `account_claimed_at => now()` |
| `tests/Unit/Domains/Patients/Actions/Patient/UnlinkPatientFromTherapistActionTest.php` | 43, 47 | Update + assert on `account_claimed_at` |
| `tests/Unit/Domains/Patients/GuardianPatientLinkTest.php` | 35 | `account_activated->toBeFalse()` → `account_claimed_at->toBeNull()` |

**Not referencing old columns:** `UpdateSharedPatientIdentityActionTest`, `PatientProfilePageTest` (A3), `AccountClaimedAtTest` first-login cases — already use `account_claimed_at`.

---

### Documentation (optional; not blocking grep-clean)

| File | Notes |
|------|-------|
| `docs/recon/Account-Claimed-At-A1-Deliverable.md` | Historical |
| `docs/recon/Account-Claimed-At-A1.5-Deliverable.md` | Historical |
| `docs/recon/Identity-Authorization-A2-Deliverable.md` | Update "unchanged" notes |
| `docs/recon/Identity-Authorization-A3-Deliverable.md` | Badge note references `account_activated` |
| `docs/Main/TheraLink-Patient-Account-and-Portal-Architecture.md` | Extensive `account_activated` docs |
| `docs/Main/TheraLink-Project-Flows.md` | First-login flip mention |
| `docs/Main/TheraLink-DB-Reference.md` | Column listing |

---

### Excluded (do not rewire)

| Path | Reason |
|------|--------|
| `storage/framework/views/*` | Compiled Blade cache |
| `storage/logs/laravel.log` | Runtime noise |
| Prior `docs/recon/*` deliverables | Audit trail snapshots |

---

## Reports-access state machine (detailed)

### At patient–therapist link creation

`PatientService::resolveInitialReportsAccessStatus()` and `AdminCreatePatientAction::resolveInitialReportsAccessStatus()`:

```
first relationship     → Approved (always)
non-first + user has logged in  → Pending  (today: account_activated; tomorrow: account_claimed_at !== null)
non-first + never logged in     → NotApplicable
```

**Timing nuance:** This reads "has the user *ever* logged in at the moment the second link is created?" — not "did they log in before this specific relationship existed." Replacing `account_activated` with `account_claimed_at !== null` is **semantically identical** given A1.5 equivalence.

### On first login (`LoginResponse`)

For all `patients` rows for this `user_id` where `id != firstPatientId` and `reports_access_status = not_applicable`:

→ flip to `pending`, set `pending_since = now()`.

This runs inside `activatePatientOnFirstLogin()` today, gated on `!account_activated`. **Must move** to first-claim gate (same moment as `account_claimed_at` stamp). Behavior unchanged; only the trigger column changes.

### Not affected by this task

- `PatientPortalService::approveReportsAccess` / `declineReportsAccess` — no `account_activated` reference
- `AutoDeclineStalePendingReportsAccessJob` — no reference
- Patient portal `Reports.php` / `Dashboard.php` — status from `reports_access_status` only

---

## `PatientPortalService` (enable / resend)

| Method | Current guard | Replacement |
|--------|---------------|-------------|
| `enablePortalAccess` L77 | `if ((bool) $user->account_activated) return;` | `if ($user->account_claimed_at !== null) return;` |
| `resendActivation` L105 | Same | Same |

Semantics preserved: admin cannot re-enable or resend SMS once patient has logged in.

---

## Audit actions

| Action | Keep name? | Payload change |
|--------|------------|----------------|
| `patient.account_claimed` | Yes (A1) | Already uses `account_claimed_at` |
| `patient.portal_activated` | **Yes — keep for audit-trail continuity** | Update `old_values`/`new_values` from `account_activated: bool` to `account_claimed_at: null → timestamp` |
| `patient.portal_access_enabled` | Yes | No change |
| `patient.portal_activation_resent` | Yes | No change |

---

## `activated_at` timestamp reads

**Zero application reads found.** Only writes in `LoginResponse` and seeder. Tests assert non-null after first login. All replaceable by `account_claimed_at` assertions.

---

## Task 1 execution order (proposed, post-review)

1. Add optional `User::hasClaimedAccount()` accessor (if desired)
2. Rewire all **reads** (portal service, reports-access resolve, badges, PatientDetail array)
3. Refactor `LoginResponse` first-login flow (merge side effects into claim path; remove old field writes)
4. Remove **writes** of old fields from create paths (PatientService, AdminCreatePatientAction, GuardianService)
5. Update all tests + seeder
6. Grep-clean verification: `account_activated` and `activated_at` → **0 matches** in `app/`, `resources/`, `tests/`, `database/seeders/`, `database/factories/`
7. **Then** Task 2 drop migration + model cleanup

---

## Grep-clean gate (before Task 2 migration)

Run before writing drop migration:

```bash
rg 'account_activated|activated_at' app resources tests database/seeders database/factories --glob '!storage/**'
```

Expected: **0 matches** (migrations `0001_*` and `2026_06_20_000003_*` excluded intentionally as historical).

---

## Stop / review flags

| Item | Status |
|------|--------|
| Reports-access logic safe to swap boolean? | **Yes** — confirmed identical semantics |
| `activated_at` display anywhere? | **No** — safe to drop |
| First-login side effects beyond field writes? | **Yes** — reports flip, audit, flash; **keep method, re-gate on claim** |
| Ongoing divergence path post-A1? | **Only** if claim succeeds and activate throws — **fix by merging into one first-claim block** |
| Exports/PDFs show activation? | **None found** |

---

**Awaiting review before Task 1 implementation.**
