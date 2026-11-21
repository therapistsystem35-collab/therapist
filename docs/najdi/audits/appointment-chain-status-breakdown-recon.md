# Appointment chain status breakdown: Phase 1 recon

Date: 2026-11-04. Branch `work/from-play` @ `70e94e0b9`. Read only: no code, data or env changed.

## 0. Things the brief assumes that are no longer true

| Brief says | Reality |
|---|---|
| Filament panel, Livewire component | No Filament or Livewire left. The page is a React SPA page backed by a JSON API controller. |
| Rule 5: scoped `<style>`, raw `@media` | Doesn't apply as written. SPA pages use shared React primitives (`Cluster`, `Badge`, `Button`), Tailwind and shadcn. No page in `resources/js/spa/pages/physio` has a `<style>` block. **Decision needed** (section 9). |
| "Filter by date" takes a range | It's a **single day** picker, filtered **client side**. |
| Soft deleted appointments | `appointment_schedules` has **no `deleted_at`**, and the model doesn't use `SoftDeletes`. Delete is a hard delete. |
| Badge colours: Scheduled/Upcoming blue | `Badge` has 4 tones only (`neutral`, `success`, `warning`, `danger`), with no blue. Today Scheduled = neutral (grey) and the "Upcoming" card badge = `success` (green, the same as Completed). |
| Interfaces mandatory | `AppointmentRepository` is concrete with no interface. Tests pin that it is concrete and auto-wired (`tests/Unit/Domains/Appointments/Interface/AppointmentInterfaceTest.php:24`, `AppointmentServiceProviderTest.php:10`). |
| Auto complete is a scheduled task | It is **not** in the scheduler. It's one delayed queue job per appointment (section 3). |

