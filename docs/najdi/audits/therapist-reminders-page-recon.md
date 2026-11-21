# Therapist "Reminders" page: Phase 1 recon

Date: 2026-11-12. Branch: `dev` at `29b941e92`. Read-only: no code, branch, migration or database change was made. This file is the only thing created.

How this was produced: five read-only code sweeps plus git inspection. The claims this audit leans on hardest (plan gate at arm, no plan check at send, nothing re-arms on plan change, status derivation, existing policy) were re-read directly. Anything marked **(inferred)** comes from reading code, not running it. Anything marked **(not verified)** was not opened.

Path shorthand: `Appt/` = `app/Domains/Appointments/`, `Auto/` = `app/Domains/Automation/`, `Subs/` = `app/Domains/Subscriptions/`, `mig/` = `database/migrations/`.

---

## 0. Verdict on the working assumptions

| # | Assumption | Verdict | Why |
|---|---|---|---|
| A1 | Reminders are Basic; Starter has none | **Confirmed in effect, with two caveats** | There is no "reminders" feature key. The gate is `automation_enabled`: Starter false, Basic true (`Subs/Support/SubscriptionPlanFeatureCatalog.php:67`, `:85`). Caveat 1: **Free Trial also has it** (`:54`). Caveat 2: the same flag also gates the therapist's own subscription-expiry WhatsApp and the monthly neglected-cases report (`Subs/Services/SubscriptionExpiryService.php:278`, `MonthlyNeglectedCasesReportService.php:56`). |
| A2 | Starter: nav visible, page shows a lock screen with an upgrade button | **Challenged: this would be a new pattern** | No full-page lock screen and no upgrade button exist anywhere in the Physio panel. Today's conventions are per-panel lock tiles with text only (Analytics) or hiding the feature entirely (Reminders settings tab). See section 6. Feasible, but it is new UI, not a reuse. |
| A3 | Downgrade locks immediately, nothing deleted, history returns on upgrade | **Achievable, but "locks immediately" hides a live bug** | The gate is read live per request, and no code deletes data on plan change. But reminders armed before the downgrade **still send** afterwards (section 7a), so a locked Starter page would be hiding messages that are actively going out. |
| A4 | No resend in v1; actions are patient profile and wa.me | **Confirmed feasible** | Profile link helper exists. No Physio wa.me helper exists; one must be added (section 9). The reminder may have gone to a guardian, not the patient (section 3), which matters for the wa.me target. |
| A5 | Reminders only | **Confirmed, and simpler than expected** | `booking_confirmed` has no production send path at all; it is only referenced by two test/diagnose console commands (`app/Console/Commands/WhatsAppTestTemplateCommand.php:172`, `WhatsAppDiagnoseCommand.php:412`). |
| A6 | No new tables; read `outbound_messages` joined with `appointment_reminder_messages` | **Partly challenged** | No new tables are needed. But the page should read **`appointment_reminder_messages` as the primary table, not `outbound_messages`**: it has `therapist_id`, the appointment FK, name snapshots, a covering index, and the correct status. `outbound_messages` stores a Meta-accepted send as `queued`, not `sent` (section 4). Also, "not sent" skips (opt-out, no phone, plan gate) write **no row in either table**, only `audit_logs` (section 4), so the upcoming view must derive them from live appointment and patient state. |

---

## 1. Branch state

Current branch: `dev` (clean working tree, equal to `origin/dev`).

Everything the feature depends on is present on `dev`:

| Piece | On `dev` | File |
|---|---|---|
| Admin WhatsApp Messages page | yes | `app/Filament/Admin/Pages/WhatsAppMessages.php` |
| `outbound_messages` + additions | yes | `mig/2026_10_12_000006_…`, `2026_11_01_000001_…`, `2026_11_02_000001_…`, `2026_11_05_000001_…` |
| `appointment_reminder_messages` | yes | `mig/2026_11_04_100001_…` |
| Timeline (`appointment_reminder_message_events`) | yes | `mig/2026_11_04_100002_…` |
| Clicks (`appointment_link_clicks`) | yes | `mig/2026_11_04_100003_…` |
| Webhook orphans (`whatsapp_orphan_events`) | yes | `mig/2026_11_05_000002_…` |

Other branches (from `git ls-tree` and `git rev-list --left-right --count dev...<branch>`):

| Branch | Has all of the above | Relation to `dev` |
|---|---|---|
| `main` | yes | `dev` has 2 commits `main` lacks; `main` has 10 commits `dev` lacks |
| `whatsapp-meta-only` | yes | fully merged into `dev` (ancestor; `dev` is 8 ahead) |
| `play` | **no**: only the original `create_outbound_messages` migration; no admin page, no reminder log, timeline, clicks or orphans | diverged (62 commits `dev` lacks) |
| `whatsapp-meta`, `work/from-play` | no admin page, no events table | not relevant |

**Meaning:** cut the feature from `dev`. Nothing needs to be brought in from another branch. `main` has 10 commits not in `dev`; what they are was not inspected, so sync `dev` with `main` before or after as you normally do.

---

## 2. Admin page as the reference

### Path map

- **Page class** (it is itself the Livewire component; no separate Livewire class): `app/Filament/Admin/Pages/WhatsAppMessages.php:27`. Nav: group `System` `:62`, label `:64`, sort 33 `:68-69`, slug `whatsapp-messages` `:71`, view `:73`. Filter constants `STATUS_OPTIONS :34-43`, `TYPE_OPTIONS :45-56`, `SOURCE_OPTIONS :58`. URL-bound filter props `:75-107`.
- **Access**: panel middleware `EnsureUserIsAdmin` (`app/Providers/Filament/AdminPanelProvider.php:96-100`); `mount()` authorizes `viewAny` on `OutboundMessage` (`WhatsAppMessages.php:116-118`); `loadDetails()` authorizes `view` (`:244`). Policy `Auto/Policies/OutboundMessagePolicy.php:13-21`: both return `$user->isAdmin()`.
- **Views**: `resources/views/filament/admin/pages/whatsapp-messages.blade.php` (period pills `:66-99`, summary cards `:102-147`, filter bar `:149-241`, chips `:243-254`, table `:271-402`); modal partial `resources/views/filament/admin/pages/partials/whatsapp-message-details-modal.blade.php`.
- **Shared components**: `x-form-modal` (`resources/views/components/form-modal.blade.php`), `x-ui.empty-state`, `x-loading.table-overlay`, trait `app/Filament/Concerns/ValidatesCustomDateRangeApply.php`.
- **Actions**: none.
- **Services** (concrete, container-resolved, not bound): `Auto/Services/WhatsAppMessageAdminService.php` (`periodRange :46`, `paginate :73`, `summary :95`, `details :154`, private `status :265`); `Appt/Services/WhatsAppReminderAdminService.php` (`details :60`; **does no authorization itself**, the page authorizes first).
- **Repositories**: `Auto/Interface/Repositories/IOutboundMessageReadRepository.php` → `Auto/Repositories/OutboundMessageReadRepository.php`, bound at `Auto/AutomationServiceProvider.php:44`. `Appt/Interface/Repositories/IAppointmentReminderMessageReadRepository.php` (`findWithEvents :14`, `clicksForAppointment :21`) → `Appt/Repositories/AppointmentReminderMessageReadRepository.php`, bound at `Appt/Providers/AppointmentsServiceProvider.php:32`.
- **DTO**: `Auto/DTO/WhatsAppMessageFilterData.php:16-50`. `Auto/DTO/WhatsAppErrorExplanationData.php` (not verified).
- **Enums / support**: `Appt/Enums/ReminderMessageStatus.php` (label `:26-38`, tone `:41-51`, progressStep `:59-67`); `Appt/Support/ReminderMessageStatusResolver.php:20-46`; `Auto/Support/WhatsAppErrorExplanation.php` (code table `:21-59`).
- **Policies**: `OutboundMessagePolicy` (above) and `Appt/Policies/AppointmentReminderMessagePolicy.php:13-21` (admin only; docblock `:10`: "holds phone numbers and message text: admins only, read only"). Registered at `app/Providers/AppServiceProvider.php:197`, `:202`.
- **CSS**: `public/css/filament/Admin/Pages/whatsapp-reminders.css`, prefix `.whatsapp-reminders-page` (BEM). Pushed by the Blade with a `filemtime` cache-buster (`whatsapp-messages.blade.php:24-26`); it is a plain public file, not a Vite asset. Shared bundles come from `app/Filament/Admin/Support/AdminStyleRegistry.php:129-133`. Queries: `@media (min-width: 960px)` `:1145`, `@container main (min-width: 66rem)` `:1159`, `(max-width: 66rem)` `:1169`, `(max-width: 30rem)` `:1278`, `@media (pointer: coarse)` `:1305`, reduced motion `:1318`.

