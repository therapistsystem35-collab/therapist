# Physio Panel — Page 1: Dashboard

`/physio-dashboard/` — today's appointment count, remaining-week count, active patient count, quick-access buttons, recent activity feed (5 + View all). Pending tasks/follow-ups not yet implemented.

## 🔒 Security

- Confirm every stat card and preview list is strictly scoped to `auth()->user()->therapistProfile->id` — a therapist should never see another therapist's counts even transiently during a cache race.
- Recent Patients / Today's Schedule previews — confirm these use the same ownership-check pattern as the full Patients/Appointments pages, not a shortcut query that skips the `therapist_id` scope for "performance."
- Confirm quick-access buttons (New Patient, New Appointment) can't be used to pre-fill or leak another therapist's data via a crafted query string (e.g. `?patient_id=` pointing at someone else's patient).
- Verify the Notifications link on this dashboard correctly deep-links only into this therapist's own notification inbox, not a shared/ambiguous route.

## 🎨 UI

- Zero-state for a brand-new therapist — no patients, no appointments yet; confirm stat cards show clean "0" states and the recent-activity feed shows a helpful empty state ("No patients yet — add your first patient") rather than a blank box.
- Stat card date vs day-view date — confirm the documented distinction (stat card uses real "today" via `Carbon::now()`, day-view badge follows whatever day the calendar is showing) is visually clear enough that a therapist navigating the calendar away from today doesn't panic thinking the dashboard "broke."
- Pending tasks/follow-ups section — confirm it's either fully absent or clearly marked as coming soon, not a half-rendered empty widget that looks broken.
- Responsive layout at 375px — stat cards, quick-access buttons, and the schedule preview list all need to remain usable on a phone, since therapists may realistically check this between patients.
- Recent activity feed capped at 5 — confirm "View all" links actually land on the correctly filtered/sorted view (most recent first) rather than an unsorted full list.

## ⚡ Performance

- Confirm the three stat-card queries (today's count, remaining-week count, active-patient count) are fetched in parallel or batched, not sequential round-trips, especially since this is the very first page a therapist sees after login.
- 30-second TTL on appointment-related caches under rapid navigation — confirm a therapist bouncing between Dashboard and Appointments repeatedly doesn't trigger redundant uncached recomputation on every single page load.
- Confirm the "Today's Schedule" preview query (first 5 + View all) doesn't load the full day's appointment set into memory just to slice the first 5 — should be a `LIMIT`-based query, not a load-then-truncate.

## 🔀 Logic Flow

- Stat card date (`Carbon::now()`) vs day-view badge (currently displayed calendar date) — confirmed intentional divergence; verify a therapist who navigates the calendar to next week and back doesn't end up with a stat card that's stuck showing the wrong day due to a caching side effect.
- Two browser tabs creating appointments simultaneously — confirm both appointments are created and the stat card eventually reflects both (may lag up to 30s TTL, but must never silently drop one).
- Deactivating a patient from the Patients page and immediately returning to Dashboard — confirm the active-patient count reflects the change promptly (60s TTL) rather than looking stuck.
- Confirm the dashboard doesn't silently break if a therapist has appointments today but zero active patients (e.g. all guest/walk-in bookings with no linked patient record) — active-patient count and today's-appointment count are independent numbers and shouldn't imply each other.
