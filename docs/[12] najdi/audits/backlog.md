# Najdi audit backlog

Tracked follow-ups surfaced during filter work — not in scope for the task that opened them.

- **Admin open-case predicate alignment:** Admin `AdminPatientRepository::constrainHasOpenCase()` treats only `injuries.status = 'active'` as open; Physio uses `active + on_hold`. Align Admin Case Status filter, stats, and badges with Physio's definition when Admin patients filter work resumes.
- **Physio profile header badge alignment:** Patient profile (`profile.blade.php` ~212–221) still uses `$patient->is_active` (active-injury-only) with Active/Inactive labels — align to Open/Closed + Account badges to match the patients list.
- **Pre-existing full-suite failures (27):** The Appointment Reminder stash comparison proved all current failures reproduce on clean baseline commit `4b51412d6856e71c123024e30bc966a9af34ee40`, with zero reminder-only failures. Track and repair them separately; see `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-22.md`.
