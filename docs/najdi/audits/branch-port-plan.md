# Branch port plan: backend work from `main` into `work/from-play`

Date: 2026-11-20
Branch: `work/from-play`. Analysed at `519cb8433`. HEAD is now `72963eee6` ("react update", your commit made during the analysis). That commit touches none of the files this plan cites. Its only backend files are `CaseSessionResource.php` and `PhysioSessionExercisesTest.php`, so every finding below still holds.
Status: Phase 1 only (read-only). Nothing has been ported, staged or committed. This file is the only change I made.

Sources were read with `git show`, `git diff`, `git log`, `git cat-file`, and `git archive origin/main` into the session scratchpad (outside the repo). No dump file was extracted: the archive covered `app config database routes tests lang .env.example env bootstrap/*.php` only.

**Working tree note.** The tree was not clean when Phase 1 started (you allowed that). After your commit `72963eee6`, it still has one modified file, `resources/js/spa/components/common/canvas/calendar/fullcalendar.css`, plus this untracked plan. Phase 2 does not start until the tree is clean and you say so.

---

## 0. Decisions needed before Phase 2

These change what gets ported. Steps that depend on them are marked in section 4.

| # | Decision | Why it matters | My recommendation |
|---|---|---|---|
| **D1** | **Which WhatsApp design this branch keeps.** (A) Keep this branch's design: Twilio, Meta and a log channel switchable by `WHATSAPP_PROVIDER`, with Meta sends logged in `whatsapp_messages`. (B) Adopt `main`'s design: Meta only, every send logged in `outbound_messages`, a send guard and budget, and a per-reminder timeline. | Item 5, the reminder log in item 6, and the `prune-whatsapp-reminder-log` schedule in item 7 are built on (B). Porting them onto (A) is a rewrite, not a port. (B) replaces working code here (rule 6). | **(B)**, but only as a sequence of small steps, each reviewed. If production runs `main`, its data is already in `outbound_messages`, and keeping (A) forks the log for good when this branch goes back to `main`. I cannot see production, so please confirm. |
| **D2** | If D1 = B: **remove Twilio** here too? (`main` removed it in `4d7b2e526`: channel, status callback route and controller, `twilio/sdk`, Twilio env keys.) | Twilio is this branch's default provider (`WHATSAPP_PROVIDER` defaults to twilio). Removing it changes working behaviour and a Composer package. | Remove it as a separate, last WhatsApp step, after Meta-only has been verified locally. |
| **D3** | **Sweep job (item 7):** additive only, or `main`'s refactor? `main` also rewrites `CloseAppointmentAtEndTimeAction::execute()` so the per-appointment job closes under a row lock. | The refactor changes how the existing auto-close job behaves (stronger locking, same outcome). The additive version leaves `execute()` untouched. | **Additive only.** Add `closeOverdue()` and the two repository methods, and keep `execute()` as it is. |
| **D4** | **Therapist leads pipeline (item 9):** yes or no. | About 45 domain files, 2 migrations that make `phone` nullable and add CHECK constraints, and new admin API endpoints that don't exist yet. | Your call. Backend only if yes. |
| **D5** | **Public 404 (item 10):** yes or no. If yes, also send guests to the localized home? | The `main` work is mostly Blade, CSS and a mini-game, all skipped under rule 4. The backend part is small and fixes a real gap (section 2, item 10). | Yes to the fallback route only. The guest home link would change `ErrorPageResponder` (an existing file), so only with your yes. |
| **D6** | Features found inside the `main` commits but **not in your item list**: maintenance mode, recent patients, therapist permission to edit patient identity (migration `2026_11_04_000001`), and the appointment-chain stats API. | They ride inside `ead2b22e5` and `4d7b2e526`, whose titles say "Add unit tests…". | Leave out for now. I list them so they are not lost (section 3). |

---

## 1. Facts this plan rests on

- **Two parallel Meta implementations.**
  - This branch got Meta in `177e2a57b` (2026-10-31, "Migrate WhatsApp delivery to Meta Cloud API and add appointment link codes"). `main` got it in `d9255c94b` (same day). They share a base: 45 files from `d9255c94b` are byte-identical here, including `MetaWhatsAppWebhookController`, `VerifyMetaWebhookSignature`, `MetaWebhookPayload`, `ProcessMetaWhatsAppWebhookJob`, `AppointmentLinkCode*` and `config/appointment_links.php`.
  - After that they diverged:
    - **Here:** `MetaWhatsAppChannel` writes to `WhatsAppMessageRepository` (`whatsapp_messages`, migration `2026_10_31_000001`, which `main` never had). Twilio still writes to `outbound_messages`. `AutomationServiceProvider` picks the log, Meta or Twilio channel by env.
    - **On `main`:** `MetaWhatsAppChannel` writes to `IOutboundMessageRepository` (`outbound_messages`, the "one log every message type is read from"). Every send goes through `GuardedMessageChannel` (shared budget). Twilio and `MESSAGE_CHANNEL=log` are gone.
  - Admin React pages here (`pages/admin/Dashboard.tsx`, `pages/admin/Analytics.tsx`) read `whatsapp_messages` through `AdminDashboardService` and `AdminDashboardCache`.
  - Both sides have the same template enum: `AppointmentReminder`, `AppointmentReminderPrivate`, `SubscriptionExpiry`, `LoginReady`, `AccountLocked`, `AccountActivation`, `VerificationCode`, `BookingConfirmed`. So booking's templates exist on both.
- **Commit titles on `main` are misleading.**
  - `ead2b22e5` ("Add unit tests for…") adds 143 core files: the whole reminder log, the sweep command, maintenance mode, recent patients, patient-identity permission, SSR bootstrap documents and four migrations.
  - `4d7b2e526` ("Add feature tests for WhatsAppMessages page") removes Twilio, adds the orphan-events table, the `outbound_messages` detail columns and the log backfill command.
  - Item lists below name these commits wherever files come from them.
