# Physio Panel — Page 2: Appointments (Calendar)

`/physio-dashboard/appointments` — Month/Week/Day views, booking modal (patient or guest/walk-in), duration 1–480 min, status lifecycle, Day/Week PDF export.

## 🔒 Security

- Physio A opens an appointment belonging to Physio B via a guessed/edited encrypted ID or direct route — confirm 403/404, never a partial render of another therapist's appointment.
- Patient type-ahead search in the booking modal — confirm results are strictly scoped to the logged-in therapist's own patients, never leaking another therapist's patient names/phones as autocomplete suggestions.
- Guest/walk-in `guest_patient_name` field — confirm this free-text field is properly escaped everywhere it's rendered (calendar cell, detail modal, PDF export) to prevent stored XSS via a maliciously crafted "name."
- Confirm the Day/Week PDF export ownership guard actually checks the requesting therapist owns every appointment in the exported range, not just the range parameters themselves — a manipulated date-range request shouldn't be able to pull another therapist's day into a PDF.
- Confirm `#[Locked]` is applied to any public Livewire property holding an appointment ID (e.g. `$editingApptId`) on this page, per the project's security convention.

## 🎨 UI

- Booking modal — confirm hour/minute/AM-PM time entry can't produce an ambiguous or invalid time (e.g. "12:00 AM" vs "12:00 PM" confusion at noon/midnight boundaries) and that the resulting stored time matches what the therapist actually selected.
- Duration field — confirm boundary values (1 min, 480 min) are accepted cleanly and 0/481+ show a clear inline validation error, not a generic form-wide failure.
- Status color-coding across Scheduled/Confirmed/Completed/Cancelled/No-show — confirm all five are visually distinct at a glance across Month/Week/Day views, not just two or three with overlapping colors.
- Confirm Month view remains legible on a day with many overlapping appointments — stacked/overflowing entries shouldn't visually collapse into an unreadable block.
- Responsive Day/Week views at 375px — the hour-by-hour timeline is information-dense; confirm it doesn't require horizontal scrolling to read a single appointment's details.
- Cancel confirmation — confirm the dialog names the specific patient/time being cancelled ("Cancel John Doe's 2:00 PM appointment?") rather than a generic "Are you sure?", per the destructive-action convention.

## ⚡ Performance

- Month view query cost — confirm loading a full month of appointments doesn't N+1 per day cell (e.g. a separate query per day to check "does this day have appointments").
- Same-slot booking race (two tabs submitting the same date/time within a second) — confirm the database-level constraint (if any) or application logic handles this without a corrupted/duplicate row, and document actual current behavior if overlap prevention isn't implemented.
- `appt_today_count`/`appt_remaining_week`/`appt_missed_week` cache invalidation on every write — confirm a burst of rapid appointment edits (e.g. bulk-rescheduling a day's appointments) doesn't cause a cache-invalidation stampede that makes the page feel sluggish mid-edit.
- PDF export for a week with many appointments — confirm export generation doesn't block the UI thread/request long enough to feel hung; consider whether this should have a loading indicator for weeks with heavy appointment volume.

## 🔀 Logic Flow

- Auto no-show transition — confirm an appointment whose scheduled time has passed without being marked Completed correctly flips to No-show, and that this doesn't fire prematurely for an appointment still technically in-progress (e.g. duration extends past the nominal start+duration due to a delayed session).
- Cancelled appointment triggers a notification log entry — confirm this fires exactly once per cancellation, not once per page re-render or Livewire round-trip.
- Guest/walk-in booking later "converted" to a real patient — walk through booking a guest, then separately creating a real Patient record with the same name, then attempting to link the historical guest appointment to the new patient record; confirm this either isn't possible (two permanently separate records) or has an explicit, correct merge/link path — don't assume silent name-matching ever occurs.
- Booking an appointment linked to a specific Case (`injury_id`) — confirm that if the linked case is later closed or deleted, the appointment doesn't break or lose its case reference silently; confirm the UI shows something sensible (e.g. "Case: Closed — Left Knee Rehab") rather than a blank/error.
- Appointment linked to a patient who is later deactivated — confirm existing future-dated appointments for a deactivated patient are either flagged, auto-cancelled, or left intentionally intact with a clear indicator, rather than silently orphaned with no visual signal that the patient is inactive.
- Rescheduling an appointment across the day boundary (e.g. moving an appointment from 11:50 PM to 12:10 AM the next day) — confirm date/time recalculation is correct and the appointment shows up on the correct new day in all three calendar views.
