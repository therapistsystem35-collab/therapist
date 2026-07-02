# Batch 4 — Validation Audit Findings (Phase 0)

**Date:** 2026-07-02  
**Scope:** Physio appointment booking modal (Calendar, Patient profile Schedule, Month cell +), edit/reschedule, status transition actions  
**Status:** Phase 1 complete — fixes 1–5 implemented  
**Baseline tests (Phase 0):** **1486 passed, 0 failed** (Batch 3 final count)  
**Tests after Phase 1:** **1501 passed, 0 failed** (+15 new tests in `Batch4ValidationFixesTest.php`; 0 regressions)

---

## Executive Summary

The appointment domain layer is **stronger than typical Livewire-only surfaces** — `AppointmentService` enforces therapist/patient ownership, walk-in guest-name requirement, injury↔patient integrity, and status transitions via `AppointmentStatus::canTransitionTo()`. The repository **force-sets `status = scheduled` on create** and strips status from updates.

**Highest-risk gaps (same Batch 1–3 bypass pattern):**

1. **Duration 1–480 not enforced at service layer** — Calendar Livewire validates 1–480; Patient profile validates `min:15` only (no max); direct `CreateAppointmentAction` / `UpdateAppointmentAction` calls accept any integer (Batch 2 Sessions had the same gap, fixed with `SessionFieldGuard`).
2. **Patient + guest name not mutually exclusive at service layer** — Livewire paths are exclusive, but a direct `CreateAppointmentData` call with both `patientId` and `guestPatientName` can persist both columns.
3. **Walk-in whitespace bypass at Livewire** — `"  "` passes `min:2` on `newPatient` but fails late at service with HTTP 422 (no field-level error).
4. **`guest_patient_name` max 150 — Livewire only** — Calendar modal enforces `max:150`; service/repository do not truncate or reject overflow (DB may error under strict SQL).
5. **Patient profile booking path diverges from Calendar** — duration `min:15` (not 1), no `max:480`, `bookingTime` has no format rule, notes uncapped at Livewire layer.
6. **`injury_id` not exposed in booking UI** — Backend guards exist when `injuryId` is provided, but all three create entry points pass `injuryId: null`; edit preserves existing link via hidden `editingInjuryId` with no UI to set/change/unlink (feature gap, not a validation-only fix).

**Intentionally out of scope (confirmed in code):**

- **No unique constraint on `(therapist_id, date, time)`** — multi-patient same slot is by design; do not add overlap validation.
- **Status transitions are bidirectional** — `AppointmentStatus::isTerminal()` always `false`; `canTransitionTo()` only blocks self-transitions. Detail-modal actions (Complete / Missed / Cancel / Mark scheduled) take no side-input fields — no cancellation reason in UI.
- **Past dates allowed on create and edit** — no `after:today` / not-in-past rule anywhere; service explicitly allows editing completed/cancelled/missed rows for record-keeping. A create-only not-in-past rule would need product sign-off and must **not** apply to edit/reschedule.
- **`CloseAppointmentAtEndTimeJob`** — `$tries = 1`, auto Scheduled→Completed at end time; documented intentional behavior.

**Typo-column cross-check:** No known Batch 1–2 typo columns on `appointment_schedules`. Schema matches docs (`guest_patient_name` varchar 150, nullable `patient_id`, separate `date`/`time`, `notes` text nullable).

---

## Validation Layer Map