- **`afb215882` is not needed by anything in this plan.** `347869bfe` and `37e2ee2b8` do descend from it, which is why they are hand-copied, not cherry-picked (item 3). Everything else is either a single-commit cherry-pick whose parent chain doesn't matter (`7493ae970` touches one test line), or files copied by hand.
- **Correction to the audit.** `app/Core/Spa/PhysioFeatureLock.php` does not exist on `main` or on any ref. That path came from `git merge-tree`'s directory-rename detection. The real file is `app/Filament/Physio/Support/PhysioFeatureLock.php` (Filament, item 11).

---

## 2. Items

### Item 1: CI timezone fix (`7493ae970`)

- **Source:** `origin/fix/ci-appointment-clock-zone`, `main`, `dev`. Commit `7493ae970` (ali, 2026-10-25).
- **Files:** `tests/Unit/Domains/Appointments/Services/AppointmentClockTest.php`. One line: `'US/Eastern'` becomes `'America/New_York'`. This branch still has `'US/Eastern'` at line 126.
- **Skipped:** nothing.
- **Already here:** the test, with the old zone.
- **Migrations, config, env, schedule:** none.
- **Tests:** `AppointmentClockTest`.
- **How:** `git cherry-pick -n 7493ae970` (`-n` so nothing is committed). Parent is `b018f888e`, and it does not depend on `afb215882`.
- **Risk:** none.

### Item 2: Deploy base image pull (`b018f888e`)

- **Already here. Skip.** Both `.github/workflows/deploy.yml` (lines 64 and 83) and `deploy-staging.yml` (lines 66 and 85) already have `pull: true` on both build steps. `docs/[11] Deployment/php-8.4.27-security-patch.md` is also already here.

### Item 3: Dump untracking and `.gitignore` (`347869bfe`, `37e2ee2b8`)

- **Source:** `347869bfe` (parent `7493ae970`) and `37e2ee2b8` (parent `d9255c94b`). The two commits make the same change.
- **They do depend on `afb215882`.** Both have it as an ancestor, and each commit deletes the two dump files that `afb215882` added. Those files don't exist here, so a cherry-pick would stop on a modify/delete conflict. **Do not cherry-pick either one.**
- **Already here:** `.gitignore` line 67 already ignores `theralink-prod-*`. No dump is tracked (`git ls-files` shows no `.sql` and no `theralink-prod*`), and none is on disk at the repo root.
- **What to bring (by hand):** the three missing ignore lines, under the existing "Production data dumps" block:
  ```
  /*.sql
  /*.sql.gz
  /*.dump
  ```
- **Risk:** none. Only root-level patterns, so `database/` SQL stays trackable.

### Item 4: The 12 migrations

None of the 12 tables, columns or indexes exists here under another migration. I searched every migration on this branch for each name.

| Migration (exact name from `main`) | Adds | Already here? | Feature that uses it | Goes with step |
|---|---|---|---|---|
| `2026_11_01_000001_add_meta_columns_to_outbound_messages_table` | `outbound_messages`: `provider` (default `twilio`), `context_type`, `context_id`, `error_title`, `read_at`, `provider_sid` widened to 191, index `outbound_messages_context_index` | No. The same columns exist on `whatsapp_messages` (`2026_10_31_000001`), a different table | Unified log (D1 = B) | S8 |
| `2026_11_02_000001_add_recipient_hash_to_outbound_messages_table` | `outbound_messages.recipient_hash` char(64), index `outbound_messages_created_recipient_index` | No (on `whatsapp_messages` only) | Send budget, recipient window | S8 |
| `2026_11_02_000002_add_whatsapp_account_state_to_admin_settings_table` | `admin_settings`: `whatsapp_messaging_limit`, `whatsapp_quality_rating`, `whatsapp_account_checked_at` | No. Its `->after('whatsapp_reminders_enabled')` column exists here | Quality check, messaging limit | S6 |
| `2026_11_04_000001_add_can_edit_patient_identity_to_therapist_profiles_table` | `therapist_profiles.can_edit_patient_identity` boolean | No, and the feature isn't here | Patient-identity permission (D6, out of scope) | not planned |
| `2026_11_04_100001_create_appointment_reminder_messages_table` | Table `appointment_reminder_messages` (reminder timeline, 55 columns, 7 indexes; FKs to `appointment_schedules`, `users`, `patients`, `therapist_locations`, all present here) | No | Reminder log | S10 |
| `2026_11_04_100002_create_appointment_reminder_message_events_table` | Table `appointment_reminder_message_events` (FK `message_id`, `dedupe_key` unique) | No | Reminder log | S10 |
| `2026_11_04_100003_create_appointment_link_clicks_table` | Table `appointment_link_clicks` | No | Reminder log (map and contact link clicks) | S10 |
| `2026_11_05_000001_add_detail_columns_to_outbound_messages_table` | `outbound_messages`: `error_message`, `error_details`, `pricing_category`, `billable`, `last_status_at`, `button_taps`, `last_button_text`, `last_button_at`, `backfill_key` (unique) | No | Unified log | S8 |
| `2026_11_05_000002_create_whatsapp_orphan_events_table` | Table `whatsapp_orphan_events` | No | Webhook events with no matching send | S8 |
| `2026_11_14_000001_add_therapist_appointment_index_to_appointment_reminder_messages_table` | Index `arm_therapist_appointment_index` (raw `CREATE INDEX IF NOT EXISTS … DESC NULLS LAST`, Postgres) | No | Therapist reminders page reads | S10 |
| `2026_11_15_000001_add_pipeline_fields_to_therapist_leads_table` | `therapist_leads`: `type`, `city`, `region`, `instagram_handle`, `website`, `followers`, `found_at`, `external_id`, `import_batch`. Makes `phone` and `phone_digits` nullable. Partial unique index on `instagram_handle`. CHECK `therapist_leads_phone_or_instagram` | No. Here `phone` and `phone_digits` are NOT NULL (`2026_09_12_000001`) | Leads pipeline (D4) | S13 |
| `2026_11_15_000002_add_email_to_therapist_leads_table` | `therapist_leads.email`, partial unique index. Replaces the CHECK with `therapist_leads_has_contact` | No | Leads pipeline (D4) | S13 |

