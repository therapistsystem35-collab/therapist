# Admin Panel — Page 3: Patient Overview (Aggregate)

Admin's read-only, cross-therapist view of all patients for audit/compliance — search by name/file number, creation date, last session date, optional-password portal creation.

## 🔒 Security

- The highest-PHI-density screen in the system — confirm columns shown are strictly limited to audit-appropriate fields (name, therapist, creation date, last session date), with no encrypted clinical field ever pulled in, even in a hidden column or hover tooltip.
- Search-by-name as a PHI enumeration vector — an admin (or compromised admin session) can enumerate every patient across every therapist; confirm no rate-limit gap relative to other search surfaces and that results don't expose more fields than the main list.
- File-number search — confirm there's an `audit_logs` trail for *admin viewing* a specific aggregate record, not just edits, since "admin browsed patient X" is a fact worth reconstructing later.
- Admin cannot edit clinical data from here — verify server-side enforcement by attempting a crafted request against whatever backing route/action this page would use, even though no edit button is shown in the UI.
- Optional-password patient creation from Admin — confirm the blank-password/token WhatsApp path correctly targets the *guardian's* phone when appropriate (not the patient's non-existent phone), since this is a second, separately-implemented creation path from the Physio one and may have diverged.
- Cross-therapist identity leak via the shared-`users`-row model — confirm browsing "Therapist A's patients" never leaks the fact that this same real person also sees Therapist B, when only auditing Therapist A.
- Confirm this page can't be used as a side-channel to check whether a specific phone number exists anywhere in the system (a privacy concern if the "existing user" match logic surfaces any signal on a non-match vs a match).

## 🎨 UI

- "Last session date" ambiguity for a shared `users` row — confirm it's scoped per therapist-relationship row, not accidentally showing the most recent session across *any* therapist on a row meant to represent one specific relationship.
- Large aggregate list responsiveness — the biggest table in the whole panel; confirm search/filter controls stay usable at 375px, not pushed below the fold.
- Null/placeholder consistency for patients with zero sessions — confirm "—" per the documented convention, not a raw blank or `0000-00-00`.
- Status filter + search combined — confirm the "Showing X–Y of Z" footer reflects the combined filtered count, not just one of the two filters.
- Confirm date formatting here matches the system-wide `Mon DD, YYYY` convention rather than a raw ISO string, since this is a separate page implementation from the Physio patient list.
- Table sort stability — sorting by "last session date" with many null values; confirm nulls sort predictably (always last, or always first) rather than randomly interspersed.

## ⚡ Performance

- Aggregate cross-therapist query cost at real scale — confirm proper indexing, since this is the one page where adding more therapists directly multiplies query cost (no natural per-therapist scoping to shrink the working set).
- Search-as-you-type without debounce — given this is the largest table in the app, confirm debounced input and that rapid typing doesn't queue superseded, still-running queries.
- Excel export from an unfiltered, full aggregate list — confirm `->get()`-based export doesn't time out or exhaust memory building the workbook at real scale (hundreds/thousands of patients across all therapists).
- Confirm the search query itself uses the same `pg_trgm`/index-backed approach as the Physio-side fuzzy search, rather than a plain unindexed `LIKE '%...%'` that would degrade badly at scale.

## 🔀 Logic Flow

- A therapist is deleted — with the tightened deletion guard (Jul 2026), only zero-footprint
  mistake accounts are hard-deleted; therapists with any patient/injury/appointment/transaction
  history are blocked. For allowed deletes, former patients of that therapist should not exist
  (guard blocked if any `patients` row remained). Patient overview rows for other therapists
  are unaffected. Therapist column shows `—` when a soft-deleted user is referenced elsewhere,
  not after a successful hard-delete of the assigned therapist.
- A patient with `reports_access_status = declined` on the portal side — confirm this page shows them normally; `declined` only blocks the patient's own portal visibility, not admin/therapist record-keeping visibility. Verify declined patients aren't accidentally greyed out here as if they'd opted out of record-keeping entirely.
- Optional-password creation here colliding with an existing guardian-only `users` row (same phone, zero `patients` rows, some `guardian_patients` rows) — confirm dedup correctly reuses that `users.id`, giving this person both a guardian role and a direct-patient relationship, and that this page's aggregate view represents that dual nature coherently rather than getting confused about "type."
- Admin edits identity fields (name/DOB) here after the patient has already claimed portal access — since identity lives on the shared `users` row, this change propagates to every therapist relationship and the patient's own portal login. Confirm the UI communicates "this changes their name everywhere" rather than looking like a scoped, single-relationship edit.
- A patient with two active `patients` rows (two different therapists) shown in aggregate — confirm actions taken from this page (if any exist beyond view) are unambiguous about which specific relationship row they apply to.
- Confirm "creation date" shown reflects the `patients` row's creation (this specific therapist relationship) and not the underlying `users` row's creation (which could be much older if the person was first seen by a different therapist).
