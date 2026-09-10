# Appointment patient selection → reminder gap (Phase 1 recon)

**Date:** 2026-09-10  
**Status:** Recon only — no code changes  
**Bug:** Calendar booking for an existing patient may not arm WhatsApp reminders; profile inline booking does. UI capitalization differences suggest `guest_patient_name` vs `patient_id`.

---

## Executive summary

**Root cause (confirmed in code):** The calendar create modal persists **`patient_id` only when Alpine `formDraft.selectedPatientId > 0`**. If the therapist types a name that matches an owned patient but never commits a picker row (or loses selection after a keystroke), `Appointments::resolvePatientSelection()` stores a **walk-in** (`patient_id = null`, `guest_patient_name = trim(newPatient)`). Profile booking always passes `$this->patientId` with `guestPatientName: null` (`ManagesPatientAppointmentBooking::saveBooking()`).

**Reminder behavior (intentional):** `AppointmentReminderService::arm()` returns immediately when `patient_id === null` (walk-in exclusion). This is documented design, not a secondary bug — but it **does** explain missing reminders when a real patient was misclassified as walk-in.

**Validation gap:** No server rule resolves or rejects a guest name that collides with an existing owned patient. `AppointmentFieldGuard` only enforces XOR + length.

**DB evidence (screenshot appointments):** Not present in the environment queried for this audit (`myproject-app-1` Docker DB). See §5 and §7.

**Backfill:** After fixing the calendar UX/guard, run a **candidate relink pass** (§7) on production, then re-arm via service update or dedicated command — not raw SQL alone if reminders should fire.

---

## 1. Calendar modal — patient picker paths

### Files

| Piece | Location |
|---|---|
| Blade modal | `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php` |
| Alpine state + picker | `resources/views/filament/physio/pages/appointments.blade.php` (~L188–220) |
| Livewire loader | `app/Filament/Physio/Pages/Appointments.php` `openPatientPicker()` L507–534 |
| Legacy Livewire helpers | `selectPatient()` L556–562, `useWalkInPatientName()` L570–575, `updatedNewPatient()` L536–549 |
| Submit | `submitAppointmentForm()` → `saveAppointmentFromClient($draft)` L1316–1322 → `applyClientAppointmentDraft()` L1343–1366 → `saveAppointment()` |

**Note:** The modal uses **`x-model="formDraft.newPatient"`** (Alpine draft), not `wire:model` on the patient field. PHP `useWalkInPatientName()` / `selectPatient()` are legacy; the live UI calls **`useWalkInAppointmentPatient()`** and **`selectAppointmentPatient()`** in Alpine.

### `openPatientPicker()` / focus preload

- `x-on:focus="openPatientPickerMenu()"` (`appointment-form-modal.blade.php` L39).
- `openPatientPickerMenu()` sets `patientPickerOpen = true`, then `$wire.openPatientPicker()` once; results cached in `patientPickerOptionsLocal` (`appointments.blade.php` L188–197).
- Server loads up to **150** owned patients (`Appointments.php` L513–517), display name via `patientUserDisplayName()` (first + middle + last, L331–341).

### `selectAppointmentPatient(result)` (link path)

- Sets `formDraft.newPatient = result.name`, `selectedPatientId = result.id`, `selectedPatientLabel = result.name` (L210–214).
- **Requires `mousedown.prevent` on a picker row** (L79) — keyboard Enter on the form does not auto-select a filtered row.

### `useWalkInAppointmentPatient()` (explicit walk-in)

- Clears `selectedPatientId` and `selectedPatientLabel`; keeps typed `newPatient` (L216–219).
- Shown when `showPatientPickerWalkIn()`: trimmed name length ≥ 2 **and** `selectedPatientId === 0` (L177–179, modal L59–65).

### `onAppointmentPatientInput` — selection can silently drop

```198:208:resources/views/filament/physio/pages/appointments.blade.php
        onAppointmentPatientInput(event) {
            this.formDraft.newPatient = event.target.value;
            this.patientPickerOpen = true;

            if (
                Number(this.formDraft.selectedPatientId || 0) > 0
                && String(this.formDraft.newPatient || '').trim() !== String(this.formDraft.selectedPatientLabel || '').trim()
            ) {
                this.formDraft.selectedPatientId = 0;
                this.formDraft.selectedPatientLabel = '';
            }
        },
```

**Confirmed failure modes:**

1. **Type full patient name, submit without clicking a row** → visible text matches profile; `selectedPatientId` stays **0** → walk-in save.
2. **Select from dropdown, then any edit that diverges from `selectedPatientLabel`** (including accidental key) → selection cleared; **re-typing the exact label does not re-link** (no reverse match logic).
3. **Explicit “Use … as walk-in”** while filtered rows show the same name.
4. **Client filter** (`filteredPatientPickerOptions`, L151–175) does not bind `patient_id`; it only affects dropdown visibility. Mismatch between visible text and `selectedPatientId` is possible whenever (1)–(3) apply.

