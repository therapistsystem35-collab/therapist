# WhatsApp: Meta only, one log. Phase 1 recon

Date: 2026-11-04. Read only: no code, data or branch changed. Read from `dev` at `5ad7ce7af`. After `git fetch`, `origin/main` (`ce79cb150`, merged 2026-11-04 16:23) holds the same tree as dev. Production therefore runs everything below, including the reminder log tables. Local `main` is stale at `5cc6abfb7` and was not used.

I could not query the production DB, so this doc has no production counts. The dry run in 5c is where those come from.

---

## 0. Findings that change the brief

1. **The page does not read `outbound_messages`.** Admin › WhatsApp Reminders (`app/Filament/Admin/Pages/WhatsAppReminders.php`, `WhatsAppReminderAdminService`) reads `appointment_reminder_messages` and `appointment_reminder_message_events`, and only appointment reminders go there. `outbound_messages` is the only table that logs every send (activation, login ready, OTP, lockout, subscription expiry, reminders, auto reply), but no admin page lists its rows; it only feeds Admin Analytics counts. "One table the page reads" needs a decision (section 5b, decision D1).
2. **A wamid-keyed backfill already exists, for reminders.** `theralink:backfill-whatsapp-reminder-log` (`BackfillReminderMessageLogAction`) is insert only, dry run by default, keyed on `backfill_key` and unique `wamid`. It copies Meta reminder rows from `outbound_messages`, plus audit rows nothing else covers, into the reminder log. The `whatsapp:backfill-log` you asked for overlaps it (section 5c).
3. **The period selector mostly exists.** Today / 7d / 30d / 90d / Custom are live; the default is 7d. Only "All" is missing (section 5d).
4. **`booking_confirmed` and the booking OTP are not in production.** The Booking domain lives only on `play` / `booking-appointment`. Its jobs there still pass `contentSid:` to `MessageData` (`SendBookingOtpJob`), so removing `contentSid` will break `play` at its next merge into dev. Out of scope here because `play` stays untouched, but flagged.
5. **The only stores of a wamid are `outbound_messages.provider_sid` and `appointment_reminder_messages.wamid`.** No audit row, no `failed_jobs` payload and no stored webhook body outside the reminder timeline carries one. A wamid-keyed backfill can only move rows between those two tables.
6. **The reminder log deletes its own data.** `theralink:prune-whatsapp-reminder-log` runs on a schedule and deletes reminder rows after 180 days (raw payloads after 30). That means "All" on the page is at most 180 days. It also means a rerun of any backfill from `outbound_messages` would re-insert pruned rows, because `outbound_messages` is never pruned (section 5c).
7. **The test suite runs Twilio by default.** `tests/Pest.php` sets `WHATSAPP_PROVIDER=twilio`, and `tests/TestCase.php` binds a no-op `IMessageChannel`, with a comment about not starting the Twilio client. Removing Twilio flips the default path of every WhatsApp test.

---

## 1. Twilio removal map

### 1.1 Twilio-only: delete

| What | Where |
|---|---|
| Twilio channel | `app/Domains/Automation/Channels/TwilioWhatsAppChannel.php` |
| Status callback action | `app/Domains/Automation/Actions/ApplyTwilioStatusCallbackAction.php` |
| Status callback controller | `app/Http/Controllers/Webhooks/TwilioStatusCallbackController.php` |
| Route | `routes/web.php:94-96` `POST /webhooks/twilio/status` (`webhooks.twilio.status`) and its `use` at line 24 |
| CSRF exemption | `bootstrap/app.php:43` `'webhooks/twilio/*'` |
| SDK client singleton | `AutomationServiceProvider::register()` `Twilio\Rest\Client` binding |
| SDK | `composer.json:27` `"twilio/sdk": "^8.11"` (plus `composer.lock`) |
| Config | `config/services.php` the whole `twilio` block and `whatsapp_provider` |
| Receipt path | `OutboundMessageRepository::applyReceipt()` and its interface method; only the Twilio callback uses it (Meta uses `applyStatus()`) |

`TWILIO_FROM_NUMBER` / `services.twilio.from` (SMS) has no reader in `app/`, so it goes too.

### 1.2 Mixed code: strip the Twilio half

