# Timezone flow audit: storage, display, reminders under a practice timezone flip

**Date:** 2026-09-25
**Branch:** `dev` @ `47ea45dd` (working tree has unrelated uncommitted settings/locations edits; not touched)
**Mode:** Phase 1, read-only. No code, schema, or test changes. This file is the only write.
**Scenario:** practice timezone flips `Asia/Beirut` → `Africa/Freetown` with future appointments already booked.

**How verified:** code read on `dev`, live local PostgreSQL `information_schema` (read-only query), pure Carbon/PHP checks inside the Docker `app` container (no DB writes), PHP tzdata for DST transitions.

**Corrections to the brief**

- `AppointmentService::update()` **does** audit date and time changes: `appointment.datetime.changed` with old/new `date` and `time` (`AppointmentService.php:207-222`). It never audits or changes the **timezone**, because the zone can't be changed after create (see F4).
- `reminder-flow-spec-gap-audit.md` is **not on `dev`**. It exists only on `main` and is marked there as *"Historical, superseded by `reminder-flow-final-verification.md`"*. `dev` deleted it in `fa13e9bb`, and deleted `AppointmentReminderNajdiSpecTest.php` in `a1bb4db1`. I read it via `git show main:…` (read-only). Section 5 compares against the window logic **as it exists on `dev`**, which follows the later final-verification behaviour (same-window suppression, cross-window re-arm), not the older "never resend" rule.
- The local DB already has a live case: 1 profile on `Africa/Freetown` and 2 appointments with an `Africa/Freetown` snapshot, alongside 75 `Asia/Beirut` rows.

---

## Headline

The code has **three independent sources of truth for "what time is this appointment"**, and the practice setting drives none of the engines:

| Concern | Zone actually used | Source |
|---|---|---|
| Labels (abbreviation, "Time zone" row, mismatch note, PDFs, chain) | Appointment **snapshot** (`appointment_schedules.timezone`) | `TherapistTimezone` |
| Reminders, auto-close, past/future status, "today", calendar event ISO | **`config('app.timezone')` = `Asia/Beirut`**, hardcoded | `config/app.php:94` |
| Calendar grid position, drag/resize write-back | **Browser** local zone | FullCalendar default `timeZone: 'local'` |

The practice zone (`therapist_profiles.timezone`) is read in only two places: the snapshot captured on **create**, and the mismatch note in the detail modal.

A flip therefore changes **no stored value and no engine behaviour**. It only adds a mismatch note. The shipped product intent is also the opposite of the target: the UI says existing appointments *"keep their original time zone"* and only new bookings use the new zone. And even that "freeze" intent holds only by accident, because the frozen zone happens to equal the hardcoded app zone. **Any appointment created after the flip (Freetown snapshot) is scheduled by the engines as if it were Beirut.** That is the most severe live defect (F1).

---

## 1. Storage model

### 1.1 Date/time columns (live PG types)

| Table.column | PG type | Meaning in practice | Classification |
|---|---|---|---|
| `appointment_schedules.date` | `date` NOT NULL | Calendar day of the appointment | **Ambiguous.** Naive local date. Labels treat it as snapshot-zone local; engines treat it as Beirut local |
| `appointment_schedules.time` | `time without time zone` NOT NULL | Start wall clock. Not cast by Eloquent (string `HH:MM:SS`) | **Ambiguous**, same split as `date` |
| `appointment_schedules.timezone` | `varchar` NOT NULL default `'Asia/Beirut'` | IANA zone captured at create | Snapshot label. Not read by any engine |
| `appointment_schedules.duration` | `smallint` NOT NULL default 45 | Minutes | Zone-free |
| `appointment_schedules.reminder_sent_at` | `timestamp(0) without time zone` | Send receipt, written with `now()` | Naive **Beirut** wall clock of a real instant. Consistent only while `app.timezone` never changes |
| `appointment_schedules.reminder_job_id` / `close_job_id` | `varchar` | Correlation tokens | The **computed send and close instants are not persisted anywhere**. They exist only as the queue delay |
| `appointment_schedules.created_at` / `updated_at` | `timestamp without time zone` | Housekeeping | Naive Beirut |
| `therapist_profiles.reminder_time` | `time without time zone` | Fixed-time batch clock | Naive. Interpreted in **Beirut** by every consumer |
| `therapist_profiles.timezone` | `varchar` NOT NULL default `'Asia/Beirut'` | Practice zone | IANA id |

Migrations quoted:

```php
// 2026_04_29_000033_create_appointment_schedules_table.php:20-22
$table->date('date');
$table->time('time');
$table->smallInteger('duration')->default(45);

// 2026_07_22_000001_add_reminder_state_to_appointment_schedules_table.php:14-15
$table->string('reminder_job_id')->nullable()->after('close_job_id');
$table->timestamp('reminder_sent_at')->nullable()->after('reminder_job_id');

// 2026_09_12_210002_add_timezone_to_appointment_schedules_table.php:15-24
$table->string('timezone')->nullable()->after('time');
DB::table('appointment_schedules')->whereNull('timezone')->orWhere('timezone', '')
    ->update(['timezone' => 'Asia/Beirut']);
DB::statement("ALTER TABLE appointment_schedules ALTER COLUMN timezone SET DEFAULT 'Asia/Beirut'");
DB::statement('ALTER TABLE appointment_schedules ALTER COLUMN timezone SET NOT NULL');

// 2026_09_12_210001_add_timezone_to_therapist_profiles_table.php:14-16
$table->string('timezone')->default('Asia/Beirut')->after('reminder_time');

// 2026_09_03_140000_add_reminder_timing_to_therapist_profiles_table.php:14-15
$table->string('reminder_mode')->default('relative')->after('reminder_display_name');
$table->time('reminder_time')->nullable()->after('reminder_mode');
```

