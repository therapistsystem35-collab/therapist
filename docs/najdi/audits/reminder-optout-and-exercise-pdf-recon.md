# Reminder opt-out and exercise PDF: Phase 1 recon

Read-only. No code, migrations, config or data were changed. Date: 2026-10-07. Branch inspected: `main` (clean at 4c51f0c2). Line numbers refer to `main`.

Verification notes (so you know how far to trust each claim):
- Schema, row counts and fill rates come from read-only `information_schema` / `count(*)` queries against the **dev** database `therapist` (via the postgres container). No writes.
- `docs/najdi/audits/reminder-flow-spec-gap-audit.md` **does not exist** in the repo, in the container, or anywhere under `docs/`. Every statement below about reminder window rules is derived from the code, not from that spec. Please point me at the file (or paste it) before Phase 2 so I can cross-check.
- The method name `findUnsentScheduledForFixedTimeBatch` does not exist. The real one is `AppointmentReminderRepository::findUnsentScheduledBetweenDates` (repository line 122), called from `QueueFixedTimeAppointmentRemindersAction::appointmentsInWindow` (line 130).
- Arabic rendering was **not** tested by actually rendering a PDF (no Arabic in dev data, and rendering would need code). Marked unverified where it matters.
- I ran one throwaway PHP snippet through stdin in the container (nothing written to the repo) to test WebP first-frame extraction. Result in section B.2.

---

# PART A. Appointment reminder opt-out

## A.1 Current state: every path that arms, schedules or sends a reminder

Core: `app/Domains/Appointments/Services/AppointmentReminderService.php` (903 lines).

| Path | File:line | What happens |
|---|---|---|
| Appointment **create** | `AppointmentService.php:114` | Inside the create transaction, `reminderService->arm($appointment, 'create', ...)` |
| Appointment **update / reschedule / calendar drag** | `AppointmentService.php:247` (`resetAndReconcileAfterStartChange`), `:259` (`invalidate` when patient removed) | Only when date/time actually changed. Calendar drag goes `Appointments.php:452 rescheduleFromCalendar` -> `:523 AppointmentService::update`, so it shares this path. |
| **Confirm** (-> Scheduled) | `AppointmentService.php:334` | `reconcileAfterRestore` -> `arm(..., 'restore')` |
| **Revert to scheduled** (restore) | `AppointmentService.php:406` | same as above |
| Complete / cancel / no-show / delete | `AppointmentService.php:345, 360, 375, 420` | `invalidate()` = `clearJobId` only |
| Auto-close at end time | `CloseAppointmentAtEndTimeAction.php:51` | `invalidate()` |
| `arm()` | `AppointmentReminderService.php:55-140` | Feature gate (60-74), subscription lockout (80-94), guards (96-110), then fixed-time branch (115) or relative (121-139) |
| Relative mode | `AppointmentReminderService.php:121` + `AppointmentReminderSendInstantResolver::resolve` | Instant = start-24h if that is in the future; else now+10 min; if <10 min before start, now; if already started, none |
| Fixed-time arm path | `armFixedTime` `AppointmentReminderService.php:592` | Future calendar days are left to the batch (631-635); today after the therapist's `reminder_time` cutoff arms immediately (`reminder.armed_immediate_fixed_time_fallback`) |
| `dispatchDelayedReminder` | `AppointmentReminderService.php:~703` (job dispatch at ~716) | Mints a UUID, `setJobId`, dispatches `SendAppointmentReminderJob` afterCommit with delay |
| **Fixed-time daily batch** | scheduler `routes/console.php:81` (every minute) -> `SendFixedTimeAppointmentRemindersCommand` -> `QueueFixedTimeAppointmentRemindersAction::execute` (`:42`) -> `queueForFixedTimeBatch` (`AppointmentReminderService.php:226`) | Matches therapists whose `reminder_time` equals the current local minute; window is (now, now+24h] (`:130`). Candidate query is `unsentScheduledQuery` (`AppointmentReminderRepository.php:170-177`) |
| **Re-arm on settings change** | `RearmTherapistUpcomingRemindersAction.php:42` (timing), `:85` (timezone), private `rearmReminder` `:207`; listeners registered `AppServiceProvider.php:312-313` | Clears job id unless claimed, then calls `arm()` |
| **The job** | `Jobs/SendAppointmentReminderJob.php:50` -> `AppointmentReminderService::send` (`:278`) | Token check at `:289` (job id must equal `reminder_job_id`), recipient resolve `:295`, global WhatsApp switch `:310`, claim `:329`, send `:334` |
| Recipient | `AppointmentReminderRecipientResolver.php:20-52` | Patient's own phone, else first active guardian's phone. So **one reminder can go to a guardian**. |
| Stuck claim reconcile | `ReconcileStuckReminderClaimsService`, command scheduled daily (`routes/console.php:~90`) | Not affected by opt-out (only resolves already-sent claims) |