| File | Twilio part |
|---|---|
| `AutomationServiceProvider.php` | provider switch in the `IMessageChannel` binding; `boot()` checks `WHATSAPP_PROVIDER`. Meta becomes the only inner channel, and the production check for `META_WA_*` stays unconditional |
| `Support/WhatsAppProvider.php` | `current()`, `isMeta()`, `isKnown()`, and the default `twilio`. Keep only the two constants: `META` for new rows, `TWILIO` as the label of historical rows |
| `DTO/MessageData.php` | `variables`, `contentSid` |
| `Channels/GuardedMessageChannel.php:70` | `fromContentSid` fallback |
| `Support/WhatsAppTemplateKey.php` | `fromContentSid()` and the config map to `services.twilio.*` |
| `Support/ActivationWhatsAppVariables.php` | `fromToken()`, `activationTemplateSid()` |
| `Exceptions/MessageDeliveryException.php` | `TwilioException` import and check |
| `Support/WhatsAppParameterRedactor.php` | Twilio content variables in `parametersOf()` |
| `Repositories/OutboundMessageRepository.php` | default `$provider = 'twilio'` on `recordAccepted` / `recordFailedSend` |
| `Actions/CheckWhatsAppQualityAction.php`, `Console/Commands/WhatsAppCheckQualityCommand.php` | `isMeta()` early return |
| `Services/NotificationDispatcher.php:80-81`, `Therapists/Actions/SendTherapistActivationMessageAction.php:64-65` | activation `variables` / `contentSid` |
| `Core/Auth/Actions/SendLoginReadyMessageAction.php:71-72` | login ready SID |
| `Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:87-88` | OTP SID |
| `Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:80-81` | lockout SID |
| `Subscriptions/Services/SubscriptionExpiryService.php:380-381, 423-430` | expiry SID and the Twilio template name |
| `Appointments/Services/AppointmentReminderService.php` | `contentSid` / `variables` (lines 422-443, 572-642), `content_sid` in audits (474, 638), the `isMeta()` branches (414, 501, 625), Twilio variable redaction (883-910) |
| `Appointments/Services/AppointmentReminderTemplateResolver.php` | SID config keys and the Twilio-name branch |
| `Appointments/DTO/AppointmentReminderTemplateData.php` | `contentSid` |
| `Appointments/DTO/AppointmentWhatsAppMessage.php`, `Support/AppointmentWhatsAppMessageBuilder.php` | the Twilio `{{n}}` variables map |
| `Appointments/Actions/BackfillReminderMessageLogAction.php`, `IReminderBackfillSourceRepository` / `ReminderBackfillSourceRepository` | `twilioOutboundNear()` and the Twilio branch of `fromAudit()` |
| `Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php:471-602` | the Twilio preview (per-language bubbles, "address — map URL") |
| `resources/views/components/appointment-reminder-preview.blade.php`, `filament/physio/pages/settings/partials/reminders-panel.blade.php:156` | Twilio language toggle and bubble |
| `Notifications/Messages/System/SystemMessageBuilder.php:167` | admin text "after checking Twilio configuration" becomes Meta |

Kept on purpose: `ExpenseCategorySeeder` "Twilio" and the company expense views and tests (a vendor name for past expenses, not messaging code).

### 1.3 Env keys to drop

From `.env.example`, `.env.staging.example` and `.env.production.example`: `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM_NUMBER`, `TWILIO_WHATSAPP_FROM`, `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID`, `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID`, `TWILIO_WHATSAPP_OTP_TEMPLATE_SID`, `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`, `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID`, `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID`, `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID`, `TWILIO_STATUS_CALLBACK_ENABLED`, `WHATSAPP_PROVIDER`.

**Deploy note for you.** After the change nothing reads these keys, so leaving them in the server `.env` is harmless. But the code that sends through Twilio when `WHATSAPP_PROVIDER` is not `meta` will be gone. If production still has `WHATSAPP_PROVIDER=twilio` today, this deploy is the cutover. Check the server `.env` before deploying.

### 1.4 Tests

