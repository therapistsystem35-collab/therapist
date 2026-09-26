# Appointment timezone label recon

Date: 2026-09-12  
Scope: Read-only recon for making frozen per-appointment zone data legible in the UI. No changes to capture, storage, reminders, or close-job logic.

---

## 1. Appointment detail modal time line

**File:** `resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php`

The header renders patient name and a single secondary line:

```blade
<div class="dc-time">
    <span x-text="detail?.dateLabel"></span>
    — <span x-text="detail?.timeLabel"></span> · <span x-text="detail?.durationMinutes"></span> min
</div>
```

Example output: `Sat, Sep 12 — 9:00 AM EEST · 45 min`

**Payload source:** `App\Filament\Physio\Support\AppointmentDetailPayload::fromModel()` builds the `detail` object client-side. Calendar events and the patient appointment chain both embed this payload under `extendedProps.detail` or equivalent.

**Existing payload timezone fields (today):**

| Key | Source | Example |
|-----|--------|---------|
| `timeLabel` | `TherapistTimezone::formatTime()` | `9:00 AM EEST` |
| `timezoneAbbreviation` | `TherapistTimezone::abbreviationForAppointment()` | `EEST` |
| `timezoneLabel` | `TherapistTimezone::caption()` | `Beirut Time (EEST)` |

The modal header uses `timeLabel` only. `timezoneLabel` and `timezoneAbbreviation` are populated but **not shown** in the modal body or header today.

**Styling hook:** `.dc-time` in `public/css/filament/Physio/Pages/appointments.css` (muted xs text, `#6b7280`).

---

## 2. What abbreviation() returns and IANA access

**Abbreviation:** `TherapistTimezone::abbreviation()` calls PHP `DateTimeZone` at the appointment instant and returns `format('T')` (e.g. `EEST`, `GMT`, `EST`). DST-aware at the appointment date/time.

**Captured IANA zone:** Stored on `appointment_schedules.timezone` (NOT NULL, default `Asia/Beirut`). Available on `$appointment->timezone` everywhere the model is loaded.

**Human-readable name:** `TherapistTimezone::label($iana)` returns curated names from the legacy `ZONES` map when present (e.g. `Beirut Time`), otherwise falls back to `city()` derived from the IANA tail (e.g. `Freetown` for `Africa/Freetown`).

**Not in payload today:** raw IANA string, friendly label alone, or comparison against current practice zone.

**Practice zone for mismatch copy:** `therapist_profiles.timezone` via `TherapistTimezone::current($profile)`. The logged-in physio user's profile is the correct reference when building calendar/chain payloads. Appointments repository eager-loads `patient.user` and `therapistLocation` but **not** `therapist.therapistProfile`; the page layer should pass current practice zone into the payload builder or load the profile once per request.

---

## 3. Calendar event cards (month / week / day)

**File:** `resources/js/filament/appointments-calendar.js`

| Surface | Current zone display |
|---------|---------------------|
| Month/week/day FC cells | `eventDidMount` appends `timezoneAbbreviation` to `.fc-event-time` (e.g. `9:00 AM EEST`) |
| FC cell hover | `title` set to `timeLabel · event.title` |
| Month agenda list rows | Time span includes abbreviation; no friendly name |

Calendar cells already show the abbreviation inline. They do **not** show why two appointments differ. Full modal treatment would clutter small cells.

**Recommendation (Phase 2):** Keep abbreviation on the cell text. Enrich the native `title` tooltip with `timezoneFriendlyName` (from `TherapistTimezone::label()` on the captured zone). No mismatch sentence on cells.

**Patient appointment chain cards** (`appointments-chain.blade.php`) render `TherapistTimezone::formatTime()` in `.pac-card__time` and open the same detail modal on click. Out of scope for calendar marker work; the modal fix covers chain drill-down.

---

## 4. Existing tooltip / title conventions

On this page, native `title` attributes are already used:

- FullCalendar `eventDidMount`: `info.el.title = timeLabel · patientName`
- Month agenda: no per-row title today
- Detail modal day-session badges: `x-bind:title="session.amountLabel"`

No custom tooltip component exists on the appointments page. Extending the FC `title` string matches existing convention.

---

## 5. Phase 2 plan summary

1. Extend `AppointmentDetailPayload` with `timezoneIana`, `timezoneFriendlyName` (`label()` on captured zone), and `timezoneMismatchNote` (only when captured zone ≠ current practice zone). Pass practice zone from `Appointments.php` and `PatientAppointmentsChain`.
2. Modal header: keep `timeLabel` line; add muted secondary line for friendly name; add mismatch note below when present.
3. Calendar JS: append friendly name to `title` tooltip; optionally set agenda row `title`.
4. No changes to `formatTime`, capture logic, or reminder pipeline.