There is no `timestamptz` column anywhere. There is no `deleted_at` on `appointment_schedules`: deletes are hard deletes (`AppointmentRepository.php:244-250`). There are no recurrence or series columns.

### 1.2 Where the timezone lives

| Location | Value | Who reads it | Authoritative for |
|---|---|---|---|
| `config/app.php:94` `'timezone' => 'Asia/Beirut'` (literal, not `env()`) | Beirut | All engines, via `config('app.timezone')`, bare `now()`, `Carbon::now()`, `Carbon::parse()` without a zone, and `today()` | Reminder instants, close-job delay, status on create/edit, `isPast()`, fixed-time batch clock, "today", calendar event ISO offset |
| `therapist_profiles.timezone` | Practice zone | `AppointmentService::captureTimezoneForTherapist()` on create (`:540-547`); `AppointmentDetailPayload` mismatch note (`:42-50`); Settings picker | The snapshot on **new** rows only |
| `appointment_schedules.timezone` | Snapshot | `TherapistTimezone::instantFor/formatTime/formatClock24/formatTimeRange/caption/abbreviationForAppointment` and `AppointmentDetailPayload` | Labels only |
| Browser zone | Laptop | FullCalendar (no `timeZone` option, `appointments-calendar.js:515-531`) | Grid placement, now-indicator, drag/resize write-back |
| `therapist_locations` | none | n/a | No per-location zone |
| `users` / `patients` | none | n/a | **No patient timezone exists.** The patient panel has no appointment surface |
| Login hidden `timezone` field | Browser IANA | `DeviceDetectionService` fingerprint only | Nothing scheduling-related |

**At read time there is no single authority.** Which zone "wins" depends on the surface, per the table in the headline.

### 1.3 Does an appointment store the zone it was created under?

**Yes.** `appointment_schedules.timezone` is captured from the practice profile on create (`AppointmentService.php:80`) and is **immutable afterwards**: `AppointmentRepository::update()` unsets it (`AppointmentRepository.php:212-217`), and a test enforces this (`AppointmentRepositoryTest.php:385`).

So a flip **is reversible** in principle: every row knows its original zone, and `date + time + timezone` fully determines the intended instant. But nothing uses that triple to compute the instant (F1), and nothing can rewrite it (F4).

---

## 2. Write paths

| # | Path | Entry | Layer | Input zone | Persists |
|---|---|---|---|---|---|
| 2.1 | Calendar slide-over **create** | `ManagesAppointmentBooking::saveAppointment()` → `CreateAppointmentAction` → `AppointmentService::create()` (`ManagesAppointmentBooking.php:659-673`) | Action → Service | AM/PM typed with **no zone shown** (`appointment-booking-modal.blade.php:147-148`). Default date `Carbon::now()` in Beirut (`:346`), default time 09:00 (`:348`) | `date`, `time` naive; `timezone` = practice zone |
| 2.2 | Calendar slide-over **edit** | same method, `isEditing` branch → `AppointmentService::update()` (`:618-646`) | Service (no Action; consistent with existing detail-modal pattern) | Prefilled from stored naive clock (`:414-415`), **no zone shown** | `date`, `time` naive; `timezone` **unchanged** (stripped) |
| 2.3 | Calendar **drag / resize** | JS `eventDrop`/`eventResize` → `formatDropDateTime()` (`appointments-calendar.js:603-667, 722-727`) → `Appointments::persistCalendarReschedule()` → `AppointmentService::update()` (`Appointments.php:457-501`) | Service | **Browser local wall clock** (`Date#getHours()`) | Browser clock stored as naive `time`; `timezone` unchanged |
| 2.4 | Patient profile **booking** (physio panel) | `ManagesPatientAppointmentBooking::saveBooking()` → `CreateAppointmentAction` (`ManagesPatientAppointmentBooking.php:193-207`) | Action → Service | No zone shown. Default date `now()` in Beirut (`:60`) | Same as 2.1 |
| 2.4b | **Patient panel** booking | none (`app/Filament/Patient` has no appointment code) | n/a | n/a | n/a |
| 2.5 | Factory | `AppointmentScheduleFactory.php:35` | Model | n/a | Hardcoded `'Asia/Beirut'` |
| 2.5 | Seeders | `DemoClinicalSeeder.php:392,592`; `DemoAnalyticsSeeder.php:238,264`; `AnalyticsTestSeeder.php:290`; `FullDemoDatasetSeeder.php:814,929` (`DB::table()->insert`) | **Bypass the Service layer** | n/a | Never set `timezone` (DB default Beirut, even for a non-Beirut therapist). No reminders or close jobs armed |
| 2.5 | Import / API | none. `routes/web.php` has `physio-api` / `admin-api` for exercises only | n/a | n/a | n/a |

Direct writes that bypass Action/Service: **seeders only** (F15). `CloseAppointmentAtEndTimeAction` and `AppointmentService::linkSession()` write via the model but are sanctioned single-purpose paths that don't touch date, time, or zone.

---

## 3. Read and display paths