Rules applied: exact file names, no edits, no squash. Each migration travels with the step whose code uses it, so no table lands empty and unread.

Also noted: `2026_11_10_000001_add_referral_detail_columns_to_injuries_table` is already here, byte-identical to `main` (blob `eb7929f5…`, added in `946d5343e`). See item 8.

### Item 5: WhatsApp Meta work (`d9255c94b`, `2622fa49c`, `e512df8a3`, `ee91205bf`)

I classified all 224 file touches across the four commits against this branch:

- **45 already identical here:** the shared base from item 1 of section 1. Nothing to do.
- **109 differ here:** both sides kept working on them after the split.
- **67 absent here:** new on `main`.
- **4 Filament files:** skipped.

**New on `main` (absent here), backend:**

| Area | Files |
|---|---|
| Commands | `WhatsAppTestTemplateCommand`, `WhatsAppCheckTemplatesCommand`, `WhatsAppCheckQualityCommand` |
| Client contract | `Interface/Clients/IMetaWhatsAppClient`. This branch uses the concrete `MetaGraphWhatsAppClient`, which has only `sendTemplate` and `sendText`. `main`'s client adds `messageTemplates()` and `phoneNumberQuality()` |
| Send guard and budget (`e512df8a3`) | `Channels/GuardedMessageChannel`, `Channels/QueueingMessageChannel`, `Interface/Channels/IQueueableMessageChannel`, `Services/WhatsAppSendBudget`, `Repositories/WhatsAppRecipientWindow` with `Interface/Repositories/IWhatsAppRecipientWindow`, `Jobs/SendQueuedWhatsAppJob`, `Jobs/Concerns/DefersWhatsAppSends`, `Support/WhatsAppBackoff`, `Support/WhatsAppMessagingLimit`, `Support/WhatsAppRecipientHash`, DTOs `WhatsAppFailedSend`, `WhatsAppQueuedAudit`, `WhatsAppSendDecision`, `WhatsAppSendReceipt`, enums `WhatsAppDeferralReason`, `WhatsAppSendClass`, `WhatsAppSendOutcome`, `Exceptions/WhatsAppSendDeferred` |
| Account alerts | `Actions/CheckWhatsAppQualityAction`, `Actions/HandleWhatsAppAccountEventAction`, `Jobs/CheckWhatsAppQualityJob`, `Services/WhatsAppAdminAlertService`, `Notifications/Events/System/WhatsAppAdminAlert` |
| Bidi-safe parameters (`2622fa49c`) | `Support/UnicodeIsolate` |
| Config | `config/whatsapp.php` (all tunables as code defaults, no env) |
| Migrations | `2026_11_01_000001`, `2026_11_02_000001`, `2026_11_02_000002` |
| Tests | `WhatsAppTestTemplateCommandTest`, `WhatsAppCheckTemplatesCommandTest`, `WhatsAppCheckQualityCommandTest`, `GuardedMessageChannelTest`, `WhatsAppDeferredSendsTest`, `WhatsAppRecipientWindowTest`, `WhatsAppButtonTargetsTest`, `Support/WhatsAppSafetyTestHelpers`, unit `WhatsAppBackoffTest`, `WhatsAppSendBudgetTest`, `AutoReplyAnalyticsExclusionTest` |

**Overlap: the same file on both sides, changed differently.** The diff sizes below are HEAD compared with `origin/main`:

| File | Size | Nature |
|---|---|---|
| `Automation/Channels/MetaWhatsAppChannel.php` | +120 / −65 | **Conflict.** Here it records to `WhatsAppMessageRepository`. On `main` it records to `IOutboundMessageRepository`, dispatches `WhatsAppTemplateAccepted` and `WhatsAppTemplateRefused`, and uses `WhatsAppTemplatePayloadBuilder` |
| `Automation/AutomationServiceProvider.php` | +39 / −42 | **Conflict.** Here: Twilio `Client` singleton, and a log, Meta or Twilio match on env, plus a production guard on `MESSAGE_CHANNEL=log`. On `main`: always `GuardedMessageChannel(Meta)`, plus 6 bindings for the new interfaces |
| `Automation/Repositories/OutboundMessageRepository.php`, `Models/OutboundMessage.php`, `Interface/Repositories/IOutboundMessageRepository.php` | +185 / −30 and more | Here it is the Twilio log. On `main` it is the unified log: `recordAccepted`, `recordFailedSend`, status, button taps, backfill |
| `Automation/Actions/ProcessWhatsAppStatusAction.php`, `HandleInboundWhatsAppMessageAction.php` | +64 and +47 | Here they update `whatsapp_messages`. On `main` they update `outbound_messages`, the reminder timeline and orphan events |
| `Automation/Support/MetaWebhookPayload.php` | +143 / −8 | `main` parses more webhook shapes (account events, pricing, buttons). Mostly additive |
| `Automation/Clients/MetaGraphWhatsAppClient.php` | +95 / −24 | `main` adds the template list and quality calls, and an error shape. Additive, plus a constructor change |
| `Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php` | +34 / −3 | Identical at `d9255c94b`. `e512df8a3` adds account-event handling and `ee91205bf` adds logging of silent drops. Additive |
| `Http/Middleware/VerifyMetaWebhookSignature.php` | +9 | `ee91205bf`: logs rejected signatures. Additive |
| `Appointments/Services/AppointmentReminderService.php` | +175 / −59 | Here it reads `whatsapp_messages` for status. On `main` it reads the reminder log and the deferral path |
| `Automation/Services/NotificationDispatcher.php`, `Support/WhatsAppRecipientNumber.php`, `config/services.php` | various | `main` removes the Twilio config block (−52) and adds `whatsapp_test_phones` |
| `Analytics/Admin/Repositories/AdminMessagingAnalyticsRepository.php`, `AdminAnalyticsSnapshotRepository.php` | differs | Here they read both logs. On `main` they read `outbound_messages` only |
| Auth jobs (`DispatchAccountLockoutNotificationJob`, `DispatchPasswordResetOtpJob`, `SendLoginReadyMessageAction`, `NotifyAccountLockoutAction`) | differs | `main` routes them through the queueing channel with send classes (urgent or standard) |
| `docker/queue-workers.sh` | — | `main` adds 3 workers: `whatsapp-otp` ×1 and `whatsapp` ×2 |
| `phpunit.xml` | — | `main` excludes the `stress` group |

