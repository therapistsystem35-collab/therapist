# Flow 7: online booking analytics — fields and definitions

Reviewed 16 Dec 2026 against current code. Existing physio Analytics is `AnalysisPage.tsx` backed by `PhysioAnalysisPresenter` / `AnalyticsService` / `AnalyticsRepository`; it has period/custom date range filters and appointment, session, case and patient analytics. Booking settings separately shows a current-month visitor summary (`BookingLinkStatsService`); it is not part of the Analytics page and lacks the requested complete outcome measures.

## Stored data

- `booking_link_visitors`: one unique row per therapist, practice-local month, and available visitor identity; `month`, `visitor_hash`, `fallback_hash`, `src`, `first_seen_at`, `last_seen_at`, `views`. It stores hashes, not names or raw IP/user-agent.
- `booking_requests`: `therapist_id`, `source`, `status`, `confirmed_directly`, `created_at`, `decided_at`, `date`, `start_time`, `patient_id`, `visitor_hash`, `expires_at`, `appointment_schedule_id`, `purged_at`.
- `appointment_schedules`: therapist scope, `source`, `status`, appointment `date` and `time`; online origin supports missed appointment counts.
- The existing identity is a 30-day `/book` cookie HMACed under `BOOKING_STATS_SALT`. With no cookie, fallback identity hashes IP + user agent + therapist + calendar month. Without the salt, visits and visitor linkage are unavailable. “One person” is therefore an approximate browser/device identity, not a verified human; shared devices may merge people and cleared cookies/devices may split one person.

## Proposed definitions and availability

| Field | Can count now? Source and definition | Period date, zone and formula / exclusions |
|---|---|---|
| Booking link visits (unique visitors) | Yes, from `booking_link_visitors` grouped by therapist and month. Count visitor rows, not `views`. | `first_seen_at` in selected range and therapist timezone. Each identity row once in its stored month. Requires `BOOKING_STATS_SALT`; missing salt means unavailable, never zero. |
| Requests; visitor share who sent one | Yes, `booking_requests` plus visitor hashes. Requests count public-link request rows regardless of final outcome; distinct converted visitors count once even if they sent multiple requests. Direct confirmed returning bookings are stored as accepted requests and carry `visitor_hash`; they count in the visitor share when the identity matches a visit. | Requests by `created_at`; visitor cohort by `first_seen_at`. Match within same therapist and selected period. Share = distinct visitors with ≥1 matching public-link request, including direct confirmations, ÷ unique visitors × 100. |
| New and returning bookings | Partial. `booking_requests.patient_type` has the new/returning classification, with `source=public_link`; direct confirmations use `confirmed_directly` and may not be represented as request rows. | Request `created_at`; therapist timezone. Count request rows classified new vs returning; direct-confirmed appointment rows are separately included in accepted totals when identifiable, not conversion. Exact retrospective patient classification stability must be confirmed. |
| Accepted, rejected, expired, cancelled | Partial. `booking_requests.status`, `created_at`, `decided_at`; direct booking marker `confirmed_directly`; cancellation also may be on appointment status. | Cohort by request `created_at`, therapist timezone. Accepted includes requests accepted by therapist and directly confirmed returning requests if stored. Rejected includes rejected; expired includes expired and pending whose `expires_at` elapsed; cancelled includes patient cancellations. Void excluded. Avoid double count when accepted appointment later cancelled: accepted remains a request outcome; cancellation is separately counted as cancellation. |
| Missed online appointments | Yes, `appointment_schedules.source=online_booking`, `status=missed`. | Appointment `date` in therapist timezone. Exclude cancelled and non-online appointments. |
| Busiest days and hours | Yes, same online-origin appointments; `date`, `time`. | Appointment date in therapist timezone. Count accepted/created online appointments by weekday and hour; exclude cancelled, retain missed/completed as realized demand. |
| Average time to accept new patient | Partial. `booking_requests.created_at`, `decided_at`, `patient_type=new`, `status=accepted`, non-direct. | Request cohort by `created_at`; therapist timezone. Average minutes between created and decided. Exclude direct confirmations, non-new patients, non-accepted/final rows, negative/absent decision times. Show “No data” if denominator is zero. |

All date ranges are inclusive calendar dates in the therapist's configured timezone, converted to half-open instants `[start of from, start of day after to)` for timestamps. Appointment `date` and `time` are practice-local wall-clock values and are bucketed directly; the implementation never converts appointment times between zones. DST affects request/visit timestamp boundaries; the appointment hour remains the entered local hour.

## Mockup direction (390 px and 1440 px)

- Keep the existing Analytics page header and period/date-range toolbar.
- Add an “Online booking” section after the stat cards. At 1440 px show a 4-column metric-card row for visits, requests/conversion, new/returning, and average acceptance time; then outcome counts and two charts (weekday and hour), followed by missed appointments.
- At 390 px stack metric cards, place outcome counts as a compact text list, then weekday/hour charts one at a time. Every chart includes a visible text summary/table for the same values. Layout inherits `dir=rtl` and uses existing Insight components; no new CSS file.
- Loading uses existing skeletons, empty period uses explicit “No online booking data in this period”, and query failure uses retry state. No trend unless both current and comparable prior periods have data.

Fields above are approved by the user's instruction to “go ahead … all tasks”; build should remain within these seven fields. Phase 5/6 work is in progress; definitions may be narrowed if source-of-truth ambiguity is discovered in tests.
