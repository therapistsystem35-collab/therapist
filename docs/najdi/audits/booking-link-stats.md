# Booking Link Stats: Count Real People, Not Page Loads

- Branch: `work/from-play`
- HEAD at start: `0674a3c0103f6afd65683a30e1e2888231e36667`
- Pre-existing change, not touched: `tests/Feature/Domains/Booking/BookingOtpDeliveryTest.php`

## 1. Recon (before any change)

### 1.1 Which request writes a visit

- The only writer is `BookingPublicController::landing()` at `app/Http/Controllers/PublicSite/BookingPublicController.php:114-118`. It increments when the user agent is not a bot (`BookingSource::isBot`) and the browser session has not been counted yet (`BookingFlowState::firstVisit()`, `app/Domains/Booking/Support/BookingFlowState.php:224-233`).
- Route: GET `book/{slug}` named `booking.public.landing`, in `routes/booking.php:49`. The step pages (`/type`, `/location`, `/time`, `/times`, `/details`, `/code`, `/review`, `/done`, `/screen`, lines 50-65) never write visits.
- There is no location variant route on this branch (`/book/{slug}/{location}` exists only as a plan in `online-booking-link-and-rules-recon.md:262`). The location step `/book/{slug}/location` does not count.
- HEAD is counted. Laravel adds HEAD to every GET route and `landing()` has no method check. A HEAD from a non-bot user agent also uses up the session's one visit, with source `direct`, because src capture is GET only (`BookingFlowResolver.php:59`).

### 1.2 Table and what a row stores

- `database/migrations/2026_10_05_000003_create_booking_link_visits_table.php:17-23` plus `2026_11_25_000001_add_src_to_booking_requests_and_visits.php:26-33`.
- Columns: `id`, `therapist_id` (FK users, cascade), `date` (practice date), `visits` (integer counter), `src` (varchar 16, default `direct`). Unique `(therapist_id, date, src)`. No timestamps.
- A row is a daily counter per therapist and source. It holds no IP, no hashed IP, no user agent, no visitor id and no per-visit timestamp (`BookingLinkVisitRepository.php:11-12`, upsert at 19-27).

### 1.3 Exclusions today

| Traffic | Counted today | Evidence |
|---|---|---|
| Owner therapist logged in | Yes | No auth check in the public controller or resolver |
| "Open page" button | Yes | `StatusCard.tsx:329-336` links to the bare URL; no `preview` parameter anywhere |
| HEAD | Yes | See 1.1 |
| Prefetch (`Purpose`, `Sec-Purpose`) | Yes | No header check anywhere in `app/` |
| Bots | No, for a regex | `BookingSource.php:34` `BOT_PATTERN`; an empty user agent is a bot |
| Repeat loads in one session | No | Session flag `visit_counted`; without a session cookie every load counts again |

### 1.4 How `BookingLinkStatsService::thisMonth` computes the tiles

`app/Domains/Booking/Services/BookingLinkStatsService.php:29-43`, shaped by `BookingPageStatusData::monthStats` (`app/Domains/Booking/Presentation/BookingPageStatusData.php:83-97`).

- Month: practice time zone (`AppointmentClock::nowFor`).
- Visits: the sum of `booking_link_visits.visits` from the month start to today, per src.
- Bookings: `BookingRequestRepository::countCreatedBetween` (`:84-93`) counts every `booking_requests` row created this month: all six statuses (pending, accepted, rejected, expired, cancelled_by_patient, void) and both sources (`public_link` and `patient_portal`).
- Conversion: `round(bookings / visits * 100)`, null with no visits. It can go above 100%, because bookings include rows that never had a visit.
- Source line: visits by src only. `bookings_by_src` is computed but never sent.
- The service has no interface and no binding.

### 1.5 Other readers of `booking_link_visits`

None outside the stats service and tests (`BookingVisitSourceTest`, `BookingExtrasTest`, `BookingSchemaTest`, `BookingEmailLocaleV18Test`). `BookingLinkVisitRepository::visitsBetween` has no callers. No admin panel, analytics or export reads the table. **No STOP condition.**

### 1.6 Dev DB numbers, therapist 4, November 2026 (read only)

```
booking_link_visits (therapist 4, from 2026-11-01)
date        src     visits
2026-11-16  direct  1
2026-11-18  direct  1
2026-11-20  direct  1
2026-11-21  direct  33
2026-11-23  direct  1
2026-11-26  direct  3
6 rows, 40 counted loads, all "direct"

booking_requests (therapist 4, created from 2026-11-01)
source          status    confirmed_directly  count
patient_portal  accepted  true                1
public_link     accepted  true                1
public_link     expired   false               1
```

