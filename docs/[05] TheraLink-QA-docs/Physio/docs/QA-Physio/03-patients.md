# Physio Panel — Page 3: Patient Management

`/physio-dashboard/patients` — two-step creation (Quick Add + full Profile), fuzzy/phonetic dedup search, active/inactive status, guardian relationships, portal activation.

## 🔒 Security

- Cross-therapist patient access via encrypted ID — take a known patient's encrypted route ID from one therapist's session, paste into another therapist's browser; confirm 403, since decryption success is never treated as authorization by itself.
- Guardian-created (minor) patient later sets their own phone number after gaining independent portal access — confirm and document the intended rule (guardian-controlled? ward-editable? editable-with-notification?); this is flagged as a P0 undefined business rule, not an assumed pass.
- Phone-only guardian dedup with no name check (`GuardianService::resolveOrCreateGuardian()`) — test creating a patient with a guardian phone that matches an existing, unrelated `users` row; confirm this doesn't silently attach a stranger as a child's guardian with zero warning to the creating therapist.
- Existing-user dedup flow (4-state modal) — confirm a therapist can't use this flow to fish for whether a given phone number exists in the system under a different therapist (information disclosure via a "match found" vs "no match" signal), beyond what dedup is intentionally meant to reveal.
- Email edit rules — confirm a therapist truly cannot overwrite an already-set patient email (read-only once set, per the resolved rule table), by attempting it via a crafted request even if the UI hides the field.
- IDs the page sends (medication, document, etc.) are `EncryptedId`s and the server re-authorizes every request — spot-check a few of these on this page for the convention.

## 🎨 UI

- Two-step creation (Quick Add → full Profile) — confirm data entered in Quick Add (name, DOB, gender, phone) correctly pre-fills and doesn't need re-entry on the full Profile page.
- Existing-user dedup modal — confirm each of its documented states (no match / exact match / fuzzy match / claim existing) has distinct, unambiguous copy so a therapist doesn't accidentally merge two different real people due to unclear wording.
- Deactivate/Reactivate — confirm the confirmation dialog is specific ("Deactivate John Doe?") and clearly distinguishes this from the Admin-side hard-delete concept, since therapist-side "delete" is actually just an unlink with a warning, not a real delete.
- Blood type / medication `end_date` optional fields — confirm null states render as "—" consistently, not blank or "N/A" inconsistently across sections.
- Responsive patient profile — many sections (medical history, medication, surgical history, previous rehab) on one page; confirm collapsible/tabbed sections remain usable at 375px without becoming an endless scroll with no orientation.
- Cursor pagination on the patient list — confirm "Showing X–Y of Z" always matches what's actually rendered, especially right after a filter change.

## ⚡ Performance

- File number generation race — two tabs (or two people) creating a new patient for the same therapist within the same instant; `generateFileNo()` is a documented non-atomic `SELECT MAX+1` (open backlog item) — confirm and document actual current behavior under real concurrency rather than assuming it's safe.
- Fuzzy/phonetic dedup search (pg_trgm + metaphone) — confirm search-as-you-type is debounced and the underlying query uses the GIN index, not a full scan, especially as the therapist's patient list grows.
- Cursor pagination — confirm `->with('user')` eager-loading avoids N+1 per row when rendering the patient list (name, phone, status all likely pull from the joined `users` row).
- Excel export (`AdminPatientsExport`-equivalent for therapist scope) — confirm export of a large patient list doesn't time out or hold a long-running request open without any progress indicator.
- Cache invalidation on deactivate/reactivate — confirm `active_patient_count`/`inactive_patient_count` cache busts don't cascade into unnecessarily also busting unrelated caches (e.g. storage stats) on every single toggle.

## 🔀 Logic Flow

- Admin creates a patient with guardian data filled but forgets to assign a therapist — per `AdminCreatePatientAction`, this silently discards all guardian data and creates only a `users` row with no error shown; confirm the Physio-side creation path (`PatientService`) has an equivalent required-therapist-context guard (it always has an implicit therapist context, but verify the underlying validation still requires phone-or-guardian correctly).
- Deactivate then reactivate a patient — confirm the manual override column (`is_active`) toggles correctly and stays clearly distinct from the computed `isEffectivelyActive` accessor (derived from open cases); verify the UI never conflates the two into one ambiguous "active" badge.
- Patient::injuries() therapist-scoping regression check — create the same real person (same phone) as a patient under two different therapists, each with their own case; confirm each therapist's active-status calculation and case list stays correctly isolated to their own case (this was a previously-fixed bug — worth a periodic regression check, not a permanent assumption).
- Delete rules divergence — Admin hard-deletes (guarded by `hasClinicalData()`, which only checks `Injury::where('user_id', ...)`) vs Therapist unlinks (warning-only, never blocked). Confirm the therapist-side "delete"/unlink action correctly warns about appointments and documents too, not just clinical (Injury) data, since the guard's own scope is narrower than "all data this patient has."
- Cache staleness of `admin:patients:stats` after a Physio-side create/unlink — confirmed, documented gap; verify current lag from the Physio side's perspective too (does the Physio's own `active_patient_count` update promptly even while the Admin-side aggregate lags?).
- Re-adding a previously unlinked patient by phone number — confirm dedup correctly reuses the same underlying `users.id` and restores/relinks the prior `patients` row (including any soft-deleted history) rather than creating a second, disconnected `patients` row for the same person under the same therapist.