### Reusable for a therapist-scoped version

| What | Where | Note |
|---|---|---|
| Period presets and range logic (today, 7d, 30d, 90d, all, custom) | `WhatsAppMessageAdminService.php:26`, `:46-62`; `ValidatesCustomDateRangeApply` | Extract or call as is |
| Status enum, labels, tones, progress steps | `ReminderMessageStatus.php:26-67` | The base for the six-label mapper |
| Status-from-timestamps resolver | `ReminderMessageStatusResolver.php:20-46` | Already order-independent |
| Not-sent and deferral reason copy | `WhatsAppReminderAdminService.php:32-51` | Check wording reads well for therapists |
| Plain-language error catalogue | `WhatsAppErrorExplanation.php:21-72` | Use label/explanation/what-to-do only. Several entries are platform problems (payment, access token, template paused) whose "what to do" is written for an admin: therapists need a generic "our side, we are on it" variant |
| Page shell: Alpine modal state, URL-bound filters, card-click filtering, chips, pagination | `WhatsAppMessages.php:146-216`, `:327-343`; blade `:28-59`, `:102-147`, `:243-254` | Copy the pattern, new class prefix |
| `x-form-modal`, `x-ui.empty-state`, `x-loading.table-overlay` | shared components | Direct reuse |
| Shape of tests | `tests/Feature/Filament/Admin/WhatsAppMessagesPageTest.php:141`, `:167`, `:208`, `:245`, `:265` | Mirror for the Physio page |

### Must not be reused (exposes admin-only data)

| What | Where |
|---|---|
| Both admin policies' abilities as they stand | `OutboundMessagePolicy.php:13-21`, `AppointmentReminderMessagePolicy.php:13-21` |
| `WhatsAppMessageAdminService::details()` and `WhatsAppReminderAdminService::details()` | Return decrypted phone (`WhatsAppReminderAdminService.php:80`), admin route links (`:81-82`), taps and bot flags (`:86-96`), pricing (`:97-101`), raw Meta JSON (`:207`), Meta code/title/message (`WhatsAppMessageAdminService.php:357-372`) |
| `OutboundMessageReadRepository` as a whole | No forced scope: `therapistOptions :50-64` lists all therapists; search `:246-274` crosses all users and matches phone hashes; `remindersFor :90-139` joins by wamid across therapists. Its therapist filter (`:169-171`) is an optional admin filter, not a guard |
| Modal sections: From/To with admin links, "What went wrong" Meta rows, raw Meta data, recipient actions, pricing, template name and copy version | modal partial `:53-88`, `:107-122`, `:149-154`, `:162-179`, `:181-187`, `:47` |
| Therapist combobox, type column and filter, source filter | blade `:173-206`, `:332-334`; `WhatsAppMessages.php:45-58` |
| Unknown-code fallback that prints the raw Meta code; Meta reference URL | `WhatsAppErrorExplanation.php:80-85`, `:18` |

Open question for v1: the admin modal shows the rendered message text (decrypted). Whether a therapist may see the text sent to their own patient is decision D8.

---

## 3. Data model

### `appointment_reminder_messages` (recommended primary table)

Single create migration, `mig/2026_11_04_100001_create_appointment_reminder_messages_table.php:20-85`.

- Identity: `id`, `correlation_id` uuid unique `:22`, `source` default `live` `:23`, `backfill_key` unique `:24`, `job_id` `:26`, `wamid` unique `:52`.
- Links: `appointment_schedule_id` FK, **SET NULL on delete** `:25`; `therapist_id` FK users, SET NULL `:27`; `patient_id` FK patients, SET NULL `:30`; `recipient_user_id` FK users `:33`; `therapist_location_id` FK `:43`.
- Name snapshots (plain text, copied at send time): `therapist_name :28`, `practice_name :29`, `patient_name :31`, `patient_file_no :32`, `recipient_name :35`, `location_label :44`. Also `recipient_kind :34` (patient or guardian).
- Appointment snapshot: `appointment_date :39`, `appointment_time :40`, `appointment_timezone :41`, `location_type :42`.
- Phone: `recipient_phone` text, **encrypted** `:36`; `recipient_hash` char(64) HMAC `:37`; `recipient_masked` `:38`.
- Content: `template :46`, `language :47`, `template_copy_version :48`, `rendered_text` **encrypted** `:49`, `body_parameters` **encrypted array** `:50`, `message_frame` json, not encrypted `:51`.
- State: `status :53`, `attempts :54`, `deferrals :55`, `occurred_at :56`, `queued_at … closed_at :57-64`, `closed_reason :65`, `last_status_at :66`.
- Errors and pricing: `error_code … error_details :67-70`, `pricing_* / billable / conversation_origin :71-75`.
- Model: `Appt/Models/AppointmentReminderMessage.php`: `$hidden :33`, encrypted casts `:41-43`, `isBackfill() :62-65`, `events() :67-70`. No belongsTo relations, no scopes, no SoftDeletes, not prunable.

Indexes: `arm_occurred_index (occurred_at) :78`; **`arm_therapist_occurred_index (therapist_id, occurred_at) :79`**; `arm_status_occurred_index :80`; `arm_template_occurred_index :81`; `arm_error_code_index :82`; `arm_appointment_job_index (appointment_schedule_id, job_id) :83`; `arm_recipient_hash_index :84`. No index on `patient_id`.

### `outbound_messages` (all message types)

- Columns: `therapist_id` FK users SET NULL, `user_id` FK users SET NULL, `channel`, `template_key`, `provider_sid` unique, `status`, `error_code`, timestamps (`mig/2026_10_12_000006_…:14-26`); `provider`, `context_type`, `context_id`, `error_title`, `read_at` (`mig/2026_11_01_000001_…:19-24`); `recipient_hash` (`mig/2026_11_02_000001_…:18`); `error_message`, `error_details`, `pricing_category`, `billable`, `last_status_at`, `button_taps`, `last_button_text`, `last_button_at`, `backfill_key` unique (`mig/2026_11_05_000001_…:20-28`).
- Indexes: `(therapist_id, created_at)`, `(template_key, status, created_at)`, `(created_at)` (`create:28-30`); `(context_type, context_id)` (`meta:26`); `(created_at, recipient_hash)` (`recipient:20`).
- Model `Auto/Models/OutboundMessage.php`: no encrypted casts, no relations, no name or phone snapshot, only the hidden `recipient_hash` `:33`.
- Type discriminator: `template_key`. Reminders are `reminder_clinic` and `reminder_private` (`Auto/Support/WhatsAppTemplateKey.php:17-29`).

### Timeline, clicks, orphans

- `appointment_reminder_message_events` (`mig/…100002`): `message_id` FK **CASCADE** `:21`, `type :22`, `occurred_at :23`, `received_at :24`, error fields `:25-28`, button fields `:29-30`, `detail` json `:31`, `raw` text **encrypted** `:32`, `dedupe_key` unique `:33`. Indexes `(message_id, occurred_at) :36`, `(type, created_at) :37`.
- `appointment_link_clicks` (`mig/…100003`): `appointment_schedule_id` with **no FK** `:20`, `purpose :21`, `ip_hash :22`, `user_agent_class :23`, `clicked_at :24`. Index `(appointment_schedule_id, purpose, clicked_at) :27`.
- `whatsapp_orphan_events` (`mig/2026_11_05_000002_…`): keyed by `wamid` only `:21`; no therapist, patient or appointment link. Not usable for a therapist view.

### How a row links to therapist, patient, appointment

| Table | Therapist (`users.id`) | Patient | `appointment_schedules` |
|---|---|---|---|
| `appointment_reminder_messages` | `therapist_id` direct FK | `patient_id` direct FK | `appointment_schedule_id` direct FK (SET NULL) |
| `outbound_messages` | `therapist_id` direct FK (null for some types, e.g. auto-reply) | **none**; only via appointment | `context_type='appointment'` + `context_id`, by convention, no FK (`Appt/Services/AppointmentReminderService.php:425`) |
| events | via `message_id` → message | via message | via message |
| clicks | via appointment | via appointment | `appointment_schedule_id`, no FK |