Alpine `data-linked="1"` (modal L49) is **visual only** (`appointments.css` L1353–1356); it does not enforce linkage on submit.

### Display name / capitalization cue

`appointmentPatientDisplayName()` (`Appointments.php` L344–351): **guest** → raw `guest_patient_name`; **linked** → user name parts from `patients.user`.  
Walk-in names are title-cased on create via `CreateAppointmentAction` + `NameCasing::format()` (`CreateAppointmentAction.php` L23). **Lowercase calendar labels** therefore imply either legacy rows, identity fields stored lowercase on the user record, or text that never went through the Action — not a reliable sole discriminator, but **guest vs linked source** explains most UI splits.

---

## 2. Profile inline booking — patient hard-locked

| File | Behavior |
|---|---|
| `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php` | Read-only prefill card (L39–55); no free-text patient field |
| `ManagesPatientAppointmentBooking::saveBooking()` L251–254 | `patientId: $this->patientId`, `guestPatientName: null` always |

No typed-text fallback on this path — **isolates the bug to calendar (and any other surface using the unified picker)**.

---

## 3. `CreateAppointmentData` / `AppointmentService::create`

| Step | Behavior |
|---|---|
| `resolvePatientSelection()` (`Appointments.php` L1371–1390) | If `selectedPatientId > 0` → verify ownership via `IPatientRepository::findByOwningTherapist`, then `patientId` + `guestPatientName: null`. Else → `patientId: null` + `guestPatientName: trim(newPatient)` — **no name lookup** |
| `AppointmentFieldGuard::assertPatientOrGuestExclusive()` L85–99 | Requires exactly one of patient or non-blank guest; **no collision check** with existing patients |
| `AppointmentService::create()` L45–71 | If `patientId` set → ownership + injury checks; else guest path with `injuryId` forbidden |
| `CreateAppointmentAction` L20–23 | Normalizes guest name casing only; **does not set `patientId`** |

**No silent coercion:** Guest name matching an existing patient **never** auto-links `patient_id`. The gap is the opposite direction (should link but stays guest).

---

## 4. Reminder arming — walk-in exclusion

```90:94:app/Domains/Appointments/Services/AppointmentReminderService.php
        if ($appointment->patient_id === null) {
            $this->repository->clearJobId((int) $appointment->id);

            return;
        }
```

Also enforced on send (`send()` L196–201). Tests: `AppointmentReminderTest` “never arms … for a walk-in appointment”.  
**Conclusion:** Mis-saved calendar rows with `patient_id = null` are **expected** to have no `reminder_job_id` — not a reminder subsystem bug.

Relative mode also skips arming when start &lt; now + 24h (`arm()` L115–129). Fixed-time mode uses separate rules (`reminder-timing-modes-recon.md`).

---

## 5. Screenshot DB rows (2026-09-10, ~11:03 / 11:06, “Hsen Najdi”)

**Environment:** `docker exec myproject-app-1` (81 total `appointment_schedules`; 7 intentional walk-ins such as “Walk-In Layla”).

| Query | Result |
|---|---|
| `whereDate(date, 2026-09-10)` | **0 rows** |
| `guest_patient_name ILIKE '%najdi%'` or `%hsen%` | **0 rows** |

Screenshot data is almost certainly from **another database** (e.g. therapist production/staging). Re-run on that host:

```sql
SELECT id, therapist_id, patient_id, guest_patient_name, reminder_job_id, reminder_sent_at, date, time, status, created_at
FROM appointment_schedules
WHERE date = '2026-09-10'
  AND time IN ('11:03:00', '11:06:00');  -- adjust if seconds differ
```

**Hypothesis check:** Expect one row with `patient_id` set + `guest_patient_name` NULL (profile) and one with `patient_id` NULL + guest name populated (calendar walk-in), with only the linked row having a non-null `reminder_job_id` (if start &gt; 24h ahead at create time and automation enabled).

---

## 6. `AppointmentFieldGuard` / Livewire validation

| Layer | Patient collision rule |
|---|---|
| `AppointmentFieldGuard` | **None** — mutual exclusivity + guest length only (`AppointmentFieldGuard.php` L85–99) |
| `Appointments::saveAppointment()` L1437–1446 | Validates `selectedPatientId` **or** `newPatient` string; no “guest name matches owned patient” rule |
| Tests | Explicit walk-in without selection accepted (`AppointmentsPageTest` ~L594–628); selection cleared when typed name diverges (~L1274–1286) |

**Straight product gap:** UX allows human error; domain layer does not catch duplicate identity.

---

## 7. Affected-list candidate query (name collision)

**Definition:** Walk-in appointments whose guest name equals an owned patient’s `users` full name (first + middle + last, space-joined), same `therapist_id`, case-insensitive trim.

**SQL used (PostgreSQL-style `concat_ws` / `ilike` semantics via `lower(trim(...))`):**

