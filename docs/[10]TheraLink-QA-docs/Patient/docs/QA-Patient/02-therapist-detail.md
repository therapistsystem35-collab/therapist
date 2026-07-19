# Patient Panel — Page 2: Therapist Detail (Drill-down)

`/patient-dashboard/therapist/{patientId}` — lists all cases (injuries) for one therapist–patient relationship; hidden from sidebar navigation.

## 🔒 Security

- **`mount(int $patientId)` — the core ownership gate.** Confirm it rejects unless BOTH `userOwnsPatient()` is true AND `reports_access_status = approved` — test each condition failing independently: (a) owns the patient row but status is `pending`, (b) status is `approved` but doesn't own the row (edited URL to a different `patientId`).
- **Guardian accessing a ward's Therapist Detail via URL edited to a *different* ward's `patientId`.** A guardian with two children should not be able to swap the `patientId` in the URL from Child A's approved relationship to Child B's (even though the guardian legitimately owns both) if Child B's status isn't independently `approved` yet, or if landing there wasn't via the intended navigation — confirm the check re-validates fresh on every direct hit, not just once per session.
- **Access attempted while status is `declined`.** Even though the guardian/patient technically owns the row, confirm direct URL access is rejected once declined — `declined` should block this page exactly as much as `pending` does, since only `approved` grants entry.
- **Case count (`caseCountForPatient`) shown on the My Files card must match what's actually rendered here** — confirm no discrepancy where the summary card promises N cases but this detail page shows a different number due to a scoping mismatch between the two queries.
- **Encrypted case fields are never partially leaked before the ownership check completes** — confirm the `mount()` guard runs before any case data is queried/rendered, not as an afterthought check following a data fetch that already happened.

## 🎨 UI

- **Case list ordering and status clarity** — confirm cases display with clear status (Active/On Hold/Closed) consistent with how the therapist-side Cases & Sessions page labels them, so a patient isn't confused by different terminology across panels.
- **Zero-cases state** — a newly approved relationship with no cases yet (e.g. therapist hasn't opened a case for this patient yet) — confirm a sensible "No cases yet" empty state rather than a blank page that looks broken.
- **"View case" link clarity** — confirm each case card clearly indicates what tapping it will show (report availability, session count) before drilling into Case Detail, so a patient isn't surprised by what's behind the link.
- **Responsive layout at 375px** — case cards should remain tappable and legible; this is a patient-facing page, so mobile usability matters more here than almost anywhere else in the system.
- **Back navigation** — confirm returning from Therapist Detail to My Files preserves the patient's/guardian's prior scroll position or context (especially relevant for a guardian with several wards, so they don't lose their place).

## ⚡ Performance

- **Case list query for a long-standing patient relationship with many historical cases** — confirm this is paginated or otherwise bounded, not loading every case ever opened by this therapist for this patient in one unbounded query.
- **`caseCountForPatient()` computed independently here vs on the My Files card** — confirm these two computations share the same underlying query/logic (or one caches from the other) rather than each page independently recomputing a potentially expensive count.

## 🔀 Logic Flow

- **A case's status changes (e.g. reopened) while a patient has this page open in a stale tab.** Confirm re-navigating or refreshing correctly reflects the current state, and that any cached/stale case-list data doesn't show a case as "Closed" (with a report) when it's actually been reopened (and the report should now be hidden).
- **Consent is revoked (declined) by a *different* guardian while one guardian already has this page open.** Two guardians of the same child — Guardian A is viewing Therapist Detail; Guardian B declines the relationship from My Files. Confirm Guardian A's already-open Therapist Detail page doesn't continue to allow deeper actions (e.g. drilling into Case Detail) after the underlying consent has been revoked — the ownership+approval check needs to be re-verified at each subsequent navigation, not just trusted from when the page first loaded.
- **Therapist is deleted while a patient/guardian is mid-session on this exact page.** Confirm graceful degradation (redirect to My Files with a clear message) rather than a hard error referencing a now-nonexistent `therapist_profiles.id`.
- **Child claims their own account (`/claim-account`) while a guardian is actively viewing this exact Therapist Detail page for that child.** All `guardian_patients` links revoke on claim — confirm the guardian's now-stale open tab is correctly blocked on their *next* action (can't approve/decline/navigate deeper), even though the page was legitimately loaded moments before the claim happened.