Outbound ↔ reminder row: `appointment_reminder_messages.wamid = outbound_messages.provider_sid`, no FK; fallback match by appointment within 600 s (`OutboundMessageReadRepository.php:22`, `:126-131`).

### Index coverage for "therapist + date range, newest first"

- Filtering on **send time** (`occurred_at`): **covered** by `arm_therapist_occurred_index`. No new index needed.
- Filtering on **appointment day** (`appointment_date`): **not covered**. If the history table filters or sorts by appointment day, add `(therapist_id, appointment_date)`, additive.
- Upcoming view on `appointment_schedules`: covered by `idx_appt_therapist_date (therapist_id, date)` (`mig/2026_04_29_000033_…:31-34`). The lookup of reminder rows for those appointments is covered by `arm_appointment_job_index`.

### What encryption and snapshots mean for search and sort

- **Patient name search/sort works** on the snapshot `patient_name` (plain), but the snapshot is the name at send time; a later rename does not update old rows. Upcoming rows with no message yet have no snapshot and must use the live patient name.
- **Phone**: not searchable by text (encrypted). Exact-match only, through the HMAC `recipient_hash` (the admin search does this at `OutboundMessageReadRepository.php:249`, `:270-272`). `recipient_masked` is display only. Recommend no phone search in v1.
- **Message text** is encrypted: no search, no sort.
- `patients` has no phone column: the phone is `users.phone` via `Patient::getPhoneAttribute` (`app/Domains/Patients/Models/Patient.php:122-124`). Reminders may go to a guardian instead (`Appt/Services/AppointmentReminderRecipientResolver.php:21-53`).

---

## 4. Status mapping

### Values stored today

- `appointment_reminder_messages.status`: `queued, delayed, rejected, not_sent, sent, delivered, read, failed` (`ReminderMessageStatus.php:15-24`). It is **derived from the timestamp columns** on every write by `ReminderMessageStatusResolver::resolve` (`:20-46`): accepted by Meta → failed > read > delivered > sent; else `rejected_at` → rejected; else `closed_at` → not_sent; else delayed if `deferrals > 0`, otherwise queued.
- Event types: `queued, deferred, accepted, rejected, not_sent, sent, delivered, read, failed, button_reply` (`Appt/Enums/ReminderMessageEventType.php:12-21`).
- `outbound_messages.status`: `queued, sent, delivered, read, failed` (`OutboundMessage.php:11-19`). The admin page derives "not sent" as failed with no `provider_sid` (`OutboundMessageReadRepository.php:211`).
- `closed_reason` values for not_sent: `opted_out, past_start, no_contact, reminders_disabled, replaced, appointment_closed` (`WhatsAppReminderAdminService.php:32-39`).

### How they come from Meta webhooks

`routes/web.php:193-200` → `app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php:35-78` (returns 200, dispatches) → `Auto/Jobs/ProcessMetaWhatsAppWebhookJob.php` → `ProcessWhatsAppStatusAction.php:31-76` → `OutboundMessageRepository::applyStatus` (`Auto/Repositories/OutboundMessageRepository.php:85-156`), then event `WhatsAppStatusReceived` → `ApplyReminderMessageStatusListener` → `ApplyReminderMessageStatusAction.php:30-82`, which matches the reminder row by `wamid`.

Three facts that shape the therapist mapping:

1. **A Meta-accepted send is stored as `queued` on `outbound_messages`**, with `sent_at` already set (`OutboundMessageRepository.php:232-241` maps `accepted` to queued). The reminder table stores the same moment as `sent` (resolver default branch). This is the main reason to read status from `appointment_reminder_messages`.
2. On outbound, forward-only by rank with failed highest: a late `failed` overwrites `read` (`OutboundMessageRepository.php:223-230`, `:244-254`). The reminder side reaches the same end state (failed wins) and has a test (`tests/Feature/Domains/Appointments/WhatsAppReminderLogWebhookTest.php:146`).
3. **(inferred)** A status webhook that arrives after the outbound row exists but before the reminder row has its `wamid` is not replayed onto the reminder row: orphans are only stored when no outbound row exists (`ProcessWhatsAppStatusAction.php:42-44`) and only replayed into `outbound_messages` (`OutboundMessageRepository.php:188-213`). Likely rare; it would show as "Sent" that never advances. Not confirmed at runtime.

### "Not delivered after N hours": does a config value exist?

**No.** Searched `config/*.php` and `app/` for stuck, stale, undelivered, not_delivered, hours. The only hits are unrelated: `config/whatsapp.php:51` `deferral_deadline_hours = 24` (how long a throttled send may wait before Meta accepts it) and `config/whatsapp_reminder_log.php:17-27` (retention and paging). A row with no further webhook stays `sent` forever. A new key is needed, proposed as `config/whatsapp_reminder_log.php` → `therapist_not_delivered_after_hours`.

### Proposed mapping to the six therapist labels

For rows that exist in `appointment_reminder_messages`:

| Stored state | Therapist label | Sub-line shown to therapist |
|---|---|---|
| `queued`, `delayed` | **Scheduled** | "Sending shortly" |
| `sent`, younger than N hours | **Sent** | "Waiting for delivery confirmation" |
| `sent`, older than N hours | **Not delivered** | "No delivery confirmation from WhatsApp. The phone may be off or the number may not be on WhatsApp." (see D6: this is a display rule, the row is not changed) |
| `delivered` | **Delivered** | time |
| `read` | **Read** | time. Note: patients with read receipts off never reach Read, so Delivered is often the final state |
| `failed` | **Not delivered** | plain reason from `WhatsAppErrorExplanation` (patient-side reasons as is; platform-side reasons collapsed to one generic line) |
| `rejected` | **Not sent** | plain reason, same rule |
| `not_sent` + `opted_out` | **Not sent** | "Patient turned reminders off" |
| `not_sent` + `no_contact` | **Not sent** | "No valid mobile number on file" |
| `not_sent` + `past_start` | **Not sent** | "Could not be sent before the appointment started" |
| `not_sent` + `reminders_disabled` | **Not sent** | "Reminders were paused by TheraLink" |
| `not_sent` + `replaced` or `appointment_closed` | **hide from the list** | These are superseded attempts (reschedule, cancel), not a failure to follow up on |
| `source = backfill` | label from its timestamps as above | Add an "Older record" note; message text was never stored for these (`Appt/Actions/BackfillReminderMessageLogAction.php:29-31`). Whether backfill rows carry `therapist_id` and the name snapshots was **not verified**; check before Phase 2 (read-only query on the dev DB) |

For appointments with **no message row** (the upcoming view, section 5):

| Situation | Label | How it is known |
|---|---|---|
| Armed, waiting | **Scheduled** | `reminder_job_id` set, `reminder_sent_at` null |
| Fixed-time mode, not yet picked up by the batch | **Scheduled** | derived: fixed mode, future start, both reminder columns null (section 5) |
| Patient opted out | **Not sent** | live `patients.appointment_reminders_enabled = false` |
| No valid phone for patient or guardian | **Not sent** | live check with the recipient resolver |
| Walk-in (no patient) | **Not sent** / or omit row | `patient_id` null |
| Stuck "armed" | see caveat | `reminder_job_id` can stay set after the job exited without sending (admin switch off: `AppointmentReminderService.php:392-406`). Rule: armed and the expected send time is more than a grace window in the past → **Not sent** |

Important gap: skips at send time for opt-out or no phone **do not create a message row** (the row is only created at `AppointmentReminderService.php:417`, after those checks at `:349` and `:376`). They exist only in `audit_logs` (`reminder.skipped_patient_opted_out`, `reminder.skipped_no_contact`). So in the **history** view, a past appointment whose reminder was skipped has no row to show unless the page also reads appointments or audit rows. Decision D7.

---

## 5. Upcoming appointments view

### Finding the appointments

- Model `Appt/Models/AppointmentSchedule.php`; therapist FK `therapist_id`; no SoftDeletes; no model scopes.
- Query: `AppointmentRepository::getForRange` (`Appt/Repositories/AppointmentRepository.php:75-102`, therapist + date range) or `getForDate :110-133`. Index `idx_appt_therapist_date`.
- `date` and `time` are **naive wall-clock values**. "Today" and "tomorrow" must be computed in the practice zone (`therapist_profiles.timezone`, read by `Appt/Services/AppointmentClock.php:62-77`), not the server zone.

### Determining reminder state per appointment

Evaluate in this order:

1. `reminder_sent_at` not null → a send happened. Show the latest `appointment_reminder_messages` row for the appointment (by `appointment_schedule_id`, newest `occurred_at`) and map it with section 4.
2. Status not `scheduled` (cancelled, completed, missed) → no reminder applies; show the row greyed or omit.
3. `patient_id` null → walk-in, no reminder.
4. Patient opt-out: `patients.appointment_reminders_enabled = false` (`mig/2026_10_07_000001_…:14`; predicate `Appt/Support/AppointmentReminderEligibility.php:38-45`) → Not sent (opted out).
5. No reachable phone: `AppointmentReminderRecipientResolver::resolve` returns null (`:21-53`; valid means E.164 and not a Lebanese landline, `:55-64`) → Not sent (no phone). **Phone is never checked at arm time**, so without this live check a no-phone appointment looks identical to an armed one until the job runs. The resolver works one appointment at a time; a batched variant is needed to avoid one query set per row.
6. `reminder_job_id` set (including a `claim:` token, `Appt/Support/AppointmentReminderClaimToken.php:16-26`) → Scheduled, with the expected send time.
7. Both reminder columns null, fixed-time mode, start in the future → Scheduled (waiting for the batch).
8. Otherwise → Not sent, reason unknown from stored data (could be plan gate at arm, lockout at arm, or arm-time skip). The audit log has the reason for gate, lockout and opt-out skips only.

### Relative vs fixed-time mode

- Mode and time live on `therapist_profiles.reminder_mode` / `reminder_time` (`mig/2026_09_03_140000_…:14-15`).
- **Relative** is hard-coded to 24 hours: send at start minus 24h; if that is already past, now + 10 min; if under 10 min to start, now (`Appt/Support/AppointmentReminderSendInstantResolver.php:23-51`). There is no "N hours" setting.
- **Fixed-time**: a per-minute batch (`routes/console.php:91-96` → `Appt/Actions/QueueFixedTimeAppointmentRemindersAction.php:42-103`) picks therapists whose `reminder_time` equals the current minute in their zone, and queues unsent scheduled appointments starting within the next 24h. Until that minute, `reminder_job_id` is **null** by design (`AppointmentReminderService.php:762-767`, `:787-794`). So "armed" cannot be read from `reminder_job_id` alone in this mode. **(inferred)** the actual send lands about 10 minutes after the configured time.
- Expected send time for the "Scheduled" sub-line: relative → start − 24h; fixed → the next occurrence of `reminder_time` in the practice zone that falls within 24h before the start.

### The time zone rule

The stated rule is "the zone governs when reminders send, never appointment times". What the code does:

- The stored `date`, `time` and per-row `timezone` label are never rewritten by a zone change (`Appt/Actions/RearmTherapistUpcomingRemindersAction.php:59-77`). In that sense the rule holds.
- But the **absolute instant** of an appointment is computed from the current practice zone (`AppointmentClock::startAt :97-104`), and that instant drives reminder timing, auto-close and status. Display uses the row's stored zone (`displayStartAt :118-125`).

For this page: show appointment times with the existing display helpers (row zone), compute "today/tomorrow" and expected send time with the practice zone, and show message timestamps (`sent_at` etc.) converted to the practice zone.

---

## 6. Plan gating

### Where the feature list lives

- Storage: `subscription_plans.features` jsonb (`mig/2026_07_23_000001_…:16`), cast to array (`Subs/Models/SubscriptionPlan.php:46`).
- Source of truth for tiers: `Subs/Support/SubscriptionPlanFeatureCatalog.php`: Free Trial `:51-59`, Starter `:64-77`, Basic `:82-90`. Keys: `automation_enabled`, `analytics_exports_enabled`, `document_exports_enabled`, `analytics_metrics` (list).
- The enum `Subs/Enums/SubscriptionPlan.php` is unused for gating.

| Plan | `automation_enabled` (reminders) | Analytics metrics | Analytics exports |
|---|---|---|---|
| Free Trial (3 days, admin-assigned) | **true** | all 12 | false |
| Starter | **false** | 4 of 12 | false |
| Basic | **true** | all 12 | true |

### How the Physio panel checks it

- `Subs/Services/FeatureAccessService.php`: `hasAutomation(int $therapistUserId) :36`, `hasAnalyticsMetric :57`, etc. It resolves the therapist's latest subscription row with a plan (`Subs/Repositories/SubscriptionRepository.php:118-126`) and **does not look at status or end date**.
- Reminders wrap it once: `Appt/Support/AppointmentReminderEligibility::sendsReminders() :28-32`, documented there as the single source of truth. **The Reminders page should call this**, not `hasAutomation` directly.
- Time-based access is separate: `Subs/Support/TherapistSubscriptionGuard.php` (expired, 3-day grace `:16`, locked out `:46-55`), enforced by middleware and by the page trait `app/Filament/Physio/Concerns/RequiresActiveTherapistSubscription.php:17-70`. That trait checks role, active flag and lockout only, **never a plan feature**.

### What a Starter therapist sees today

| Feature | Plan-gated? | Nav | Page behaviour |
|---|---|---|---|
| Analytics | yes, per metric | visible | Page renders; locked panels show a lock tile; export buttons are disabled with a tooltip; locked data is not sent to the browser (`app/Filament/Physio/Pages/Analysis.php:54`, `:78-105`; `resources/views/filament/physio/pages/analysis.blade.php:43-63`, `:256`) |
| Reminder settings | yes | Settings visible | The Reminders tab and card are **hidden**, no prompt (`resources/views/filament/physio/pages/settings.blade.php:19-22`; `settings/partials/reminders-panel.blade.php:1`); server rejects mode changes with 403 (`app/Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php:157-170`) |
| Income statement | **no** | visible | Fully available (`app/Filament/Physio/Pages/Finance/IncomeStatement.php:66` checks role only) |
| Custom exercises | **no** | visible | Fully available; no plan check found in `Exercises.php` or its concerns |
| Template Forms | **no** | visible | Fully available; the only switch is a temporary hold that returns constant false (`app/Filament/Physio/Templates/TemplateManagementHold.php:13-16`) |

So the premise that income statement, custom exercises and Template Forms are Basic-only **does not match the code on `dev`**: none of the three is plan-gated today.

### Existing convention and reusable pieces

- Convention: **nav item always visible; never redirect or 403 a page for a plan; lock in place.** Hiding is used only for a settings sub-section.
- Lock tile: `resources/views/filament/physio/pages/partials/analytics-feature-lock.blade.php` (props `planName`, `height`; text "Available on {plan} plan"). It has **no button and no link**, uses an inline `style` attribute, and its copy says "unlock this insight". It is analytics-specific.
- Plan name for the prompt: `app/Domains/Analytics/Physio/Support/AnalyticsUpgradeHints.php:29-49` finds the cheapest purchasable plan granting a metric. There is no equivalent for `automation_enabled`; a small addition is needed.
- Upgrade destination: the Subscription page, `/physio-dashboard/subscription` (`TherapistSubscriptionGuard.php:94-97`; `app/Filament/Physio/Pages/Subscription.php:42`).
- **No reusable full-page lock or upgrade component exists.** Batch C creates the first one; build it as a shared partial so Analytics can adopt it later.

### Free trial, expired, grace

- **Free Trial**: has reminders, so the page is unlocked. When the trial ends the therapist is in the generic 3-day post-expiry window with full access, then hard-locked.
- **Expired, inside 3-day grace**: full panel access (`RequiresActiveTherapistSubscription.php:44-48`). Features still resolve from the last plan because `FeatureAccessService` ignores status. Reminders still arm (arm checks lockout only, `AppointmentReminderService.php:99`). The page behaves as normal.
- **Hard-locked** (after grace): every page except Subscription and Settings redirects to the Subscription page (`app/Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php:44-57`; allowlist `TherapistSubscriptionGuard.php:102-125`). The Reminders page inherits this by using the trait; nothing extra to build.
- There is no read-only mode anywhere.
- Auto-grace creates a subscription row with `plan_id = NULL` (`Subs/Services/TherapistSubscriptionAssignmentService.php:191-236`); the feature lookup skips plan-less rows, so the therapist keeps their previous plan's features during grace.

---

## 7. Reminder sending vs plan changes

### a. Where is the plan checked? Do armed reminders still send after a downgrade?

