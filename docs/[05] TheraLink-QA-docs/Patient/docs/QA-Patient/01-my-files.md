# Patient Panel — Page 1: My Files (Home)

`/patient-dashboard` — hero stats, therapist relationship cards, reports-access consent state machine (`not_applicable`/`pending`/`approved`/`declined`), guardian/ward context switching.

## 🔒 Security

- **Guardian views a ward's My Files vs their own — the core isolation test.** Log in as a guardian who also has their own direct `patients` row (guardian + patient, per the documented dual-role model). Confirm `visiblePatients` correctly shows only the currently-active context's relationships — no bleed of the guardian's own therapist cards into the ward's view or vice versa.
- **Two guardians of the same child, independent sessions.** Both parents have separate `users` rows linked via `guardian_patients` to the same `patient_id`. Confirm each sees the exact same underlying relationship data for that child, and that one guardian's session/actions can't be confused with the other's in any shared state (e.g. `pending_since` countdown, approve/decline).
- **Declined relationship is hidden, not deleted — confirm the therapist side still functions.** Decline a relationship here, then verify the therapist can still see this patient in their own Patient Management (per the documented "declined blocks reports visibility only" design) — a patient/guardian shouldn't be able to use decline as a way to actually vanish from their therapist's practice.
- **`pendingCountdown()` / `approveAccess()` / `declineAccess()` — confirm every one of these takes a `patientId` and re-validates `userOwnsPatient()` server-side**, not just trusting whatever card was rendered client-side; a guardian manipulating the request to pass a different `patientId` than the one they're authorized for must be rejected.
- **Guardian-only user (zero `patients` rows) viewing My Files** — confirm the page correctly renders a guardian-only view (all cards are children, no "your own record" section) rather than erroring or showing a blank state because the user has no direct patient row.
- **Confirm `isViewingAsGuardian`/`guardedFirstName` can't be spoofed via URL/query manipulation** to make the page falsely display as if viewing a different ward than the one actually authorized in the current session context.
- **AutoDeclineStalePendingReportsAccessJob writes an audit row with `user_id = null`** (system-triggered) — confirm this is intentional and doesn't break any audit-trail reporting that assumes every `audit_logs` row has an attributable human actor.

## 🎨 UI

- **Pending countdown clarity** — confirm the 24-hour countdown is clearly communicated (not just a raw timestamp), and that a countdown that's about to expire (e.g. under 1 hour left) gets some visual urgency treatment, since letting it lapse silently declines access.
- **Guardian/ward context switcher** — if a guardian has multiple wards plus their own record, confirm switching between contexts is unambiguous (clear active-context indicator) so a guardian never approves/declines access for the wrong child by mistake.
- **`not_applicable` state ("Waiting for therapist" / "Awaiting access")** — confirm this is visually distinct from `pending` (actionable) so a patient doesn't repeatedly check a card expecting to approve something when there's nothing to act on yet.
- **Hero stats accuracy at a glance** — connected/active therapist counts, total files — confirm these numbers update immediately after an approve/decline action without requiring a manual page refresh.
- **Empty state — brand-new patient with zero therapist relationships yet** (edge case: portal activated before any relationship exists, if that's even reachable) — confirm a sensible empty state rather than a broken/blank grid.
- **Responsive card grid at 375px** — confirm therapist cards remain legible and tappable (not cramped) since patients are highly likely to use this portal primarily on a phone.
- **`accountStatusLabel` mapping `declined` → "Limited access"** — confirm this specific wording doesn't read as alarming/confusing to a patient who intentionally declined (it should read as a neutral consequence of their own choice, not a warning).

## ⚡ Performance

- **`visiblePatients` query for a guardian with many wards** — confirm this doesn't N+1 per ward (one query per child to fetch their therapist/case-count info) rather than a single eager-loaded query across the whole `guardian_patients` join.
- **`caseCountForPatient()` computed per card** — confirm this is batched/eager-loaded across all displayed cards, not a separate query fired per therapist card rendered on the page.
- **AutoDeclineStalePendingReportsAccessJob running `->everyThirtyMinutes()->withoutOverlapping()`** — confirm this scales reasonably as the total patient base grows; a full table scan for `pending` + `pending_since < now() - 24h` needs an index on `(reports_access_status, pending_since)` or equivalent.

## 🔀 Logic Flow

- **Consent request expires while a decision is mid-flight.** Guardian has the Approve/Decline buttons open in a stale browser tab; the 24-hour window lapses and the job auto-declines it in the background; guardian then clicks the (stale) Approve button. Confirm the server rejects an approve attempt on an already-`declined` row (no transition exists from `declined` back to any other state) rather than silently flipping it back to approved.
- **Two parents approve/decline the same relationship in quick succession.** Since state lives on the single `patients.reports_access_status` row (not per-guardian), confirm the second guardian's action either correctly reflects "already decided" or produces a well-defined last-write-wins outcome — not a race that leaves the row in an inconsistent intermediate state.
- **First relationship ever created for a `user_id` auto-approves; every subsequent one goes to `pending` (or `not_applicable` if account not yet claimed).** Confirm this exact rule holds even for a guardian-created child: is the "first relationship" rule evaluated per the child's own `user_id`, or does it get confused by the guardian's separate identity? Walk through a child's very first therapist relationship end-to-end and confirm it lands in the correct initial state.
- **Guardian-created child later claims their own account at 18** (`/claim-account`) — all `guardian_patients` links revoke on claim. Confirm that immediately after claiming, this same child's own login to My Files shows exactly the relationships they should now see directly, with zero leftover guardian-context artifacts (e.g. no stale "viewing as guardian" banner, no orphaned countdown states inherited from the guardian's prior view).
- **A therapist is deleted while a guardian has a `pending` relationship with them.** Confirm the card either disappears cleanly or shows a sensible "no longer available" state — not a broken reference to a deleted `therapist_profiles.id`, and confirm the pending countdown doesn't keep silently ticking toward an auto-decline against a therapist that no longer exists.
- **Guardian-only user with zero `patients` rows and zero `guardian_patients` rows** (e.g. all their wards were removed/unlinked) — confirm My Files doesn't error on a genuinely empty relationship set, since this is a state the identity model technically allows.
