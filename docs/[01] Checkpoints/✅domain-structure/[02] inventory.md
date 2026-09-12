# Domain structure — living inventory

**Date snapshot:** 2026-09-12 (Phase 6 complete)  
**Plan:** `[01] phased-domain-structure-plan.md`  
**Re-run** the commands below after each phase and update the tables.

---

## Conventions (frozen in Phase 0)

| Concern | Canonical | Forbidden for new code |
|---------|-----------|------------------------|
| Transfer objects | `app/Domains/{Domain}/DTO/` | `DTOs/` |
| Validation bags | `Requests/*Rules` (static `rules()` / `messages()`) | New `*Request` rule bags; Laravel `FormRequest` under Domains |
| Authorization | `Policies/{Model}Policy` + `Gate::policy()` | New sensitive Model without Policy |

Rule source: `.cursor/rules/theralink-ddd-laravel-architecture.mdc` → **Domain folder grammar**.

---

## Check commands

```bash
# Must stay empty after Phase 1
find app/Domains -type d -name DTOs

# Must stay empty after Phase 2 (except intentional HTTP FormRequests — none expected)
find app/Domains -path '*/Requests/*Request.php'

# Domains with Models/ but no Policies/
for d in app/Domains/*/; do
  name=$(basename "$d")
  if [ -d "${d}Models" ] && [ ! -d "${d}Policies" ]; then
    echo "$name"
  fi
done

# Domains with no Models/ (Phase 6 — ability / middleware, not fake Model policies)
for d in app/Domains/*/; do
  name=$(basename "$d")
  [ ! -d "${d}Models" ] && echo "$name"
done

# Gate registrations
rg "Gate::policy" app/Providers/AppServiceProvider.php
```

---

## Snapshot — `DTOs/` folders

**Status after Phase 1:** ✅ **empty** (`find app/Domains -type d -name DTOs` returns nothing).

Migrated paths:

| From | To | Classes |
|------|----|---------|
| `Backups/DTOs` | `Backups/DTO` | `BackupResultDTO` |
| `WaitingList/DTOs` | `WaitingList/DTO` | `JoinWaitingListData`, `WaitingListFilterData` |
| `Subscriptions/Whish/DTOs` | `Subscriptions/Whish/DTO` | `StartWhishCheckoutData`, `WhishApiResult`, `WhishCheckoutResult` |
| `Notifications/DTOs` | `Notifications/DTO` | `CreateNotificationData`, `NotificationFilterData`, `BroadcastNotificationData` |
| `Contact/DTOs` | `Contact/DTO` | `ContactSubmissionData`, `ContactSubmissionFilterData`, `ContactSubmissionExportData`, `DeleteContactSubmissionDTO` |

**Counts (2026-09-12 post–Phase 1):** all transfer objects under `DTO/` only (~140 PHP files); **0** under `DTOs/`.

---

## Snapshot — validation rule bags (`Requests/*Rules`)

**Status after Phase 2:** ✅ no `*Request.php` under `app/Domains/*/Requests/`.

| Domain | Classes |
|--------|---------|
| Patients | `StorePhysioPatientRules`, `UpdatePhysioPatientProfileRules`, `StoreMedicalHistoryRecordRules`, `UpdateMedicalHistoryRecordRules` |
| Injuries | `StoreCaseRules`, `UpdateCaseRules` |
| Sessions | `SessionFormRules` |

**Forms plan Phase 5 ✅:** Admin/Physio add-patient pages call `StorePhysioPatientRules` (`addForm_*` + panel parameters).

---

## Snapshot — Policies

### Have `Policies/`

Appointments, Contact, Exercises, Exports (`PhysioExportRequestPolicy`, `TherapistExportRequestPolicy`), Finance, Injuries, Notifications, PatientPortal (`AccountActivationTokenPolicy`), Patients, Sessions, Settings, Storage (`FileUsagePolicy`), Subscriptions (`SubscriptionPlanPolicy`, `SubscriptionPolicy`, `PaymentPolicy`, `AddonCatalogPolicy`), System_Loggings, Templates, Therapists, Users, WaitingList.

### Have `Models/` but no `Policies/` (should be empty after Phase 5)

*(none for tenant-sensitive Waves A–C)*

### No `Models/` (Phase 6 — classified)

| Domain | Auth model |
|--------|------------|
| Automation | Middleware-only (+ Settings/Subscriptions policies for kill switches / plan flags) |
| Backups | `Gate::define('downloadDatabaseBackup')` (Admin) + panel middleware; CLI ungated |
| Analytics | Middleware-only (+ Patient/Export policies + feature ports) |
| AdminAnalytics | Middleware-only (`EnsureUserIsAdmin` + `abort_unless(isAdmin)`) |

---

## Phase progress (update when a phase closes)

| Phase | Status |
|-------|--------|
| 0 Conventions freeze + inventory | ✅ Done (2026-09-12) |
| 1 `DTOs` → `DTO` | ✅ Done (2026-09-12) |
| 2 `*Request` → `*Rules` | ✅ Done (2026-09-12); Phase 2b folder move skipped |
| 3 Policies Wave A | ✅ Done (2026-09-12) |
| 4 Policies Wave B | ✅ Done (2026-09-12) |
| 5 Policies Wave C | ✅ Done (2026-09-12) |
| 6 Non-model domains | ✅ Done (2026-09-12) |
| 7 Authorize sweep + architecture Pest | ✅ Done (2026-09-12); notes in `[03] phase-7-authorize-sweep.md` |
| 8 Docs / audit close-out | Pending |
