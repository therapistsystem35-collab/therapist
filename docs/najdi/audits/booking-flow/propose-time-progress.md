# Propose another time: progress

Rest of the spec (second paste): send failure = retry and tell the therapist. Screens: pending card button + slot picker + waiting state with expiry + cancel; manage page old/new, Confirm/Decline, states expired/withdrawn/answered/slot gone, en+ar, RTL, phone; calendar shows the held slot as held.
Tests: success; second refused; slot taken before submit; time-off/capacity/overlap/notice/horizon refused; hold not offered; confirm one appointment; double click; late confirm; decline; expiry job; cancel (original free or taken: pending, accept blocked, reject ok); withdrawn page; reject from time_proposed; other therapist ids; returning refused; sent once; fake inbox; Arabic RTL.
Then booking backend tests twice (same counts), frontend tests, tsc, build. Browser check desktop+phone en+ar with screenshots. Report: docs/najdi/audits/booking-flow/propose-time-report.md, then STOP.

## Phase 0 (done)
No change-time action exists. "Other options" is the "More options" button (AppointmentsPage.tsx), which only picks the patient file at accept.

## Steps
- [x] 1. Statuses `time_proposed` / `declined`, transitions, proposed_* columns, `booking.proposal_expiry_hours` (tests pass; migration not yet run on dev DB)
- [ ] 2. Holds: availability, occupancy and limits count the proposed slot, release the original; audit every `status = pending` query
- [ ] 3. Propose action (lock, recheck, one per request) and cancel-proposal
- [ ] 4. Confirm / decline from the manage link; expiry job
- [ ] 5. `booking_time_proposed` template (en/ar), docs, fake inbox, notifications, audit events
- [ ] 6. Sheet UI and manage page (en/ar)
- [ ] 7. Back up dev DB, migrate, browser check

## Decisions
- Cancelling a proposal returns the request to pending; time_proposed -> rejected allowed (from the second paste).