```sql
SELECT a.id, a.therapist_id, trim(a.guest_patient_name), p.id AS matched_patient_id,
       a.date, a.time, a.status, a.created_at, a.reminder_job_id, a.reminder_sent_at
FROM appointment_schedules a
INNER JOIN patients p ON p.therapist_id = a.therapist_id
INNER JOIN users u ON u.id = p.user_id
WHERE a.patient_id IS NULL
  AND trim(a.guest_patient_name) <> ''
  AND lower(trim(a.guest_patient_name)) = lower(trim(concat_ws(' ',
      nullif(trim(u.first_name), ''),
      nullif(trim(u.middle_name), ''),
      nullif(trim(u.last_name), '')
  )))
ORDER BY a.therapist_id, a.date, a.time;
```

**Result on `myproject-app-1` (2026-09-10 recon):**

| Metric | Count |
|---|---|
| **Total candidates** | **0** |

No rows returned. Local walk-ins use distinct labels (“Walk-In Layla”, etc.) that do not equal any owned profile name. **Production may differ** — run the same query there; treat output as **candidates only** (homonym walk-ins possible).

---

## 8. Timing buckets (for each candidate)

Computed in app timezone `config('app.timezone')` (documented as `Asia/Beirut` elsewhere):

| Bucket | Rule | Remediation implication |
|---|---|---|
| **past** | `start_at < now()` | Normal `arm()` may no-op or skip; reminder likely moot unless manual outreach |
| **under_24h** | `now() ≤ start_at < now()+24h` | Relative mode skips arm (`reminder.skipped_less_than_24h`); may need **manual WhatsApp** or accept miss |
| **over_24h** | `start_at ≥ now()+24h` | After relink + `resetAndReconcileAfterStartChange`, **normal arm** can still schedule |

**Local DB:** 0 candidates → breakdown **past: 0, under_24h: 0, over_24h: 0**.

---

## 9. Relinking `patient_id` — safe paths

### Is `patient_id` unwritable outside `UpdateAppointmentData`?

**No.** It is **not** schema-frozen. It is **omitted from default updates** unless explicitly requested:

- `AppointmentRepository::update()` strips status/therapist/session but **allows** `patient_id` when included (`AppointmentRepository.php` L190–209).
- `AppointmentService::update()` writes `patient_id` / `guest_patient_name` **only when** `UpdateAppointmentData::$updatePatient === true` (L151–164).
- Calendar **edit** uses `updatePatient: true` in `saveAppointment()` edit branch (`Appointments.php` L1475–1477) → `RescheduleAppointmentAction` → same service.
- Unit tests cover reassignment and walk-in conversion (`AppointmentServiceTest.php` L352–411).

**Create path** sets `patient_id` only via `CreateAppointmentData` — no post-create “link only” Action in Filament besides full update/reschedule.

### Safest relink mechanism (recommended order)

1. **Therapist UI — edit appointment on calendar**, re-select patient from picker row (after fix) or ensure `selectedPatientId` in draft → `updatePatient: true` → clears guest, sets `patient_id`, audits `appointment.patient.changed`, calls `resetAndReconcileAfterStartChange()` (L235–239) → **re-arm** if scheduled and timing allows.
2. **One-off Artisan / admin command** (not present today) calling `AppointmentService::update()` or a thin `RelinkWalkInAppointmentAction` with `updatePatient: true`, `patientId`, `guestPatientName: null`, unchanged schedule fields — **preferred over raw SQL** because reminders, audit, and injury resolution stay consistent.
3. **Raw DB `UPDATE`** — updates row but **does not** arm reminders or write audit logs; would require separate `AppointmentReminderService::arm()` or `resetAndReconcileAfterStartChange()` invocation with a loaded model.

**Bypassing “normal edit flow” is not required** at the persistence layer — only at the **product** layer (no dedicated “relink” button). Bulk backfill should use the service (or new command wrapping it), scoped to §7 candidates with human review for ambiguous names.

---

## Scoped fix proposal (do not implement in Phase 1)

1. **UX (calendar):** Require explicit link before submit when filter returns exact single owned match; or auto-set `selectedPatientId` on row highlight + Enter; restore selection when typed text returns to `selectedPatientLabel`; block submit while text equals a unique owned name but `selectedPatientId === 0`.
2. **Server guard:** On create (and optionally update with guest), if `guestPatientName` case-insensitively equals exactly one owned patient display name for therapist → **422** or auto-link (product choice; auto-link safer for reminders if uniqueness proven).
3. **Tests:** Alpine/client `saveAppointmentFromClient` path with typed-but-not-selected name; regression for reminder arm.
4. **Backfill:** Run §7 query on production → relink via service/command → re-arm; flag **under_24h** rows for manual send; **past** rows informational only.

---

## References

- `docs/najdi/audits/reminder-timing-modes-recon.md` — walk-in skip in `arm()`
- `docs/najdi/audits/appointment-flow-review-2026-09-03.md` — create → arm chain
- `docs/najdi/audits/name-capitalization-audit.md` — walk-in field + `NameCasing`
- `tests/Feature/Filament/Physio/AppointmentsPageTest.php` — picker/selection/walk-in coverage (Livewire direct, not full Alpine draft)
