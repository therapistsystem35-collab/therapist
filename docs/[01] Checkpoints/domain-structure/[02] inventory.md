# Domain structure — living inventory

**Date snapshot:** 2026-09-12 (Phase 0)  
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

## Snapshot — `DTOs/` still present (Phase 1 backlog)

| Path | Classes |
|------|---------|
| `Backups/DTOs` | `BackupResultDTO` |
| `WaitingList/DTOs` | `JoinWaitingListData`, `WaitingListFilterData` |
| `Subscriptions/Whish/DTOs` | `StartWhishCheckoutData`, `WhishApiResult`, `WhishCheckoutResult` |
| `Notifications/DTOs` | `CreateNotificationData`, `NotificationFilterData`, `BroadcastNotificationData` |
| `Contact/DTOs` | `ContactSubmissionData`, `ContactSubmissionFilterData`, `ContactSubmissionExportData`, `DeleteContactSubmissionDTO` |

**Counts (2026-09-12):** ~127 PHP files under `DTO/`; ~13 under `DTOs/`.

---

## Snapshot — `Requests/*Request.php` (Phase 2 backlog)

| Domain | Classes |
|--------|---------|
| Patients | `StorePhysioPatientRequest`, `UpdatePhysioPatientProfileRequest`, `StoreMedicalHistoryRecordRequest`, `UpdateMedicalHistoryRecordRequest` |
| Injuries | `StoreCaseRequest`, `UpdateCaseRequest` |
| Sessions | *(already `SessionFormRules` — naming OK)* |

---

## Snapshot — Policies

### Have `Policies/`

Contact, Exercises, Notifications, Patients, Settings, Subscriptions, System_Loggings, Templates, Users, WaitingList.

`Gate::policy` registrations in `AppServiceProvider`: **13**.

### Have `Models/` but no `Policies/` (Phases 3–5)

Appointments, Exports, Finance, Injuries, PatientPortal, Sessions, Storage, Therapists.

### No `Models/` (Phase 6 — classify, do not invent empty Policy folders)

AdminAnalytics, Analytics, Automation, Backups.

---

## Phase progress (update when a phase closes)

| Phase | Status |
|-------|--------|
| 0 Conventions freeze + inventory | ✅ Done (2026-09-12) |
| 1 `DTOs` → `DTO` | Pending |
| 2 `*Request` → `*Rules` | Pending |
| 3 Policies Wave A | Pending |
| 4 Policies Wave B | Pending |
| 5 Policies Wave C | Pending |
| 6 Non-model domains | Pending |
| 7 Authorize sweep + architecture Pest | Pending |
| 8 Docs / audit close-out | Pending |