- **At arm: yes.** `AppointmentReminderService::arm()` line 72: `if (! $this->reminderEligibility->sendsReminders(...))` → audit `reminder.skipped_feature_gate`, return. Lockout check at `:99`. Every arm caller goes through it (create `Appt/Services/AppointmentService.php:114`; reschedule `AppointmentReminderService.php:245`; restore `:256`; `RearmAppointmentReminderAction.php:44`).
- **Fixed-time batch: yes**, at batch level (`QueueFixedTimeAppointmentRemindersAction.php:72`, `:76`).
- **At execution: no.** `SendAppointmentReminderJob::handle()` (`Appt/Jobs/SendAppointmentReminderJob.php:53-83`) calls `send()`, and `send()` (`AppointmentReminderService.php:322-444`) re-checks appointment status, job id, patient opt-out, past-start (deferred only), recipient and the admin switch. It contains no call to `sendsReminders`, `hasAutomation` or `TherapistSubscriptionGuard` (grep of the service and the job confirms the only hits are lines 72 and 99).

**Result: confirmed bug, relative mode.** A therapist who downgrades to Starter keeps every reminder that was already armed; each one sends when its delayed job fires, up to the full horizon of future appointments. Nothing clears `reminder_job_id` on a plan change. The same holds for a therapist who becomes hard-locked after arming.

Fixed-time mode is less exposed: nothing is queued until the batch minute, and the batch checks the plan, so only jobs queued in the ~10 minutes before the downgrade can slip through.

### b. On upgrade, are reminders armed for appointments created while on Starter?

**No. Nothing does this.** The only callers of the bulk re-arm (`Appt/Actions/RearmTherapistUpcomingRemindersAction.php`) are the reminder-timing listener, the time-zone listener and a settings count (`Appt/Listeners/RearmUpcomingRemindersOnTimingChangedListener.php:17`, `RearmUpcomingRemindersOnTimezoneChangedListener.php:17`, `app/Filament/Physio/Concerns/ManagesPhysioSettingsProfile.php:232`). No subscription code references it.

**Result: confirmed gap, relative mode.** Appointments created on Starter were skipped at arm with an audit row and are never revisited. After upgrading, they get no reminder unless the therapist reschedules them or re-saves reminder timing or time zone in Settings (which triggers the bulk re-arm as a side effect). Fixed-time mode heals itself, because the batch scans all unsent appointments each day.

### c. How a plan change happens, and available hooks

| Path | Code | Writes |
|---|---|---|
| Admin assigns a plan | `Subs/Services/TherapistSubscriptionAssignmentService.php:38` (`assignPlan`) | cancels active rows `:147`, new row `:149-158`, audit `:171` |
| Admin edits plan on existing therapist | `app/Domains/Therapists/Actions/ApplyTherapistSubscriptionChangesAction.php:33` | updates latest row in place `:51-63`; audit `therapist.plan_changed` `:108-133` |
| Admin creates therapist with plan | `CreateTherapistWithSubscriptionAction.php:157-165` | new row |
| Self-service, demo payment | `Subs/Services/TherapistSelfSubscriptionService.php:44`, `:111-166` | plan at `:136-138` |
| Self-service, Whish callback | `Subs/Whish/Services/WhishSubscriptionFulfillmentService.php:40` | plan at `:114` |
| Renewal | no separate path; it is another subscribe | |
| Expiry | `Subs/Services/SubscriptionExpiryService.php:418-430` | status only; plan unchanged |
| Auto-grace | `SubscriptionExpiryService.php:155-234` | plan-less extension row |

**No event fires on a therapist's plan change.** `Subs/Events/` holds only plan-catalogue events (`SubscriptionPlanCreated/Updated/Deleted`) and `PaymentAmountUpdated`. The only observers on `Subscription` are for analytics caches (`app/Providers/AnalyticsServiceProvider.php:84-85`).

Hook options for a fix:

1. **New domain event** `TherapistPlanChanged(therapistUserId)` dispatched after commit from the five write paths above, with one listener that reconciles reminders. Explicit, matches the existing `TherapistReminderTimingChanged` pattern (`app/Providers/AppServiceProvider.php:345-347`). **Recommended.**
2. Observer on `Subscription` created/updated. Fewer touch points, but fires on unrelated writes (status, grace rows) and is easy to miss in tests.

One more trigger to remember: an admin editing a **plan's features** (`SubscriptionPlanUpdated`) changes entitlement for every therapist on that plan without any per-therapist write. The same listener should handle it (the repository already has `findTherapistUserIdsWithCurrentPlan`, `SubscriptionRepository.php:128`).

Simplest robust fix for (a), independent of events: add the `sendsReminders` and lockout checks to `send()` next to the opt-out re-check, closing the row as not sent with a new `closed_reason` such as `plan_no_reminders`. That is a behaviour change for paying-then-downgraded therapists, so it is a decision (D9).

### d. Do webhook status updates still apply for a therapist now on Starter?

**Yes.** The webhook path has no plan or subscription check: a grep for subscription, plan, feature, entitle, quota, billing across the controller, job, payload, `ProcessWhatsAppStatusAction`, `OutboundMessageRepository`, `ApplyReminderMessageStatusAction`, the reminder message repository and the signature middleware returns nothing. Delivered and read updates keep landing after a downgrade, so history is complete when the therapist upgrades again (supports A3).

---

## 8. Authorization and scoping

### How Physio pages scope today

No global scope, no tenant concept. The therapist id is passed explicitly into repository methods:

- `app/Domains/Finance/Repositories/TransactionRepository.php:41-50` `listForTherapist(...)`
- `app/Domains/Patients/Repositories/PatientRepository.php:36-42` `findForTherapist(int $patientId, int $therapistUserId)`
- `Appt/Repositories/AppointmentRepository.php:183-193` `findForTherapist(int $id, int $therapistId)`

Policies are Laravel gate policies under `app/Domains/<X>/Policies/`, registered explicitly in `app/Providers/AppServiceProvider.php:195-263`. Ownership check pattern: `TransactionPolicy::owns()` (`app/Domains/Finance/Policies/TransactionPolicy.php:45-52`); `PatientPolicy::view` (`app/Domains/Patients/Policies/PatientPolicy.php:18-26`). Record-by-id pattern in a page: scoped find, then `authorize`, 404 if null (`app/Filament/Physio/Patients/Pages/PatientProfile.php:65-79`; `app/Filament/Physio/Concerns/ManagesAppointmentDetail.php:243-257`).

### Proposal

New read repository, therapist id mandatory on every method (no nullable, no default), so an unscoped call cannot be written:

```php
interface ITherapistReminderReadRepository
{
    /** History: reminder messages owned by one therapist. */
    public function paginateForTherapist(
        int $therapistUserId,
        TherapistReminderFilterData $filters,
        int $page,
        int $perPage,
    ): LengthAwarePaginator;

    /** Card counts for the same filters. @return array<string,int> */
    public function countsForTherapist(int $therapistUserId, TherapistReminderFilterData $filters): array;

    /** Detail: null when the row is missing OR belongs to someone else. */
    public function findForTherapist(int $messageId, int $therapistUserId): ?AppointmentReminderMessage;

    /** Latest message per appointment, for the upcoming view. @return array<int, AppointmentReminderMessage> */
    public function latestForAppointments(int $therapistUserId, array $appointmentIds): array;
}
```

Policy: **add** abilities to the existing `AppointmentReminderMessagePolicy`, leaving `viewAny`/`view` admin-only so the admin semantics and its docblock stay true:

```php
public function viewOwnLog(User $user): bool            // physio therapist + sendsReminders()
public function viewOwn(User $user, AppointmentReminderMessage $m): bool
    // isPhysioTherapist() && (int) $m->therapist_id === (int) $user->id
```

Detail flow in the page: `findForTherapist($id, auth()->id())` → null returns "not found" → `authorize('viewOwn', $message)` → build a therapist DTO with an explicit allow-list of fields. The record id sent to the browser should be `EncryptedId`-encoded like other Physio links (`app/Core/Support/EncryptedId.php`), and the test must still prove a raw guessed id fails.

Rows with `therapist_id = NULL` (therapist account deleted, SET NULL) match nobody and are invisible to all therapists. Correct behaviour, worth one test.

### The test that proves isolation

Follow `tests/Feature/Security/CrossTenantIdorProtectionTest.php:134-180` and `tests/Feature/Filament/Physio/SubscriptionHistoryTableTest.php:123-139`:

1. Therapists A and B, both on Basic, each with a patient, appointment and reminder message row.
2. **List**: `Livewire::actingAs(A)->test(Reminders::class)` → `assertSee` A's patient name, `assertDontSee` B's patient name; card counts equal A's rows only. Repeat with a search string that matches B's patient.
3. **Detail by guessed id**: `->call('loadDetails', <B's message id, raw and encoded>)` → returns null / not found, and the response contains none of B's patient name, masked phone or text.
4. **Policy**: `Gate::forUser(A)->denies('viewOwn', $bMessage)`.
5. **Repository unit test**: `findForTherapist($bMessage->id, A->id)` is null; `paginateForTherapist(A->id, …)` never returns B's ids, including when a filter value is B's patient name.
6. **Upcoming view**: A's page never lists B's appointments for the same day.
7. Admin and patient users cannot open the Physio page (existing panel middleware; one assertion).

---

## 9. Physio panel conventions

### Panel

`app/Providers/Filament/PhysioPanelProvider.php`: id `physio` `:42`, path `physio-dashboard` `:43`; pages auto-discovered from `app/Filament/Physio/Pages` `:96-98`; nav groups Clinical, Business, Account `:63-70`; styles injected through `PhysioStyleRegistry::resolve()` `:148-157`.

Existing nav order: Dashboard 10, Patients 15, Appointments 20, Exercises 40, Templates 50 (Clinical); Analytics 60, My Income 70, Subscription 80 (Business); Notifications 910, Settings 920 (Account).

**Proposed registration:** group `Clinical`, sort `30` (directly under Appointments), label `Reminders`, slug `reminders`, icon `heroicon-o-bell-alert`. Name clash to be aware of: a Settings tab component `app/Filament/Physio/Livewire/PhysioSettingsRemindersTab.php` already exists; name the page class `Reminders` under `Pages/` and prefix supporting classes `TherapistReminder…`.

### Template to follow

Closest Physio page with cards, a filterable table and a modal: **Income Statement**. For the read-only log behaviour (URL filters, card-click filters, Alpine-opened detail modal) the admin WhatsApp page is the closer model. Use Income Statement for Physio structure and the admin page for behaviour.

| Role | File |
|---|---|
| Page class | `app/Filament/Physio/Pages/Finance/IncomeStatement.php` (trait `:29`, nav `:32-42`, role check `:66`, authorize `:230`) |
| Blade | `resources/views/filament/physio/pages/finance/income-statement.blade.php` (styles push `:3-5`, header `:65-83`, filter popover `:136-216`, stat cards `:236-279`) |
| Livewire table | `app/Filament/Physio/Livewire/IncomeStatementTransactionsTable.php` + `app/Filament/Physio/Concerns/ManagesIncomeStatementTransactions.php` |
| Table partial | `resources/views/filament/physio/pages/finance/partials/transactions-panel.blade.php` |
| Modal | `…/partials/edit-transaction-modal.blade.php` using `x-form-modal` |
| CSS | `public/css/filament/Physio/Pages/income-statement.css` (root `.is-page`, prefix `.is-`) |
| Style bundles | `app/Filament/Physio/Support/PhysioStyleRegistry.php:98-138` (page → `[PCD, MODALS]`) |

**Styling convention, as the code actually does it:** an external per-page stylesheet under `public/css/filament/Physio/Pages/`, pushed from the Blade with `@push('styles')`, with a page-prefixed root class and raw `@media` rules. It is **not** an inline scoped `<style>` block: the Income Statement Blade has none. One older audit states the rule as "scoped `<style>` blocks" (`docs/najdi/audits/admin-analytics-page-audit.md:313`), another describes the per-page stylesheet (`docs/najdi/audits/clinic-location-map-pin-audit.md:97`). There is no root `CLAUDE.md`, `AGENTS.md` or `README.md` to settle it. Decision D10; recommendation is to follow the code. Proposed: `public/css/filament/Physio/Pages/reminders.css`, root `.rm-page`, prefix `.rm-`, plus a `PhysioStyleRegistry` entry. The admin page's tests also forbid inline `style=` and Tailwind breakpoint prefixes (`WhatsAppMessagesPageTest.php:419-421`); adopt the same assertion.

Queries in `income-statement.css`: `@media` at `:733 (max 767)`, `:1078 (min 1280)`, `:1089 (max 1199)`, `:1104` and `:1136 (max 1023)`, `:1364 (max 639)`, `:1422 (max 1023)`, `:1575 (max 399)`, `:1591 (hover: none) and (pointer: coarse)`. No `@container` in this file. The modal CSS (`public/css/filament/form-modal.css`) defines a container on `.tm-modal` `:132-133` and uses `@container tm-modal` at `:764`, `:2036`, `:2042`.

### Mobile and iPad behaviour of the template (from the CSS, not browser-tested)

- Phone (≤639px): stat cards in one column; table rendered as stacked labelled cards; modal becomes a near-full-height sheet (`form-modal.css:1026-1039`).
- iPad portrait (≤1023px): stat cards 2+1; table rows become labelled cards via `td::before` + `data-label` (`income-statement.css:1422-1486`).
- iPad landscape (1024px): the desktop table and 3-column cards apply, because the rules stop at 1023px.
- Touch: 44px tap targets under `(pointer: coarse)` `:1591-1600`.

### Links for row actions

- Patient profile: `PatientProfile::getUrl(['patient_id' => EncryptedId::encode($id)], panel: 'physio')` (example `app/Filament/Physio/Support/AppointmentDetailPayload.php:93`).
- wa.me: no Physio helper. The only uses are patient-facing (`Appt/Actions/ResolveAppointmentContactLinkAction.php:45`, format `'https://wa.me/'.ltrim($e164, '+')`). Add a small helper. Build the link from the **live** patient or guardian phone, server-side, only for the therapist's own patient; do not decrypt the stored `recipient_phone` for this.

### Architecture conventions

`app/Domains/<Domain>/` with `Actions/`, `Services/`, `Repositories/`, `DTO/`, `Policies/`, and interfaces under `Interface/Repositories/I*.php` (the convention the Appointments and Automation domains use). Bindings in the domain provider, e.g. `Appt/Providers/AppointmentsServiceProvider.php:32-34`. Tunable numbers in `config/*.php` as commented literals without `env()` (`config/whatsapp_reminder_log.php:17-27`). Migrations additive and reversible (`docs/najdi/specs/online-booking-spec.md:518`).

---

## 10. Edge cases: current behaviour

| Case | Current behaviour | Effect on the page |
|---|---|---|
| **Rescheduled after reminder sent** | Same window (relative: same calendar day; fixed: same batch anchor): no resend, audit `reminder.resend_suppressed_same_window` (`AppointmentReminderService.php:197-238`). Different day: `reminder_sent_at` cleared and a new reminder armed `:240-246`. The old message row stays, linked to the same appointment, **with its snapshot of the old date and time**. | An appointment can have several message rows. Upcoming view: show the latest. History: show the snapshot date and mark older rows "appointment was later moved". |
| **Rescheduled before send** | New job id; the old job exits and closes its row as `replaced` `:338-347`. | Hide `replaced` rows. |
| **Cancelled then restored** | Cancel clears `reminder_job_id`, keeps `reminder_sent_at` (`AppointmentService.php:348-361`). Restore re-arms only if never sent (`AppointmentReminderService.php:127-129`, `:249-258`). | Restored and already reminded: shows the original Delivered/Read. Correct. |
| **Appointment deleted** | Hard delete (no SoftDeletes; `AppointmentRepository.php:346-365`). Message row survives with `appointment_schedule_id = NULL` and its snapshots. | History row still renders from snapshots; no "open appointment" link. |
| **Patient soft-deleted (unlinked)** | Unlink does not cancel armed reminders (`app/Domains/Patients/Actions/Patient/UnlinkPatientFromTherapistAction.php:58-66`). **(inferred)** The job still runs, finds no recipient, ends as `no_contact`. Old message rows keep `patient_id` (soft delete does not trigger SET NULL) and the name snapshot. | Row renders from the snapshot; "open patient profile" must be hidden when the patient is trashed. |
| **Location soft-deleted** | Reminder path loads the location `withTrashed` (`Appt/Repositories/AppointmentReminderRepository.php:24`); `location_label` is a snapshot. Deleting a location with future appointments is blocked (`app/Domains/Therapists/Services/TherapistLocationService.php:125-142`). | No issue; label comes from the snapshot. |
| **Therapist with multiple locations** | Zone, reminder mode and time are per therapist, not per location. Only message content (address, phone, map link) and the template (clinic vs private, by `location_type`) vary (`AppointmentReminderTemplateResolver.php:17-29`). | Optional location column or filter from `location_label`; nothing structural. |
| **Opt-out toggled after arming** | OFF: unclaimed armed jobs are cancelled (`Appt/Actions/CancelPatientUpcomingRemindersAction.php:29-52`); `send()` re-checks anyway `:349`. ON: future unsent appointments are re-armed (`RearmPatientUpcomingRemindersAction.php:30-54`). A therapist cannot turn reminders back on once the patient or guardian turned them off (`SetPatientAppointmentRemindersAction.php:46-50`). | Upcoming view reads live opt-out state, so it flips at once. Say who turned it off (`appointment_reminders_disabled_by`) so the therapist knows whether they can change it. |
| **Rows with no appointment link** | Deleted appointments and some backfill rows (`BackfillReminderMessageLogAction.php:122`, `:153`). | Render from snapshots; if a row also has no `therapist_id` it is invisible to therapists. |
| **Retention and pruning** | Message and event rows are **never deleted** (`config/whatsapp_reminder_log.php:8-11`). Daily prune clears raw Meta payloads after 30 days and deletes link clicks after 180 days (`routes/console.php:116-121`; config `:17-19`). Neither is shown to therapists. | History is effectively unlimited; default the period to 7 days and offer 30/90/all like the admin page. |
| **Stuck "armed" marker** | `reminder_job_id` can stay set after the job exited without sending (admin switch off `:392-406`). | Apply the grace-window rule from section 4. |
| **Recurring appointments** | No recurrence model exists. | Nothing to handle. |