| Area | Presentation | Request / Rules | DTO | Action | Service guard |
|------|-------------|-----------------|-----|--------|---------------|
| Calendar create | `Appointments.php::saveAppointment()` (create branch) + `appointment-form-modal.blade.php` | Inline rules in `saveAppointment()`; time composed via `syncNewTimeFromFields()` | `CreateAppointmentData` | `CreateAppointmentAction` | Ownership, walk-in name, injury↔patient; **no duration/date/type bounds** |
| Calendar edit / reschedule | Same modal, `isEditing=true`; patient locked read-only | Same inline rules (no patient rules in edit mode) | `UpdateAppointmentData` | `RescheduleAppointmentAction` | Ownership, injury↔patient on change; **no duration/date/type bounds** |
| Patient profile create | `PatientProfile.php::saveBooking()` + `booking-appointment-form-modal.blade.php` | Inline `validate()` in `saveBooking()` | `CreateAppointmentData` | `CreateAppointmentAction` | Same service |
| Month cell + | `Appointments.php::openSlideoverForDate()` → same modal/save | Date pre-validated via `Carbon::createFromFormat`; save rules same as calendar create | Same | Same | Same |
| Status: Complete | `Appointments.php::completeAppointment()` | **None** — int id only | — | `CompleteAppointmentAction` | Ownership + `canTransitionTo(Completed)` |
| Status: Cancel | `cancelAppointment()` | **None** | — | `CancelAppointmentAction` | Same + clears `close_job_id` |
| Status: Missed (No-show) | `markNoShow()` | **None** | — | `MarkNoShowAction` | Same |
| Status: Mark scheduled | `rescheduleToActive()` | **None** | — | `RescheduleToScheduledAction` | Re-arms auto-close job |
| Delete | `deleteAppointment()` | **None** | — | `DeleteAppointmentAction` | Ownership only |
| Create status default | — | — | DTO has no status field | — | `AppointmentRepository::create()` **forces** `status = scheduled` |

---

## Findings Table

Severity key: **High** = bad data, integrity bypass, or security-relevant. **Medium** = business-rule gaps / inconsistent entry points. **Low** = minor / UX / doc drift.

### 1. Calendar Booking Modal — Create (`Appointments.php` + `appointment-form-modal.blade.php`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `Appointments.php` | Patient vs walk-in | Create: if `selectedPatientId > 0` → require patient id; else require `newPatient` `min:2,max:150` | Mutually exclusive at save ✅; **whitespace-only names pass Livewire** (`"  "` → service 422) | Medium |
| `Appointments.php` | `selectedPatientId` | Integer `min:1` when profile path; ownership re-check via `IPatientRepository::findByOwningTherapistProfile` before Action | ✅ Defense-in-depth with service 403 | — |
| `Appointments.php` | `newPatient` / walk-in | `required`, `min:2`, `max:150` (create, no profile) | No `trim` before validate — whitespace names | Medium |
| `appointment-form-modal.blade.php` | Patient HTML | `required`, `minlength="2"`, `maxlength="150"` | Client-side only for walk-in path | — |
| `Appointments.php` | `injury_id` | **Always passed as `null` on create** | Optional case link in scope but **no UI field** in modal | Deferred (feature) |
| `Appointments.php` | `newDate` | `required`, `date_format:Y-m-d` | **No not-in-past rule** — arbitrary past/future dates allowed on create | Medium (product) |
| `Appointments.php` | `newTimeHour/Minute/Period` | `numeric min:1 max:12`, `min:0 max:59`, `in:AM,PM`; normalized in `syncNewTimeFromFields()` | ✅ Composition clamped before save | — |
| `Appointments.php` | `newTime` | `required`, `date_format:H:i` (after composition) | ✅ | — |
| `Appointments.php` | `newDuration` | `required`, `numeric`, `min:1`, `max:480` via `getDurationMin/Max()` | ✅ At Livewire; **not re-validated in service** | **High** (bypass) |
| `Appointments.php` | `newType` | `required`, `in:` + `AppointmentType::values()` | ✅ Enum whitelist at Livewire | — |
| `Appointments.php` | `newNotes` | Trimmed to null if blank; **no Livewire max rule** | HTML `maxlength="5000"` only | Low |
| `Appointments.php` | `status` (create) | Not in form/DTO | Repository **forces `scheduled`** ✅ — crafted status cannot persist | — |
| `AppointmentService.php` | Walk-in guest name | `abort_if(blank($guestPatientName), 422)` when `patientId === null` | ✅ | — |
| `AppointmentService.php` | Both patient + guest | Uses patient path when `patientId !== null`; **still persists `guest_patient_name` if provided** | **Both columns can be set via direct Action call** | **High** |
| `AppointmentService.php` | `guest_patient_name` length | `trim()` only | **No max 150 guard** at service | Medium |
| `AppointmentService.php` | `injury_id` (create) | 403 if injury on walk-in; injury must belong to patient user when profile booked | ✅ When provided via bypass | — |
| `AppointmentService.php` | `duration` | Stored as-is | **No 1–480 guard** | **High** (bypass) |

