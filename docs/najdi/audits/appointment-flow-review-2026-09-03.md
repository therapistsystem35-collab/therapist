# Appointment flow recon — 2026-09-03

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-03  
**Status:** Read-only recon — no code changes, no DB writes, no test edits, no git  
**Stop gate:** Do not implement fixes until explicit prioritization  

**Checkout:** this workspace includes the WhatsApp sanitizer and private-`{{4}}` send path (see `AppointmentReminderService::buildReminderVariables()`). Those are **on `dev`, not yet on `main`**. This pass does not re-investigate them.

**Related audits (referenced, not duplicated):**
- `docs/najdi/audits/whatsapp-send-failure-2026-09-03.md` — 21656 ContentVariables; private 3-vs-4 keys on `main`
- `docs/najdi/audits/whatsapp-21656-diagnosis.md` — maps-URL newline in clinic `{{4}}`
- `docs/[12] najdi/audits/plan-feature-gating-recon.md` §3.5 — `AnalyticsService::getStatCards()` therapist ID ambiguity (historical)
- `docs/[12] najdi/audits/patient-injuries-isolation-recon.md` — cross-therapist injury scoping; appointment injury check

---

## Executive summary

The appointment lifecycle is a thin Action → `AppointmentService` → `AppointmentRepository` chain, with reminders armed as delayed queue jobs. Most happy-path booking/reschedule/cancel behavior is consistent and ownership-checked in the service.

The highest-confidence new finding is **not** another Twilio template bug. Calendar drag/resize rebuilds `UpdateAppointmentData` **without** `therapistLocationId`, and `AppointmentService::update()` always writes that field. Dragging a clinic appointment therefore **clears `therapist_location_id`**. At reminder send time, clinic `{{4}}`/`{{5}}` then fall back to the therapist’s **default** location — the same class of “stored shape doesn’t match what the send path assumes” as 21656, different surface.

Other confirmed gaps: appointment create/cancel/complete/delete are **not** audited (only location-type and patient-change events are); auto-complete bypasses the service (no reminder invalidate, no audit); `linkSession()` has no UI caller; appointment detail “last session” is not therapist-scoped.

---

## Phase 1 — Flow map

### 1.1 Lifecycle (Action → Service → Repository / Job)