### What the empty state should cover

1. Upcoming view: no appointments today or tomorrow.
2. History: no reminders in the chosen period (offer a wider period).
3. Filters or search match nothing (offer "clear filters"). The admin page already distinguishes 2 and 3 (`WhatsAppMessagesPageTest.php:265`).
4. Brand-new Basic or trial therapist with no appointments yet: explain what will appear and link to reminder settings.
5. Basic therapist whose reminders cannot go out because the platform switch is off: say reminders are paused, not "nothing to show".
6. Starter: the lock screen (Batch C), not an empty state.

---

## 11. Tests

### Existing tests to extend or mirror

| Area | File | Notes |
|---|---|---|
| Admin page | `tests/Feature/Filament/Admin/WhatsAppMessagesPageTest.php` | access `:111-131`, cards and filters `:141-193`, URL state `:208`, periods `:245`, empty states `:265`, detail `:298-347`, backfill `:382`, tampered id `:393`, modal and no inline styles `:412` |
| Error copy | `tests/Unit/Domains/Automation/Support/WhatsAppErrorExplanationTest.php` | `:7`, `:52`, `:60` |
| Status resolver | `tests/Unit/Domains/Appointments/Support/ReminderMessageStatusResolverTest.php` | `:18`, `:33` |
| Reminder log + webhooks | `tests/Feature/Domains/Appointments/WhatsAppReminderLogWebhookTest.php`, `WhatsAppReminderLogCaptureTest.php`; `tests/Feature/Domains/Automation/MetaWhatsAppWebhookTest.php`, `OutboundMessageLoggingTest.php` | |
| Arming and job | `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | arm `:52-92`, reschedule `:105-180`, invalidate `:213`, restore `:234`, send `:315-374`, skips `:562-575`, retries `:604-648`, fixed-time `:691-714`, bulk re-arm `:767` |
| Fixed-time batch | `tests/Feature/Console/SendFixedTimeAppointmentRemindersCommandTest.php` | |
| Zone change | `tests/Feature/Domains/Appointments/PracticeTimezoneChangeRearmTest.php` | |
| Opt-out | `tests/Feature/Domains/Patients/PatientAppointmentRemindersTest.php` | `:69-190` |
| **Plan gating of reminders** | `tests/Feature/Domains/Subscriptions/AutomationFeatureGatingTest.php` | Starter vs Basic on create, reschedule, restore `:100-198`. **Batch D extends this file.** |
| Feature service | `tests/Unit/Domains/Subscriptions/Services/FeatureAccessServiceTest.php`; `tests/Unit/Domains/Subscriptions/PlanFeatureGuardrailsTest.php` | |
| Lock UI precedent | `tests/Feature/Filament/Physio/AnalysisFeatureGatingTest.php` | lock panels `:50`, no locked data serialised `:94` (mirror this for the lock screen) |
| Lockout and grace | `tests/Feature/Filament/Physio/RequiresActiveTherapistSubscriptionTest.php`; `tests/Feature/Auth/TherapistSubscriptionAccessStatesTest.php`; `tests/Feature/Subscriptions/LockedTherapistJobGatingTest.php:30` | |
| Cross-therapist isolation | `tests/Feature/Security/CrossTenantIdorProtectionTest.php` | add the Reminders cases here |
| Settings gate | `tests/Feature/Filament/Physio/SettingsPageTest.php:232` | |
| Style registry | `tests/Unit/Filament/Admin/AdminStyleRegistryTest.php:55` | Physio equivalent, if one exists, was not checked |

Not covered anywhere today: plan downgrade after arming, upgrade re-arm, patient soft-delete with an armed reminder.

### Full-suite command

Inside the app container (Compose service `app`, currently running):

```
docker compose exec app php artisan test --parallel --exclude-testsuite=Browser
```

Source: `docs/najdi/audits/whatsapp-reminders-build.md:186`. Do not use the `composer test` script as the full run: it passes `--testsuite=Unit --testsuite=Feature` (`composer.json:67`), and repeated `--testsuite` flags do not union in this repo. Suites are defined in `phpunit.xml:8-15`.

---

## 12. Proposed Phase 2 scope

Nothing below changes or deletes existing user data. The single item that changes **behaviour** for existing users is D-1 (stopping armed reminders on downgrade); it clears a job marker on appointment rows and deletes nothing.

### Batch A: read repository, status mapper, policy, tests

Create
- `Appt/Interface/Repositories/ITherapistReminderReadRepository.php`
- `Appt/Repositories/TherapistReminderReadRepository.php`
- `Appt/DTO/TherapistReminderFilterData.php` (period, label filter, search; no therapist id inside the DTO)
- `Appt/DTO/TherapistReminderRowData.php`, `TherapistReminderDetailData.php` (explicit allow-list of fields)
- `Appt/Enums/TherapistReminderLabel.php` (the six labels, tone, icon)
- `Appt/Support/TherapistReminderStatusMapper.php` (section 4 table; takes "now" and the N-hours value as inputs so it is pure and unit-testable)
- `Appt/Support/TherapistReminderReasonCopy.php` (therapist-safe reason lines, wrapping `WhatsAppErrorExplanation`)
- `Appt/Services/TherapistReminderLogService.php` (history list, counts, detail)

Modify
- `Appt/Policies/AppointmentReminderMessagePolicy.php` (add `viewOwnLog`, `viewOwn`; leave existing abilities untouched)
- `Appt/Providers/AppointmentsServiceProvider.php` (bind the interface)
- `config/whatsapp_reminder_log.php` (add `therapist_not_delivered_after_hours`, `therapist_default_per_page`, `therapist_armed_grace_minutes`)

Migrations: none required. Optional additive index `(therapist_id, appointment_date)` on `appointment_reminder_messages` only if D5 chooses appointment-day filtering.

Tests: mapper unit test covering every row of the section 4 table; reason-copy test asserting no Meta code, wamid, template name or price ever appears; repository scoping tests; policy tests; a backfill-row test.

### Batch B: Physio page, cards, table, filters, detail modal, empty state, CSS

Create
- `app/Filament/Physio/Pages/Reminders.php` (uses `RequiresActiveTherapistSubscription`)
- `resources/views/filament/physio/pages/reminders.blade.php` and partials `reminders/partials/{upcoming-list,history-table,detail-modal,empty-state}.blade.php`
- `public/css/filament/Physio/Pages/reminders.css` (`.rm-` prefix, raw `@media`/`@container`, card layout ≤1023px, 44px touch targets)
- `Appt/Services/TherapistUpcomingRemindersService.php` and `Appt/DTO/TherapistUpcomingReminderData.php` (section 5 decision order)
- `Appt/Support/WhatsAppChatLink.php` (wa.me builder)

Modify
- `app/Filament/Physio/Support/PhysioStyleRegistry.php` (page → bundles)
- `Appt/Services/AppointmentReminderRecipientResolver.php` or a sibling: add a batched "has a reachable recipient" lookup (additive method)
- `Appt/Support/AppointmentReminderSendInstantResolver.php`: only if an "expected send time" helper is added (additive)

Migrations: none. Config: none beyond Batch A.

Tests: `tests/Feature/Filament/Physio/RemindersPageTest.php` (cards equal table counts, filters, URL state, periods, each empty state, upcoming states for relative and fixed-time, practice-zone "today", no inline styles, no forbidden strings in rendered HTML); additions to `tests/Feature/Security/CrossTenantIdorProtectionTest.php` (section 8).

### Batch C: plan gating and lock screen

Create
- `resources/views/filament/physio/partials/feature-lock-screen.blade.php` (generic: title, body, plan name, button to the Subscription page)
- `Subs/Support/FeatureUpgradeHints.php` (cheapest purchasable plan with `automation_enabled`), or extend `AnalyticsUpgradeHints`

Modify
- `Reminders.php`: when `sendsReminders()` is false, render only the lock screen and **run no queries and serialise no data**; `loadDetails` and every other Livewire action must abort for a gated therapist
- `reminders.css`: lock styles

Migrations: none. Config: none.

Tests: Starter sees the nav item and the lock screen, no rows in the HTML, forged Livewire calls refused; Basic and Free Trial see the page; downgrade Basic → Starter locks on the next request with row counts in the database unchanged; upgrade back shows history again; grace and hard-lock behaviour unchanged.

### Batch D: plan-change fixes (both bugs in section 7 are confirmed)

D-1, stop armed reminders after downgrade or lockout
- Modify `Appt/Services/AppointmentReminderService.php::send()`: add the plan and lockout check beside the opt-out re-check; clear the job id if it still matches, close any open row as not sent with a new `closed_reason` (`plan_no_reminders`), audit `reminder.skipped_feature_gate` with trigger `send`.
- Modify `Appt/Services/WhatsAppReminderAdminService.php` `NOT_SENT_REASONS` and the therapist reason copy for the new reason.
- Optional, tidier: bulk-clear on downgrade via the event below, so the upcoming view is right immediately instead of at job time.

D-2, arm upcoming appointments on upgrade
- Create `Subs/Events/TherapistPlanChanged.php`; create `Appt/Listeners/ReconcileRemindersOnPlanChangedListener.php` calling `RearmTherapistUpcomingRemindersAction` with a new trigger `plan_change` when the therapist now has reminders, and the bulk clear when they do not.
- Modify the five write paths in section 7c to dispatch the event after commit; register the listener in `app/Providers/AppServiceProvider.php` next to `:345-347`; also react to `SubscriptionPlanUpdated` for feature edits.
- Check before building: `RearmTherapistUpcomingRemindersAction` was written for timing and zone changes; confirm it does not re-send already-sent reminders in this use (its tests say it does not: `AppointmentReminderTest.php:868`).

Migrations: none. Config: none.

Tests (extend `AutomationFeatureGatingTest.php`): armed on Basic, downgraded, job runs → nothing sent, row closed, audit written; created on Starter, upgraded → armed once, no duplicate for already-sent; fixed-time mode unaffected; a plan feature edit reconciles all therapists on that plan; webhook status still applies after downgrade.

---

## 13. Open decisions for Najdi

**D1. Starter: hide or lock?**
Options: (a) nav visible, full-page lock with an upgrade button; (b) hide the nav item, matching how the reminders settings tab is hidden today; (c) nav visible, page shows a preview with a lock tile like Analytics.
Recommendation: **(a)**. It matches "nav always visible, lock in place" from Analytics and gives the upgrade path the product currently lacks. Accept that it is new UI. Follow-up worth considering: the Settings reminders tab is hidden for Starter, which will look inconsistent next to a visible locked page.

**D2. Downgrade: full lock or read-only tail?**
Options: (a) lock immediately; (b) keep history readable for N days or for reminders already sent.
Recommendation: **(a) once D-1 ships**, because then nothing sends after a downgrade and there is nothing new to follow up on. If D-1 is postponed, choose (b): otherwise reminders keep going to patients while the therapist cannot see them.

**D3. Resend button?**
Options: (a) none in v1; (b) resend for Not delivered / Not sent.
Recommendation: **(a)**. A resend would need to pass the plan gate, the send budget and the "do not send twice in the same window" rule, and most failures (number not on WhatsApp, opted out) would fail again. The wa.me link covers the follow-up.

**D4. Reminders only, or also `booking_confirmed`?**
Recommendation: **reminders only**. `booking_confirmed` is not sent by any production code today, so there is nothing to show. Revisit when online booking sends it.

**D5. Status chip on the calendar appointment modal?**
Options: (a) not in v1; (b) add a chip in `resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php` (status row at `:121-130`, payload from `app/Filament/Physio/Support/AppointmentDetailPayload.php:81-86`).
Recommendation: **(b) as a small follow-up after Batch B**, reusing the same mapper and upcoming-state service. It is where therapists already look, and for Starter it should simply be absent. Related sub-choice: history filters by send time (index exists) or by appointment day (needs one additive index). Recommendation: send time.

**D6. What does "Sent, nothing since" become, and after how long?**
Options: (a) "Not delivered" after N hours; (b) stays "Sent" forever; (c) "Not delivered" only once the appointment has started.
Recommendation: **(a) with N = 24**, as a display rule only (stored rows untouched), with copy that says "no confirmation" rather than "failed". Meta sends no "delivered" while a phone is off, so a hard claim would be wrong. The value goes in `config/whatsapp_reminder_log.php`.

**D7. Past reminders that were skipped without a row (opt-out, no phone, plan gate)**
Options: (a) history shows message rows only; skipped ones appear only in the upcoming view while the appointment is today or tomorrow; (b) history is driven by appointments, so every past appointment shows a reminder state, with reasons read from `audit_logs`; (c) start writing a not-sent row at skip time (additive, no new table, forward-only).
Recommendation: **(a) for v1, plus (c) in Batch D** so that from then on history is complete. (b) couples the page to audit-log wording and is the most work.

**D8. May the therapist see the message text?**
Options: (a) no text, status only; (b) show the rendered text of their own reminders in the detail modal.
Recommendation: **(a) for v1**. The text is stored encrypted and the existing policy docblock treats it as admin-only. The therapist already knows the template from Settings (`resources/views/components/appointment-reminder-preview.blade.php`).

**D9. Fix scope for the downgrade bug**
Options: (a) check the plan in `send()` only; (b) event-driven bulk clear only; (c) both.
Recommendation: **(c)**: (a) is the guarantee, (b) keeps the upcoming view honest and is needed for the upgrade fix anyway. Confirm the business rule first: should a reminder that was armed while the therapist was paying still go out after they downgrade? The code today says yes by omission.

**D10. CSS convention**
Options: (a) external per-page stylesheet with a page prefix, as every Physio page does; (b) inline scoped `<style>` block, as the brief and one older audit say.
Recommendation: **(a)**, follow the code.

**D11. Free Trial**
The trial plan includes reminders, so trial therapists get the page unlocked. Recommendation: keep it; it shows the feature working during the trial. Flagging only because A1 reads as "Basic only".

**D12. Who the wa.me link opens a chat with**
When the reminder went to a guardian, options are: (a) always the patient's own number; (b) the recipient who actually received it, labelled "Guardian".
Recommendation: **(b)**, falling back to the patient; hide the action when no valid mobile exists.

**D13. Nav placement**
Recommendation: Clinical group, sort 30, directly under Appointments. Alternative: Business group near Analytics.

---

## Not verified

- Whether backfilled reminder rows carry `therapist_id` and name snapshots (needs a read-only look at dev data or `BackfillReminderMessageLogAction` in full).
- The 10 commits on `main` that `dev` lacks.
- Runtime behaviour of the inferred items: webhook-before-wamid race (section 4), fixed-time send landing 10 minutes late (section 5), soft-deleted patient ending as `no_contact` (section 10).
- Admin UI entry points that call the plan assignment services (section 7c lists the services, not every button).
- `WhatsAppErrorExplanationData`, `WhatsAppFailedSend`, `ReminderMessageEventType` and `ValidatesCustomDateRangeApply` were referenced, not opened.
- Mobile and iPad behaviour is read from CSS, not checked in a browser.
- Production database driver (migrations use Postgres-specific SQL; `postgres` is the running Compose service).