### 2. Patient Profile — Schedule (`PatientProfile.php` + `booking-appointment-form-modal.blade.php`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PatientProfile.php` | Patient | Pre-filled from profile; `patientId` always set; `guestPatientName: null` | ✅ No walk-in path (by design) | — |
| `PatientProfile.php` | `bookingDate` | `required`, `date` | No `date_format:Y-m-d`; **no not-in-past rule** | Medium |
| `PatientProfile.php` | `bookingTime` | `required` only | **No `date_format:H:i`** — malformed time can reach DB (`"abc:00"`) | Medium |
| `PatientProfile.php` | `bookingDuration` | `required`, `integer`, `min:15` | **No `max:480`**; dropdown offers 30/45/60/90 but Livewire allows crafted values (e.g. 999) | **High** |
| `PatientProfile.php` | `bookingType` | `required`, `in:` + `AppointmentType::values()` | ✅ | — |
| `PatientProfile.php` | `bookingNotes` | Trimmed if blank | HTML `maxlength="5000"` only; no Livewire max | Low |
| `PatientProfile.php` | `injury_id` | Always `null` | No case picker on profile booking | Deferred (feature) |

### 3. Edit / Reschedule (`Appointments.php` edit mode)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `Appointments.php` | Patient | Read-only card; `patient_id` not in `UpdateAppointmentData` | ✅ Immutable on update (repository strips `patient_id`) | — |
| `Appointments.php` | `newDate/time/duration/type/notes` | Same rules as create (minus patient rules) | **Past dates intentionally allowed** for record correction ✅ | — |
| `Appointments.php` | `editingInjuryId` | Loaded from row; passed if `> 0` else `null` | **No UI to change/unlink case** — value only preserved from existing row | Deferred (feature) |
| `AppointmentService.php` | `update()` | Ownership; injury re-validated when changing link; status/patient/therapist stripped | **No duration 1–480 or date/time format guards** | **High** (bypass) |
| `Appointments.php` | `AppointmentNotEditableException` catch | Friendly error: "Cannot edit a closed appointment." | **Exception never thrown by current service** — dead catch path (terminal edit guard removed) | Low (doc drift) |

### 4. Status Transition Actions (Detail modal)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `appointments.blade.php` | Complete / Missed / Cancel | `wire:completeAppointment(id)` etc. — integer id only | **N/A — no text fields** | — |
| `appointments.blade.php` | Mark scheduled | `rescheduleToActive(id)` when status ≠ Scheduled | **N/A — no text fields** | — |
| `AppointmentService.php` | Transitions | `guardTransition()` via `canTransitionTo()` — blocks same-status no-op | Bidirectional graph per enum ✅ — **do not restrict further** | — |
| UI | Cancellation reason | — | **No reason/note field** in detail modal — nothing to validate | — |

### 5. Domain Layer (`CreateAppointmentData` / `UpdateAppointmentData` / Actions)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `CreateAppointmentData` | All | Readonly typed properties; `AppointmentType` enum | No field-level validation methods; comments defer duration to UI/service | — |
| `UpdateAppointmentData` | All | Same | Same | — |
| `CreateAppointmentAction` | — | Passthrough to service | Bypasses all Livewire rules | **High** (by design unless service guards) |
| `RescheduleAppointmentAction` | — | Passthrough | Same | **High** |
| `AppointmentRepository.php` | `status` on create | Force `scheduled` | ✅ Last-line defense | — |
| `AppointmentRepository.php` | `status` on update | Stripped from payload | ✅ | — |
| `AppointmentService.php` | `confirm()` | Exists but **unused** in codebase | Dead method — not a validation gap | Low |

---

## Cross-Cutting Checks

| Check | Finding |
|-------|---------|
| Three entry points share service? | Calendar + month cell → `Appointments::saveAppointment()`; profile → `PatientProfile::saveBooking()`; both use `CreateAppointmentAction` → same service guards |
| Duration parity with Sessions (Batch 2) | Sessions use `SessionFieldGuard` + `SessionFormRules` 1–480; appointments have Livewire 1–480 on calendar only — **service parity missing** |
| Phone/name patterns (Batch 1) | N/A — appointments don't collect phone/email on booking |
| Multi-patient same slot | **Intentional** — no unique index; no overlap validation present or needed |
| Status on create bypass | Repository forces `scheduled` even if array payload included `status` |
| Injury ↔ patient integrity | Service checks `injury.user_id === patient.user_id` on create and when changing injury on update ✅ |
| Injury on walk-in | Service 403 if `injuryId` set without `patientId` ✅ |
| Time composition edge cases | `composeNewTime24()` clamps hour 1–12, minute 0–59; 12 AM → `00:xx`, 12 PM → `12:xx` ✅ |
| Encrypted appointment id on edit | `EncryptedId::decode()` in `openEdit` / edit save — raw ids not exposed in form ✅ |