- Rows per distinct hashed IP: **not available**. Visit rows hold no hash of any kind, so old visits cannot be split into people. The two `public_link` requests share one `ip_hash`, so one person made both.
- The 33 loads on 2026-11-21 are very likely the therapist's own testing and screenshots (owner and "Open page" loads were counted).

| Tile | Shown today | Under the new rules |
|---|---|---|
| Visits | 40 | Unknown for old rows (no visitor data). Counted fresh from deploy. |
| Bookings | 3 | 1 (the direct confirmed link booking). Small line: "1 declined" (the expired one). The portal booking is not from the link. |
| Conversion | 8% (3 / 40) | Dash, "Not enough visits yet" (fewer than 20 people) |
| Source line | Direct 40 | Built from first-visit src once new visits arrive |

## 2. Design decisions

### 2.1 Old rows (brief 2.2.7)

`booking_link_visits` rows are daily counters with no hashed value of any kind, so they cannot be read as distinct people. The simplest correct option is the second one in the brief: **this month's visit count comes only from the new table, from the deploy date on.** The old table is not read anymore and nothing writes to it. Writing to it would change today's existing row, which hard rule 3 forbids. The table, its rows and its schema stay exactly as they are.

### 2.2 New table `booking_link_visitors`

One row per therapist, month (first day, practice time zone) and person. Columns: `visitor_hash`, `fallback_hash`, `src` (first counted visit), `views` (raw counted loads, debug only, never shown), `first_seen_at`, `last_seen_at`. Two unique keys, `(therapist_id, month, visitor_hash)` and `(therapist_id, month, fallback_hash)`. The insert is `ON CONFLICT DO NOTHING` with no conflict target, so both keys apply and concurrent first visits count once.

Why two keys: on a load without the `tl_bv` cookie, the row is stored with the hash of the new cookie value and the IP plus user agent fallback hash. If the cookie then works, the next load matches `visitor_hash`. If cookies stay blocked, the next load gets a new cookie value but matches `fallback_hash`. Either way the person counts once. The fallback hash includes the therapist id (one link per therapist) and `YYYY-MM`, so it cannot be linked across months.

The `tl_bv` cookie is issued only when a load creates a new row. A cookieless load that matches an existing fallback row sets no cookie. Otherwise a browser that cleared its cookie jar would get a fresh cookie, and its next load would add a second row for the same person.

Known limit: two different people on the same IP with the exact same user agent, both without the cookie on their first load, count once. That is the cost of the cookieless fallback.

### 2.3 What counts as a visit

Only GET (not HEAD) of `GET /book/{slug}`. Not counted: prefetch (`Purpose`, `Sec-Purpose`, `X-Purpose` containing `prefetch`), `?preview=1` (the "Open page" button), the logged in owner, bots. The bot list lives in `config('booking.stats.bot_user_agents')`, plus a generic pattern. `WhatsApp/` and `Instagram` are matched only at the start of the user agent. Real people in Instagram's in-app browser send `Mozilla/5.0 ... Instagram 312.0...`, and they must count. A plain "contains Instagram" rule would drop every Instagram visitor.

### 2.4 Bookings tile

- Big number: `booking_requests` with `source = public_link` and `status = accepted`, created this month. This covers direct confirmed returning patients (`confirmed_directly`) and requests the therapist accepted. `accepted` is final in `BookingRequestStatus`, so a booking cancelled later stays `accepted` and still counts.
- Small line: `pending` as "waiting for you"; `rejected` plus `expired` as "declined". `void` (closed by the system) and `cancelled_by_patient` (a patient withdrawing a pending request) are in neither.
- Patient panel bookings (`source = patient_portal`) are **not counted** anywhere in these tiles. They do not come from the link.

### 2.5 Conversion

Unique visitors this month with at least one public link request (any status) whose `booking_requests.visitor_hash` matches their `visitor_hash` or `fallback_hash`, divided by unique visitors this month. The hash is stored on the request at submit time (new nullable column). The numerator is a subset of the denominator, so the result cannot pass 100% (it is also clamped). It is hidden below `config('booking.stats.min_visits_for_conversion')` (20).

### 2.6 Secret

`BOOKING_STATS_SALT` (env). If it is empty, the page still works: counting and the request hash are skipped and a warning is logged.

### 2.7 Tile colours (asked by Najdi during the pass)

`StatTile` got a fixed `tone` prop (`neutral` default, `info`, `success`, `primary`), built from existing kit tokens (`bg-<tone>/10`, `text-<tone>-soft-foreground`, `bg-primary-soft`). It has no className escape hatch and no color-mix class. Visits is info, Bookings success, Booked primary. Labels and hints stay muted for contrast.