- `tests/Pest.php:29-31`: drop `WHATSAPP_PROVIDER`; keep the empty Meta secrets.
- `tests/TestCase.php:57-66`: keep the no-op channel and fix the comment.
- Twilio-only cases to delete: `OutboundMessageLoggingTest` (Twilio SID row, status callback url, Twilio rejection, callback signature, Twilio receipts, "provider twilio default"), plus the Twilio cases in `ActivationScaffoldingTest`, `AppointmentReminderTemplateResolverTest`, `ReminderPreviewProviderTest`, `WhatsAppParameterRedactionTest`, `AppointmentWhatsAppMessageTest` and `MetaWhatsAppChannelTest`.
- Rewrite to Meta, the default from now on: `AppointmentReminderTestHelpers`, `WhatsAppMetaTemplatesTest`, `UnifiedActivationLifecycleTest`, `WhatsAppReminderLogCaptureTest`, `WhatsAppReminderLogCommandsTest`, `AppointmentReminderTest`, `SendSubscriptionExpiryWhatsAppCommandTest`, `GuardedMessageChannelTest`, the kill-switch tests, `MaintenanceMode*`, `AutomationFeatureGatingTest`, `PracticeTimezoneChangeRearmTest`, `WhatsAppCheckQualityCommandTest`, `WhatsAppTestTemplateCommandTest`, `WhatsAppSafetyTestHelpers`.
- `GuardianPortalAccessTransferTest` mocks `Client::class`. Check whether that is the Twilio client.

### 1.5 Docs

`docs/[11] Deployment/staging steps.md:127` and `docs/[10] Business Logic/Deployment/process.md:31` list Twilio secrets; replace them with `META_WA_*` / `META_APP_SECRET`. Older audits and reports stay as history.

### 1.6 Meta coverage per message

| Message | Meta template | Sent from | Meta covered |
|---|---|---|---|
| Appointment reminder, clinic | `appointment_reminder` | `AppointmentReminderService` → `SendAppointmentReminderJob` | yes |
| Appointment reminder, private | `appointment_reminder_private` | same | yes |
| Activation link (patient) | `account_activation` | `NotificationDispatcher` | yes |
| Activation link (therapist) | `account_activation` | `SendTherapistActivationMessageAction` | yes |
| Login ready | `login_ready` | `SendLoginReadyMessageAction` | yes |
| Password reset OTP | `verification_code` | `DispatchPasswordResetOtpJob` | yes |
| Account locked | `account_locked` | `DispatchAccountLockoutNotificationJob` | yes |
| Subscription expiry | `subscription_expirysubscription_reminder___` | `SubscriptionExpiryService` | yes |
| Booking confirmed | `booking_confirmed` | **not on dev/prod** (play only) | enum and test command only |
| Booking OTP | `verification_code` | **not on dev/prod** (play only) | n/a here |
| Inbound auto reply | free text (`sendText`) | `HandleInboundWhatsAppMessageAction` | Meta only already |

Every live path already sets `template:`. **Nothing Meta lacks blocks the removal.** The single gap is booking, which is not in production.

---

## 2. Logging coverage (`outbound_messages`, plus `appointment_reminder_messages` for reminders)

### 2.1 Send paths

All template sends go through `GuardedMessageChannel` → `MetaWhatsAppChannel`, which writes `recordAccepted` (with wamid) or `recordFailedSend`. That is best effort: a DB error is reported as `whatsapp.outbound_log_failed` and swallowed.