| # | Surface | Clock value from | Zone label from | Same source? | Ref |
|---|---|---|---|---|---|
| 3.1 | Calendar **grid** (month/week/day) event position and cell text | `Carbon::parse(date.' '.time)` with **no zone**, so Beirut → ISO `+03:00`/`+02:00` → FullCalendar renders in the **browser** zone | `detail.timezoneAbbreviation` (**snapshot**) appended to `.fc-event-time` | **No** | `Appointments.php:316-317, 336-337`; `appointments-calendar.js:575-582` |
| 3.1 | Calendar cell **tooltip** | `timeLabel` = naive stored clock | snapshot abbreviation + friendly name | Yes (but disagrees with the cell text when browser ≠ Beirut) | `appointments-calendar.js:584-591` |
| 3.1 | Phone month/week **agenda** rows | FullCalendar `formatDate(event.start)`, browser zone | snapshot abbreviation | **No** | `appointments-calendar.js:146-149` |
| 3.1 | "Today" pin / Today button | `Carbon::now()` Beirut | n/a | n/a | `Appointments.php:86, 579` |
| 3.2 | **Details modal** header and "Time zone" row | Naive stored clock (`formatTime`) | Snapshot abbreviation; friendly name; mismatch note vs practice zone | Yes (row-internal) | `AppointmentDetailPayload.php:35-69`; `appointment-detail-modal.blade.php:24, 86-93` |
| 3.3 | **Create/edit form** | Edit: naive stored clock. Create: 09:00 on Beirut "today" | **None** | n/a | `ManagesAppointmentBooking.php:346-348, 414-415`; view `:147-148` |
| 3.3 | Save toast | n/a | `TherapistTimezone::caption()` of the new row (practice zone) | Yes | `ManagesAppointmentBooking.php:678-680`; `ManagesPatientAppointmentBooking.php:211-213` |
| 3.4 | Patient appointment **chain** list/cards | `formatTime` (naive + snapshot abbreviation); past/today/upcoming vs `now()` Beirut | snapshot | Yes | `appointments-chain.blade.php:4, 504-508` |
| 3.4 | Calendar range and day queries, filters | Filter on naive `date` only | n/a | n/a | `AppointmentRepository.php:66-124` |
| 3.4 | Patient list "Next visit" | `CONCAT(date,' ',time)` filtered against Beirut `now()` | none | n/a | `PhysioPatientListRepository.php:142-153` |
| 3.4 | Stat cards, dashboard, daily briefing | Counts by naive `date` vs Beirut today/week; "next today" compares naive `time` to Beirut clock; briefing rows use `formatClock24` | snapshot (briefing rows) | Mixed | `GetTherapistAppointmentStatsAction.php:37-66`; `Dashboard.php:110-212`; `GetDailyBriefingAction.php:49, 157` |
| 3.5 | **WhatsApp** variables | `'2'` = `date->format('M j, Y')`, `'3'` = naive `time` as `g:i A` | **None** | n/a | `AppointmentReminderService.php:797-802, 819-828` |
| 3.5 | `reminder.sent` audit `appointment_start` | `startAt()` = naive parsed in **Beirut** | ISO offset `+03:00` | Wrong for non-Beirut rows | `AppointmentReminderService.php:507, 729-735` |
| 3.6 | Email | **None exist** for appointments (no Mailable or Notification references appointments) | n/a | n/a | n/a |
| 3.7 | PDF day/week/month | `formatTimeRange` / `formatTime` (naive + snapshot abbreviation) | snapshot | Yes | `day-print.blade.php:62`; `week-print.blade.php:58`; `month-print.blade.php:52` |
| 3.7 | PDF footer "Generated …" | `now()` Beirut, **no label** | none | n/a | `day-print.blade.php:82` etc. |
| 3.7 | Export controller date fallback | `now()` Beirut | n/a | n/a | `PhysioExportController.php:118-141` |
| 3.7 | Analytics "peak hours" | `EXTRACT(HOUR FROM time)` naive | none | n/a | `AnalyticsRepository.php:416` |
| 3.7 | ICS | **None exist** | n/a | n/a | n/a |
| 3.8 | Admin panel | **No appointment views** in `app/Filament/Admin` | n/a | n/a | n/a |

### Form vs details modal (your suspicion)

**Partly confirmed.** They show the **same value** (the naive stored clock), but the **zone differs**:

- The **modal** says `9:00 AM EEST · Time zone: Beirut Time · "Booked in Beirut Time — your practice is now set to Freetown."` The label comes from the same row as the value (snapshot), so the modal is internally consistent.
- The **form** says `9:00 AM` with **no zone**. After a flip a practitioner naturally reads it as Freetown. Saving keeps the Beirut snapshot, because `update()` strips `timezone`. So the form accepts a Freetown intention and stores it as Beirut.
- Create and edit use **different implicit zones**: create stamps the practice zone, edit keeps the snapshot.

The surface that truly disagrees with everything else is the **calendar grid**. Its **value** comes from the browser zone and its **label** from the snapshot. In a Freetown browser a 09:00 Beirut appointment renders as **"6 AM EEST"**: the number is GMT, the label is EEST. The tooltip on the same event says "9:00 AM EEST".

---

## 4. The flip, on paper

Setup: profile `Asia/Beirut`, relative reminders. Row A: `2026-10-10 09:00`, snapshot `Asia/Beirut`. Reminder armed for `2026-10-09 06:00 UTC`, close job for `2026-10-10 06:45 UTC`.
Flip: Settings → `saveTimezone('Africa/Freetown')` → `UpdateTherapistTimezoneAction` updates `therapist_profiles.timezone` and logs `therapist.timezone_updated`. **Nothing else runs** (`UpdateTherapistTimezoneAction.php:37-55`).

**4.1 Stored or rendered?** Stored: **neither changes** (A keeps `date`, `time`, `timezone`, and both job tokens). Rendered: modal, chain, PDFs, form, and WhatsApp are **unchanged**; the modal adds the mismatch note. The calendar grid changes only if the **browser** zone changes (a relocated laptop): then A renders at 6 AM with an "EEST" suffix (7 AM after 25 Oct), and anything before 09:00 EEST falls under `slotMinTime: '06:00:00'` and is hidden in day/week.