Other WhatsApp/email senders, **none of which are reminders** and none touch `AppointmentReminderService`:
- `NotificationDispatcher::sendActivationMessage` (`Automation/Services/NotificationDispatcher.php:24`), `SendPatientActivationMessageAction`, `SendTherapistActivationMessageAction`, `SendLoginReadyMessageAction`, `PasswordRecoveryService` + `DispatchPasswordResetOtpJob` (OTP), `DispatchAccountLockoutNotificationJob`, `SubscriptionExpiryService` (therapist-facing expiry). All use `IMessageChannel` directly.
- No Mailables are tied to appointments (mail classes: case report, monthly neglected cases, contact form only).
- `Notifications/Models/Reminder.php` (table `reminders`) is a therapist in-app reminder (user_id, title, desc, remind_at). Unrelated.

**Pre-existing gaps worth knowing (not caused by this feature, but they shape the gate):**
1. `queueForFixedTimeBatch` (`:226-276`) does **not** call `AppointmentReminderEligibility`. The feature gate and lockout are checked at therapist level in the batch action (`QueueFixed...Action.php:72-78`) instead. A new per-patient gate must be added there too, not only in `arm()`.
2. `send()` does **not** re-check the feature gate or subscription lockout at send time. A job armed before a therapist lost their plan still sends. The per-patient check should not copy that gap.

## A.2 Gate point(s)

`app/Domains/Appointments/Support/AppointmentReminderEligibility.php:128-138` is explicitly documented as "the one place that answers it", with a note that a per-therapist switch "goes here and both callers follow". But it only takes `$therapistUserId`.

Recommendation: add a patient-aware predicate there (for example `sendsRemindersForPatient(int $therapistUserId, int $patientId)` or taking the `AppointmentSchedule`), and call it from exactly three places:

1. `arm()` after the feature gate (`:60-74`) -> blocks create, reschedule, restore/confirm/revert, settings re-arm. Audit `reminder.skipped_patient_opted_out`, no job id set.
2. `queueForFixedTimeBatch()` at the top (`:230`) -> blocks the batch.
3. `send()` right after the token check (`:289-293`) and before recipient resolution/claim -> authoritative, race-safe; covers jobs already in the queue. On opt-out: `clearJobIdIfMatches` + audit `reminder.skipped_patient_opted_out`.

Why this does not touch non-reminder messages: activation, OTP, lockout, expiry and future booking messages never go through `AppointmentReminderService`, so they are unaffected by construction. (Booking-branch messages are checked in A.9.)

Optional: also filter in `unsentScheduledQuery` (`AppointmentReminderRepository.php:170`) to skip wasted iteration. I would **not** make that the only gate, because the silent drop leaves no audit and does not cover `send()`.

## A.3 Does a per-patient notification preference already exist?

No. Checked live schema:
- `users`: no notification/preference/settings columns (id, names, dob, gender, nationality, blood_type, address, email, phone, role, is_active, portal_enabled_at, account_claimed_at, otp_*, login_attempts, locked_until, blocked_at, last_seen_at, phone_normalized, ...).
- `patients`: only UI/ops flags: `is_active`, `is_clinic_patient`, `is_private_patient`, `panel_theme`, `is_pinned`, `pinned_position`, `reports_access_status`, `care_team_notice_dismissed_at`. Nothing about reminders or notifications.
- No settings/preferences table. `admin_settings` is global (has `whatsapp_reminders_enabled`, checked at `send()` `:310`). Per-therapist reminder config lives on `therapist_profiles` (`reminder_mode`, `reminder_time`, `reminder_display_name`, `timezone`).
- Closest precedent for "patient sets a preference from the Patient panel": `patients.panel_theme`, saved by `app/Livewire/PatientThemeSelector.php:33-72` (no audit entry).

## A.4 Where the flag should live

Recommendation: **on `patients`** (the therapist-patient relationship row; unique per `user_id + therapist_id`), not on `users`.

- Appointments reference `patient_id` (the relationship row), the Physio profile page is scoped to that row, and the reminder pipeline already loads `Patient` (`findPatientRelationship`, repository `:179`).
- Putting it on `users` would make a patient's opt-out apply to every therapist at once and would let one therapist's toggle silence another therapist's clinic. That is a product decision, see Open Question 2.

