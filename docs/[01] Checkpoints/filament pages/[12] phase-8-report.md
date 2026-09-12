# Phase 8 report — Settings coalesce (P3)

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 8

---

## What changed

### Domain & Application (new)

| Piece | Path | Purpose |
|-------|------|---------|
| Upsert Location DTO | `app/Domains/Therapists/DTO/UpsertTherapistLocationData.php` | Readonly DTO encapsulating profile ID, name, address, phone, default flag, maps URL, and optional location ID. |
| Upsert Location Result | `app/Domains/Therapists/DTO/UpsertTherapistLocationResult.php` | Readonly transfer object returning the persisted `TherapistLocation` and `wasCreated` boolean flag. |
| Update Reminder Settings DTO | `app/Domains/Therapists/DTO/UpdateTherapistReminderSettingsData.php` | Readonly DTO encapsulating therapist user ID, reminder display name override, `ReminderMode` enum, and optional reminder time. |
| Location Rule Bag | `app/Domains/Therapists/Requests/TherapistLocationRules.php` | Centralized constants (`NAME_MIN_LENGTH`, `NAME_MAX_LENGTH`, `ADDRESS_MAX_LENGTH`, `PHONE_MAX_LENGTH`, `MAPS_URL_MAX_LENGTH`) and static validation rules for location create/update and preview modal. |
| Reminder Settings Rule Bag | `app/Domains/Therapists/Requests/TherapistReminderSettingsRules.php` | Centralized constants (`DISPLAY_NAME_MAX_LENGTH`, `TIME_REGEX`), combined settings rules, individual timing/display name rule bags, and custom validation error messages. |
| Upsert Location Action | `app/Domains/Therapists/Actions/UpsertTherapistLocationAction.php` | Single domain action executing ownership-verified create-vs-update logic via `ITherapistLocationService`. |
| Update Reminder Settings Action | `app/Domains/Therapists/Actions/UpdateTherapistReminderSettingsAction.php` | Single atomic action executing both reminder display name and timing updates inside a database transaction (`DB::transaction`). |

### Presentation thinned

- **`app/Filament/Physio/Pages/Settings.php`**:
  - `saveLocationFromClient` refactored to delegate directly to `saveLocation(app(UpsertTherapistLocationAction::class))` with location parameters, removing duplicated branch logic.
  - `saveLocation` coalesced create-vs-update into a single domain call to `UpsertTherapistLocationAction->execute(...)`, replacing branching calls to separate `CreateTherapistLocationAction` and `UpdateTherapistLocationAction`.
  - `saveReminderSettings` coalesced dual sequential action executions into a single atomic call to `UpdateTherapistReminderSettingsAction->execute(...)`, guaranteeing that reminder display name and timing updates commit together or roll back on failure.
  - Extracted validation rules in `locationRules()`, `previewLocationRules()`, `reminderDisplayNameRules()`, and `reminderTimingRules()` delegate to `TherapistLocationRules` and `TherapistReminderSettingsRules`.
  - Preserved all tab navigation, device session revocation, profile/password update flows, currency preference handling, and Filament notifications intact.

### Authorization verified on every mutation

Every mutation in `Settings.php` continues to enforce authorization before action execution:
- Clinic location: `$this->authorize('update', $profile)` before `UpsertTherapistLocationAction::execute(...)`
- Reminder settings: `$this->authorize('update', $profile)` before `UpdateTherapistReminderSettingsAction::execute(...)`
- Location deletion / default setting: `$this->authorize('update', $profile)` before `ITherapistLocationService` calls

---

## Behaviour freeze

| Concern | Freeze |
|---------|--------|
| Tab UI & state | Tab navigation (`profile`, `locations`, `reminders`, `security`, `devices`, etc.) preserved without changes |
| Notification UX | Success and error toast notifications preserved with exact text and statuses |
| Reminder feature-flag | Automation plan feature gating (`canUseAppointmentReminders()`) preserved |
| Device session management | Fingerprint revocation and session tracking intact |

---

## Tests

| Suite | Result |
|-------|--------|
| `tests/Unit/Domains/Therapists/Actions/UpsertTherapistLocationActionTest.php` | ✅ 3 passed |
| `tests/Unit/Domains/Therapists/Actions/UpdateTherapistReminderSettingsActionTest.php` | ✅ 2 passed |
| `tests/Unit/Domains/Therapists/Requests/TherapistSettingsRulesTest.php` | ✅ 2 passed |
| `tests/Unit/Domains/Therapists/` (Entire domain suite) | ✅ 73 passed (248 assertions) |
| `tests/Feature/Filament/Physio/SettingsPageTest.php` | ✅ 20 passed (117 assertions) |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | ✅ 57 passed (348 assertions) |
| **Combined Phase 8 verification** | **✅ 150 passed (713 assertions)** |

---

## LOC impact

| File | Baseline (Phase 0) | Post-Phase 7 | Post-Phase 8 | Δ vs Phase 0 |
|------|--------------------|--------------|--------------|--------------|
| `Settings.php` | 1396 | 1418 | 1387 | −9 |
| **Top 10 total** | **14601** | **13914** | **13887** | **−714** |

---

## Exit criteria

- [x] Location upsert and reminder save are single Action calls.
- [x] Pest green; settings location + reminder smoke.