**4.2 Wall clock or instant?**
- **Current code:** for pre-flip rows, **both** are preserved: 9:00 Beirut, same instant. That's only because snapshot = app zone.
- **For rows created after the flip** (snapshot Freetown), the labels say "9:00 AM GMT", but the engines compute **09:00 Beirut = 06:00 GMT**. The instant is 3 h early (2 h early after 25 Oct), so the row auto-completes before the patient arrives (F1).
- **What the code intends:** freeze. Existing rows keep their original zone and instant, and new bookings use the new zone. The intent is stated in `ManagesPhysioSettingsProfile.php:205` and `settings-save-confirm-modal.blade.php:25-27`, and pinned by `UpdateTherapistTimezoneActionTest.php:16` ("leaves appointments untouched").

**4.3 Must the practitioner re-edit or recreate?**
- **Re-edit: No, it can't help.** Editing can change the naive clock but never the zone (stripped at `AppointmentRepository.php:216`), so the row stays Beirut forever.
- **Delete and recreate: Yes.** It's the only way to get a row onto Freetown, one row at a time. And that recreated row is then mis-scheduled by the engines (F1).

**4.4 Against the target** ("future appointments re-anchor to the new zone automatically, in one operation, with a preview"):

| Target | Current |
|---|---|
| Re-anchor future appointments | Explicitly not done; snapshot immutable |
| One operation | No operation exists |
| Preview with count | Count only: `upcomingScheduledCount` hint, and the copy says they *won't* move |
| Before/after sample | None |
| Re-arm reminders | Not triggered. No event from the timezone action, unlike reminder timing (`AppServiceProvider.php:282`) |
| Re-arm close jobs | Not triggered |
| Per-appointment audit trail | None |

---

## 5. Reminders under a flip

**5.1 Already-armed jobs.** The job payload is `(appointmentId, jobId)`, and its **delay is an absolute instant** fixed at arm time (`AppointmentReminderService.php:692-707`). The flip doesn't touch `reminder_job_id`, so the job fires at the original instant. `send()` reloads the row (`:269-317`) and sends `"Oct 10, 2026" / "9:00 AM"`. Nothing re-derives the send time at execution. Under a real re-anchor the token mechanism already supports supersession: mint a new `reminder_job_id` and the old job exits at `:280`.

**5.2 Modes after a flip.**
- **Relative:** existing jobs are unaffected. Jobs armed later for Freetown-snapshot rows use a Beirut `startAt()` (`:729-735`) and fire 3 h early (2 h early after 25 Oct), as the resolver forces Beirut again (`AppointmentReminderSendInstantResolver.php:26-28`).
- **Fixed time:** `QueueFixedTimeAppointmentRemindersAction` matches `reminder_time` against **Beirut** `H:i` (`:65-72`). A Freetown practice set to 08:00 therefore gets its batch at 08:00 Beirut = **05:00 Freetown** (06:00 in winter) (F6).
  - `findUnsentScheduledForFixedTimeBatch()` selects `(date + "time")` in `(Beirut now, +24h]` (`AppointmentReminderRepository.php:102-122`): a Beirut clock window laid over Freetown wall clocks, off by 2–3 h.
  - `armFixedTime()` uses Beirut "today" and a Beirut cutoff (`AppointmentReminderService.php:613-651`).
  - After a flip these queries select **exactly the same rows as before**, because none of them reads the practice zone. That's right for Beirut-snapshot rows and wrong for Freetown rows.

**5.3 Does the window logic treat a flip as a reschedule?** **No, and in its current form it can't.**
- It's invoked only from `update()` when the naive `date time` key changes (`AppointmentService.php:242-252`).
- `resetAndReconcileAfterStartChange()` returns immediately when the naive strings are equal (`AppointmentReminderService.php:152-154`), then parses both in the app zone (`:156-158`).
- `AppointmentReminderWindow::sameWindow()` takes a single zone (`:65-100`).
- A flip leaves the strings equal and changes only the zone, so the logic is blind to it.

It should treat a flip as a start change, **compared by instant** (old start in the old zone vs new start in the new zone), not by naive string:
- **Unsent:** always re-arm at the new instant. This covers your rule that a flip changing the instant must re-arm.
- **Sent:** your rule says a flip changing only the rendered time must not resend. Under wall-clock re-anchor (recommended, D1) the patient-facing text (`date`, `9:00 AM`) is **unchanged**, so no resend is needed. Under instant-preserving re-anchor the text changes (9:00 → 6:00) while the instant doesn't, which again means no resend by your rule. Either way, **no automatic resend for already-sent reminders on a flip**. Recommend an explicit `reminder.resend_suppressed_timezone_change` audit.

**5.4 Do already-sent reminders now show a wrong time?** Under current code, no. The message said `Oct 10, 2026 · 9:00 AM` with no zone, and the row still says 9:00 on Oct 10. The only drift is implicit: the text carries no zone, so a patient who has also relocated may read it as local. Under wall-clock re-anchor the text stays true. Under instant-preserving re-anchor it would become stale.

---

## 6. Edge cases