```
CREATE
  Filament: Appointments::saveAppointment()
            ManagesPatientAppointmentBooking::saveBooking()
    → CreateAppointmentAction::execute(CreateAppointmentData)
      → AppointmentService::create()
        → AppointmentFieldGuard::assertValidForCreate()
        → assertLocationBelongsToTherapist()
        → Patient/Injury ownership checks
        → AppointmentRepository::create()          [status forced Scheduled]
        → AppointmentScheduleStatusResolver        [past window → Completed]
        → IAuditLogService  appointment.location_type.set
        → CloseAppointmentAtEndTimeJob::dispatch(delay = endTime)
        → AppointmentReminderService::arm(..., 'create')

CONFIRM (dead UI path)
  AppointmentService::confirm()
    → updateStatus(Scheduled) + reminderService.reconcileAfterRestore()
  No Filament caller found for confirm().

REMINDER ARM
  AppointmentReminderService::arm()
    → feature gate / subscription lockout / guest / not-Scheduled / already-sent
    → Relative: skip if start < now+24h; else job delay = start−24h
    → FixedTime: previous calendar day + therapist_profiles.reminder_time
    → AppointmentReminderRepository::setJobId()
    → SendAppointmentReminderJob::dispatch()->delay(remindAt)

REMINDER SEND
  SendAppointmentReminderJob::handle()
    → SendAppointmentReminderAction
      → AppointmentReminderService::send()
        → findForExecution() (eager-loads therapist, patient.user, therapistLocation)
        → AppointmentReminderRecipientResolver::resolve()
        → AppointmentReminderTemplateResolver (clinic vs private SID)
        → WhatsAppChannel::send(contentSid + contentVariables)
        → markSentIfCurrent()
        → audit reminder.sent
  Failure: tries=3, backoff [60, 300] → RecordAppointmentReminderFinalFailureAction
           → audit reminder.failed_final (does not clear reminder_job_id)

AUTO-COMPLETE (end of window)
  CloseAppointmentAtEndTimeJob::handle()
    → direct model forceFill(status=completed) — DOES NOT go through AppointmentService
    → no reminder invalidate, no audit

MANUAL COMPLETE / CANCEL / NO-SHOW / DELETE
  ManagesAppointmentDetail::{complete,cancel,markNoShow,delete}Appointment(int $id)
    → CompleteAppointmentAction / CancelAppointmentAction / MarkNoShowAction / DeleteAppointmentAction
      → AppointmentService::{complete,cancel,markNoShow,delete}
        → guardOwnership (findForTherapist)
        → guardTransition (enum)
        → reminderService.invalidate()   [complete/cancel/no-show/delete]
        → close_job_id cleared            [cancel/no-show only — NOT complete]
        → repository updateStatus / delete

RESCHEDULE (form edit)
  Appointments::openEdit(EncryptedId) → findForTherapist → saveAppointment()
    → RescheduleAppointmentAction
      → AppointmentService::update()
        → always writes location_type + therapist_location_id from DTO
        → audit location_type.changed / patient.changed when those change
        → status resolver (past → Completed, future → Scheduled; Cancelled/Missed preserved)
        → re-dispatch CloseAppointmentAtEndTimeJob if Scheduled
        → reminder resetAndReconcileAfterStartChange() IFF patient or start-key changed

RESCHEDULE (calendar drag / resize)
  Appointments::{rescheduleFromCalendar,resizeFromCalendar}(raw int id, ...)
    → persistCalendarReschedule()
      → findForTherapist
      → UpdateAppointmentData WITHOUT therapistLocationId  ← see F1
      → RescheduleAppointmentAction → AppointmentService::update()

REVERT TO SCHEDULED
  ManagesAppointmentDetail::rescheduleToActive()
    → RescheduleToScheduledAction → AppointmentService::revertToScheduled()
      → reject if isPast()
      → scheduleAutoClose + reminder reconcileAfterRestore()

CHECK-IN / SESSION
  No Filament path calls AppointmentService::linkSession().
  Detail overlay lists WorkoutSession rows for the same patient+date (not via workout_session_id).
  Completing an appointment does not create a session.
```

### 1.2 `location_type` branch points

| Surface | Clinic | Private | Evidence |
|---|---|---|---|
| Field guard | Location id allowed null at service layer (starter / legacy) | Location id **forbidden** | `AppointmentFieldGuard.php:48–54` |
| Livewire validation | `required_if:clinic` **only if** plan has automation (`hasAutomation`) | Id forced empty | `Appointments.php:1420–1423`; `ManagesPatientAppointmentBooking.php:51–59, 215–216` |
| Reminder template SID | `theralink_appointment_reminder` (`{{1}}`–`{{5}}`) | `theralink_appointment_reminder_private` | `AppointmentReminderTemplateResolver.php:29–37` |
| Reminder variables (this checkout) | `'4'` location line, `'5'` phone | `'4'` therapist/clinic contact phone | `AppointmentReminderService.php:425–437` — **not re-audited**; private `'4'` still missing on `main` |
| Calendar CSS class | `appt-loc-fc-event--clinic` | `appt-loc-fc-event--private` | `Appointments.php:731` |
| Detail label | Location **name** (withTrashed fallback) | Enum label “Private” | `AppointmentDetailPayload.php:123–147` |
| Patient list flags | `patients.is_clinic_patient` / `is_private_patient` | Same | **Not updated by appointment writes** — see F8 |
| Availability / overlap | None | None | Overlap is allowed (`Appointments.php:1083` comment). `bookingConflictWarn` is never set true. |
| Income statement | None | None | `app/Domains/Finance` has no `location_type` references |
| Pricing | None | None | — |