| Case | `outbound_messages` row? |
|---|---|
| Accepted by Meta | yes: `sent` with wamid, template key, context, recipient hash |
| Refused by Graph (non-throttle) | yes: `failed`, error code, no wamid |
| Meta throttle, retried then given up (`DefersWhatsAppSends::recordThrottledGiveUp`) | yes |
| **Budget deferral that expires** (`SendQueuedWhatsAppJob` `whatsapp.queued_send_expired`, and the reminder / OTP jobs' own deadlines) | **no** |
| **Budget deferral on a direct `send()` caller that ends in the job's `failed()`** | **no** (only a throttle builds `WhatsAppFailedSend`) |
| **Refused before the API**: no template, number not E.164 (`MessageDeliveryException` thrown at the top of `MetaWhatsAppChannel::send`) | **no** |
| **Network or timeout** (`ConnectionException` wrapped as `MetaWhatsAppApiException`) | yes: `failed` with a null error code |
| `recordAccepted` itself throws | **no** row; the wamid is lost except in the reminder log (reminders only) |
| `whatsapp:test-template` | yes (same channel) |
| Inbound auto reply, accepted | yes: `auto_reply`, wamid; **no recipient hash, no user** |
| **Inbound auto reply, refused** | **no** (only `whatsapp.auto_reply_failed` in system errors) |
| Skipped because WhatsApp is off | no (not sent; audit `*_skipped_*` exists) |

Missing data on rows that are written: the OTP job passes no `context` and no `userId`, so OTP rows are unattributed. Activation and login ready rows have no `therapist_id` unless the recipient is the therapist.

Reminder log (`appointment_reminder_messages`): written from `RecordReminderMessageQueued/Deferred/Accepted/Refused` actions and listeners, but only when `isMeta()`, and only for reminders.

### 2.2 Webhook (`POST /webhooks/meta/whatsapp` → `ProcessMetaWhatsAppWebhookJob`)

| Field | `outbound_messages` | `appointment_reminder_messages` |
|---|---|---|
| sent / delivered / read / failed | yes, forward only, `failed` is final (`applyStatus`) | yes, plus a timeline event each |
| timestamps | `sent_at`, `delivered_at`, `read_at`, `failed_at` from Meta's timestamp | same plus `last_status_at` |
| error code / title | yes | yes |
| error message / details | **no column** | yes |
| pricing, billable, conversation origin | **no column** | yes |
| button taps | **no** | yes (`ButtonReply` event; only for reminders) |
| raw webhook object | **no** | yes, cleared after 30 days |

**Statuses for an unknown wamid are dropped.** `applyStatus` returns null. `WhatsAppStatusReceived` still fires, but the reminder listener finds no row and does nothing. Taps on a non-reminder message are dropped too. Nothing stores orphans, and the webhook job does not retry on a missing row. If `recordAccepted` fails, or a status beats the insert, that message's statuses are gone.

---

## 3. Where production already holds Meta-era data

"Meta era" here means since PR #8 reached prod (2026-11-01 11:10 +02:00). The provider was `WHATSAPP_PROVIDER` on the server, default `twilio`. The real cutover is the first `outbound_messages` row with `provider='meta'`; that's the first query to run.

| Source | Holds | Recovers |
|---|---|---|
| `outbound_messages` where `provider='meta'` | every Meta send since cutover: wamid, template key, context, recipient hash, statuses, error code and title | the complete Meta send list. **This is the only full source** |
| `appointment_reminder_messages` + `_events` | reminders since this deploy (2026-11-04 afternoon) and any backfill run; wamid, rendered text, encrypted phone, full timeline, taps, pricing, raw payloads ≤30 days | reminder detail; a wamid missing from `outbound_messages` if `recordAccepted` failed there |
| `appointment_schedules.reminder_job_id`, `reminder_sent_at` | last reminder per appointment; **reset to null on rearm** | "a reminder went out at ~T" for appointments not rearmed since; no wamid and no status |
| `audit_logs` | `reminder.sent` / `reminder.failed_final` (appointment, recipient kind, start), `*.activation_message_sent/queued/failed`, `*.login_ready_message_*`, `therapist.subscription_expiry_whatsapp_*`, `whatsapp.inbound_autoreplied`; **no wamid** | that a send happened, when, to which entity; used by the existing backfill to find reminders with no outbound row |
| `subscription_expiry_whatsapp_deliveries` | one row per therapist and expiry: status, `sent_at` / `failed_at` | expiry sends; no wamid |
| `failed_jobs` | WhatsApp jobs that hit `failed()`; `SendQueuedWhatsAppJob` and `DispatchPasswordResetOtpJob` payloads are **encrypted** (`ShouldBeEncrypted`) | that a job died, and its exception text; no wamid (it failed before or without one) |
| `system_errors` (Admin › System Activity) | `whatsapp.send_failed` (template, graph code), `whatsapp.outbound_log_failed`, `whatsapp.queued_send_failed/expired`, `whatsapp.auto_reply_failed` | counts and reasons of failures with no row; no wamid, no recipient |
| Laravel log files | `whatsapp.send_throttled`, `whatsapp.send_deferred` | not used: server-only, no SSH |
| Meta webhook bodies | stored only on reminder timeline events (`raw`, 30 days) | nothing beyond the reminder log |

Net result: **a wamid-keyed backfill can only (a) copy `outbound_messages` Meta rows into whatever the page reads and (b) copy reminder-log wamids missing from `outbound_messages` back into it.** Sends with no wamid can only be recovered as "failed / not sent" rows from audit and `system_errors`, keyed on their source row id, not on wamid.

## 4. Twilio-era rows

Untouched. No migration, command or backfill below updates or deletes a row with `provider='twilio'`, and none inserts one. The current backfill's Twilio branch (`fromAudit` with `content_sid`) is removed, so reminder-log backfill reads Meta sources only.

---

## 5. Proposal

### 5a. Delete

Everything in 1.1, the Twilio halves in 1.2, the env keys in 1.3, the test cases in 1.4 and the doc lines in 1.5. No migration drops `provider` or any column. `composer remove twilio/sdk` updates `composer.lock`.

### 5b. Logging fixes

**Decision D1: which table the page reads.**

- **Option A (recommended).** The page reads `outbound_messages`, the one complete log, and becomes "WhatsApp Messages" with a Type filter (Reminder, Activation, Login ready, OTP, Account locked, Subscription expiry, Auto reply). A reminder row joins `appointment_reminder_messages` on wamid for the rich detail (text, timeline, taps); other types show the outbound row only. Add `error_message`, `error_details`, `pricing_category`, `billable` and `last_status_at` to `outbound_messages` (additive migration, nullable) so every type gets the same failure detail.
- **Option B.** The page stays reminder-only on `appointment_reminder_messages`. `outbound_messages` stays the complete log for analytics only. Smallest change, but non-reminder sends never show on any page.

**Fixes for either option:**
1. Write a `failed` row (template key, context, hash, `error_code` = deferral reason such as `deferral_expired`) when a deferred send expires or gives up for a budget reason, in `DefersWhatsAppSends` and `SendQueuedWhatsAppJob`.
2. Write a `failed` row for a refusal before the API (`no_template`, `invalid_number`) in `MetaWhatsAppChannel`.
3. Write a `failed` row for a refused auto reply, and add the recipient hash to auto-reply rows.
4. Pass `userId` and a `USER` context on the OTP send.
5. **Orphan statuses.** Store webhook statuses and taps whose wamid has no `outbound_messages` row in a new `whatsapp_orphan_events` table (wamid, type, occurred_at, error code, raw; unique on a dedupe hash). When a row with that wamid is later inserted, by a live send or the backfill, apply its orphans. Without this, statuses that beat the insert are lost.
6. Under Option A, record button taps on `outbound_messages`: a `last_button_at` column plus an event, or reuse a generic events table.

### 5c. `whatsapp:backfill-log --dry-run`

Insert only, never updates or deletes, rerunnable. `--dry-run` (default when no `--execute`) prints counts per source and status. `--from` defaults to 2026-11-01; `--to` defaults to today.

Under **Option A** (target `outbound_messages`, unique `provider_sid` = wamid):

| Source | Inserts | Key |
|---|---|---|
| `appointment_reminder_messages` where `wamid` not in `outbound_messages.provider_sid` | `sent`/`delivered`/`read`/`failed` row with its timestamps, `provider='meta'` | wamid (unique index, `insertOrIgnore`) |
| `appointment_reminder_messages` with no wamid and status rejected | `failed` row | `backfill_key = 'arm:{id}'` (new nullable unique column) |
| `audit_logs` `reminder.failed_final`, `*.activation_message_failed`, `*.login_ready_message_failed`, `therapist.subscription_expiry_whatsapp_failed` with no `outbound_messages` row in ±10 min for the same context | `failed` row, no wamid | `backfill_key = 'audit:{id}'` |
| `subscription_expiry_whatsapp_deliveries` `sent`/`failed` with no row in ±10 min | row, no wamid | `backfill_key = 'subexp:{id}'` |
| orphan events (5b.5) | applied after the inserts, forward only, onto rows **inserted by this run** | n/a |

Under **Option B**, extend the existing `theralink:backfill-whatsapp-reminder-log` rather than adding a second command. Rename it to `whatsapp:backfill-log`, rename `--execute` / dry run to `--dry-run` semantics, drop its Twilio branch, and add the reverse pass (reminder log wamids → `outbound_messages`).

**Prune interaction (D3).** If the reminder log prune keeps running, a backfill rerun after day 180 re-inserts rows the prune deleted. Either stop pruning rows (keep pruning raw payloads), or have the backfill skip `occurred_at` older than the retention window.

Every source is read only; the command takes no lock on them.

### 5d. Period selector

Add `'all' => 'All'` to `WhatsAppReminderAdminService::PERIODS`. `periodRange('all')` returns `[earliest row's day or 2026-11-01, now]`, `periodLabel()` gets an 'All time' case, and `normalizeFilters()` accepts it. Today and Custom stay; the default stays 7d unless you want 30d. Under Option A the same change moves to the new page.

---

## Decisions needed before Phase 2

- **D1.** Option A (page reads `outbound_messages`, all message types) or Option B (reminder-only page)?
- **D2.** The branch. Your standing rule says I never create or switch branches, so please cut it from dev yourself and tell me its name. Or confirm that this task is an exception.
- **D3.** Prune: stop deleting reminder rows after 180 days, or let the backfill skip that window?
- **D4.** Orphan events table (5b.5): in or out?
- **D5.** Keep Today and Custom in the period selector next to 7d / 30d / 90d / All?