Proposed column (migration needed: **yes**):
- `patients.appointment_reminders_enabled` boolean NOT NULL DEFAULT true. Existing rows become "on", so behaviour is unchanged on deploy.
- Optional (decide in Open Question 3): `appointment_reminders_changed_by_role` string(16) nullable (`therapist|patient|guardian`) so the UI can say who turned it off. The audit log already records actor and time, so this is only needed if the therapist's toggle must be blocked/warned when the patient opted out themselves.
- Migration timestamp must sort **after** `2026_10_05_000004` (the booking branch's last migration) to avoid ordering clashes, for example `2026_10_07_000001_add_appointment_reminders_enabled_to_patients_table.php`.

DDD files that would change/create (following `PinPatientAction` / `UnpinPatientAction` as the template):
- Create: `database/migrations/2026_10_07_000001_add_appointment_reminders_enabled_to_patients_table.php`
- Create: `Domains/Patients/Actions/Patient/SetPatientAppointmentRemindersAction.php` (the single write path: updates the row, writes the audit log, cancels or re-arms)
- Create: `Domains/Patients/DTO/Patient/SetPatientAppointmentRemindersData.php`
- Create: `Domains/Appointments/Actions/RearmPatientUpcomingRemindersAction.php` (patient-scoped sibling of `RearmTherapistUpcomingRemindersAction`; its private `rearmReminder` `:207` is the logic to reuse, probably extracted)
- Change: `Domains/Patients/Models/Patient.php` (fillable near `:64`, cast boolean near `:77`)
- Change: `Domains/Patients/Repositories/PatientRepository.php` (persist method; the append-only repository pattern is used for pins)
- Change: `Domains/Appointments/Repositories/AppointmentReminderRepository.php` (new method: future Scheduled unsent appointments for one patient; new method to bulk-clear unclaimed job ids)
- Change: `Domains/Appointments/Support/AppointmentReminderEligibility.php` (predicate)
- Change: `Domains/Appointments/Services/AppointmentReminderService.php` (three call sites in A.2)
- Change: `Core/Audit/Support/ActivityLabels.php` and `Core/Audit/Services/ActivityDescriptionResolver.php` (+ their unit tests `tests/Unit/Core/Audit/ActivityLabelsTest.php`, `ActivityDescriptionResolverTest.php`)
- Change (UI): `Filament/Physio/Patients/Pages/PatientProfile.php`, `resources/views/filament/physio/patients/profile.blade.php`, `Filament/Patient/Pages/Profile.php`, `resources/views/filament/patient/pages/profile.blade.php`
- Service-provider binding: **probably none**. `Eligibility` and the new Actions are concrete classes resolved by the container (existing `PinPatientAction` is not interface-bound either). Note the booking branch adds `Domains/Patients/Providers/PatientsServiceProvider.php`, which does not exist on `main`; if an interface is wanted, bind there after merge.

## A.5 Already-armed reminders when turned off, and re-arming when turned on

How cancellation works in this codebase: there is no queue-side job deletion. Cancel = clear `appointment_schedules.reminder_job_id`; the delayed job wakes, fails the token check at `send():289`, and exits (`tryRecoverPersistAfterSuccessfulDelivery` returns early for attempt 1). This is the established pattern (`invalidate`, `clearJobIdUnlessClaimed`).

**Turn off** (recommended: do both):
1. Send-time check in `send()` (authoritative; covers any race and any missed row).
2. On toggle, bulk `clearJobIdUnlessClaimed` for that patient's future Scheduled unsent appointments, so nothing shows as armed and an audit summary is written. Rows currently claimed by an in-flight send are left to that send (same rule as `rearmReminder`).
3. Do **not** touch `reminder_sent_at`. A reminder already delivered stays delivered.

**Turn on:** re-arm that patient's future Scheduled, unsent (`reminder_sent_at IS NULL`), non-guest appointments by calling `arm()` per row (same mechanism as `RearmTherapistUpcomingRemindersAction::executeForTimezoneChange`).
- Relative mode: `arm()` schedules at start-24h. If the appointment is already inside 24h, `AppointmentReminderSendInstantResolver` returns now+10 min (or now if <10 min to start). **Consequence: turning reminders back on can send a "catch-up" reminder within ~10 minutes for an appointment tomorrow.** Probably desired, but it is a visible behaviour (Open Question 4).
- Fixed-time mode: only appointments today and after the therapist's cutoff arm immediately; appointments on future days need no re-arm because the daily batch will pick them up once the flag is true.
- Appointments created or rescheduled while the flag was off had `arm()` skip them, so they have no job id and will be picked up by this re-arm pass (or by the batch).
- Same-window suppression (`AppointmentReminderWindow::sameWindow`, used at `:178`) is untouched: a patient who already got a reminder, opted out, then opted in is **not** re-reminded for the same window.
- Cross-check against the spec-gap audit is pending (file missing, see top).

## A.6 Who can flip the flag

Therapist (Physio panel):
- `PatientProfile::mount` authorizes ownership (`PatientProfile.php:67` `authorizePatientOwnership` -> `PhysioCaseSessionGuard::authorizePatientOwnership`, 403 unless therapist owns the patient) and `authorize('view', $patient)` (`:75`). The portal-activation action precedent uses `authorize('update', $patient)` (`:90`).
- `PatientPolicy::update` simply delegates to `view` (`PatientPolicy.php:57-60`). `view` allows: admin, therapist whose `patients.therapist_id` = user, patient themself, and active guardians. So the policy already covers both the therapist and the patient/guardian cases. The new Action must still re-assert ownership, because Livewire public methods are callable directly.
- Tenancy: `patients.therapist_id` is the scope. No global scope exists; checks are explicit.

Patient (Patient panel):
- The "account settings" page is `app/Filament/Patient/Pages/Profile.php` (view `resources/views/filament/patient/pages/profile.blade.php`; nav label "Profile").
- It already scopes to `selectedPatientId` over `visiblePatients` (own rows plus guardian-linked rows, `listVisiblePatientsForViewer`), with `mount` guarded by `abort_unless(isPatient(), 403)` (`:78-80`).
- Save pattern: one public Livewire method per section (`saveProfile` `:270`, `savePassword` `:374`). A third method `saveReminderPreference` fits. Use `selectedPatient` (`:119`) as the target so a patient with several therapists toggles per relationship.
- Guardians see guardian-linked patients on this page, so a guardian could toggle for a minor (Open Question 5).

## A.7 Audit trail

- Write path: `AuditLogService::log(action, target, actorId, old, new)` (`Core/Audit/Services/AuditLogService.php:15`) into `audit_logs` (id, user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent, created_at, updated_at; plus `actor_type` which appears in the dev DB only because the booking migrations were applied there, it is not in `main`'s migrations).
- Display: labels in `Core/Audit/Support/ActivityLabels.php` (the `patient.*` block is at `:45-52`), plain-language sentences in `ActivityDescriptionResolver.php` (match table around `:99`; closest analogues `therapist.panel_theme_updated` and `therapist.reminder_timing_updated`).
- System Activity is **admin-side** (`SystemActivityAdminService`, `AdminTherapistActivityTab`). Therapists do not see it, so the therapist-visible signal must be the badge (A.8), not the log.
- Observation: existing `reminder.*` actions (47 `reminder.sent`, 6 `reminder.skipped_feature_gate`, 2 `reminder.armed` in dev) have no entry in `ActivityLabels`. Check how unlabelled actions render before adding `reminder.skipped_patient_opted_out`, and add a label for the new one regardless.

Proposed entries:
- `patient.appointment_reminders_updated`, label "Appointment Reminders Updated". old/new `{appointment_reminders_enabled: bool}`, new also carries `source` (`therapist|patient|guardian`), `pending_reminders_cancelled` (int), `reminders_rearmed` (int).
- Sentences: "{actor} turned off appointment reminders for {patient}." / "{actor} turned on appointment reminders for {patient}." / when actor is the patient: "{patient} turned off their own appointment reminders."
- `reminder.skipped_patient_opted_out`: "A reminder was not sent because the patient has appointment reminders turned off." Batch runs once per therapist per day inside the 24h window, so audit noise is bounded.

## A.8 Where the state should be visible to the therapist

1. Patient profile header (`profile.blade.php` header row near `:316`): a small "Reminders off" badge beside the name/actions (only when off).
2. 3-dot menu (`profile.blade.php:343-361`, items `Appointment chain`, `Export record`, then activation items): new item with label that flips: "Turn off appointment reminders" / "Turn on appointment reminders". Place after "Export record". Use a confirm step (turning off cancels pending reminders; turning on may send a catch-up).
3. Appointment detail modal: `Filament/Physio/Support/AppointmentDetailPayload.php` already builds patient name/phone/url (`:37-91`); add a `remindersEnabled` field and a "Reminders are off for this patient" line.
4. Booking modal on the profile page (`ManagesPatientAppointmentBooking`) and calendar booking (`ManagesAppointmentBooking`): a one-line notice at create time.
5. Calendar event chips (`Appointments.php` payload): optional small icon. Lower priority.
6. Patient list: optional, same spirit as the recent "show guardian contact in patient list" commit.

## A.9 Booking-appointment branch conflicts (notes only)

`origin/booking-appointment` is 747 files / ~62k lines ahead of `main`. Overlapping files with this work:
- `AppointmentReminderService.php`: adds a constructor param (`WhatsAppVariableSanitizer`), a new `invalidateKeepingClaim()` (cancel paths that must not wipe an in-flight claim, "spec 13.8, edge 38"), and rewrites `sanitizeReminderVariables`. Our three gate call sites are in different hunks (`arm`, `queueForFixedTimeBatch`, `send`), so textual conflict is unlikely but the constructor and neighbouring lines will need a manual merge.
- `AppointmentService.php`: touched by that branch (cancel paths likely use `invalidateKeepingClaim`). A bulk-clear for opt-out should use `clearJobIdUnlessClaimed` for the same reason.
- `AppointmentDetailPayload.php`, `PatientActivityEntityResolver.php`, `Filament/Physio/Patients/Pages/PatientCaseDetail.php`: also touched.
- New migrations all dated 2026_10_03 to 2026_10_05; `appointment_schedules.source` and `audit_logs.actor_type` come from there. Booking creates appointments with a `source`; patient-booked appointments will go through `arm()` and therefore the same gate. Confirm with the booking spec whether a patient who opted out of reminders should still get a booking-confirmation message (that would be a separate, non-reminder message and must not be gated by this flag).
- Dev DB already has the booking migrations applied, so the dev schema is ahead of `main`.

## A.10 Risks and edge cases

- Gap 1 and 2 in A.1: easy to put the gate only in `arm()` and miss the batch and the job.
- Race: toggle off while a send is claimed (`reminder_job_id` has the claim prefix). Leave to that send; at most one more reminder goes out. State this in the confirm text or accept it.
- Guardian recipient: opt-out is per patient row, so it covers the guardian recipient. Decide whether the guardian can change it.
- Opt-out by the patient then silently re-enabled by the therapist = consent problem (Open Question 3).
- Multi-therapist patient: `Patient::user->patient` (singular) is used by `PatientThemeSelector`; do not copy that, use `selectedPatientId`.
- Catch-up reminder on turn-on (A.5).
- Guest appointments (`patient_id` null) never get reminders today; unaffected.
- Tests: scope to the changed feature only (per your preference). Pest does not run Alpine, so the header menu item needs the jsdom harness, not Pest.

## A.11 Open questions for Najdi (Part A)

1. Confirm the missing `reminder-flow-spec-gap-audit.md` (path or paste) so I can validate window rules.
2. Flag per therapist-patient relationship (`patients`, my recommendation) or per person (`users`, one patient opt-out silences all their therapists)?
3. If the patient (or guardian) turned reminders off, may the therapist turn them back on? Options: allow with a warning; block; or allow and record who. This decides whether we need `appointment_reminders_changed_by_role`.
4. On turn-on, should appointments already inside 24h get a catch-up reminder (about 10 min later), or should turn-on only apply to appointments outside the 24h window?
5. May a guardian toggle this for a minor from the Patient panel?
6. Copy: exact wording for the badge, the menu items and the Patient panel toggle (and Arabic/Lebanese localisation if the Patient panel is localised).

---

# PART B. Download exercises as PDF

## B.1 Where the Exercises section actually is, and what it supports

Correction to the brief: the "Exercises" section with **Create exercise** and **Add Exercise** is not on the patient profile page. It is on the **session detail page** inside the case, rendered by `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` (header and buttons `:376-408`, table `:430-600`), backed by `Filament/Physio/Patients/Livewire/CaseSessionPanel.php` and the concern `Concerns/ManagesSessionPanelExercises.php`.

- Scope of that table is **one session** (`workout_sessions` row, linked to a case via `injury_id`). It lists `session_exercise` rows for that session only.
- No filters, no status, no selection checkboxes. Only pagination (`exercisePerPage`, `paginatedExercises`). Count shown as "N exercises" (`:~425`).
- Columns shown: #, Exercise, Sets, Reps, Weight and Notes (both hidden below the `xl` breakpoint), Duration, Actions. Create/Add buttons are hidden when the case is closed (`@unless ($isCaseClosed)`, `:394`). A PDF button should stay visible on closed cases.

So "the patient's assigned exercises" in the brief maps to either this session or to a wider scope (case or whole patient), which needs a decision (B.6, Open Question 1).

## B.2 Data model

**`exercise`** (library; model `Domains/Exercises/Models/Exercise.php`). Column names include real typos; they are the actual names:

| Column | Type | Notes |
|---|---|---|
| id, user_id (nullable owner), name, desc, instructions | | `desc` = description, `instructions` = steps. 16/19 dev rows have both filled |
| target_munscle (sic), body_area, difficulety_klevel (sic), equipment_needed | varchar(255) | |
| video_url | varchar(2048) | external link; 2/19 filled |
| is_active, is_default, source_exercise_id | | library flags / import source |
| created_at, updated_at | | |

**`session_exercise`** (assignment; model `Domains/Sessions/Models/SessionExercise.php`):

| Column | Type | Notes |
|---|---|---|
| id, session_id, exercise_id | | |
| sets, reps | int | UI limits 1-20 / 1-500 |
| weight | numeric | UI treats as kg |
| duration_seconds | int | UI limits 1-86400 |
| eequipment (sic) | varchar(255) | essentially unused (2/204 rows); not shown in the table |
| notes | text | max 1000 in the edit row |
| created_at, updated_at | | |

**Not stored anywhere:** frequency, rest, side/laterality, tempo, hold time, ordering position, per-assignment instructions. The brief asks for "frequency" and "anything else": it **does not exist** in the schema. The PDF must not invent it. Options: omit, or a later migration (out of scope here; Open Question 3).

Related tables: `exercise_documents` (exercise_id, file_path, file_name, file_type, category, file_size, formatted_file_size, file_hash, uploaded_by), `exercises_image` (legacy, **0 rows**, only referenced by import/backfill code), `therapist_exercise_pins`, `therapist_exercise_visibility`.

Row counts (dev): exercise 19, session_exercise 204, exercises_image 0, exercise_documents 3 (all PDFs, no images in dev).

## B.3 Media: storage, URLs, and whether DomPDF can load them

- Live image source is `exercise_documents` (category/extension `jpg|jpeg|png|webp`, `ExerciseDocumentCategoryResolver::IMAGE_EXTENSIONS`), exposed as `Exercise::coverImageDocument` (newest image, `Exercise.php:~70`). `exercises_image` is legacy.
- Bucket: Cloudflare R2 `theralink-documents` (`config/filesystems.php:64-69`, `FILESYSTEM_CLOUD=r2`), **private**. Access is via signed temporary URLs: `ExerciseImageStorage::temporaryUrl` (`Exercises/Support/ExerciseImageStorage.php:18`, default 5 min; list cards cache 12 min). Keys are normalised by `PatientDocumentStorage::normalizePath`. Library images are uploaded by `UploadExerciseDocumentFileAction::executeForLibraryImport` using `R2PathBuilder::exerciseLibraryDocumentPath`; user uploads use `exerciseDocumentPath(userId, exerciseId, ext)`.
- Source library images: `public/data/exercises/images_animated_webp/` (1096 files, 54 MB total, about 49 KB each), **animated WebP**.
- DomPDF config (`config/dompdf.php`): `enable_remote = false`, `chroot = base_path()`. Signed R2 URLs will **not** load. Required approach: read bytes from the disk (`PatientDocumentStorage::disk()->get(path)`) and embed as `data:` URIs, exactly like `ExportLogoHelper::logoDataUri()` does for the logo.
- **Animated WebP problem (verified):** in the container, GD has WebP support but `imagecreatefromwebp()` returns `false` on `0001.webp` (animated). No Imagick, no `dwebp`, `webpmux`, `ffmpeg`, ImageMagick, python or weasyprint in the container. So library images cannot be fed to DomPDF as-is.
- **Spike (stdin only, nothing written):** extract the first `ANMF` frame payload from the RIFF container and re-wrap it as a static `RIFF....WEBP` file in pure PHP. Result on the first 60 library files: **60/60 decoded by GD**, no frame offsets, average still about 4.3 KB. So a still-frame extractor (about 30 lines) is feasible with no new dependency. Caveat: tested on the local source files, not on the R2 copies (they should be byte-identical imports), and not yet visually reviewed.
- Size impact: with first-frame stills (optionally re-encoded to JPEG q80 via GD) roughly 5-20 KB per exercise, +33% for base64. A 30-exercise PDF is well under 1 MB for images. Cache per `exercise_id` so repeats are embedded once. User-uploaded jpg/png embed directly (cap longest side, for example 600 px, before embedding, to bound size).
- Dev data has no image documents, so image rendering cannot be eyeballed on dev rows. A placeholder is required anyway for exercises without images (and for PDF-only documents).
- `video_url`: print as text/link only. PDF-category documents: list by file name or omit.

## B.4 Existing PDF pipelines and recommendation

- Library: `barryvdh/laravel-dompdf ^3.1` (dompdf v3.1.5). WeasyPrint: **not installed and not referenced** anywhere in the repo. Do not introduce it.
- Export record (the one on the same page): menu item -> `openExportModal()` (`profile.blade.php:184, 346`) -> modal `partials/export-modal.blade.php` -> POST `filament.physio.exports.patient-record` -> `PhysioExportController::patientRecord()` -> `RequestPhysioExportAction` (creates `physio_export_requests` row, logs `physio.export_requested`, rejects a second concurrent export) -> `GeneratePhysioExportJob` (queue `exports`, tries 1, timeout 1800) -> `GeneratePhysioExportAction::execute` (`:54`, match at `:62-74`, `generatePatientRecord` `:139-160`) -> `ExportPatientRecordAction` -> `Pdf::loadView('exports.patient-record')` -> private R2 upload (`R2PathBuilder::physioExportPath`), 48h expiry, bell-notification download (`physio.export_downloaded` logged). Prior UX concerns about the "queued" toast are in `export-download-ux-audit.md`.
- Shared Blade partials: `exports/partials/base-styles` (DejaVu Sans), `arabic-text`, `document-header`, `logo`, `footer-confidential`, `footer-fixed`.

Recommendation: **reuse DomPDF and the Physio export pipeline.** New `PhysioExportType::ExerciseProgramPdf` case (also `label()`, `extension()`, `mimeType()`), a `generateExerciseProgram` method next to `generatePatientRecord`, a new `Exports`/`Exercises` Action that returns a `DomPdf`, and a new view `resources/views/exports/exercise-program.blade.php` built from the existing partials. Gains: tenancy checks, audit rows, R2 expiry and notification for free.

Trade-off to decide (Open Question 2): the pipeline is asynchronous (toast then bell download), which is clumsy when the therapist wants to download and send immediately. A single session is small, so a synchronous `ExportResponse::streamPdf()` (`Core/Export/ExportResponse.php:23`, already exists) would be faster for the user but would need its own audit entry and authorization. I lean to the pipeline for consistency unless immediacy matters more.

## B.5 Branding available for the header/footer

- Therapist name: `User::fullName()`; reminders use `therapist_profiles.reminder_display_name` as an override (`TherapistProfilePresenter`, used in `buildReminderVariables`, `AppointmentReminderService.php:~793-880`). Reuse the same resolver so the PDF matches what the patient sees in WhatsApp.
- `therapist_profiles`: `license_nb`, `clinic_address`, `type`, `currency`, `timezone`. There is **no clinic-name column and no therapist logo column**. (`title` exists in the dev DB only because of a booking-branch migration; do not rely on it on `main`.)
- Clinic info lives in `therapist_locations`: `name`, `address`, `phone`, `maps_url`, `latitude`, `longitude`, `is_default` (soft-deleted rows exist). Reminders already pull location name/address/phone via `TherapistLocationService` + `formatClinicContactPhoneVariable`; reuse for the footer contact (default location, else profile `clinic_address`, else therapist `users.phone`).
- Logo: only the TheraLink wordmark `public/Images/pdf-logo.png` via `ExportLogoHelper::logoDataUri()` (`Core/Export/ExportLogoHelper.php`). Same header as the other exports. A per-therapist logo would need new storage (out of scope).
- Phone formatting: `PhoneDisplayFormatter` (already used by reminders and detail payload).

## B.6 Arabic and fonts

- Dev data has **no Arabic** in `users` names, `exercise` name/desc/instructions, or `session_exercise.notes` (0 matches). Production data was not inspected; Lebanese patients make it likely.
- Infrastructure that already exists: `Core/Export/ArabicTextShaper.php` (ar-php glyph shaping + bidi reorder, because dompdf has no shaping engine), Blade directive `@arabicText` (`AppServiceProvider.php:118`), Amiri normal/bold fonts in `storage/fonts`, partial `exports/partials/arabic-text.blade.php` (font stack Amiri, DejaVu Sans). Base font is DejaVu Sans. The record/case reports already use this.
- Requirement: wrap **every** user-text field (patient name, exercise name, desc, instructions, notes, therapist name, clinic text) in `@arabicText`, and include the `arabic-text` partial.
- Known limitation of the pre-shaping approach (unverified for this layout): text is reordered into visual order before dompdf wraps lines, so a **long multi-line Arabic paragraph** (instructions) can wrap with lines in the wrong reading order, and mixed Arabic/Latin runs can misorder. Short fields (names, notes) are fine. Needs a rendering spike with real Arabic instructions in Phase 2 before promising RTL quality.
- Page direction: probably LTR page with per-field RTL spans (as existing exports). A fully RTL layout is a bigger change.

## B.7 Scope of export and recommended default

What the table supports today: rows of one session, pagination only, no status or filter, no selection. `exercise.is_active` is a library flag, not an assignment status.

Options:
- (a) **This session's exercises, all rows (not just the current page), in table order.** Matches the button's location and what the therapist sees. Recommended default.
- (b) All sessions of this case (dedupe by exercise, newest parameters win).
- (c) Whole patient across cases.
- (d) Selected rows: needs a new checkbox column; later.

The brief says "patient's assigned exercises" which sounds like (b) or (c); but the button lives in a session panel. Open Question 1. Also: assignment order has no column, so use `id` ascending (same as the list) and say so.

## B.8 Authorization, naming, logging

- Authorization: reuse `AuthorizesPhysioPatientAccess` (`authorizePatientOwnership`, `authorizeCaseBelongsToPatient`, `authorizeSessionBelongsToCase`, `PhysioCaseSessionGuard.php:21-45`). For the session scope, the Livewire panel already runs through `MountsAuthorizedSessionContext`. In the job, re-check ownership as `generatePatientRecord` does (`GeneratePhysioExportAction.php:141-142`). Never trust ids from the request payload.
- File naming convention today: `patient-record-{file_no}-{Y-m-d}.pdf`, `case-report-{caseId}-{Y-m-d}.pdf`. Proposal: `exercise-program-{file_no}-{Y-m-d}.pdf`. Avoid patient names in the file name (PHI, plus Arabic characters in filenames break some clients).
- System Activity logging: the pipeline already writes `physio.export_requested` and `physio.export_downloaded`. Add a type-specific description so the entry names the patient and session, for example "{actor} requested an exercise programme PDF for {patient}." (the physio export sentences are generic today, `ActivityDescriptionResolver.php:79`).

## B.9 Layout proposal

A4 portrait, DomPDF, DejaVu Sans plus Amiri fallback for Arabic.

- Header (existing `document-header` + `logo` partials): TheraLink logo left; right: "Exercise programme", patient name, therapist name, generated date, session date and case title.
- One block per exercise (use `div`s, not table cells, because dompdf splits table cells badly):
  - Row 1 (kept together with `page-break-inside: avoid`): image (about 45 mm square still, placeholder if none) on the left; on the right the exercise name, then chips for body area / target muscle / difficulty / equipment, then the parameters grid: Sets x Reps, Weight (kg), Duration (mm:ss from seconds), Notes. Print only the parameters that have values; do not print dashes for everything.
  - Row 2: description, then instructions as full-width text, `white-space: pre-line` equivalent (escape, then `nl2br`) so steps keep their line breaks. Video link as text when present.
- Long instructions: a block taller than a page cannot honour `avoid` in dompdf and will be clipped/overflow, so keep `avoid` on the header+parameters row only and let the instructions div break naturally across pages (`page-break-inside: auto`), with orphans/widows kept simple.
- Footer (fixed): clinic contact line (default location name, address, phone) + "Page x of y" via dompdf page script; a confidentiality line like `footer-confidential`.
- Truncation guard: a soft cap on exercise count and image bytes like `PatientRecordExportLimits`, fail-soft.

## B.10 Data gaps: dashes in the test rows

Confirmed: **empty data, not a rendering bug.**
- The table renders `{{ $ex->sets ?? '—' }}`, `reps`, `weight ? "x kg" : '—'`, `duration_seconds ? "x sec" : '—'`, notes limited to 30 chars else '—' (`case-session-panel.blade.php:~578-592`). Plain null-coalescing.
- DB (dev, 204 assignments): sets filled 202, reps 202, **weight 0, duration 0, notes 0**, `eequipment` 2. The two newest rows (ids 246, 247, session 142, exercises 1130/1131) have every parameter null; rows 242-245 hold 3 x 12. The Add Exercise modal inputs (`SessionExerciseLogModal`, `exerciseForm_sets = null`) are optional, so assigning without parameters is legal.
- Consequence for the PDF: the layout must degrade gracefully when sets/reps/weight/duration/notes are all empty (show name, image, instructions only), and Phase 2 testing needs fixture rows with every field filled, including Arabic text and an image.
- Also: exercise 1130/1131 have only PDF documents and no image, which exercises the placeholder path.

## B.11 Files to create/change (Part B)

Migration needed: **no** (nothing new is stored; the PDF is generated and, in the pipeline option, stored as a `physio_export_requests` row that already exists). Only if frequency/rest/side are wanted would a migration be needed (`session_exercise`: for example `frequency` varchar, `rest_seconds` int, `side` varchar), which I do not recommend adding without a product decision.

Create:
- `app/Domains/Exercises/Actions/ExportExerciseProgramAction.php` (builds the view data, returns `DomPdf`)
- `app/Domains/Exercises/Support/ExerciseImageEmbedder.php` (R2 bytes -> still frame for animated WebP -> optional resize/JPEG -> data URI; per-exercise cache; placeholder)
- `resources/views/exports/exercise-program.blade.php`
- Tests for the action, the embedder (animated + static + missing file) and authorization

Change:
- `app/Domains/Exports/Enums/PhysioExportType.php` (new case, `label`, `extension`, `mimeType`)
- `app/Domains/Exports/Actions/GeneratePhysioExportAction.php` (match arm at `:62-74`, new generate method, file name)
- `app/Domains/Exports/Actions/RequestPhysioExportAction.php` and `DTO/RequestPhysioExportData.php` if the payload needs session/case ids
- `app/Http/.../PhysioExportController.php` plus the route registration in `app/Providers/Filament/PhysioPanelProvider.php` (a new POST route, same pattern as `patient-record`)
- `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` (button next to Create/Add, outside the `@unless ($isCaseClosed)` so it stays on closed cases)
- `app/Core/Audit/Support/ActivityLabels.php`, `ActivityDescriptionResolver.php` (+ tests)

## B.12 Risks and edge cases

- Animated WebP is not decodable by GD: without the first-frame extractor every library image is blank. This is the single biggest technical risk; the spike says it is solvable in pure PHP.
- Memory/time: GD decode + base64 for many images inside a queued job is fine; synchronous in a request would need a cap.
- R2 failures per image: must degrade to placeholder, never fail the whole PDF.
- Arabic multi-line wrapping order (B.6) unverified.
- Closed cases: PDF button must still be available.
- Sending the PDF "to the patient": the PDF is only downloaded. Sending is manual by the therapist, so the PDF carries therapist and clinic contact and no internal data (no clinical notes, no other patients, no internal ids). Check whether `exercise.user_id`/`is_default` or therapist-private notes could leak; session `notes`/`treatment` must **not** be printed.
- Export-pipeline UX friction (async toast) already flagged in `export-download-ux-audit.md`.
- Admin-owned vs therapist-owned exercises: `therapist_exercise_visibility` can hide a library exercise from a therapist, but an already-assigned row still resolves; confirm it should still print.

## B.13 Open questions for Najdi (Part B)

1. Scope default: this session only (my recommendation), all sessions of the case, or the whole patient? The "Exercises" section you described lives on the session page, not the profile page.
2. Immediate download (synchronous, simpler for the therapist, needs its own audit and cap) or the existing queued export pipeline (consistent, audited, but toast then bell)?
3. "Frequency" (and rest, side, tempo) is not stored anywhere. Omit from the PDF, or do you want these added as fields (separate migration and form work)?
4. Images: cover image only, or up to N images per exercise? Static first frame of the animation is what we can embed; is that acceptable for an animated demo?
5. Print `video_url` (as a link/QR) and list PDF attachments, or leave both out?
6. Language of the PDF labels (English only, or Arabic labels for Arabic-speaking patients)?
7. Should the PDF show the session date and case title, or only patient/therapist/date?

---

## Summary table

| | Feature A: reminder opt-out | Feature B: exercise PDF |
|---|---|---|
| Migration | Yes: `patients.appointment_reminders_enabled boolean not null default true` (optional `appointment_reminders_changed_by_role`) | No |
| Main gate / integration | `AppointmentReminderEligibility` called from `arm()`, `queueForFixedTimeBatch()`, `send()` | `PhysioExportType` + `GeneratePhysioExportAction`, new view, session panel button |
| Biggest risk | Gate placed only in `arm()` (batch and job skip it today) | Animated WebP images undecodable by GD (solvable: pure-PHP first frame, spike 60/60) |
| Blockers | Missing spec-gap audit; consent question | Scope decision; "frequency" does not exist |