---

## Phase 2 — Data integrity

### Schema (live migrations, not the stale DB reference)

`appointment_schedules` (`2026_04_29_000033` + later):

| Column | Nullability | Downstream assumption |
|---|---|---|
| `therapist_id` | NOT NULL, FK **`users.id`** `cascadeOnDelete` | All service/analytics queries use `auth()->id()` / `users.id` |
| `patient_id` | nullable, `nullOnDelete` | Reminder `arm`/`send` no-op when null (walk-in) |
| `guest_patient_name` | nullable, 150 | Guard requires patient XOR guest |
| `injury_id` | nullable, `nullOnDelete` | Optional case link |
| `date` + `time` | NOT NULL, separate date/time (no tz column) | Combined at read time in app timezone |
| `duration` | smallint, default 45 | Guard 1–480 minutes |
| `location_type` | string, default `clinic` (`2026_07_27_000003`) | Enum cast |
| `therapist_location_id` | nullable, FK `therapist_locations` **`nullOnDelete`** (hard delete only) | Clinic reminders / detail labels |
| `status` | default `scheduled` | Enum |
| `notes` | nullable text | PDF + UI; max 5000 in forms |
| `workout_session_id` | nullable, `nullOnDelete` | Almost unused in UI |
| `close_job_id` | nullable | Auto-close correlation token |
| `reminder_job_id` / `reminder_sent_at` | nullable (`2026_07_22_000001`) | Reminder pipeline |

`therapist_locations` (`2026_08_30_000003` + maps_url + soft deletes):

| Column | Nullability | Reminder use |
|---|---|---|
| `name` | NOT NULL | Fallback if address empty |
| `address` | nullable | Clinic `{{4}}` primary |
| `phone` | nullable | Clinic `{{5}}`; else therapist `users.phone` |
| `maps_url` | nullable, 2048 (`2026_09_03_130000`) | Appended to `{{4}}` with `' — '` on this checkout |
| `deleted_at` | soft deletes | List/detail use `withTrashed`; **reminder loader does not** |

**Stale docs:** `docs/[04] Main/TheraLink-DB-Reference.md:123,356` still says `appointment_schedules.therapist_id → therapist_profiles.id`. Live migration constrains to `users`. Last updated Jul 29, 2026 — before/despite the users-id FK in the squashed create migration. Do not use that reference for ID semantics.

### Timezone

- `AppointmentReminderService::startAt()` parses `date + time` with explicit `config('app.timezone')` (`AppointmentReminderService.php:403–408`).
- `AppointmentSchedule::endTime()` parses the same concatenation **without** an explicit timezone (`AppointmentSchedule.php:97–104`). Laravel’s default timezone should make these equivalent; they are not the same call shape.
- `date` and `time` are stored timezone-naive. Beirut DST is not modeled as a column.

### Free-text → external APIs (same class as 21656, different surface)

Sanitizer on **this checkout** exists only in `AppointmentReminderService::sanitizeReminderVariables()` (`AppointmentReminderService.php:446–466`). `WhatsAppChannel` JSON-encodes whatever it is given (`WhatsAppChannel.php:55`).

| Path | Fields | Sanitized? |
|---|---|---|
| Appointment reminder (this checkout) | recipient name, time, therapist display name, location line, phones | Yes — **do not re-verify**; still absent on `main` |
| Subscription expiry WhatsApp | therapist first+last name as `{{1}}` | **No** — `SubscriptionExpiryWhatsAppSenderService.php:79–89` |
| Activation / OTP / login-ready / lockout | token, OTP digits, URL, empty | Not free-text clinical fields |
| Day/week/month PDF | patient name, guest name, notes, case title | Blade `{{ }}` (escaped). Not Twilio. |
| Calendar JSON | patient display name | In-app only |
| Email | No appointment-reminder email path found | — |
| ICS / calendar export | None found | — |