**Skipped in these commits:**

- Filament: `app/Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php`, `public/css/filament/Physio/Pages/settings.css`, `resources/views/filament/physio/pages/settings/partials/reminders-panel.blade.php`, `tests/Feature/Filament/Physio/ReminderPreviewProviderTest.php`.
- Blade: `resources/views/appointment-links/show.blade.php`, `resources/views/appointment-links/whatsapp-icon.blade.php`, `resources/views/components/appointment-reminder-preview.blade.php`. Check before skipping the first one: this branch serves `/map/{code}` and `/contact/{code}` through `AppointmentLinkController` (it differs), and I did not check which view it renders. I'll check in step S7.
- `env/.env.example`: stale (see section 5).
- Docs: `docs/najdi/audits/whatsapp-to-dev-plan.md`, `whatsapp-sending-safety-plan.md`. Can come later if you want them.

**Independent of D1** (works on this branch's design too):

- `ee91205bf`: skip Lebanese landlines (`WhatsAppRecipientNumber`, `PhoneNumberRules`, `AppointmentReminderRecipientResolver`), and log silent webhook drops (webhook controller, signature middleware, `MetaWebhookPayload`).
- `2622fa49c`: template check and test-template commands, `UnicodeIsolate`, sanitizer and redactor updates, and the `whatsapp_test_phones` allowlist.
- The quality check from `e512df8a3`: it needs the client interface, two client methods, the admin alert, one migration and one notification type.

**Only with D1 = B:** the guard, budget and deferral, the unified log, orphan events, and the queue-worker split.

**Env and config:**

- `WHATSAPP_TEST_PHONES` is env-specific and goes in `.env.example`. The `META_WA_*` keys and `META_APP_SECRET` are already here.
- `config/whatsapp.php` holds tunables only, so no env.
- If D2 = yes: remove `TWILIO_*`, `TWILIO_STATUS_CALLBACK_ENABLED`, `WHATSAPP_PROVIDER` and `MESSAGE_CHANNEL`.

**Schedule:** `whatsapp:check-quality` hourly (item 7).

**Risk: high for the D1 = B part.** It replaces the send path for OTP, activation, reminders, booking confirmation and subscription expiry. It also re-points the admin dashboard and analytics away from `whatsapp_messages`. Mitigation: one step per layer, with the full Pest suite after each.

### Item 6: Therapist WhatsApp reminders backend

- **Source:**
  - `ead2b22e5` (models, repositories, write actions, listeners, `WhatsAppReminderAdminService`, `PruneReminderMessageLogAction`, `PruneWhatsAppReminderLogCommand`, `config/whatsapp_reminder_log.php`, 3 migrations)
  - `4d7b2e526` (log refinements, `PruneWhatsAppOrphanEventsAction`, `WhatsAppMessageAdminService`, read repository)
  - `ce1ebe8cc` (`TherapistReminderLogService`, `ITherapistReminderReadRepository` with `TherapistReminderReadRepository`, row, step and count DTOs, `TherapistReminderLabel` and `TherapistReminderRange` enums, `TherapistReminderStatusMapper`, `TherapistReminderTracker`, `CancelTherapistUpcomingRemindersAction`, `ReconcileTherapistRemindersForPlanAction`, `RecordReminderMessageNotSentAction`, plan-change event, job and listener, `FeatureUpgradeHints`, migration `2026_11_14_000001`)
  - `e512df8a3` (quality command)
- **Exact files (about 60 core files):**
  - `Appointments/Models/{AppointmentReminderMessage, AppointmentReminderMessageEvent, AppointmentLinkClick}`
  - `Appointments/Repositories/{AppointmentReminderMessageRepository, AppointmentReminderMessageReadRepository, AppointmentLinkClickRepository, TherapistReminderReadRepository}` with their interfaces
  - `Appointments/Actions/{ApplyReminderMessageStatus, CloseReminderMessage, Record*ReminderMessage* (×6), RecordReminderButtonReply, RecordAppointmentLinkClick, PruneReminderMessageLog, CancelTherapistUpcomingReminders, ReconcileTherapistRemindersForPlan}Action`
  - `Appointments/Listeners/{ApplyReminderMessageStatus, RecordReminderButtonReply, RecordReminderMessageAccepted, RecordReminderMessageRefused, ReconcileRemindersOnPlanChanged}Listener`
  - `Appointments/Support/{ReminderMessageLogGuard, ReminderMessageSnapshot, ReminderMessageStatusResolver, TherapistReminderStatusMapper, TherapistReminderTracker}`
  - `Appointments/Enums/{ReminderMessageEventType, ReminderMessageStatus, TherapistReminderLabel, TherapistReminderRange}`
  - `Appointments/Services/{TherapistReminderLogService, WhatsAppReminderAdminService}`
  - `Appointments/Policies/AppointmentReminderMessagePolicy`
  - `Automation/Events/{WhatsAppButtonReplied, WhatsAppStatusReceived, WhatsAppTemplateAccepted, WhatsAppTemplateRefused}`
  - `Automation/Actions/{ProcessWhatsAppButtonReply, PruneWhatsAppOrphanEvents}Action`
  - `Subscriptions/Support/FeatureUpgradeHints`
  - `Core/Support/PeriodPresetRange`
  - `Console/Commands/PruneWhatsAppReminderLogCommand`
  - `config/whatsapp_reminder_log.php`
  - Hooks into `SendAppointmentReminderJob`, `AppointmentReminderService`, `MetaWhatsAppChannel`, `ProcessWhatsAppStatusAction` and `AppointmentLinkController` (these are the overlapping files from item 5).
- **Skipped:**
  - Filament: `app/Filament/Physio/Pages/Reminders.php`, `resources/views/filament/physio/pages/reminders.blade.php`, the Admin `WhatsAppMessages` page and its views and tests, and `RemindersPageTest`.
  - Data command: `BackfillWhatsAppReminderLogCommand`, later renamed `WhatsAppBackfillLogCommand` with `BackfillReminderMessageLogAction` (listed in section 3).
- **Already here:** the reminder send path (`AppointmentReminderService`, `SendAppointmentReminderJob`, `QueueFixedTimeAppointmentRemindersAction`, the rearm actions, `ReconcileStuckReminderClaimsService`) and the reminder settings in React (`settings/RemindersTab.tsx`). There is no per-reminder timeline and no therapist read model.
- **Not on `main` either:** an HTTP endpoint for the therapist reminders page. `main` serves it from the Filament page. Porting means adding a new `Api/Physio` controller and route that call `TherapistReminderLogService`. That is new code, not a port, and I will show it separately in the diff.
- **Migrations:** `2026_11_04_100001`, `100002`, `100003`, `2026_11_14_000001`.
- **Config:** `config/whatsapp_reminder_log.php`, with all tunables as code defaults.
- **Env:** none.
- **Schedule:** `prune-whatsapp-reminder-log` daily at 03:45 (item 7).
- **Tests:** `WhatsAppReminderLogCaptureTest`, `WhatsAppReminderLogWebhookTest`, `WhatsAppReminderLogCommandsTest`, `TherapistReminderLogTest`, `PatientAppointmentRemindersTest` (modified), unit `AppointmentReminderMessagePolicyTest`, `TherapistReminderStatusMapperTest`, `TherapistReminderTrackerTest`, `FeatureUpgradeHintsTest`.
- **Depends on D1 = B.** The log is written from the unified-log channel events. Under D1 = A this item is a rewrite onto `whatsapp_messages` and is not planned.
- **Risk:** high. It hooks into the live send and webhook path.

### Item 7: Scheduled commands

| Entry on `main` | Command | Depends on | Step |
|---|---|---|---|
| `sweep-overdue-appointments`, every `appointments.auto_close_sweep.every_minutes` (5) | `theralink:sweep-overdue-appointments` | Self-contained (see below) | **S4** |
| `whatsapp-check-quality`, hourly, `withoutOverlapping`, `onOneServer` | `whatsapp:check-quality` | Item 5 quality pieces, migration `2026_11_02_000002` | S6 |
| `prune-whatsapp-reminder-log`, daily 03:45 | `theralink:prune-whatsapp-reminder-log` | Item 6 tables and actions | S10 |
| `clean-livewire-tmp` | — | Livewire | **skipped** |

**Sweep detail (S4):**

- **New files:** `app/Console/Commands/SweepOverdueAppointmentsCommand.php`, `app/Domains/Appointments/Actions/SweepOverdueAppointmentsAction.php`, `config/appointments.php` (`every_minutes` 5, `batch_size` 200, `cutoff` `2026-11-05 00:00:00`, `cutoff_timezone` `Asia/Beirut`), and `tests/Feature/Domains/Appointments/AutoCloseSweepTest.php`.
- **Changes to existing files, additive only (D3):** in `AppointmentRepository`, add `completeIfScheduled(int, Closure)` (row-locked) and `eachScheduledBetweenDates(...)`. In `CloseAppointmentAtEndTimeAction`, add `closeOverdue()` plus an `IAppointmentClock` constructor dependency. `execute()` stays as it is unless you choose the refactor.
- `routes/console.php` gets one entry. `IAppointmentClock::practiceZone()` and `endAt()` already exist here.
- **Behaviour once deployed:** it completes Scheduled appointments whose end falls in `[cutoff, now)` and whose own close job was lost. It writes appointment statuses, so I will not run the command. The test runs on the test database only.

### Item 8: Injuries referral detail columns (`4aa8c470d`)

- **Already here:**
  - The migration (byte-identical).
  - `Injury` model, `UpdateCaseReferralBackgroundAction`, `UpdateCaseReferralBackgroundData` and their unit test (all identical).
  - `InjuryService::updateReferralBackground()` writes `referral_diagnosis`, `family_history` and `referral_medication` (identical hunk).
  - The patient-profile rules and section attributes cover the new fields, with more references here than on `main`.
  - React print `PatientRecord.tsx` shows them.
- **Missing (3 small hunks, by hand):**
  - `app/Core/AgenticAi/Services/CaseAgentContextAssembler.php`: add `referral_diagnosis`, `family_history` and `referral_medication` to `caseDetails()`. Today it reads them from the patient, not the case.
  - `app/Domains/Exports/Actions/GenerateTherapistExportAction.php`: per-case JSON fields `referred_by_dr`, `date_of_referral`, `referral_diagnosis`, `chief_complaint`, `past_medical_history`, `family_history`, `general_health_status` and `referral_medication`.
  - `app/Core/Audit/Presentation/ActivityPresenterRegistry.php`: add `family_history`, `referral_medication`, `referral_diagnosis` and `past_medical_history` to the long-text field list.
- **Skipped:**
  - `UpdateCaseRules::detailReferralRules()`: Filament modal prefix `caseReferralEdit_*`, so check first. React may use its own rules.
  - Filament pages and views.
  - Blade export views. This branch prints with React.
  - `CaseReferralBackfillService` and `BackfillCaseReferralDataCommand` with its test: a data command (section 3).
- **Tests:** `GenerateTherapistExportActionTest` (differs here, so I'll merge the hunk only), `InjuryEncryptionTest` (differs, so I'll check first).
- **Risk:** low.

### Item 9: Therapist leads pipeline (`d6378737c`, `ffc0900e5`). **Needs your yes or no (D4).**

- **Backend to bring:**
  - Under `app/Domains/PublicIntake/TherapistLeads/`: 38 new files (actions: bulk delete, bulk update, delete, export, import, follow-up, status. DTOs ×13, enums ×3, exceptions ×3, `Exports/TherapistLeadsExport`, interfaces ×3, `Providers/TherapistLeadsServiceProvider`, `Services/TherapistLeadImportService`, support ×15 including the XLSX reader and normalizers).
  - 13 changed files here: `Create`/`UpdateTherapistLeadAction`, their DTOs, the filter DTO, `TherapistLeadSource`, `TherapistLead` model, policy, repository, `TherapistLeadPhone`, the link listener, `BackfillTherapistLeadLinksCommand`, and `AdminTherapistAnalyticsRepository`.
  - Also `config/therapist_leads.php`, `bootstrap/providers.php` (+1 provider), and the audit labels and catalog.
- **Already here:** `CreateTherapistLeadAction`, `UpdateTherapistLeadAction`, `AdminLeadController` (index, store, update, destroy at `routes/api.php:232-235`) and the React admin `pages/admin/Leads`.
- **New code needed:** API endpoints for import (preview and commit), export, bulk update and delete, status, follow-up, and stats. `main` served these from the Filament `Leads` page.
- **Migrations:** `2026_11_15_000001`, `2026_11_15_000002`. They make `phone` nullable and add CHECK constraints, so existing rows must have `phone_digits` (they do here: NOT NULL).
- **Skipped:** `app/Filament/Admin/Pages/Leads.php`, 10 Blade partials, CSS, `LeadsPageTest`.
- **Tests:** `TherapistLeadActionsTest` (differs), `TherapistLeadBulkActionsTest`, `TherapistLeadImportTest`, `TherapistLeadRepositoryTest`, `AdminAnalyticsSectionsTest` (differs).
- **Risk:** medium. It changes the shape of the existing lead API (nullable phone, email uniqueness).

### Item 10: Public 404 and guest redirect (`fd9b65659`, `48956d846`). **Needs your yes or no (D5).**

- **What `main` has:**
  - `NotFoundFallbackController`: answers 405 for a path that exists under another verb, otherwise 404.
  - `Route::fallback` plus `Route::match([POST, PUT, PATCH, DELETE, OPTIONS], '{fallbackPlaceholder}')` in `web.php`.
  - `app/Core/ErrorPages/NotFoundPageContext` (role-aware links, guest link to the localized home, mini-game timings).
  - `config/not_found_page.php` (stretch timer and spine-puzzle tunables).
  - The Blade 404 page with two partials, `public/css/errors-404.css` and `public/js/errors-404.js`.
- **What this branch has:**
  - No fallback route.
  - 404 pages are React (`resources/js/site/pages/ErrorPage.tsx`) through `app/Http/Errors/ErrorPageResponder`, which passes `signedIn` and `homePath`.
  - **Gap:** a URL that matches no route never runs the `web` middleware, so `ErrorPageResponder::user()` finds no session, and the React 404 always shows the signed-out version. `main`'s fallback route exists to fix exactly this.
- **Proposed backend port, if yes:**
  - `NotFoundFallbackController`, the two routes at the end of `web.php` (after all area files), and `tests/Feature/Errors/NotFoundPageTest.php`, adapted to assert the React page's props rather than Blade output.
  - Guest localized home is optional: it would set `homePath` for guests in `ErrorPageResponder`, which changes an existing file.
- **Skipped:** the Blade views, CSS, JS and `config/not_found_page.php` (all UI for the Blade mini-game, rule 4). `NotFoundPageContext` is mostly the game, so skipped too.
- **Risk:** low to medium. A fallback route changes how every unmatched URL is handled. It must come after `panels.php`'s `/{path}` SPA routes, and it must not swallow `/api` 404s, which should stay JSON.

### Item 11: Plan gating

- **How the React menu is built here:**
  - `app/Core/Spa/SpaShellBuilder.php`. `physioItems()` (lines 307–322) is a static list: Dashboard, Patients, Appointments, Exercises, Templates, Analytics, My Income, Subscription, Notifications, Settings.
  - `navigation()` (lines 136–198) hides items flagged `hide_when_locked` when `TherapistSubscriptionGuard::isLockedOut($user)`. That is the subscription lockout. There is no plan-feature gating.
  - Every item goes out with `ghost: false`. In React, `ghost` means an "Upgrading" placeholder (`SidebarNavGroups.tsx:65-71`, `lib/shell/types.ts:11`), not a plan lock.
  - The menu is rendered by `resources/js/spa/shells/shared/SidebarNavGroups.tsx` and `MobileNav.tsx`.
- **What `main` does:**
  - `app/Filament/Physio/Support/PhysioFeatureLock.php` (Filament namespace, request-scoped).
  - `locks(WhatsAppReminders)` is `! AppointmentReminderEligibility::sendsReminders($therapistId)`.
  - `unlockingPlan()` is `FeatureUpgradeHints::planGrantingReminders()`, which returns the name of the cheapest active paid plan with automation. **"Epic" is that plan's name read from the database, not a constant.**
  - Labels: "Available on the {plan} plan" and "{feature} are on the {plan} plan.". `PhysioPlanFeature` holds the label and upsell text.
- **Can the existing builder serve the reminders entry? Yes for the entry, no for the lock.**
  - Adding a row such as `$this->item('Clinical', 'WhatsApp reminders', $base.'/reminders', …, hideWhenLocked: true)` fits as is.
  - The lock needs a new per-item field (for example `lock: {plan: string|null, title, description}`), computed from the eligibility and the hint, in `navigation()`. The two pieces it needs, `AppointmentReminderEligibility::sendsReminders()` and `SubscriptionPlanRepository::listActivePaidByPrice()` with `SubscriptionPlan::hasAutomation()`, are here. `FeatureUpgradeHints` is not, and comes with item 6.
  - Rendering the lock badge and the upsell dialog is a React change: a follow-up (section 6).
- **Backend port, with item 6:** a non-Filament `PhysioFeatureLock` (I suggest `app/Core/Spa/PhysioFeatureLock.php` with `PhysioPlanFeature` beside it, ported from the Filament classes with the namespace changed), and the menu row plus lock field in `SpaShellBuilder`. Until React reads the field, the item shows as a plain link. So the menu row should only be added once the React page exists. I'll leave the row out of the backend step and list it as a follow-up.

---

## 3. Out of scope or skipped

| What | Why |
|---|---|
| Appointment PDF export (day, week, month) | Retired on purpose in `7db208d85` |
| `185a2c831`, `2a6f7addd`, `4dd9d36cf`, `6d2655afd` | Filament or Livewire-only fixes |
| `32e2ccb55` (nav upsell UI) | Filament UI. The backend logic is covered in item 11 |
| `origin/feat/react-frontend` (all of it) | Superseded by this branch's SPA |
| `backup/dev-local-2026-11-04` | Local backup |
| `afb215882` and any `.sql` or dump `.json` | Production dump. Never taken |
| `env/.env.example`, `env/.env.testing.example` | Stale on `main` (section 5) |
| `bootstrap/ssr/*` from `ead2b22e5` | Build output that `5ad7ce7af` later untracked. This branch has its own renderer |
| **Found inside `ead2b22e5`, not in your list (D6):** maintenance mode (`MaintenanceModeCommand`, `BlockDuringMaintenance`, `MaintenanceMode*`, `SetMaintenanceModeAction`, `resources/views/errors/maintenance.blade.php`), recent patients (`ListRecentPatients`, `RecordRecentPatient`, `RecentPatientsJsonController`), therapist permission to edit patient identity (migration `2026_11_04_000001` and about 12 files), and the appointment-chain stats API (`PhysioAppointmentsChainController`, `GetPatientAppointmentChainStatsAction`) | Need your decision. Not planned |

**Data and backfill commands on `main`, absent here. Not ported and never run.** For your review:

- `EncryptExistingPatientData`
- `MigratePhoneToUsers`
- `BackfillCaseReferralDataCommand` (with `CaseReferralBackfillService`)
- `BackfillLeadingZeroPhoneNumbers`
- `BackfillNameMetaphoneCommand`
- `BackfillPhoneNormalizedCommand`
- `NormalizeInjuryDocumentPaths`
- `ReconcilePatientLimitNotificationsCommand`
- `WhatsAppBackfillLogCommand` (with `BackfillReminderMessageLogAction`, `BackfillOutboundMessageLogAction` and their sources)
- `BackfillTherapistLeadLinksCommand`: exists here, and `main`'s version differs. Only touched if D4 = yes, and never run.

---

## 4. Proposed steps

Each step is one reviewable diff. After each one I stop, and you review and commit.

**Before S1:**

- You clean the tree and say go.
- I record every branch ref (`git for-each-ref` to the scratchpad) for the final check.
- I take the baseline: `npx tsc --noEmit`, `npm run build`, `npm run test:spa`, and Pest twice with `--parallel --processes=4 --exclude-testsuite=Browser`. First I check `/proc` for another session's suite run.

| Step | Item | Contents | Depends on | Size |
|---|---|---|---|---|
| **S1** | 1 | `git cherry-pick -n 7493ae970` (1 line) | — | tiny |
| **S2** | 3 | 3 `.gitignore` lines by hand | — | tiny |
| **S3** | 8 | 3 referral hunks: AI context, therapist export JSON, audit whitelist. Plus the matching test hunk | — | small |
| **S4** | 7 | Sweep overdue appointments: command, action, `config/appointments.php`, two additive repository methods, `closeOverdue()`, schedule entry, `AutoCloseSweepTest` | D3 | small |
| **S5** | 5 | `ee91205bf`: landline skip and silent-drop logging, onto this branch's files (all additive hunks) | — | small |
| **S6** | 5, 7 | Quality check: `IMetaWhatsAppClient` (bound to this branch's client), `phoneNumberQuality()` and `messageTemplates()` on the client, `CheckWhatsAppQualityAction`, `CheckWhatsAppQualityJob`, `WhatsAppAdminAlertService` with its event and notification type, `WhatsAppMessagingLimit`, migration `2026_11_02_000002`, command, schedule, test | — (works on either design) | medium |
| **S7** | 5 | `2622fa49c`: `WhatsAppCheckTemplatesCommand`, `WhatsAppTestTemplateCommand`, `UnicodeIsolate`, sanitizer and redactor updates, `whatsapp_test_phones` in `config/services.php`, `WHATSAPP_TEST_PHONES` in `.env.example`, tests. Also check which view `/map` and `/contact` render | — | medium |
| **— stop for D1 —** | | | | |
| **S8** | 5 | D1 = B. Unified log: migrations `2026_11_01_000001`, `2026_11_02_000001`, `2026_11_05_000001`, `2026_11_05_000002`. `OutboundMessage` model and repository with read repository, orphan events (model, repository, prune action), `MetaWhatsAppChannel` recording to `outbound_messages`, status and inbound actions. **Keeps `whatsapp_messages` and the Twilio switch in place.** | D1 = B | large |
| **S9** | 5 | D1 = B. Send guard, budget and deferral: `GuardedMessageChannel`, `QueueingMessageChannel`, budget, recipient window, backoff, `SendQueuedWhatsAppJob`, send classes on the auth jobs, `config/whatsapp.php`, `docker/queue-workers.sh`, `phpunit.xml` stress group, tests | S8 | large |
| **S10** | 6, 7 | D1 = B. Reminder log: 4 migrations, models, repositories, actions, listeners, the therapist read model, `FeatureUpgradeHints`, `config/whatsapp_reminder_log.php`, prune command and schedule, tests. Also the non-Filament `PhysioFeatureLock` and `PhysioPlanFeature` (item 11). No menu row yet | S8 | large |
| **S11** | 6 | New `Api/Physio` read endpoint for the therapist reminders page (new code, shown separately) | S10 | small |
| **S12** | 5 | D1 = B. Re-point admin dashboard and analytics from `whatsapp_messages` to `outbound_messages`, then retire `WhatsAppMessage`, its repository and `whatsapp_messages`. Retiring it needs a **new** migration here (never an edit of `2026_10_31_000001`). Its name and timing are your call | S8, and your OK | medium |
| **S13** | 5 | D2 = yes. Remove Twilio: channel, status callback controller, route and action, `twilio/sdk`, env keys, the `WHATSAPP_PROVIDER` and `MESSAGE_CHANNEL` switch | S8, S9, D2 | medium |
| **S14** | 9 | D4 = yes. Leads backend plus 2 migrations, provider, config, new admin endpoints | D4 | large |
| **S15** | 10 | D5 = yes. Fallback controller, routes, test | D5 | small |
| **Final** | — | The 7 verification checks from your brief, plus the final table | — | — |

S1 to S7 can go ahead without D1. If you choose D1 = A, I stop after S7. Items 6 and the reminder prune then need a separate design onto `whatsapp_messages`.

---

## 5. Open points from the audit, resolved

- **Server-side physio menu builder:** `app/Core/Spa/SpaShellBuilder.php` (item 11). The React physio menu has the same 10 items as the router. No WhatsApp reminders item.
- **Public routes this branch serves:** all of them, split across files that `bootstrap/app.php` loads in the `web` group:
  - `routes/site.php`: `/{locale}/home`, `/about`, `/policies`, `/contact` (GET and POST), `/waiting-list` (POST) and `/waiting-list/phone-countries`. Bare `/`, `home`, `about`, `contact` and `policies` redirect through `ResolvePublicLocale`.
  - `routes/blog.php`: `/sitemap.xml`, `/llms.txt`, `/media/blog/...`, `/{locale}/blog`, `/blog/feed`, `/blog/category/{slug}`, `/blog/{slug}`, `/blog-preview/{post}` and `/blog-preview/{post}/open`.
  - `routes/booking.php`: `/map/{code}` and `/contact/{code}` (`AppointmentLinkController`, `PrivatePageHeaders`, `throttle:appointment-links`), `/e/{token}` with `/media` and `/download` (exercise share), and the public booking and manage-booking routes.
  - Not served here, and not needed: `main`'s Filament-only JSON endpoints `/exercises`, `/exercises/{exercise}/session-usage` and `/recent-patients`, and the 404 fallback (item 10).
- **Which `.env.example` on `main` is current:** the **root `.env.example`**.
  - Root: last changed 2026-11-04 in `4d7b2e526`, 231 lines, Twilio already removed, with OpenAI, Whish, SEO-verification, Redis DB and `WHATSAPP_TEST_PHONES` keys.
  - `env/.env.example`: last changed 2026-10-31 in `d9255c94b`, 206 lines, still lists Twilio and `WHATSAPP_PROVIDER`, and nothing in code, compose or CI references the `env/` folder. It is stale.
  - This branch has no `env/` folder, and nothing comes over from it.

---

## 6. React pages needed afterwards (follow-ups, not part of this task)

1. **Physio WhatsApp reminders page:** list, delivery states, date range, filters, pagination. Uses S11. Plus its route in `router.tsx`.
2. **Physio menu entry for WhatsApp reminders, with the plan lock:** a new `lock` field in the shell types, a badge in `SidebarNavGroups.tsx` and `MobileNav.tsx`, and the upsell dialog text from `PhysioPlanFeature`. Plus the menu row in `SpaShellBuilder` once the page exists.
3. **Admin WhatsApp messages page:** the unified log browser that `main` has in Filament (`WhatsAppMessageAdminService`). Only if D1 = B.
4. **Admin settings or dashboard:** WhatsApp quality rating and messaging limit (`admin_settings` columns from S6), and the admin alert notification.
5. **Admin leads page extension:** import (preview and commit), export, bulk actions, stats cards, details drawer, email and phone lists. Only if D4 = yes.
6. **404 page:** guest link to the localized home, if D5 includes it. The React page itself stays as it is.