---

## Requires Migration (Do Not Fix in Phase 1)

| Item | Reason |
|------|--------|
| Unique `(therapist_id, date, time)` constraint | Explicitly excluded — multi-booking same slot is intentional |
| `injury_id` picker in booking modal | Feature/UI work — no schema change required, but out of "validation-only" scope |
| Cancellation reason column | No field exists in schema or UI |

---

## Deferred — Product Decision Needed

| Item | Notes |
|------|-------|
| **`injury_id` in booking UI** | Backend ready; all create paths pass `null`. Edit preserves via hidden state only — no picker to link/unlink cases. |
| **Patient profile duration UX** | Dropdown whitelist (30/45/60/90) vs calendar free numeric 1–480 — align bounds and control type? (Phase 1 closed the crafted-value gap with `min:1,max:480` without changing dropdown options.) |
| **`AppointmentNotEditableException`** | Caught in Livewire but service no longer throws — remove dead catch or restore guard? (Behavior today: terminal rows **are** editable.) **Deferred from Phase 1 per locked decision.** |
| **`AppointmentService::confirm()`** | Unused dead method |

---

## Suggested Phase 1 Fix Order (Pending Sign-Off)

| # | Fix | Severity | Status | Notes |
|---|-----|----------|--------|-------|
| 1 | **`AppointmentFieldGuard` in service** — duration 1–480, guest name max 150 + non-blank after trim, mutual exclusivity (patient XOR guest, at least one), create-only date not-in-past | **High** | **Done** | `AppointmentFieldGuard.php`; wired in `AppointmentService::create()` / `update()`; tests: `Batch4ValidationFixesTest.php` (domain guards describe) |
| 2 | **Walk-in Livewire trim** — `newPatient` trim before validate; reject whitespace-only with field error | Medium | **Done** | `Appointments.php::saveAppointment()`; test: `Batch4ValidationFixesTest.php` (calendar walk-in trim describe) |
| 3 | **Align `PatientProfile::saveBooking()` rules** — `bookingTime` `date_format:H:i`, duration `min:1,max:480`, `bookingNotes` `max:5000`, create-only `after_or_equal:today` on `bookingDate` | **High** | **Done** | `PatientProfile.php`; tests: `Batch4ValidationFixesTest.php` (PatientProfile saveBooking describe) |
| 4 | **Calendar `newNotes` Livewire `max:5000`** | Low | **Done** | `Appointments.php`; constant from `AppointmentFieldGuard::NOTES_MAX` |
| 5 | **Create-only not-in-past date** — Livewire + service guard on create path only; **exclude** `UpdateAppointmentData` / edit | Medium | **Done** | `Appointments.php` (create branch only), `AppointmentFieldGuard::assertCreateDateNotInPast()`; tests: past create rejected (calendar + month-cell), past edit accepted (regression) |
| 6 | Remove or document dead `AppointmentNotEditableException` catch | Low | **Deferred** | Explicitly out of scope for Phase 1 per locked decision |

**Explicitly NOT in Phase 1:** overlap/slot uniqueness validation, status transition restrictions, `injury_id` UI, cancellation reason field, schema changes.

---

## Test Coverage Notes (Phase 1)

| Area | Tests added / updated |
|------|----------------------|
| Domain guards (duration, exclusivity, guest max, create date) | `tests/Feature/Domains/Batch4ValidationFixesTest.php` — domain guards describe |
| Calendar walk-in trim + guest max | Same file — calendar walk-in trim describe |
| Create-only not-in-past (calendar, month-cell, edit regression) | Same file — create-only not-in-past describe |
| Patient profile booking rules | Same file — PatientProfile saveBooking describe |
| Existing suite adjustments | `AppointmentServiceTest.php`, `CloseAppointmentAtEndTimeJobTest.php`, `AppointmentsPageTest.php` — frozen/past create dates updated for new guard |

---

**Phase 1 complete (fixes 1–5). Item 6 and Deferred backlog items remain for future batches.**