Location `address` / `name` / `maps_url` / `phone` remain user-entered. Empty address → name → `'Clinic location'`. Empty phones → therapist phone → `'Contact your clinic'`. Empty-string vs null is collapsed with `trim` in the reminder formatter (`TherapistLocation.php:43–55`).

---

## Findings (by severity)

### Confirmed bug

**F1. Calendar drag/resize clears `therapist_location_id` on clinic appointments.**

- `persistCalendarReschedule()` builds `UpdateAppointmentData` with `locationType` copied from the row but **omits** `therapistLocationId` (`Appointments.php:900–909`). The DTO default is `null` (`UpdateAppointmentData.php:21`).
- `AppointmentService::update()` always writes `'therapist_location_id' => $data->therapistLocationId` (`AppointmentService.php:138–146, 168`).
- Form save **does** pass the id (`Appointments.php:1471`). Drag/resize does not.
- Existing test only covers **private** drag and asserts `location_type` is preserved (`AppointmentsPageTest.php:767–783`) — private already has a null location id, so the wipe is invisible.
- **Effect:** after a drag, clinic `{{4}}`/`{{5}}` resolve via `resolveClinicLocation()` → `defaultLocationForTherapistUser()` (`AppointmentReminderService.php:469–481`), which can be a **different clinic** (or the `'Clinic location'` fallback). Same “data shape vs send path” class as 21656; not a template-SID bug.
- The same DTO omission exists in unit helpers (`AppointmentServiceTest.php:svcUpdateData`, `CloseAppointmentAtEndTimeJobTest.php:297–307`, reminder tests that update “non-start fields”). Those tests never assert location id survival.

**F2. Appointment state changes are not audited (except location type and patient reassignment).**

- `AppointmentService` only calls `IAuditLogService` for `appointment.location_type.set`, `appointment.location_type.changed`, and `appointment.patient.changed` (`AppointmentService.php:92–98, 170–196`).
- Create, update of date/time, complete, cancel, no-show, delete, revert, and `linkSession` write **no** appointment audit row.
- Reminder pipeline **does** audit through `IAuditLogService` (armed / skipped / sent / failed_final).
- No `AuditLog::create()` in `app/Domains/Appointments/**`. Inline `AuditLog::create()` still exists in `AutoDeclineStalePendingReportsAccessJob.php:35` (reports-access, not appointments) — already noted in the guardian-transition recon.
- Changing **only** `therapist_location_id` (F1, or a clinic-to-clinic move in the form) also produces **no** audit, because the location-type enum did not change.

**F3. Auto-complete bypasses `AppointmentService::complete()`.**

- `CloseAppointmentAtEndTimeJob::handle()` (`CloseAppointmentAtEndTimeJob.php:52–72`) `forceFill`s `status = completed` when the correlation token matches.
- It does **not** call `reminderService.invalidate()`. Manual complete does (`AppointmentService.php:305`).
- It does **not** audit. It does not go through `canTransitionTo()`.
- Practical reminder overlap is low (remind-at is typically 24h before **start**; auto-close is at **end**). Residual: a stuck/retried reminder job after auto-complete sees `status !== Scheduled` and returns, leaving `reminder_job_id` set (`AppointmentReminderService.php:190–196` early return does not clear the token). `recordFinalFailure` also leaves `reminder_job_id` in place (already documented in the 17:00 WhatsApp audit).
- `complete()` itself does not clear `close_job_id` (`AppointmentService.php:297–306`); cancel/no-show do. Early manual complete leaves a stale close token; the later job no-ops on status. Low operational impact, same “bypass” family.

**F4. Appointment-detail “last session” is not scoped to the viewing therapist.**

- `getLastSessionForPatient()` (`ManagesAppointmentDetail.php:317–324`) filters `WorkoutSession` by `injury.user_id` only — **no** `therapist_id`.
- `presentDaySessions()` on the same trait **does** filter `therapist_id` (`ManagesAppointmentDetail.php:257–258`).
- On a shared patient (two therapists, one `users` identity), therapist B’s overlay can show therapist A’s latest session (pain scores).
- Tests cover “does not leak another **patient’s** sessions” (`AppointmentsPageTest.php:3429`) but not another **therapist’s** session for the same patient.