| # | Case | Current behaviour | Risk |
|---|---|---|---|
| 6.1 | **DST.** Beirut EEST(+3) → EET(+2) at 00:00 on 2026-10-25; the repeated hour is 23:00–23:59 on 2026-10-24. The spring gap is 00:00–00:59 on 2027-03-28. Freetown is GMT year-round (verified via tzdata) | Engines use Beirut regardless. The Beirut→Freetown delta is **3 h before 25 Oct, 2 h after**, so a uniform "+3h" shift would be wrong for half the rows. Carbon silently normalises a gap time forward (00:30 → 01:30 EEST) while `formatTime` still prints "12:30 AM" (F14) | Preview and re-anchor must compute per row. The reverse flip (Freetown→Beirut) can land a wall clock in the Beirut gap |
| 6.2 | Converted appointment changes calendar day | No conversion happens, so `date` never changes. But in a non-Beirut **browser**, grid events for 00:00–02:59 Beirut render on the previous day, and events before 06:00 local are hidden by `slotMinTime` (F2) | Wall-clock re-anchor keeps `date`. Instant-preserving re-anchor would rewrite `date` for late-night rows, moving them out of the rendered week or month |
| 6.3 | Overlap / double booking | **No check exists anywhere.** `bookingConflictWarn` is declared and reset but never set (`ManagesPatientAppointmentBooking.php:53,57,71`); `AppointmentScheduleModelTest.php:271` asserts same-slot bookings are allowed | A uniform wall-clock re-anchor preserves relative order, so no new overlaps among re-anchored rows. Nothing is re-checked (F13) |
| 6.4 | Working hours / availability / opening hours | **No such model exists.** Only the display bounds `slotMinTime 06:00` / `slotMaxTime 24:00` (`appointments-calendar.js:529-530`) | Instant-preserving re-anchor can push rows before 06:00 (invisible in the day/week grid). Wall-clock re-anchor can't |
| 6.5 | Appointment in progress or starting within minutes at flip time | Flip does nothing, so nothing changes | Re-anchor Beirut→Freetown moves instants **later** by 2–3 h: an in-progress or already auto-completed row could "reopen" if selected. The reverse direction moves instants **earlier**, so a row starting in 2 h could become past and auto-complete. Selection must use the **old** start instant > now, exclude in-progress rows, and flag rows whose new instant ≤ now |
| 6.6 | Cancelled / missed / completed / soft deleted | Not touched by the flip. No soft delete exists (hard delete, `AppointmentRepository.php:244-250`) | Touch only **Scheduled** future rows, plus future **Cancelled** rows because `revertToScheduled()` (`AppointmentService.php:381-404`) can bring them back. Never Completed, Missed, past, or in progress |
| 6.7 | Past appointments / history | Not touched. But history instants are computed in Beirut regardless of snapshot, so `reminder.sent.appointment_start` for a Freetown row records the wrong instant (`AppointmentReminderService.php:507`). `reminder_sent_at` and `created_at` are naive Beirut, consistent while the app zone is fixed | Re-anchor must exclude past rows. Analytics "peak hours" uses the naive wall clock per row (`AnalyticsRepository.php:416`), which is acceptable as local-clock semantics |
| 6.8 | Recurring / series | **None exist** (no columns, no code) | n/a |
| 6.9 | Invalid, deprecated, empty identifier | Profile: empty → `DEFAULT`; writes validated by `Rule::in(identifiers())` and `isSupported()` (`ManagesPhysioSettingsProfile.php:352-356`, `UpdateTherapistTimezoneAction.php:23`). Appointment row: **no validation beyond create capture**. A bad value makes `instantFor()` throw `Carbon\Exceptions\InvalidTimeZoneException` (verified in container), because it runs **before** the try/catch in `abbreviation()` (`TherapistTimezone.php:204-215, 253-260` vs `:98-109`). One bad row breaks the calendar feed for its range, the chain, PDFs, and the briefing (F10). Deprecated aliases (`US/Eastern`) parse fine in Carbon but aren't in the picker list, so a profile holding one can't be re-saved | Seeders, tinker, or SQL can write any string (`varchar`, no CHECK) |
| 6.10 | Two panels open; flip while a reminder job runs | Tab B keeps stale payloads; drag in B persists the browser clock (F3). Create in B re-reads the profile at save, so it gets the new zone. No optimistic locking on appointment rows. Flip during `send()`: no interaction today (flip doesn't rearm). With a rearm, `invalidate()` clears the **claim token** mid-send, `markSentIfCurrent` fails, the job retries, and `tryRecoverPersistAfterSuccessfulDelivery` marks sent against the **new** job id (`AppointmentReminderService.php:398-440`). Net single send, but only via a recovery path and with a `mark_failed_after_delivery` audit (F12, plausible, not reproduced) | Same exposure already exists for reminder-timing changes (`RearmTherapistUpcomingRemindersAction.php:28-37`) |
| 6.11 | Is the flip audited? | **Yes, at profile level:** `therapist.timezone_updated` with old/new zone and actor (`UpdateTherapistTimezoneAction.php:47-53`, test `SettingsPageTest.php:331`). `update()` audits date/time (`appointment.datetime.changed`) but never zone | The flip is traceable. A re-anchor today would leave **no per-appointment trace** (F16) |

---

## 7. Tests

**Existing coverage touching timezone**

| File | What it covers |
|---|---|
| `tests/Feature/Database/AddTimezoneColumnsTest.php` (3) | Column defaults and backfill |
| `tests/Unit/Domains/Appointments/Support/TherapistTimezoneTest.php` (7) | Profile fallback, labels, DST abbreviation at instant, picker catalog |
| `tests/Unit/Domains/Therapists/Actions/UpdateTherapistTimezoneActionTest.php` (4) | **Pins the freeze intent** ("leaves appointments untouched"), no-op audit, invalid rejected |
| `tests/Unit/Filament/Physio/AppointmentDetailPayloadTimezoneTest.php` (2) | Snapshot abbreviation on `timeLabel`; Beirut→Freetown mismatch note |
| `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php:163-173, 355` | Create captures practice zone; reschedule preserves snapshot |
| `tests/Unit/Domains/Appointments/Repositories/AppointmentRepositoryTest.php:385` | `update()` strips `timezone` |
| `tests/Feature/Filament/Physio/SettingsPageTest.php:331` | Save writes profile only; appointment keeps Beirut; audit row |
| `AppointmentReminderTest.php:40`, `SendFixedTimeAppointmentRemindersCommandTest.php:17`, `AppointmentBookingModalTest.php:363` | Pin `app.timezone = Asia/Beirut` |
| `AppointmentReminderWindowTest.php`, `AppointmentReminderSendInstantResolverTest.php`, `AppointmentScheduleModelTest.php:201-250` | Zone math with Beirut only |

**Gaps**

1. No engine test uses a **non-Beirut snapshot**: reminder instant, close delay, status on create, `isPast()`. Every reminder test runs with snapshot = app zone, which is exactly the case that hides F1.
2. No calendar feed test for the ISO offset or the value/label pairing with a non-Beirut row. No browser test for drag/resize outside Beirut (F2, F3).
3. No fixed-time batch test for a non-Beirut practice (F6).
4. No flip → re-anchor / re-arm tests (reminders, close jobs, sent suppression).
5. No DST gap/overlap tests (spring gap, autumn repeat), and nothing for the 3 h vs 2 h delta across 25 Oct.
6. No test that an invalid stored zone degrades gracefully (F10).
7. No form label test (F7); no WhatsApp `'3'` / audit instant test for non-Beirut (F8).
8. No race test for rearm during an in-flight send (F12).
9. `tests/Browser` has no timezone coverage.

---

## Findings

Severity: **critical** = wrong data or wrong clinical state for real users now; **high** = wrong behaviour on the flip path or for any non-Beirut practice; **medium** = incorrect but contained; **low** = cosmetic, dev-only, or edge.

### F1 · critical · Engines ignore the appointment's zone; everything runs in hardcoded Beirut

- **Refs:** `AppointmentSchedule.php:98-114` (`endTime`/`isPast`, no zone); `AppointmentReminderService.php:105, 156-158, 227-229, 641-644, 729-735`; `AppointmentReminderSendInstantResolver.php:26-28`; `AppointmentReminderRepository.php:83, 106-108`; `QueueFixedTimeAppointmentRemindersAction.php:65`; `config/app.php:94`
- **Current:** a Freetown-snapshot 09:00 appointment is treated as 09:00 Beirut (06:00 GMT). The close job completes it at 06:45 GMT, **before the patient arrives**. The reminder fires 3 h early. Booking "today 08:00" at 06:00 Freetown is **created as Completed with no reminder**, because `endTime()` is already past in Beirut (`AppointmentService.php:88-95`). `canRevertToScheduled` and `revertToScheduled()` (`AppointmentService.php:387`) are wrong the same way.
- **Expected:** every instant is `date + time` interpreted in the row's own zone.
- **Fix:** add one `AppointmentClock` service (`startAt`/`endAt`/`nowFor`/`todayFor`) and route every engine call site through it.

### F2 · critical · Calendar grid value and label come from different zones

- **Refs:** `Appointments.php:316-317, 336-337`; `appointments-calendar.js:515-531` (no `timeZone`, `slotMinTime 06:00`), `:575-591`, `:146-149`
- **Current:** positions are the Beirut instant rendered in the **browser** zone, suffixed with the **snapshot** abbreviation. In a Freetown browser: "6 AM EEST" for a 09:00 Beirut row, and a Freetown-snapshot 09:00 row sits in the 6 AM slot as "6 AM GMT". Rows before 09:00 EEST (08:00 EET) are hidden in day/week. Correct only when the browser is in Beirut.
- **Expected:** the grid shows each row's wall clock in its zone, with the label from the same instant.
- **Fix:** server emits offset-less wall-clock ISO from `AppointmentClock`. FullCalendar gets `timeZone: 'UTC'` (UTC-coercion; no luxon plugin is installed) plus a server-provided practice-zone `now`.

### F3 · critical · Drag/resize persists the browser-local clock

- **Refs:** `appointments-calendar.js:603-667, 698-727` (`getHours()`); `Appointments.php:457-501`
- **Current:** from a non-Beirut laptop any drag or resize shifts the stored time by the browser↔Beirut offset. For example, resizing a 09:00 Beirut row from Freetown stores `06:00`. This is silent data corruption, flagged in `therapist-timezone-flow-recon.md` #35 on 2026-09-12 and still unfixed.
- **Expected:** the stored value is the wall clock in the row's zone.
- **Fix:** with F2's UTC-coercion, read `getUTCHours()`/`getUTCMinutes()`/`getUTC*` date parts in `formatDropDateTime` and `resolveEventStartAfterChange`.

### F4 · high · No re-anchor operation; the snapshot is immutable

- **Refs:** `UpdateTherapistTimezoneAction.php:37-55`; `AppointmentRepository.php:212-217`; `ManagesPhysioSettingsProfile.php:205`; `settings-save-confirm-modal.blade.php:19-29`
- **Current:** the flip is profile-only. Moving an appointment to Freetown requires delete + recreate per row. The UI copy promises the opposite of the target.
- **Expected:** one operation re-anchors eligible future rows, after a preview.
- **Fix:** `PreviewPracticeTimezoneChangeAction` (count + before/after sample) and `ChangePracticeTimezoneAction` (single transaction: profile + eligible rows' `timezone` via a dedicated repository method + re-arm + audit). Settings confirm modal renders the preview.

### F5 · high · Flip triggers no reminder or close-job re-arm

- **Refs:** `UpdateTherapistTimezoneAction.php` (no event) vs `UpdateTherapistReminderTimingAction.php:74` → `AppServiceProvider.php:282` → `RearmTherapistUpcomingRemindersAction.php:18-39`; close job armed only in `AppointmentService.php:566-576`
- **Current:** queued delays keep pre-flip instants. Close jobs are never re-armed by any settings change.
- **Expected:** re-anchor re-arms unsent reminders and close jobs for affected rows.
- **Fix:** the re-anchor action calls the reminder service per row (compared by instant, see F11) and a `rescheduleAutoClose()` exposed on `AppointmentService`.

### F6 · high · Fixed-time batch runs on the Beirut clock for every practice

- **Refs:** `QueueFixedTimeAppointmentRemindersAction.php:65-72, 131-142`; `AppointmentReminderRepository.php:102-122`; `AppointmentReminderService.php:613-651`
- **Current:** a Freetown practice's 08:00 batch sends at 05:00 local (06:00 in winter). The rolling window is a Beirut-clock window over naive wall clocks. This is live today for any non-Beirut practice, independent of a flip.
- **Expected:** the batch fires at `reminder_time` in the practice zone, and the window covers instants.
- **Fix:** each minute, compute the current `H:i` per distinct practice zone and match `(timezone, reminder_time)`. Select window rows by instant per zone (`(date + time) AT TIME ZONE timezone`).

### F7 · high · Form shows no zone; create and edit use different implicit zones

- **Refs:** `appointment-booking-modal.blade.php:147-148`; `ManagesAppointmentBooking.php:346, 414-415, 631-646`; `AppointmentService.php:80`; `AppointmentRepository.php:216`
- **Current:** the modal says "9:00 AM EEST · Beirut Time" while the form says "9:00". Create stamps the practice zone; edit silently keeps the snapshot, so after a flip a Freetown intention is saved as Beirut.
- **Expected:** the form labels the zone the value will be saved in, from the same source as the modal.
- **Fix:** expose `AppointmentClock::zoneLabelFor(appt|null)` to the booking view: the snapshot on edit, the practice zone on create.

### F8 · medium · WhatsApp time carries no zone; send audit records a Beirut instant

- **Refs:** `AppointmentReminderService.php:797-802, 819-828, 507`
- **Current:** `'3' = "9:00 AM"` with no zone. `appointment_start` is `09:00+03:00` for a Freetown row.
- **Expected:** variables and the audit come from the resolver; a zone suffix is a product call.
- **Fix:** build `'2'`/`'3'` and `appointment_start` via `AppointmentClock`. Defer the abbreviation, because changing the variable shape needs Twilio template re-approval.

### F9 · medium · "Now" and "today" are Beirut on every therapist surface

- **Refs:** `GetTherapistAppointmentStatsAction.php:37-66`; `Dashboard.php:110-212`; `GetDailyBriefingAction.php:49`; `Appointments.php:86, 579`; `ManagesAppointmentBooking.php:346`; `ManagesPatientAppointmentBooking.php:60`; `appointments-chain.blade.php:4`; `PhysioPatientListRepository.php:147-151`; `TherapistLocationRepository.php:71`; `AppointmentRepository.php:353-354`; `PhysioExportController.php:118-141`; `DailyBriefingSeenStore.php:53-60`
- **Current:** for a Freetown practice, "today" rolls over at 21:00/22:00 local. "Next appointment today" hides rows in the next 2–3 h.
- **Expected:** "now" is in the practice zone.
- **Fix:** replace with `AppointmentClock::nowFor(therapistId)` / `todayFor()`.

### F10 · medium · An invalid stored zone crashes every display surface

- **Refs:** `TherapistTimezone.php:204-215` (throws), `:253-260` (calls it before `:98-109` catch)
- **Current:** `InvalidTimeZoneException` breaks the calendar range, chain, PDFs, and briefing. Rows are writable with any string via seeders or SQL.
- **Expected:** fall back to the practice zone (then default) and report once.
- **Fix:** zone validation with fallback + `report()` inside `AppointmentClock::zoneFor()`; `instantFor()` delegates to it.

### F11 · medium · Reschedule and window logic is zone-blind

- **Refs:** `AppointmentReminderService.php:140-203` (early return `:152`, app-zone parse `:156-158`); `AppointmentReminderWindow.php:65-100`
- **Current:** the logic can't represent "same wall clock, new zone" or "same instant, new wall clock".
- **Expected:** it compares old and new **instants**, each in its own zone. On a flip it never auto-resends a sent reminder, and always re-arms an unsent one.
- **Fix:** change the signature to take `CarbonImmutable $originalStart, CarbonImmutable $newStart` (zoned); add a `timezone_change` trigger with an explicit suppression audit.

### F12 · medium · Rearm can clear a live claim token mid-send

- **Refs:** `RearmTherapistUpcomingRemindersAction.php:28-37`; `AppointmentReminderService.php:320-347, 398-440`; `AppointmentReminderRepository.php:59-68`
- **Current:** there's no marker distinguishing a claim token from a job id. A rearm during `send()` forces the mark-failed/recover path. The outcome is probably a single send, but unverified.
- **Expected:** re-anchor/rearm skips rows with an in-flight claim.
- **Fix:** prefix claim tokens (`claim:`), skip them in rearm and re-anchor, and add a race test.

### F13 · low · No overlap, double-booking, or working-hours checks exist

- **Refs:** `ManagesPatientAppointmentBooking.php:53, 57, 71` (dead flag); `appointments-calendar.js:529-530`
- **Current:** nothing to re-run after a flip.
- **Expected (for this scope):** the preview warns when a row would land before 06:00, on a different date, or in the past.
- **Fix:** preview warnings only; defer real conflict checks.

### F14 · low · DST gap and repeated hour are handled implicitly

- **Refs:** `TherapistTimezone.php:204-231`; Carbon parse
- **Current:** Beirut 2027-03-28 00:30 silently becomes 01:30 EEST in the engines while the label shows "12:30 AM". On the repeated 2026-10-24 23:xx hour Carbon picks `+02:00` (verified).
- **Expected:** the resolver detects non-existent or repeated local times; the preview flags them.
- **Fix:** `AppointmentClock::isNonexistentLocal()` / `isAmbiguousLocal()` checks, used by the preview.

### F15 · low · Seeders bypass the Service layer and never set `timezone`

- **Refs:** `DemoClinicalSeeder.php:392, 592`; `DemoAnalyticsSeeder.php:238, 264`; `AnalyticsTestSeeder.php:290`; `FullDemoDatasetSeeder.php:814, 929`; `AppointmentScheduleFactory.php:35`
- **Current:** demo rows for a non-Beirut therapist get Beirut. No jobs are armed.
- **Expected:** demo rows carry the therapist's zone.
- **Fix:** set `timezone` from the therapist profile in seeders. Direct writes stay acceptable for demo data.

### F16 · medium · No per-appointment trace for a zone change

- **Refs:** `UpdateTherapistTimezoneAction.php:47-53`; `AppointmentService.php:207-222`
- **Current:** the profile-level audit exists. A re-anchor would leave no row-level trail. (The brief's premise that `update()` doesn't audit date/time is incorrect, see the top of this doc.)
- **Expected:** each re-anchored row is auditable (old/new zone, old/new instant), plus one batch summary.
- **Fix:** `appointment.timezone.reanchored` per row and `therapist.timezone_reanchor_applied` summary, both inside the re-anchor transaction.

---

## Proposed Phase 2 scope (ordered)

**Decisions I need before starting**

- **D1 · Re-anchor semantics.** Recommend **keep the wall clock**: `date` and `time` unchanged, `timezone` rewritten, instant moves +3 h (+2 h after 25 Oct). This matches "re-anchor to the newly selected timezone", keeps every sent WhatsApp text truthful, never moves rows across dates or before 06:00, and preserves relative order. The alternative (keep the instant, rewrite the wall clock) fits a patient base that stays in Beirut; it isn't recommended.
- **D2 · Sent reminders on re-anchor.** Recommend **no automatic resend** (audit-only), because the patient's text is unchanged under D1. Unsent reminders always re-arm.
- **D3 · Rows in scope.** Recommend: old start instant > now **and** not in progress, status **Scheduled** (re-arm reminder and close job) or **Cancelled** (zone rewrite only, so a later revert is consistent). Never Completed, Missed, or past.

**Scope, in order**

1. **`AppointmentClock` service** (`app/Domains/Appointments/Services/`): `zoneFor(appt)` with validation/fallback (F10), `practiceZone(therapistId)`, `startAt`/`endAt`, `nowFor`/`todayFor`, `labelFor`, DST gap/repeat detection. `TherapistTimezone` keeps labels and picker and delegates instant math. This is the single source for every path.
2. **Engines on the clock:** `AppointmentSchedule::endTime()/isPast()`, `AppointmentReminderService` (`startAt`, `arm`, `armFixedTime`, `queueForFixedTimeBatch`, reconcile), resolver, `AppointmentReminderRepository` queries, `AppointmentService::scheduleAutoClose()` / status resolver (F1).
3. **Fixed-time batch per practice zone** (F6).
4. **Window logic by instant** + `timezone_change` trigger + suppression audit (F11).
5. **Calendar:** wall-clock ISO + UTC-coercion + server `now`; drag/resize via `getUTC*` (F2, F3).
6. **Booking form zone label** from `AppointmentClock` on create and edit (F7).
7. **Re-anchor operation:** preview action (count, before/after sample of first N rows, warnings for DST/past/in-progress), confirm step in the Settings modal, and a single-transaction apply action (profile + rows + re-arm reminders + re-arm close jobs + audits). Settings copy updated. Claim-token guard (F4, F5, F12, F16).
8. **Therapist "now/today" surfaces** on `nowFor`/`todayFor` (F9).
9. **WhatsApp `'2'`/`'3'` and `appointment_start` audit** from the clock, text unchanged (F8, minus the suffix).
10. **Pest:** non-Beirut snapshot engines; flip scenarios for 6.1 (both DST sides + gap), 6.2, 6.5 (both directions), 6.6 (each status), 6.7, 6.9, 6.10 (rearm vs in-flight claim), 6.11 (audits); fixed-time batch per zone; calendar feed payload; form label. Update the tests that pin the freeze intent (`UpdateTherapistTimezoneActionTest.php:16`, `SettingsPageTest.php:331`).

**Deferred (called out)**

- Zone suffix inside the WhatsApp template (needs Twilio template re-approval).
- Real overlap/double-booking and working-hours validation (the feature doesn't exist; F13 covers preview warnings only).
- Per-location and per-patient timezones.
- Subscription, add-on, and neglected-cases crons on the global Beirut day.
- Analytics "peak hours" semantics.
- Seeder `timezone` fix (F15). Small, but dev-only.
- Persisting computed send and close instants on the row. Useful for ops visibility; the preview can compute them on the fly.
- Browser (Dusk/Playwright) coverage for drag/resize under a non-Beirut browser zone. Pest will cover the server payload and PHP persist path; JS `getUTC*` behaviour needs a browser test.

*End of Phase 1. No code changes.*