**Environment blocker:** `vendor/laravel/sanctum` is missing (composer.json:22 and composer.lock require it, `vendor/composer/installed.json` doesn't list it, and vendor was last installed 2026-10-31). Every `php artisan …` and every Pest test fails in the app container with `Class "Laravel\Sanctum\Sanctum" not found` at `config/sanctum.php:24`. Running `composer install` in the app container should fix it. I haven't run it because that changes vendor. The web app still returns 200 on `/up`, but the running queue and scheduler workers will fail on their next restart.

## 1. Appointment chain page

- **Route (SPA):** `resources/js/spa/router.tsx:142` → `/physio-dashboard/patients/appointments?patient_id=…`
- **Component:** `resources/js/spa/pages/physio/patients/AppointmentsChainPage.tsx`
- **API:** `GET /api/physio/patients/{patient}/appointments` (`routes/api.php:376`) → `PhysioAppointmentsChainController::show` (`app/Http/Controllers/Api/Physio/PhysioAppointmentsChainController.php:47`). `store` and `destroy` return the same payload (`:118`, `:132`).
- **Data:** `AppointmentRepository::listForPatient($therapistId, $patientId)` (`app/Domains/Appointments/Repositories/AppointmentRepository.php:140-154`). One query, scoped by `therapist_id` + `patient_id`, all rows, newest first. The controller maps the rows in PHP (`:151-193`).
- **"15 visits":** `data.appointments.length` on the client (`AppointmentsChainPage.tsx:261`). It's the full chain length and **ignores the date filter**, so with a day picked the header still shows the total.
- **Date filter:**
  - `filterDate` is local React state (`:166`), not in the URL.
  - Picking a day in the `MonthGrid` popover sets it (`:290`). The list is filtered client side with `appointment.date === filterDate` (`:222`).
  - The per-day dots come from `counts[date]`, which the controller builds while mapping (`Controller:149-154`).
  - The server never sees the filter.

## 2. Statuses

- **Enum:** `app/Domains/Appointments/Enums/AppointmentStatus.php`: `scheduled` (:11), `completed` (:12), `cancelled` (:13), `missed` (:18). The enum comment says legacy `noshow` rows were renamed to `missed` by migration `2026_05_28_000001`.
- **Cast:** `AppointmentSchedule::casts()` `'status' => AppointmentStatus::class` (`app/Domains/Appointments/Models/AppointmentSchedule.php:58`).
- **DB:** `status varchar(255) NOT NULL DEFAULT 'scheduled'`. No CHECK constraint (live `\d appointment_schedules`). Indexes: `idx_appt_therapist_status (therapist_id, status)` and `idx_appt_patient_id`.
- **Related:** `AppointmentStatusSource` (therapist/system/import/patient) is provenance only, not a status.
- **Does "missed" exist?** Yes, in the enum, in the data (Sarah Demo row 6 is `missed`), as an option in the main Appointments page filter (`resources/js/spa/pages/physio/AppointmentsPage.tsx:377`), as the "Missed this week" stat (`:301`) and in the chain legend (`AppointmentsChainPage.tsx:314`).
- **Where can a therapist set it today?** **Nowhere.** `AppointmentService::markNoShow()` (`app/Domains/Appointments/Services/AppointmentService.php:421`) has no caller in `app/`, `routes/` or `resources/js`. The same goes for `complete()` (:374), `cancel()` (:385) and `revertToScheduled()` (:443). The Livewire screens that called them are gone, and no API route replaces them. The chain detail modal only offers Delete (`AppointmentsChainPage.tsx:527`). The only status writers left are the auto close job, the edit-time resolver and patient cancel through the booking link (`cancelByPatient`, :406). Not fixing this here, as instructed.
- **Soft deletes:** there are none. Delete is `AppointmentService::delete` → a hard delete, and the row leaves the chain. Status history lives in `appointment_status_events`.

## 3. Auto complete: verdict **(b), a real gap**, but not in the condition

### How it works

- There's **no scheduled task.** `routes/console.php` has no appointment close entry, and `bootstrap/app.php` has no `withSchedule`.
- On create, edit, timezone rearm and revert-to-scheduled, `AppointmentService::scheduleAutoClose()` (`AppointmentService.php:634-644`, called at :129, :261, :463, :624) does three things:
  - mints a UUID;
  - dispatches `CloseAppointmentAtEndTimeJob` with `->delay(endAt)`;
  - writes the UUID to `close_job_id`.
- The job (`app/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJob.php`, `$tries = 1`) runs `CloseAppointmentAtEndTimeAction::execute()` (`app/Domains/Appointments/Actions/CloseAppointmentAtEndTimeAction.php:27-52`):
  - `find(id)`;
  - skip unless `status = scheduled` **and** `close_job_id = jobId`;
  - null `close_job_id`, then `updateStatus(Completed, System)`.
- **End time math is correct:** `AppointmentClock::endAt()` (`app/Domains/Appointments/Services/AppointmentClock.php:106-116`) is the local start in the practice zone plus `duration` minutes. For row 261: start 2026-10-12 22:01 Asia/Beirut, end 22:46 Beirut = **19:46 UTC**. Checked with SQL (`(date+time+duration) AT TIME ZONE timezone`). Therapist 4's practice zone is `Asia/Beirut`, the same as the row.

### Why it isn't (a)

The `scheduler` container is up (`php artisan schedule:work`), and so is the `queue` container (`docker/queue-workers.sh`, processing jobs now). Neither is involved anyway: auto close only needs the queue worker and Redis to keep the delayed job.

### Evidence for Sarah Demo, row 261 (read only)

- `status = scheduled`, `close_job_id = 85614b47-…`, `created_at` 2026-10-11 21:59:43. There's a single status event (`→ scheduled`, therapist).
- That UUID is **not** in Redis `theralink-database-queues:default:delayed` (8 entries, all future, including row 267's job). Nothing is pending in `queues:default`, and `failed_jobs` has no close job row.
- `close_job_id` was never nulled, so the action never ran against this row. **The job was lost**, not skipped.
- Row 262 (same slot, created a minute later) is stuck the same way.
- The worker does catch up when it comes back. Rows 263 and 264 (due Oct 30) were closed by `system` at 2026-10-31 09:28:01. Row 261's job would have run then too if it had still been in Redis.
- **Likely way it was lost:**
  - Redis runs with RDB snapshots only (`appendonly no`, `save 3600 1 300 100 60 10000`).
  - The log shows the stack went quiet on 2026-10-11 at 23:42. On 2026-10-12, Postgres was "starting up" at 20:52.
  - Rows 261 and 262 were created at 21:59 and 22:00. A hard stop before the next snapshot (WSL shutdown or docker kill) would drop those two pushes.
  - Prod looks the same. `docker-compose.prod.yml` redis has `--maxmemory 256mb --maxmemory-policy volatile-lru` and no AOF. Staging has no AOF either.

### Second class of stuck rows

Rows inserted outside `AppointmentService::create` (seeders and imports) never get a close job. Locally, 9 rows are `scheduled` with their end in the past:

| Rows | Detail |
|---|---|
| 9, 13, 10, 16 | Aug 4-6 |
| 261, 262 | Oct 12, job lost |
| 428, 435, 446 | Nov 1 |

7 of the 9 have `close_job_id IS NULL`, and their `created_at` sits exactly on 00:00 or 09:00, which points to seed data.

### The exact gap

Completion depends entirely on **one** delayed Redis job per row:

- with `tries = 1`;
- with no persistence guarantee;
- and with **no backstop sweep**.

Any lost or failed job, or any row written outside the service, stays `scheduled` forever. The condition (`status = scheduled`, `close_job_id` match), the time zone and the date/time math are all correct.

### Fix options for Phase 2 (future runs only), **you choose**

1. **Backstop sweep** (recommended). A scheduled command every N minutes reuses `CloseAppointmentAtEndTimeAction` logic for `status = scheduled AND end < now`, chunked, with N and the batch size in `config/appointments.php`.
   - ⚠ On its first run it **would complete the existing stuck rows** (local rows 9 … 446, and whatever is stuck in prod). That rewrites existing rows, which rule 3 forbids unless you approve it.
   - To keep the rule strictly, the sweep needs a cutoff (only rows whose end is after a configured `sweep_since` instant, set at deploy). Then old stuck rows stay as they are.
2. **Redis AOF** (`appendonly yes`) in the compose files. An infra-only change that cuts the loss but doesn't cover seeded or imported rows or failed jobs. Can be combined with 1.

## 4. Definition of "upcoming"

- **Today on the card:** `is_upcoming = $date > $today` (`Controller:171`).
  - It ignores status, so a **cancelled** future visit shows "Upcoming".
  - It ignores time, so later today shows "Today" (`:170`), not Upcoming.
  - `$today` is `now()` in the app zone (`config/app.php:80`, Asia/Beirut), not the therapist's practice zone.
  - `is_past` (`:172`) is sent but never read by the SPA (dead field).
- **Proposed rule:** `status = 'scheduled' AND start instant > now`, where start = `date + time` read in the therapist's **practice zone** (`IAppointmentClock::practiceZone`). In SQL: `(date + time) > :localNow` with `:localNow` = now converted to the practice zone in PHP. One zone per therapist, and the query is already scoped to one therapist, so this is index-friendly with no per-row zone call.
  - The card flag should use **the same rule** so the clickable count and the badges agree. That means a cancelled future visit no longer shows "Upcoming", and a visit later today shows both "Today" and "Upcoming". Both are behaviour changes, **please confirm**.
- **Scheduled but already past (the 3b rows):**
  - Not counted as upcoming (start ≤ now) and not counted as completed (status isn't completed). They are in the total only, so `completed + cancelled + missed + upcoming < total`.
  - For Sarah Demo today: 15 visits · 10 completed · 1 missed · 1 upcoming. Rows 9, 10 and 261 fall in no bucket.
  - Options:
    - (i) leave the gap, which is honest but doesn't add up;
    - (ii) a muted, non-status count such as "3 not closed". It isn't an "Unconfirmed" status, just a count. **Your call.**

## 5. Clickable counts / status filter

- **Today:** no status filter on the chain. The main Appointments page filters status server side through `getForMonth(... $status)`, so there's a precedent for the value set.
- **Smallest clean change** (recommended):
  1. **URL query string** holds both filters: `?patient_id=…&date=YYYY-MM-DD&status=completed|cancelled|missed|upcoming`. Move `filterDate` from `useState` into `useSearchParams`, so filters survive reload and back navigation and can be linked.
  2. **GET endpoint** takes optional `date` and returns a new `stats` block from the grouped repo query over that day (or the whole chain without it). The query key gains `date`.
  3. **List** keeps `listForPatient` unchanged, because the calendar dots need every row. It's filtered client side by `date` and `status` exactly as now. `upcoming` matches on the server provided `is_upcoming` flag (same rule as the SQL), so counts and list stay in step.
  4. Clicking the active count removes `status` from the URL. The date filter's Clear button only removes `date`.

## 6. Tests

| File | Covers |
|---|---|
| `tests/Feature/Api/PhysioAppointmentsChainTest.php` | 2 tests: guest/other therapist rejected (:15); list + book + delete (:27) |
| `tests/Unit/Domains/Appointments/Repositories/AppointmentRepositoryTest.php` | 52 tests, no `listForPatient` coverage |
| `tests/Unit/Domains/Appointments/Interface/AppointmentInterfaceTest.php` | pins repo method list and concrete class |
| `tests/Unit/Domains/Appointments/AppointmentServiceProviderTest.php` | auto-wiring, not singleton |
| `tests/Unit/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJobTest.php` | 16 tests on the close job |
| `tests/Feature/Domains/Appointments/AppointmentClockEngineTest.php`, `PracticeTimezoneChangeRearmTest.php` | clock and rearm |

No frontend (Vitest) test for `AppointmentsChainPage`.

**Pass/fail now:** can't be measured. `pest --filter=AppointmentsChain` → **2 failed, 0 assertions**, both from the Sanctum boot error above. No full baseline run, per your test-scope preference.

## 7. Phase 2 plan (after approval)

0. **Prerequisite (you):** `docker compose exec app composer install` so Pest boots.
1. **Repo:**
   - Narrow interface `Interface/Repositories/IAppointmentChainStatsRepository::statusCountsForPatient(int $therapistId, int $patientId, ?string $from, ?string $to, string $localNow): AppointmentChainStatsData`.
   - Implemented on `AppointmentRepository` and bound in `AppointmentsServiceProvider:19`. The existing concrete-class tests stay green.
   - One query: `SELECT status, count(*), count(*) FILTER (WHERE status='scheduled' AND (date+time) > :now) FROM … WHERE therapist_id=? AND patient_id=? [AND date BETWEEN] GROUP BY status`.
2. **DTO:** `DTO/AppointmentChainStatsData` (readonly: total, completed, cancelled, missed, upcoming).
3. **Action:** `Actions/GetPatientAppointmentChainStatsAction` resolves the practice-zone now through `IAppointmentClock` and calls the interface. This matches `GetTherapistAppointmentStatsAction`, without the cache.
4. **Controller:** accept `date` (validated `Y-m-d`). Add `stats` to the payload. Set `is_upcoming` from the same rule. Drop the dead `is_past`.
5. **UI:** a breakdown line in `PageHeader` meta ("15 visits · 9 completed · …"). Zero counts are hidden, singular/plural handled, each count is a toggle button with `aria-pressed`, tones come from the existing `statusTone`, and Upcoming gets a tone you pick. `date` and `status` live in the URL, and the line wraps with `Cluster`.
6. **Auto complete:** a separate, labelled change per your choice in 3.
7. **Tests:**
   - Repo: per status, zeros, date range, therapist scoping, upcoming future vs past scheduled. There are no soft deletes; I'll add a test that a deleted row drops out.
   - Feature: payload `stats`, `date` param, validation.
   - Vitest: header text, zero hidden, click filters, filter + date combined.
   - Full suite twice at the end.

## 8. Dead/duplicate code in the feature area

- `is_past` in the controller payload (`:172`) and the TS type (`:71`) is never read.
- The chain legend lists "Missed" as a status, but therapists can't set it. Leaving it as is.
- `AppointmentService::complete/cancel/markNoShow/revertToScheduled` have no callers. They're outside this feature, so I won't touch them. Noting it for a separate task.

## 9. Decisions I need from you

1. Auto complete fix: sweep with a cutoff, a sweep that also closes existing stuck rows (breaks rule 3), AOF only, or a combination.
2. Upcoming rule and the matching card badge change (section 4). Show a "not closed" count or leave the gap?
3. Upcoming tone: no blue `Badge` tone exists. Use `neutral`, or add an `info` tone to `Badge`?
4. Styling: follow SPA conventions (layout primitives and Tailwind classes, as every other SPA page does) instead of rule 5's scoped `<style>`?
5. Repo interface: a narrow `IAppointmentChainStatsRepository` (recommended), or a full `IAppointmentRepository` (touches every consumer and existing tests)?