**F5. `AppointmentService` injury check is patient-`user_id` only, not `injuries.therapist_id`.**

- Create: `Injury::where('id', …)->where('user_id', $patient->user_id)` (`AppointmentService.php:53–59`).
- Update: same (`AppointmentService.php:268–271`).
- `linkSession()`: compares session injury `user_id` to appointment patient `user_id` (`AppointmentService.php:401–414`) — still no `injuries.therapist_id`.
- Previously traced in `patient-injuries-isolation-recon.md` §3c; **still present**. A therapist who owns the `patients` row can attach another therapist’s case id for that shared user.
- `linkSession()` has **no Filament caller** (grep of `app/` — interface + service + tests only). Domain hole; not currently reachable from UI.

### Likely bug

**F6. Reminder execution loads `therapistLocation` without `withTrashed()`.**

- `AppointmentReminderRepository::findForExecution()` (`AppointmentReminderRepository.php:18–20`): `with([…, 'therapistLocation'])`.
- Calendar/list/detail: `withTrashed()` (`AppointmentRepository.php:70, 102, 123, 168`; `AppointmentDetailPayload.php:129–142`).
- If the relation is null, clinic send falls back to **default** location (`AppointmentReminderService.php:469–481`) — not the historical row, not a skip.
- Delete of a location with **future non-cancelled** appointments is blocked (`TherapistLocationRepository.php:68–74`; `TherapistLocationService.php:88–89`). Soft-delete of a location that only has **past** appointments is allowed; those rows should not still be sending reminders.
- Remaining windows: service bypass / raw SQL; timezone edge on `hasFutureAppointments` (`whereDate('date', '>=', today())` ignores time-of-day — conservative, not permissive); cancelled-then-restored appointment whose location was deleted while cancelled (restore re-arms reminder; location is trashed → default fallback). **Not proven in production.**

**F7. EncryptedId rule is only applied on the edit-form path.**

Locked rule: decode → verify ownership → store encrypted string.

| Entry | Decode | Ownership | Stored as |
|---|---|---|---|
| `PatientAppointmentsChain::mount()` | `decryptPatientId()` | `authorizePatientOwnership` | encrypted + `#[Locked]` int | **Follows rule** (`PatientAppointmentsChain.php:55–69`) |
| `Appointments::openEdit` / `saveAppointment` | `EncryptedId::decode` | `findForTherapist` | encrypted `editingApptId` | **Follows rule** (`Appointments.php:1228–1283, 1459–1477`) |
| `openDetail` / status actions / delete | raw `int $id` | service `findForTherapist` | public `detailApptId` int | **Does not follow rule** (`ManagesAppointmentDetail.php:33–37, 135–215`) |
| Calendar drag/resize | raw `int $id` | `findForTherapist` | not stored | **Does not follow rule** (`Appointments.php:835–911`) |
| Calendar JSON | — | — | `extendedProps.appointment_id` **and** `detail.id` as raw ints (`Appointments.php:747`; `AppointmentDetailPayload.php:40`) | IDs in the browser snapshot |

Ownership checks still abort 403 / “not found” for the wrong therapist. This is an architecture/ID-exposure gap, not a confirmed cross-tenant read. `Appointments::mount()` itself takes no appointment id (calendar pins today).

### Worth checking

**F8. `patients.is_clinic_patient` / `is_private_patient` drift from appointment history.**

- One-time backfill from `appointment_schedules.location_type` (`2026_08_07_040001`).
- Thereafter the flags are **manual** profile fields (`PatientService` practice-setting updates). Creating/rescheduling a private appointment does **not** flip `is_private_patient`.
- Patient-list filters (`PatientRepository.php:212–217`) can disagree with actual bookings. Product intent may be “practice setting, not derived” — confirm before treating as a bug.

**F9. Overnight appointments: display truncated, jobs use true end.**

- Calendar clamps `end` to `endOfDay()` (`Appointments.php:721–722`) and flags `continues_next-day`.
- `endTime()` / auto-close use `date + time + duration` and can land on the next calendar day. Worth a product check if a 23:00 + 90min slot should auto-complete at 00:30.

**F10. `hasFutureAppointments` is date-granular.**

- `whereDate('date', '>=', today())` and `status != cancelled` (`TherapistLocationRepository.php:68–74`).
- A completed appointment **earlier today** still blocks location delete until tomorrow. Conservative; can surprise therapists cleaning up a renamed clinic.

**F11. Clinic reminder fallback when `therapist_location_id` is null.**

- Intentional for starter-plan bookings (`AppointmentsPageTest.php:787–816`) and legacy rows.
- Combined with F1, the fallback is a **wrong-clinic send**, not a graceful empty.
- Test exists for the null-id fallback itself (`AppointmentReminderTest.php:464–490`) and treats it as desired.

**F12. Subscription-expiry WhatsApp name is unsanitized.**

- Same ContentVariables class as 21656 if a therapist name contains newline/tab/4+ spaces (unusual) or other rejected characters. Not the appointment path. Out of strict appointment scope; listed because the prompt asked for other free-text → Twilio insertions.

**F13. `endTime()` vs `startAt()` timezone call shape.**

- See Phase 2. Not confirmed to fire reminders or auto-close on the wrong clock hour. Beirut is the app timezone.

**F14. No overlap / double-book guard in the domain.**

- Documented as intentional for therapists (`Appointments.php` overlap-layout comment). `bookingConflictWarn` is a dead flag (set false only). Not a bug unless product changed.

### No issue found

- **Private appointment carrying a location id:** rejected at `AppointmentFieldGuard`.
- **Assigning another therapist’s location:** `assertLocationBelongsToTherapist()` (`AppointmentService.php:427–438`); Livewire `exists` also requires `deleted_at` null.
- **Walk-in reminders:** `patient_id === null` skips arm/send (`AppointmentReminderService.php:86–90, 190–194`).
- **Guest vs patient exclusivity:** guarded (`AppointmentFieldGuard.php:85–99`).
- **Income / pricing branching on location type:** none.
- **Patient portal appointment UI:** none — portal has no appointment routes (`app/Filament/Patient` has zero `appointment` matches).
- **Reminder recipient snapshot:** phone is **not** stored on the appointment. Resolver runs at **send** time (`AppointmentReminderRecipientResolver.php:21–52`): patient E.164 first, then `GuardianPatient::active()` links in created_at order. Guardian transition that revokes the link (`scopeActive` / `revoked_at`) or moves the phone onto the child user is picked up on the next send. If the child has no phone and the guardian link is gone → `reminder.skipped_no_contact`. No stale captured number.
- **`AnalyticsService::getStatCards()` current code** — see Known open items.

---

## Phase 3 — Business rules

### 3.1 Seven-day pending-link-acceptance vs appointments / sessions

**What exists:** `reports_access_status` on the **per-therapist** `patients` row. Additional (linked, not first-created) relationships go `Pending`; `AutoDeclineStalePendingReportsAccessJob` (`STALE_AFTER_DAYS = 7`) flips stale pending → declined (`AutoDeclineStalePendingReportsAccessJob.php:20–46`). Tests: `AutoDeclineReportsAccessTest.php`, `PhaseDReportsAccessAndNotificationTest.php`.

**Appointment layer:** **not enforced, and not applicable as a portal view.** Therapists may book immediately after `PatientService::createForTherapist()` — the link is synchronously active (`patient-injuries-isolation-recon.md` §5). There is no pending gate on `AppointmentService::create()`.

**Session/case visibility (patient portal):**
- `Reports::displayablePatients` hides **Declined** only — Pending therapist cards still show (`Reports.php:80–87`).
- `TherapistDetail::mount` and `CaseDetail::mount` require `reports_access_status === Approved` (`TherapistDetail.php:48–51`; `CaseDetail.php:61–64`).
- Cases listed on therapist detail use `Patient::injuries()`, which scopes `injuries.therapist_id` to **that** relationship’s therapist (`Patient.php:139–151`). Patient does not see another therapist’s cases through this path.
- After day 7 auto-decline, the card disappears from My Files; the therapist still has the patient and can still book.

**Verdict:** the 7-day rule is **reports-access / portal case visibility**, not appointment visibility. It is implemented. Appointments are therapist-only. Locked rule “patient sees only sessions/cases from therapists who created them directly” is approximated by: first relationship auto-approved; later relationships need approve; injuries always scoped by `therapist_id`. It is **not** wired into `appointment_schedules`.

### 3.2 Guardian → normal account and reminder targets

Resolver at send time (F above). Active guardian links only (`AppointmentReminderRepository.php:96–104`). Tests cover guardian fallback when the patient has no phone (`AppointmentReminderTest.php:369`). **No test** covers: child claims account → guardian revoked → later reminder uses the child’s new phone (or skips). Logic is consistent with the model; worth a regression test, not a confirmed stale-target bug.

### 3.3 Multi-location `{{4}}`/`{{5}}` vs assigned / soft-deleted location

- Assigned live location: uses that row’s address/name + maps_url and location phone (`AppointmentReminderTest.php:492–515, 517+`).
- Null `therapist_location_id`: default location (F11).
- Soft-deleted assigned location: reminder query **without** `withTrashed` (F6) → default fallback. Delete guard makes this hard for still-scheduled future rows.
- Private: this checkout sends `'4'` (therapist phone). **`main` still omits `'4'`** — see existing audit; not re-opened here.
- F1 can silently convert an assigned clinic into the null-id fallback **before** send.

### 3.4 `AnalyticsService::getStatCards()` vs appointment data

**Current code (this checkout):**

```
Analysis::resolveTherapistId() → (int) auth()->id()     Analysis.php:312–315
AnalyticsFilterData.therapistId
AnalyticsService::getStatCards() → repository only      AnalyticsService.php:20–26
AnalyticsRepository::getStatCards():
  AppointmentSchedule::where('therapist_id', $therapistId)   // completed count
  IAppointmentRepository::countForWeek($therapistId, …)      // sessions_in_period
  Patient::where('therapist_id', $therapistId)               // new_patients
```

`appointment_schedules.therapist_id` is `users.id`. Filter is `users.id`. **Counts are consistent.** Cache bust observer also uses `$appointment->therapist_id` (`AppointmentScheduleAnalyticsObserver.php:14–24`).

The lookup flagged in `plan-feature-gating-recon.md` §3.5:

```php
DB::table('therapist_profiles')->where('id', $filter->therapistId)->value('user_id');
```

**is not present** in `app/Domains/Analytics/Services/AnalyticsService.php` (full-file grep). It is not in `getStatCards()` or `getKeyInsight()`. Either it was removed after that recon or the snippet was from an older revision. **It cannot currently produce wrong appointment counts.** Remaining risk is **stale documentation** (`TheraLink-DB-Reference.md` still claiming profile ids) misleading a future change.

`sessions_in_period` uses `countForWeek` (excludes cancelled + missed), while `sessions_completed` counts `status = completed` only. That is a metric definition difference, not an ID ambiguity.

---

## Known open items — what this review touched

| Item | Touched? | New learning |
|---|---|---|
| Private reminder `{{1}}`–`{{3}}` vs live `{{1}}`–`{{4}}` on **`main`** | Referenced only | This checkout already sends private `'4'`. Calendar location-id wipe (F1) can still feed the **clinic** template the wrong `{{4}}`/`{{5}}` after a drag. Unrelated to the private key-count bug. |
| WhatsApp sanitizer / 21656 newline | Referenced only | Other Twilio free-text: subscription-expiry name (F12). Reminder sanitizer is not on `main`. |
| `AnalyticsService::getStatCards()` therapist ID ambiguity | Yes | **Lookup is gone.** Appointment stat cards query `appointment_schedules.therapist_id` as `users.id`, matching `auth()->id()`. Ambiguity as originally described does **not** apply to current appointment counts. DB reference doc is still wrong. |
| `PatientProfilePageTest` line 368 (`expected 'ali', got null`) | Yes | Current test (`PatientProfilePageTest.php:356–369`) is `savePortalIdentity` on `PatientSubjectiveInfo`, expects **`'Ali'`** (NameCasing), not `'ali'`. No appointment models, no `injury_id` / `patient_id` linkage. **Not related to this flow.** A `null` result would mean the Livewire property did not round-trip after save — profile identity bug, separate ticket. |

---

## Phase 4 — Test coverage vs gaps

### Covered (existing Pest)

| Scenario | Where |
|---|---|
| Create/update/cancel/complete/no-show/delete + ownership 403 | `AppointmentServiceTest.php`, `AppointmentsPageTest.php` |
| Location type persist + calendar CSS props | `AppointmentsPageTest.php` `describe('location_type')` |
| Clinic location required by plan; reject soft-deleted location on **create** | `AppointmentsPageTest.php:787–878`; `PatientProfileBookingTest.php:353` |
| Soft-deleted location **name** still shows in detail | `AppointmentsPageTest.php:1103` |
| Drag preserves **location_type** (private only) | `AppointmentsPageTest.php:767–783` |
| Reminder arm/send/skip/idempotency, clinic vs private SID, maps_url join, default-location fallback, guardian phone fallback | `AppointmentReminderTest.php` |
| Private `'4'` on **this** checkout | `AppointmentReminderTest.php` (private template tests ~656+) |
| Auto-close token / supersession | `CloseAppointmentAtEndTimeJobTest.php` |
| Manual complete/cancel/no-show/delete **invalidate reminder** | `AppointmentReminderTest.php:290–309` |
| Reports-access 7-day auto-decline | `AutoDeclineReportsAccessTest.php`, `PhaseDReportsAccessAndNotificationTest.php` |
| Analytics stat cards use `user_id` in repository tests | `AnalyticsRepositoryTest.php` `describe('getStatCards')` |
| `linkSession` same-patient / wrong-therapist | `AppointmentServiceTest.php` describe `linkSession` |
| EncryptedId on `openEdit` | `AppointmentsPageTest.php` (~3513) |

### Not covered (gap list — do not write tests in this pass)

| Scenario | Related finding |
|---|---|
| Calendar drag/resize of a **clinic** appointment with `therapist_location_id` set → id still set | **F1** |
| `AppointmentService::update()` when DTO omits `therapistLocationId` | **F1** |
| Reminder send after drag used default location instead of assigned | **F1 + F11** |
| Auto-complete job vs pending `reminder_job_id` | **F3** |
| Shared-patient last-session leak across therapists | **F4** |
| Create/update appointment with another therapist’s `injury_id` on a shared user | **F5** |
| Reminder send when assigned location is soft-deleted | **F6** |
| Restore-to-scheduled after location was deleted while cancelled | **F6** |
| Guardian revoked / child claimed → next reminder recipient | §3.2 |
| `is_clinic_patient` after booking a private appointment | **F8** |
| Audit rows on create/cancel/complete | **F2** |
| `linkSession` from any Livewire page (none exists) | **F5** |
| EncryptedId on `openDetail` / drag | **F7** |
| Overnight duration auto-close clock | **F9** |

---

## Verification checklist

- [x] Flow map: create → reminder → send → auto-complete / manual status → reschedule → cancel
- [x] Findings by severity with file:line evidence
- [x] Test coverage vs gap list
- [x] Known open items explicitly addressed
- [x] WhatsApp sanitizer and private-`{{4}}` on `main` not re-litigated
- [x] No code, test, DB, or git writes

**STOP.** Wait for explicit prioritization before implementing any finding.
