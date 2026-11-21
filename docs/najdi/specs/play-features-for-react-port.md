# Features built on `play` after `work/from-play` forked: port brief

Purpose: a hand-off document. An AI agent will read it and rebuild, on branch `work/from-play`
(Laravel API + React frontend), the features that were built on `play` (Laravel + Livewire/Filament
frontend) after `from-play` was taken from it. Each block below is one feature: what it does, which
files it touches, the rules and logic, the third-party integration, the data, and what a React port
needs to expose.

Written on 2026-11-21 from `play` @ `4738bacd5` (which already contains all of `main`/`dev`).

---

## 0. Read this first

### 0.1 Branch facts

| Item | Value |
|---|---|
| Fork point | `e266e62fb`, 2026-10-02, "fix: update exercise options binding in combobox..." |
| `play` commits after the fork | 204 (165 non-merge). About 2,078 files changed |
| What `play` contains | Everything from `main` and `dev` too (they were merged into `play` on 2026-11-21). So "play" below means play + main + dev |
| Frontend of `play` | Livewire + Filament pages and Blade views. These are only a reference for behaviour |
| Frontend of `from-play` | React (Vite SSR renderer, `resources/js`) on a Laravel JSON API (`app/Http/Controllers/Api/...`) |

### 0.2 What a port means here

- **Backend (PHP domain code, migrations, jobs, commands, config) can mostly be copied** from `play`.
  It has no dependency on Filament/Livewire except where a block says so. Copy the files, then adapt
  namespaces/bindings if `from-play` moved something.
- **UI is not copied.** Every Filament page / Livewire component / Blade view listed here is *behaviour
  reference only*. Rebuild it as React pages plus JSON endpoints in `app/Http/Controllers/Api/{Admin,Physio,Patient}`.
- Always diff before copying: `git diff work/from-play play -- <path>`. Many files already exist in
  `from-play` in an older form (see the "Status in from-play" line of each block).
- Do not re-port `play`-only Filament plumbing (`app/Filament/**`, `app/Livewire/**`,
  `app/Providers/Filament/**`, `config/filament.php`, `config/livewire.php`, `config/laralcn-ui.php`).

### 0.3 The single most important cross-cutting change: WhatsApp is Meta-only

On `play` (after the merge) **Twilio is gone completely**. Every WhatsApp message goes through the
Meta WhatsApp Cloud API (Graph API), by approved template name. `from-play` still has the old
"Twilio default, Meta optional" arrangement (`TwilioWhatsAppChannel`, `WhatsAppProvider::isMeta()`,
`MESSAGE_CHANNEL`, `LogMessageChannel`, `services.twilio.*`, `contentSid`/`variables` on `MessageData`,
`twilio/sdk` in composer). Block 1 describes the target state. When porting:

- delete: `TwilioWhatsAppChannel`, `LogMessageChannel`, the `whatsapp_messages` model/repository/policy
  (play's early parallel log, replaced by `outbound_messages`), `services.twilio`, `services.message_channel`,
  `services.whatsapp_provider`, `WHATSAPP_PROVIDER`, `MESSAGE_CHANNEL`, all `TWILIO_*` env keys, `twilio/sdk`;
- `MessageData` becomes `(to, body, templateKey, therapistId, userId, template: WhatsAppTemplateMessage, context: MessageContext, correlationId)`.
  `to` is a plain phone, **not** `whatsapp:+...`. No `variables`, no `contentSid`;
- `WhatsAppProvider` keeps only two constants (`TWILIO`, `META`) used to label old log rows.

### 0.4 Block index and status in `from-play`

"Backend present" means the PHP files exist in `from-play` (checked by path, not by content: always diff).

| # | Block | Backend in from-play | Needs |
|---|---|---|---|
| 1 | Meta WhatsApp Cloud API integration + safety layer | Older dual-provider version only | Port backend, convert everything to Meta-only |
| 2 | Appointment link codes (`/map/{code}`, `/contact/{code}`) | Early version | Port newer code, click tracking, restyled page |
| 3 | WhatsApp reminder log (per-reminder timeline) | Missing | Port backend |
| 4 | Therapist "WhatsApp reminders" page | Missing | Backend + new React page + API |
| 5 | Admin "WhatsApp Messages" page + WhatsApp admin alerts | Missing | Backend + new React page + API |
| 6 | WhatsApp operations: commands, quality check, account events, backoff | Missing | Port |
| 7 | Plan-change reminder reconcile + locked-feature upsell | Partly missing | Port events/listeners, React lock dialog |
| 8 | Online booking (public flow, settings, requests, strikes, notifications) | Backend present (150 of 165 files) and React screens exist | Convert booking messaging to Meta-only, port the 15 missing files and later fixes |
| 9 | Therapist leads pipeline (import/export/bulk/stats/drawer) | Only the old basic create/update | Port backend + rebuild admin page |
| 10 | Patient identity lock + admin "can edit patient identity" switch | Missing | Port |
| 11 | Recent patients in the Physio search bar | Missing | Port + React search dropdown |
| 12 | Appointment improvements (auto-close sweep, chain stats, PDF day/week/month, patient selection) | Partly missing | Port |
| 13 | Case referral detail columns | Missing | Port |
| 14 | Maintenance mode + command | Partly (login service exists) | Port rest |
| 15 | Role-aware 404 page with fallback route | Partly (`NotFoundPageContext`) | Port controller + routes |
| 16 | Therapist locations actions, deletability check | Missing | Port |
| 17 | Misc smaller items (see list) | Mixed | Check each |

---

## 1. Meta WhatsApp Cloud API integration and sending safety layer

**What it is.** Every outbound WhatsApp message (reminders, activation, login-ready, OTP, account-locked,
subscription-expiry, booking-confirmed, an auto-reply) is sent as an approved Meta *template* through
the Cloud API. A shared "budget" throttles all sends; over-budget sends are delayed on the queue, never
dropped. Meta tells us about delivery through a signed webhook.

**Status in from-play.** Has `MetaWhatsAppChannel`, `MetaGraphWhatsAppClient`, the webhook controller/job,
`WhatsAppTemplate`, `WhatsAppTemplateMessage` in their first (10-31) form, plus the Twilio code. Missing
the entire safety layer, the new events, the diagnostics and everything in blocks 3 to 6.

### 1.1 Third-party facts (must be preserved)

| Item | Value / rule |
|---|---|
| Provider | Meta WhatsApp Cloud API, Graph `v26.0` (`META_WA_API_VERSION`) |
| WABA id | `1847330349596877` (`META_WA_WABA_ID`) |
| Phone number id | `1448175831706017` (`META_WA_PHONE_NUMBER_ID`) |
| Env keys | `META_WA_ACCESS_TOKEN`, `META_WA_PHONE_NUMBER_ID`, `META_WA_WABA_ID`, `META_WA_API_VERSION`, `META_WA_VERIFY_TOKEN`, `META_APP_SECRET`, `META_WA_BASE_URL` (default `https://graph.facebook.com`), `META_WA_TIMEOUT` (15), `WHATSAPP_TEST_PHONES` |
| Config | `config/services.php` key `meta_whatsapp` (+ `whatsapp_test_phones`), `config/whatsapp.php` (safety layer), `config/whatsapp_reminder_log.php`, `config/appointment_links.php` |
| Token permissions | System-user token needs `whatsapp_business_messaging` (send) and `whatsapp_business_management` (read templates, quality) |
| Production boot guard | `AutomationServiceProvider::boot()` throws in production when `META_WA_ACCESS_TOKEN`, `META_WA_PHONE_NUMBER_ID` or `META_APP_SECRET` is empty. It is skipped when argv is `package:discover` or `filament:upgrade` (image build has no env). Keep the skip for whatever artisan commands run at image build in `from-play` |
| Tests | `tests/Pest.php` blanks `META_WA_ACCESS_TOKEN`, `META_WA_VERIFY_TOKEN`, `META_APP_SECRET`; `tests/TestCase.php` binds a fake `IMessageChannel` so nothing reaches Graph |

### 1.2 Approved templates (`app/Domains/Automation/Enums/WhatsAppTemplate.php`)

All have language code `en` (the Arabic text is a second half *inside* the same English template body).
All URL buttons start with `https://theralink.cloud` and are listed in `buttonUrls()`.
Meta names live only in `metaName()`.

| Enum case | Meta template name | Body params | Button params |
|---|---|---|---|
| `AppointmentReminder` (clinic) | `appointment_reminder` | 1 to 6 English half, 7 to 12 Arabic half | 0 = map code (`/map/{{1}}`), 1 = contact code (`/contact/{{1}}`) |
| `AppointmentReminderPrivate` | `appointment_reminder_private` | 1 to 5 English, 6 to 10 Arabic (no address) | 0 = contact code |
| `SubscriptionExpiry` | `subscription_expirysubscription_reminder___` (exact name approved in WhatsApp Manager, keep the odd spelling) | 1 therapist name, 2 the same name (Arabic half) | static button to `/physio-dashboard/subscription` |
| `LoginReady` | `login_ready` | none | 0 = path after host |
| `AccountLocked` | `account_locked` | none | static `/forgot-password` |
| `AccountActivation` | `account_activation` | none | 0 = bare activation token (`/activate/{{1}}`) |
| `VerificationCode` | `verification_code` | 1 = code (Authentication category, English only) | 0 = copy-code button = same code |
| `BookingConfirmed` | `booking_confirmed` | same as `AppointmentReminder` | same as `AppointmentReminder` |

`WhatsAppTemplateMessage::verificationCode($code)` is the factory for the OTP. Other messages are built by
`AppointmentWhatsAppMessageBuilder` (reminders and booking_confirmed), `ActivationWhatsAppVariables`,
`SubscriptionExpiryService`, `SendLoginReadyMessageAction`, `DispatchAccountLockoutNotificationJob`,
`DispatchPasswordResetOtpJob`.

Arabic half rules: Levantine month names, **Western digits**, and each parameter in the Arabic half is wrapped
in a Unicode first-strong isolate (`UnicodeIsolate::wrap`, U+2068 to U+2069) so numbers/signs in an address or phone
are not reordered inside the right-to-left paragraph. `WhatsAppVariableSanitizer` cleans newlines/length for
parameters. `WhatsAppParameterRedactor::redact()` scrubs parameters (codes, tokens) from any exception text before logging.

### 1.3 Message flow and files

```
caller (job/action) -> IMessageChannel
   = GuardedMessageChannel( MetaWhatsAppChannel )        // app/Domains/Automation/Channels
        |- WhatsAppSendBudget::acquire(class, recipientHash)   // decides allow/defer
        |- MetaWhatsAppChannel -> IMetaWhatsAppClient (MetaGraphWhatsAppClient) -> Graph
        '- throttle code from Meta -> WhatsAppSendDeferred
```

| Concern | Files (all under `app/Domains/Automation` unless noted) |
|---|---|
| Channel stack | `Channels/GuardedMessageChannel`, `Channels/MetaWhatsAppChannel`, `Channels/QueueingMessageChannel` (`IQueueableMessageChannel::sendOrQueue()`), `Interface/Channels/*`, binding in `AutomationServiceProvider` |
| Meta HTTP client | `Clients/MetaGraphWhatsAppClient` (+ `Interface/Clients/IMetaWhatsAppClient`), `Clients/MetaGraphDiagnosticClient` (GET-only reader for diagnostics), `Exceptions/MetaWhatsAppApiException` (permanent vs throttle code lists), `Exceptions/MessageDeliveryException` (`isPermanent()`, `isThrottle()`, `afterDelivery()`, `metaError()`), `Exceptions/WhatsAppSendDeferred` |
| Payload | `Support/WhatsAppTemplatePayloadBuilder` (exact Cloud API payload, shared by live sends and diagnostics), `Support/WhatsAppRecipientNumber`, `Support/WhatsAppRecipientHash` |
| Budget | `Services/WhatsAppSendBudget`, `Enums/WhatsAppSendClass`, `Enums/WhatsAppDeferralReason`, `Enums/WhatsAppSendOutcome`, `DTO/WhatsAppSendDecision`, `DTO/WhatsAppSendReceipt`, `Support/WhatsAppBackoff`, `Support/WhatsAppMessagingLimit`, `Interface/Repositories/IWhatsAppRecipientWindow` + `Repositories/WhatsAppRecipientWindow` |
| Deferred sends | `Jobs/SendQueuedWhatsAppJob` (encrypted, rechecks kill switch each try, stops after `deferral_deadline_hours`), `Jobs/Concerns/DefersWhatsAppSends`, `DTO/WhatsAppQueuedAudit` |
| Webhook in | `app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController`, `app/Http/Middleware/VerifyMetaWebhookSignature`, `Jobs/ProcessMetaWhatsAppWebhookJob`, `Support/MetaWebhookPayload`, `Actions/ProcessWhatsAppStatusAction`, `Actions/ProcessWhatsAppButtonReplyAction`, `Actions/HandleInboundWhatsAppMessageAction`, `Actions/HandleWhatsAppAccountEventAction` |
| Events | `Events/WhatsAppTemplateAccepted`, `WhatsAppTemplateRefused`, `WhatsAppStatusReceived`, `WhatsAppButtonReplied`, `WhatsAppSendDropped`, (existing) `WhatsAppMessageFailed`; listener `Listeners/RecordDroppedWhatsAppSendListener`, registered in `app/Providers/AppServiceProvider` |
| Log tables | `outbound_messages` (model `OutboundMessage`, repo `Repositories/OutboundMessageRepository`, read repo `OutboundMessageReadRepository`), `whatsapp_orphan_events` (`Models/WhatsAppOrphanEvent`, repo, `Actions/PruneWhatsAppOrphanEventsAction`) |
| Admin alert inbox | `Services/WhatsAppAdminAlertService`, event `app/Domains/Notifications/Events/System/WhatsAppAdminAlert`, severities in `NotificationRepository` (`whatsapp_recipients_95`, `whatsapp_quality_dropped`, `whatsapp_account_update` = danger; `whatsapp_recipients_80`, `whatsapp_limit_changed` = warning) |

### 1.4 The send budget (`config/whatsapp.php`), exact numbers

- Global windows shared by every send: 20 per second, 600 per minute, 5000 per hour. `urgent_reserve_percent` 10:
  standard sends may use only 90 percent of each window.
- **Urgent** class = templates `VerificationCode` and `AccountLocked` (queue `whatsapp-otp`): may use the reserve, skip the per-number
  rules and the 95 percent pause. Everything else is **Standard** (queue `whatsapp`).
- Per recipient, standard only: minimum gap 10 seconds, daily cap 10 messages.
- Unique numbers messaged in the last 24h against Meta's messaging limit: `daily_recipient_limit` 2000 (the lower of this and the limit
  Meta last reported in `admin_settings.whatsapp_messaging_limit` applies). Admin alert at 80 percent; at 95 percent standard sends to a
  number not already counted wait; the pause rechecks every 900 s.
- Meta throttle codes (130429, 131056, 131048, 80007): exponential backoff with jitter (`meta_backoff` base 5 s max 300 s; `meta_pair_backoff` base 10 s
  max 600 s), up to 6 deferrals; after a throughput throttle standard sends cool down 30 s.
- A deferred message that is not a reminder, an OTP or a subscription notice stops after 24 hours.
- `acquire()` checks every rule first and counts the send only if all pass, so a deferred send uses up nothing.
- Recipient key = HMAC-SHA256 of the E.164 number under `APP_KEY` (`WhatsAppRecipientHash`), stored as `outbound_messages.recipient_hash`.

### 1.5 Recipient rules

`WhatsAppRecipientNumber::toE164()`: drops a `whatsapp:` prefix; a bare Lebanese local number (`03 123 456`, `71 123 456`) becomes `+961...`;
anything else that is not E.164 is refused (so a legacy value never goes to the wrong country). `isLandline()` detects Lebanese landlines:
**landlines are skipped** (commit `ee91205bf`: "skip Lebanese landlines for WhatsApp and log silent Meta webhook drops"). Silent webhook drops
(a webhook change we ignore, such as another phone-number id) are logged.

### 1.6 The webhook (`/webhooks/meta/whatsapp`)

- `GET` = Meta subscription check using `META_WA_VERIFY_TOKEN`. `POST` = deliveries, throttled by `throttle:meta-webhook`, CSRF-exempt
  (`bootstrap/app.php` `validateCsrfTokens(except: [..., 'webhooks/meta/whatsapp'])`).
- `VerifyMetaWebhookSignature`: header `X-Hub-Signature-256 = sha256=` + HMAC-SHA256(raw body, `META_APP_SECRET`). Refuse before parsing.
- The controller does nothing but verify and dispatch an **encrypted** `ProcessMetaWhatsAppWebhookJob` (it holds sender numbers). Order inside:
  statuses, then account events, then inbound senders. Every step is idempotent (Meta retries).
- `MetaWebhookPayload::extract()` reduces the body to: delivery statuses (with error message/details, pricing, raw status object without the recipient
  number), inbound senders, button taps (`context.id` = wamid answered, button text/payload, never typed text), account events. Message text is never
  stored. Changes for another phone-number id or WABA are skipped (and logged as drops).
- **Statuses** (`ProcessWhatsAppStatusAction` -> `OutboundMessageRepository::applyStatus`): queued < sent < delivered < read, move forward only;
  `failed` is final. A first failed with a context raises `WhatsAppMessageFailed`. Every status (repeats and late ones too) raises
  `WhatsAppStatusReceived` for domains with their own timeline (block 3). A status that arrives before its row exists goes to
  `whatsapp_orphan_events` and is applied when the row is created (`applyOrphanEvents`).
- **Button taps** (`ProcessWhatsAppButtonReplyAction`): counted on the outbound row (`button_taps`, `last_button_text`, `last_button_at`) and raise `WhatsAppButtonReplied`.
- **Inbound free text** (`HandleInboundWhatsAppMessageAction`): TheraLink only sends notifications, so it auto-replies once per sender per 24 h, bilingual, and points
  to the therapist's number when the sender is a patient/guardian with a recent or upcoming appointment. The text is never read or stored. The reply draws from the
  global windows and cooldown only (Meta does not count it against the daily recipient limit) and may defer.
- **Account events** (`HandleWhatsAppAccountEventAction`): `phone_number_quality_update` stores the messaging limit and alerts the admin if it changed, then polls the rating;
  `account_update` alerts with the event name (once per hour per event). Quality poll = `CheckWhatsAppQualityAction` (alerts on GREEN to YELLOW, GREEN to RED, YELLOW to RED).

### 1.7 Data (migrations)

| Migration | Change |
|---|---|
| `2026_10_12_000006_create_outbound_messages_table` (exists) | base log table |
| `2026_11_01_000001_add_meta_columns_to_outbound_messages_table` | `provider` (default `twilio` for old rows), `context_type`, `context_id` (+index), `error_title`, `read_at`, `provider_sid` widened to 191 |
| `2026_11_02_000001_add_recipient_hash_to_outbound_messages_table` | `recipient_hash char(64)` + index `(created_at, recipient_hash)` |
| `2026_11_02_000002_add_whatsapp_account_state_to_admin_settings_table` | `whatsapp_messaging_limit`, `whatsapp_quality_rating`, `whatsapp_account_checked_at` |
| `2026_11_05_000001_add_detail_columns_to_outbound_messages_table` | `error_message`, `error_details`, `pricing_category`, `billable`, `last_status_at`, `button_taps`, `last_button_text`, `last_button_at`, `backfill_key` (unique) |
| `2026_11_05_000002_create_whatsapp_orphan_events_table` | wamid, type, occurred_at, error fields, pricing, button, `raw`, `dedupe_key` (unique) |

The admin master switch `AdminSettingService::areWhatsAppRemindersEnabled()` (kill switch) is honoured by reminder jobs, `SendQueuedWhatsAppJob` and the booking confirmation job.

### 1.8 Caller inventory (every place a message is sent)

| Message | Template | Class | Where |
|---|---|---|---|
| Appointment reminder | `appointment_reminder` / `_private` | Standard | `Appointments/Jobs/SendAppointmentReminderJob`, `AppointmentReminderService`, `AppointmentReminderTemplateResolver` (clinic vs private by location type) |
| Therapist activation | `account_activation` | Standard | `Therapists/Actions/SendTherapistActivationMessageAction`, `ResendTherapistActivationAction`, `Listeners/SendTherapistActivationMessageListener`, `Jobs/SendTherapistActivationWhatsAppJob` |
| Login ready (admin created the password) | `login_ready` | Standard | `Core/Auth/Actions/SendLoginReadyMessageAction`, `SendLoginReadyWhatsAppJob` |
| Password-reset OTP | `verification_code` | **Urgent** | `Core/Auth/Jobs/DispatchPasswordResetOtpJob` |
| Account lockout notice | `account_locked` | **Urgent** | `Core/Auth/Jobs/DispatchAccountLockoutNotificationJob` |
| Subscription expired (past tense) | `subscription_expiry` | Standard | `Subscriptions/Services/SubscriptionExpiryService`, `SendSubscriptionExpiryWhatsAppJob`, command `theralink:send-subscription-expiry-whatsapp` |
| Booking OTP (patient) | `verification_code` | **Urgent** | `Booking/Jobs/SendBookingOtpJob` (see block 8) |
| Booking confirmed (new patient, therapist accepted) | `booking_confirmed` | Standard | `Booking/Jobs/SendBookingConfirmedWhatsAppJob` |
| Auto-reply to inbound text | free text | Standard (windows only) | `HandleInboundWhatsAppMessageAction` |

### 1.9 Queues / workers

Two queues exist for WhatsApp: `whatsapp` (standard) and `whatsapp-otp` (urgent, its own worker so a backlog never delays a login code).
`docker/queue-workers.sh` starts the workers; confirm `from-play` runs both.

### 1.10 Port notes

- Copy the whole `app/Domains/Automation` tree from `play`, then remove anything React/Filament specific. Re-register the bindings from `AutomationServiceProvider`
  (guarded channel, queueing channel, `IMetaWhatsAppClient`, the new repositories) and the event listeners from `AppServiceProvider` (see block 3 and 5 for the Appointments/Notifications listeners).
- Add the `meta-webhook` rate limiter and the CSRF exception if `from-play` lacks them.
- Tests to copy: `tests/Feature/Domains/Automation/*` (Meta channel, webhook, redaction, budget, backoff, outbound logging), `tests/Feature/Auth/WhatsAppMeta*`, `WhatsAppKillSwitchGatedPathsTest`.
- Existing audit documents with more detail: `docs/najdi/audits/whatsapp-to-dev-plan.md` and the whatsapp audits in `docs/najdi/audits/`.

---

## 2. Appointment link codes: `/map/{code}` and `/contact/{code}`

**What it is.** The reminder / booking-confirmed templates carry two URL buttons. Each button's dynamic part is a short code that opens a public page
showing or redirecting to the clinic's map location, or the therapist's contact.

**Status in from-play.** Early version (Twilio era). Missing: click tracking, no-referrer headers, page copy, newer code service, prune command.

| Part | Files |
|---|---|
| Routes | `routes/web.php`: `GET /map/{code}`, `GET /contact/{code}` (throttle `appointment_links.per_minute` = 30 per IP per minute, middleware `PrivatePageHeaders`) |
| Controller | `app/Http/Controllers/PublicSite/AppointmentLinkController` (`map`, `contact`, `respond`) |
| Logic | `Appointments/Services/AppointmentLinkCodeService`, `Actions/ResolveAppointmentMapLinkAction`, `Actions/ResolveAppointmentContactLinkAction`, `DTO/AppointmentLinkTarget`, `Actions/RecordAppointmentLinkClickAction` |
| Data | `appointment_link_codes` (migration `2026_10_31_000002_...`, sha256 of code stored), `appointment_link_clicks` (`2026_11_04_100003_...`: appointment id, purpose, `ip_hash` HMAC, `user_agent_class`, `clicked_at`) |
| Models/repos | `Models/AppointmentLinkClick`, `Repositories/AppointmentLinkCodeRepository`, `AppointmentLinkClickRepository` |
| View / copy | `resources/views/appointment-links/show.blade.php` (bilingual, English then Arabic, noindex), `lang/{en,ar}/appointment_links.php`, config `config/appointment_links.php` |
| Header middleware | `app/Http/Middleware/PrivatePageHeaders` sets `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store, private`. `ApplySecurityHeaders` sets the default `strict-origin-when-cross-origin` unless the page already chose one |
| Cleanup | command `theralink:prune-appointment-link-codes`, scheduled daily 03:30 |

Logic:

- A code is **22 URL-safe characters (128 bits)**, an HMAC under `APP_KEY` of the appointment id plus the purpose (`map` / `contact`). It is *derived*, not random, so a retried reminder
  and the booking confirmation carry the same code. Only its sha256 is stored. It expires **7 days after the appointment day**; a reschedule moves the expiry when the next message is built.
- `/map/{code}`: redirect to the clinic's pasted map link, else to coordinates; with neither, a page with the address and phone. `/contact/{code}`: contact page for the therapist.
- Unknown or expired code: 404 page, no information leaked.
- Click tracking: one row per open; the same link opened again from the same IP within `whatsapp_reminder_log.click_fold_seconds` (30 s: language switch, reload) counts once. The IP is kept only as an HMAC. It is best effort: the patient's page never waits on it.
- Button codes are never stored in clear, so they can never be shown in the admin page.

---

## 3. WhatsApp reminder log (a timeline for every reminder)

**What it is.** Each appointment reminder gets one row in `appointment_reminder_messages` plus an append-only timeline in `appointment_reminder_message_events`. It is the data behind
blocks 4 (therapist page) and 5 (admin page). It is **best effort**: any failure is reported to `system_errors` and swallowed so it can never retry a reminder or send it twice.

**Status in from-play.** Missing.

| Part | Files (under `app/Domains/Appointments`) |
|---|---|
| Models | `Models/AppointmentReminderMessage`, `Models/AppointmentReminderMessageEvent` |
| Enums | `Enums/ReminderMessageStatus` (Queued, Delayed, Rejected, NotSent, Sent, Delivered, Read, Failed), `Enums/ReminderMessageEventType` |
| Write path | `Actions/RecordReminderMessageQueuedAction` (creates the row with snapshots of from/to; reuses the job's open row on a deferred/retried run; returns the `correlation_id`), `RecordReminderMessageDeferredAction`, `RecordReminderMessageAcceptedAction`, `RecordReminderMessageRefusedAction`, `RecordReminderMessageNotSentAction`, `CloseReminderMessageAction` (job gave up = rejected / `final_failure`, or a later run found it must not send = not sent), `ApplyReminderMessageStatusAction`, `RecordReminderButtonReplyAction` |
| Support | `Support/ReminderMessageLogGuard` (every write goes through it), `Support/ReminderMessageSnapshot`, `Support/ReminderMessageStatusResolver` |
| Listeners (wired in `AppServiceProvider`) | `ApplyReminderMessageStatusListener` (on `WhatsAppStatusReceived`), `RecordReminderMessageAcceptedListener` (`WhatsAppTemplateAccepted`), `RecordReminderMessageRefusedListener` (`WhatsAppTemplateRefused`), `RecordReminderButtonReplyListener` (`WhatsAppButtonReplied`), existing `RecordFailedReminderDeliveryListener` (`WhatsAppMessageFailed`) |
| Repos | `Repositories/AppointmentReminderMessageRepository` (+`Interface/Repositories/*`), `AppointmentReminderMessageReadRepository`, `AppointmentLinkClickRepository` |
| Retention / backfill | `Actions/PruneReminderMessageLogAction`, command `theralink:prune-whatsapp-reminder-log` (daily 03:45), `Actions/BackfillReminderMessageLogAction`, `ReminderBackfillSourceRepository`, command `whatsapp:backfill-log` |
| Data | migrations `2026_11_04_100001/2/3`, `2026_11_14_000001_add_therapist_appointment_index_to_appointment_reminder_messages_table` |

Logic (important):

- `correlation_id` (uuid) links a reminder's log row to its `MessageData` and to the `WhatsAppTemplateAccepted/Refused` events raised by `MetaWhatsAppChannel`.
- **Status is derived from first-seen timestamps** (`ReminderMessageStatusResolver`), never from the last event that arrived, so a late "delivered" can never hide a "read" or a "failed".
  Queued/Delayed = not handed to Meta; Rejected = Meta refused; Not sent = the job stopped before Meta (patient opted out, past the start, WhatsApp switched off, plan lost reminders); Sent onward = Meta accepted; Failed = accepted then undeliverable.
- Timeline events are appended once (`dedupe_key` unique): a repeated webhook is a no-op. `ApplyReminderMessageStatusAction` recomputes the status under a row lock.
- Snapshots (therapist name, practice name, patient name, file number, recipient name/kind/phone/hash/masked, appointment date/time/zone, location type, rendered text) so the row stays readable after the appointment changes. `recipient_phone` is encrypted text (decrypted on request in the admin page).
- Raw Meta objects are kept only 30 days (`raw_payload_retention_days`), link clicks 180 days; rows and timelines are kept forever. A raw object larger than 16 KB is stored as a short notice.
- Backfill creates "Recorded before detailed logging" rows from `outbound_messages` and `audit_logs`; it never rebuilds text or phone, only inserts, and is safe to rerun. Twilio-era audits are left out.

---

## 4. Therapist "WhatsApp reminders" page

**What it is.** A Physio page (slug `reminders`, nav group "Account", sort 900) where a therapist sees whether the reminders sent for their appointments reached the patients.

**Status in from-play.** Missing (no React page, no API, backend missing).

Behaviour:

- Two tabs: **Upcoming** and **Past** (default Past). Search box (`q`, patient name/file number), status filter (`status`), range filter for Past (`range`), paging (`page`, 20 per page = `therapist_default_per_page`). State is in the URL.
- Row labels are exactly six words (`TherapistReminderLabel`): Scheduled, Sent, Delivered, Read, **Not delivered**, **No confirmation yet**. Mapped from the stored status by `TherapistReminderStatusMapper` and **never stored**.
  - Not delivered = a real failure (status failed and `failed_at` set).
  - No confirmation yet = status still `sent` more than **3 hours** (`therapist_not_delivered_after_hours`) after Meta accepted it (usually the patient's phone is offline; display only, a later webhook still moves it to Delivered/Read).
  - Rejected and Not sent have no label: those rows are excluded by the queries.
- Four-step tracker per row (`TherapistReminderTracker`): Scheduled, Sent, Delivered, Read. A time is shown only on a reached step; Scheduled has none; Not delivered replaces step 3 and is marked as the problem; No confirmation yet is marked as waiting.
- Upcoming filters are only Not delivered and No confirmation yet (`UPCOMING_FILTERS`). Past range (`TherapistReminderRange`): limited window by appointment start, with **All** lifting the limit; a row with no appointment date appears under All only.
- All times are in the therapist's practice time zone.
- Counts per tab/label come from `TherapistReminderLogService::upcomingCounts/pastCounts`.
- Authorization: policy `AppointmentReminderMessagePolicy::viewOwnLog`, checked on mount and on every interaction; the therapist id is always the signed-in user. Plan gate: a therapist whose plan has no reminders sees an upsell card (plan name from `FeatureUpgradeHints`, button to Subscription) instead of data (`PhysioPlanFeature`, `LocksBehindPlanFeature`).

Files: `app/Filament/Physio/Pages/Reminders.php` + `resources/views/filament/physio/pages/reminders.blade.php` and partials (`filters`, `list`, `progress`, `range`, `tracker`, `empty-state`) = UI reference only.
Backend to port: `Services/TherapistReminderLogService`, `Repositories/TherapistReminderReadRepository` (+interface), `Support/TherapistReminderTracker`, `Support/TherapistReminderStatusMapper`, `Enums/TherapistReminderLabel`, `Enums/TherapistReminderRange`, `DTO/TherapistReminderRowData`, `TherapistReminderStepData`, `TherapistReminderCountsData`, `Policies/AppointmentReminderMessagePolicy`.
Dev seeder: `database/seeders/DemoTherapistRemindersSeeder` (dev only).
Needs on `from-play`: a Physio API controller (list upcoming/past, counts), a React page, and the nav entry.

---

## 5. Admin "WhatsApp Messages" page and WhatsApp admin alerts

**What it is.** Admin (System group, slug `whatsapp-messages`) page listing every message in `outbound_messages` (all template types), with status cards, filters, plain-language error explanations and a detail modal. Also a per-therapist WhatsApp usage section on the admin therapist page.

**Status in from-play.** Missing (only `TherapistWhatsAppUsageService` exists).

Behaviour:

- Filters (`WhatsAppMessageFilterData`): search, status (`all, queued, sent, delivered, read, not_sent, failed, problems`), therapist, type (`reminder, activation, login_ready, otp, account_locked, subscription_expiry, booking_confirmed, auto_reply`, mapped to template keys), error reason, source (`all, live, backfill`), period presets (`PeriodPresetRange`, default `7d`) or custom from/to, per page 50/100/200 (`per_page_options`).
- Status cards are clickable filters. "Problems" = failed plus not_sent plus rejected.
- Error explanations (`Support/WhatsAppErrorExplanation`, `DTO/WhatsAppErrorExplanationData`): table of Meta error codes to reason slug, label, explanation, what to do (131026 not on WhatsApp, 131049 held back, 131050 patient stopped, 131047 window closed, 131056/130429/80007 rate limits, 131048 spam limit, 131005 permission, 131008 missing value, ...). Plus the app's own codes for messages that never reached Meta (`DTO/WhatsAppFailedSend`). Unknown code gets a generic text that still shows the code. Meta reference URL kept in the class.
- Detail modal (`WhatsAppReminderAdminService`, `WhatsAppMessageAdminService::details`): message as sent (rendered by `WhatsAppTemplateRenderer` + `WhatsAppTemplateCopy` word-for-word copy of the approved templates), phone (decrypted on request, audited), timeline, button taps, link clicks. Button codes are never shown.
- Authorization: `OutboundMessagePolicy::viewAny/view`.
- **Admin alerts** (`WhatsAppAdminAlertService`): in-app inbox notifications (type slugs in block 1.3). An alert with a once-key is raised at most once per window; best effort.

Files (backend): `Automation/Services/WhatsAppMessageAdminService`, `Repositories/OutboundMessageReadRepository` (+interface), `DTO/WhatsAppMessageFilterData`, `Support/WhatsAppErrorExplanation`, `Support/WhatsAppTemplateRenderer`, `Support/WhatsAppTemplateCopy`, `DTO/RenderedWhatsAppTemplate`, `Appointments/Services/WhatsAppReminderAdminService`, `Appointments/Repositories/AppointmentReminderMessageReadRepository`, `config/whatsapp_reminder_log.php`, `Core/Support/PeriodPresetRange`.
UI reference: `app/Filament/Admin/Pages/WhatsAppMessages.php`, `resources/views/filament/admin/pages/whatsapp-messages.blade.php`, `partials/whatsapp-message-details-modal.blade.php`, `app/Filament/Admin/Concerns/ManagesAdminTherapistWhatsAppUsage.php`.
Dev seeder: `database/seeders/DemoAdminWhatsAppMessagesSeeder` (dev only).
Commit "compact admin WhatsApp messages table rows" is a styling change on the table.

---

## 6. WhatsApp operations: commands and scheduler

| Command | What | Schedule |
|---|---|---|
| `whatsapp:check-quality` | Reads the sender quality rating from Graph, stores it, alerts on drops. Does nothing without Meta credentials | hourly, `withoutOverlapping`, `onOneServer` |
| `whatsapp:check-templates` | Read-only: fetches the WABA's templates from Meta and verifies every template the app sends: exists in `en`, APPROVED, every URL button starts with `https://theralink.cloud/`, contains no `%7B` (a `{` typed into the URL field), equals `WhatsAppTemplate::buttonUrls()`; reminder templates must match `WhatsAppTemplateCopy` word for word | manual |
| `whatsapp:test-template` | Sends one template with sample values to a phone. Local/testing: any number. Staging/production: only numbers in `WHATSAPP_TEST_PHONES` (empty = refuse all). Goes through the budget; a deferred send is printed, never queued. Button codes are random so map/contact buttons open the 404 page | manual |
| `whatsapp:diagnose` | Read-only diagnostics through `MetaGraphDiagnosticClient` (credentials only in request headers) and `WhatsAppTemplatePayloadBuilder` | manual |
| `whatsapp:backfill-log` | Backfills `outbound_messages` and the reminder log from old data | manual |
| `theralink:prune-whatsapp-reminder-log` | block 3 retention | daily 03:45 |
| `theralink:prune-appointment-link-codes` | block 2 retention | daily 03:30 |
| `theralink:reconcile-stuck-reminder-claims` | existing | daily |
| `theralink:send-fixed-time-appointment-reminders`, `theralink:send-subscription-expiry-whatsapp` | existing | existing |

Files: `app/Console/Commands/WhatsApp*.php`, `PruneWhatsAppReminderLogCommand.php`, `routes/console.php`. Note: `routes/console.php` on `play` also schedules the booking jobs (block 8) and the sweep (block 12); merge, do not overwrite.

---

## 7. Plan changes re-arm or cancel reminders; locked-feature upsell

**Status in from-play.** `TherapistPlanChanged` and the reconcile pieces are missing; the plan-lock UI exists only as Filament.

Backend:

- `Subscriptions/Events/TherapistPlanChanged`: fired by every plan write (admin assign/edit/create, self-service demo payment, Whish checkout) and once per therapist on a plan when an admin turns that plan's automation on or off; also when an admin edit or added days lift a hard lockout. Not fired by expiry or auto-grace. Held until the transaction commits, dropped on rollback.
- `Appointments/Listeners/ReconcileRemindersOnPlanChangedListener` -> `Actions/ReconcileTherapistRemindersForPlanAction`: with reminders (plan includes them and the subscription is not hard-locked; post-expiry grace counts as having them) arm reminders for appointments that have none; without, cancel armed ones. Idempotent.
- `Actions/CancelTherapistUpcomingRemindersAction`: cancelling = clearing the job id (the delayed job wakes, fails its token check, exits); a row an in-flight send has claimed is left alone; `reminder_sent_at` is never touched; a log row the cancelled job had opened is closed as not sent for the plan.
- `Subscriptions/Listeners/QueuePlanTherapistsChangedOnAutomationEditListener` + `Jobs/DispatchTherapistPlanChangedForPlanJob`: when a plan's automation flips, a queued job notifies each therapist on the plan (so the admin's save never blocks).
- `AppointmentReminderService::invalidateKeepingClaim()` -> `AppointmentReminderRepository::clearJobIdUnlessClaimed()`: cancel paths must not wipe a claim an in-flight send holds (spec 13.8 edge 38). Used by `AppointmentService` cancel paths and booking patient-cancel.
- `Subscriptions/Support/FeatureUpgradeHints`: names the cheapest active, purchasable plan that grants a locked feature (null if none, then the UI must not name a plan).
- Add-ons: new actions `Addons/Actions/PurchaseTherapistAddonAction`, `CancelTherapistAddonAction`, `MarkAddonPaymentPaidAction`, `Addons/Services/AddonAccessService` (the rest of Addons already exists).
- 14-day free trial: migration `2026_10_31_400001_extend_free_trial_to_fourteen_days`, `SubscriptionPlanFeatureCatalog`, `SubscriptionPlanSeeder`.
- Auto grace: "grant auto grace once per plan subscription" (commit `ff7c9ff2b`).

UI behaviour to rebuild in React (reference: `app/Filament/Physio/Support/PhysioPlanFeature`, `PhysioFeatureLock`, `Concerns/LocksBehindPlanFeature`, `resources/views/filament/physio/laralcn/plan-lock-dialog.blade.php`, `resources/views/filament/shared/laralcn/sidebar-nav-item.blade.php`, `mobile-nav.blade.php`): nav items whose plan feature the therapist lacks are shown locked; clicking opens an **upsell dialog** (feature, plan name from `FeatureUpgradeHints`, button to the Subscription page) instead of navigating. The API must tell the SPA which nav features are locked.

---

## 8. Online appointment booking

**What it is.** A therapist shares a public link `https://theralink.cloud/book/{code}`. Returning patients (phone + file number match) are confirmed directly; new patients leave name and phone and the therapist reviews, contacts them, and accepts or rejects. Full spec: `docs/najdi/specs/online-booking-spec.md` (959 lines, authoritative, v1.7). Edge cases: `docs/najdi/audits/online-booking-edge-case-matrix.md`. Status reports: `booking-completion-audit.md`, `booking-security-prod.md`, `booking-changes-report.md`.

**Status in from-play.** Backend largely present (150 of 165 added files) and React screens exist (public booking restyled on the system palette; `PhysioBookingSettingsController`, `PhysioBookingStrikesController`, `PatientBookingController`). Remaining work is (a) converting booking's messaging to Meta-only, (b) the 15 missing files (mostly repository/service interfaces under `Booking/Interface`, `Actions/MigrateBookingSlugToCodeAction`, `Support/BookingHeaderComposer`, `app/Console/Commands/BookingRegenerateCodesCommand.php`), (c) every later fix. Run `git diff work/from-play play -- app/Domains/Booking tests/Feature/Domains/Booking` and port the differences.

### 8.1 Messaging changes made on play (do these on from-play)

- **Booking OTP** (only when `BOOKING_OTP_ENABLED=true`, default off): `SendBookingOtpJob` sends Meta `verification_code`, **English only whatever the page language**, `MessageData(to: e164, body: '', template: WhatsAppTemplateMessage::verificationCode($code))`. The constructor keeps an unused nullable `contentSid` and a `locale` argument so already-queued payloads still unserialize. `BookingOtpService::issue()` no longer checks any template SID; `Support/BookingOtpTemplate` is deleted. Env `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_*` and `config('services.twilio.whatsapp_booking_otp_template_*')` are gone. Urgent send class.
- **booking_confirmed**: `SendBookingConfirmedWhatsAppJob` sends Meta `booking_confirmed` to a **new** patient (`booking_requests.patient_type = new`) when the therapist accepts. Built by `AppointmentWhatsAppMessageBuilder::build(..., WhatsAppTemplate::BookingConfirmed)`; same 12 body params and map/contact buttons as `appointment_reminder`. No provider check any more. Skips when the admin WhatsApp switch is off. A permanent failure (`MessageDeliveryException::isPermanent()`: invalid number, not a WhatsApp user, policy/template refusal) fails the job immediately; other errors keep the 3 tries. `failed()` audits `booking_request.confirmation_whatsapp_failed` and notifies the therapist. A failure Meta reports later through the webhook is handled by `Listeners/RecordFailedBookingConfirmationListener` (listens to `WhatsAppMessageFailed`, context `BOOKING_REQUEST`, template `booking_confirmed`) via `Services/BookingConfirmationFailureService`; success audit `booking_request.confirmation_whatsapp_sent` (system actor, no phone or name).
- Returning patients confirmed directly get **no** message from booking (done screen + manage link only; the normal appointment reminder is armed by `AppointmentService::create()`). Pending/rejected/expired/voided: nothing sent. Therapists get **no WhatsApp** about bookings: only email (toggle `notify_email`) and in-app notifications.
- The `.ics` calendar download was removed from the booking pages.
- Tests already adapted on play: `MetaWhatsAppBookingTest`, `BookingOtpSendTest`, `BookingOtpDeliveryTest`, `BookingNotificationsTest`, `BookingManageTokenTest`, `OtpTestHelpers`. They use the recording channel `OtpRecordingChannel` and read the code from `->template->bodyParameters[0]`.

### 8.2 Core rules (summary of the spec; read the spec for full detail)

Settings (`booking_settings`, per therapist; defaults and ranges): enabled off; link code `XXXX-XXXX` (alphabet without 0/O/1/I/L, unique across live and retired links, never from a name, old slug redirects: `booking_slug_history`); locations offered; per-location capacity 1 to 10 (applies to online and manual together); weekly working hours per location per weekday (multiple ranges, no overlap); new-patient session 60 min and returning 45 min (15 to 180, step 5); buffer 0 to 60; slot step auto (30 min, or 15 if the session is under 30); minimum notice 3 h (0 to 72); horizon 30 days (1 to 90, today = day 0); daily online cap optional 1 to 30; response window 24 h (2 to 72); patient cancel cutoff 12 h (0 to 72); strike limit 2 (1 to 5); upcoming bookings per patient 2 (1 to 10); `notify_email` on. Blocks: full day, date range, partial day, optional label, one or all locations, none in the past (`booking_blocks`, later migration allows timed blocks across dates).

Availability (`Services/AvailabilityService`, one engine used by the public page, patient panel and every re-check): a slot is offered only if booking is enabled and the therapist is not locked out, location is offered and not deleted, date within horizon, start >= now + min notice (practice time zone), `[start, start+duration+buffer]` fits inside one working range, no block overlap, no overlap with the therapist's scheduled/completed appointment at a *different* location, capacity at the chosen location is not exceeded at any moment, daily cap not reached. Cancelled and missed appointments never occupy capacity. Unverified pending requests never hold a slot; with OTP on, a pending request whose phone passed OTP holds one place.

Public flow steps: landing (photo or initials, therapist title, locations, directions) -> location (only if more than one) -> date and time (month calendar Monday first, times list) -> details (returning: phone + file number with Turnstile and honeypot; "Continue as a new patient") -> optional code step (OTP) -> review (consent, cancellation policy line) -> done (manage link). Phone is validated with libphonenumber (`giggsey/libphonenumber-for-php`, config `allowed_country_codes` default `*`, `default_country` LB; production refuses to boot with OTP on and `*` = `BookingConfigGuard`). Language by cookie `tl_locale`, Arabic/RTL supported, zone label always shown.

Request lifecycle (`booking_requests`, `Enums/BookingRequestStatus`): `pending` -> `accepted` | `rejected` | `expired` | `cancelled_by_patient` | `void`; direct confirm creates the request already `accepted` (actor system). Expiry = earliest of `created_at + response window` and the slot start (`ExpireBookingRequestsJob` every 5 min; also voids pending requests of locked-out therapists). `PurgeBookingRequestDataJob` daily 03:15 purges names/phones on final non-accepted requests older than 30 days and deletes OTPs older than 24 h. A nudge for expiring requests exists (`NudgeExpiringBookingRequestsAction`, event `BookingRequestExpiringSoon`, `nudged_at` column).

Accept transaction (`Actions/AcceptBookingRequestAction`, same logic for direct confirm): per-therapist Postgres advisory lock `pg_advisory_xact_lock(hashtext('booking_therapist:'||id))`; reload request `lockForUpdate`; re-check the slot; resolve the patient (returning match; or phone owner -> "link to existing" / "create as dependent" guardian; or new user+patient from name+phone; booking patients are always `is_clinic_patient = true`; a soft-deleted file is never restored silently: dialog offers Restore old file / Create new file / Reject; plan patient-limit rejection "You've reached your plan's patient limit..."); create the appointment through `AppointmentService::create()` with `source = online_booking`; mark accepted; audit. Notifications after commit. `PatientService::restoreForTherapist()` (new) restores a removed file exactly as it was, counted against the plan limit under the same lock that serialises creates.

Manage link (`/booking/{token}`): 40+ random chars, stored hashed, scoped to one request, no login; shows status in plain words; patient can cancel a pending request, or an accepted appointment before the cancel cutoff (after it: "please contact the clinic"); reachable after the appointment ("This appointment has passed"); final non-accepted statuses valid 7 days. Headers: noindex, no-referrer, no-store (`PrivatePageHeaders`).

Strikes: a strike is recorded when an online-origin appointment becomes `missed` within 7 days after its end; moving it off `missed` removes it; at the limit the phone hash is blocked from online booking for that therapist only (also stops direct confirm); therapist can view/reset strikes. Listeners `SyncBookingStrikeListener`, `RemoveBookingStrikeOnDeleteListener`, actions `SyncStrikeForAppointmentAction`, `ResetStrikesAction`. Requires the `AppointmentStatusChanged` event (dispatched after commit from `AppointmentRepository::applyStatus`; this merge kept it).

Security / anti-abuse (`Support/BookingRateLimits`, numbers in `config/booking.php`): Turnstile + honeypot, failed file match 5/phone-hash/therapist/hour and 10/IP/hour then lock for the hour, created requests 10/IP/day and 5/phone-hash/day, submit attempts 30/IP/hour, slot listing 60/IP/min, pending-per-phone 1, link pause when pending reaches 30 (`BookingLinkPaused`, therapist notified), OTP 3/phone/hour, 6/phone/day, 10/IP/hour, 60 s cooldown, 5 verify attempts. Phones stored hashed (HMAC-SHA256, `BOOKING_PHONE_HASH_KEY`), IPs hashed (`BOOKING_IP_HASH_KEY`), manage tokens keyed (`BOOKING_MANAGE_TOKEN_KEY`); keys separate from `APP_KEY`. Enumeration protection: duplicate pending request shows the normal "Request sent" screen; upcoming limit shows the generic blocked message.

Therapist photo: `therapist_photos` (migration `2026_10_05_000004`), route `/avatars/{therapist}/{size}.webp` (sizes 512, 128), `TherapistPhotoController`. Link extras: QR code (`chillerlan/php-qrcode`, `Support/BookingQrCode`), WhatsApp share button, copy link, link visits (`booking_link_visits`).

Patient panel booking (`BookingPortalService`, `BookingPortalRepository`): logged-in patients book directly; always direct confirm for the selected patient.

Therapist notifications: `Mail/BookingRequestMail`, `BookingConfirmedMail`, `BookingCancelledByPatientMail` (queued, 3 tries, backoff [30,120]); in-app via `NotificationService`; `Listeners/BookingNotificationSubscriber`, `Services/BookingTherapistNotifier`, `BookingNotificationService`. In `from-play` mails are React TSX (`resources/js/mail/BookingTherapistMail.tsx`).

Therapist UI to cover in React (references in Filament): Booking tab of Physio Settings (settings, link management, working hours, blocks, locations), pending-request sheet on the Appointments page with accept/reject modals and "Online booked" calendar badge and placeholder events, strikes view, link status line (real reason the page is open or closed), booking requests count.

### 8.3 Data

Migrations `2026_10_03_000001` to `2026_10_31_500001`: `booking_settings`, `booking_slug_history`, `booking_location_settings`, `booking_working_hours`, `booking_blocks`, `booking_requests`, `booking_strikes`, `booking_otps`, `booking_link_visits`, `therapist_photos`, plus `appointment_schedules.source`, `audit_logs.actor_type`, `therapist_profiles.title`, `booking_requests.locale/holder/nudged_at/phone_verified`, patients unique scoped to live rows. Seeder/QA: `docs/najdi/specs/online-booking-local-qa.md`.

### 8.4 Routes and middleware (`routes/web.php`, `bootstrap/app.php`)

`book/{slug}/...` and `booking/{token}/...` under `['web', BookingPublicPage, PrivatePageHeaders, 'throttle:booking-public']`. `BookingPublicPage` returns 404 while `BOOKING_ENABLED` is false and runs *before* the throttle (`$middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: BookingPublicPage::class)`), and `PrivatePageHeaders` is also prepended before the throttle so its 429 is private too. `from-play` serves booking through React pages: keep the same guarantees (flag 404 before throttle, private headers on 429).

### 8.5 Scheduler

`ExpireBookingRequestsJob` every 5 minutes, `PurgeBookingRequestDataJob` daily 03:15, both `withoutOverlapping()->onOneServer()`, named `booking-expire-requests` and `booking-purge-request-data`. These two entries were silently lost once in the merge and had to be restored: verify they exist in `routes/console.php` on `from-play`.

---

## 9. Therapist leads pipeline (admin)

**What it is.** Admin → People → Leads: a CRM-style pipeline of prospective therapists, loaded from a weekly `.xlsx`, with statuses, follow-up dates, bulk actions, export, stats and a details drawer. Reference: `docs/najdi/audits/therapist-leads-recon.md`, `leads-pipeline-recon.md`.

**Status in from-play.** Only the old basic backend (create/update, duplicate phone, `TherapistLeadStatus`/`Source` enums, `AdminLeadController`, `BackfillTherapistLeadLinksCommand`, `LinkTherapistLeadOnTherapistCreatedListener`). The pipeline parts are missing (44 files).

Data: `therapist_leads` table (existing) extended by `2026_11_15_000001_add_pipeline_fields_to_therapist_leads_table` (`type` clinic/independent, `city`, `region`, `instagram_handle` (30, partial unique), `website`, `followers`, `found_at`, `external_id`, `import_batch`; `phone`/`phone_digits` become nullable; CHECK phone or instagram) and `2026_11_15_000002_add_email_to_therapist_leads_table` (`email` 254, partial unique, trimmed + lowercase by the app; CHECK `therapist_leads_has_contact` = at least one of phone, Instagram, email).

Enums: `TherapistLeadStatus` (not_contacted, contacted, interested, follow_up_later, not_interested, subscribed), `TherapistLeadSource` (referral, cold_outreach, event, inbound, google_maps, instagram_search, instagram_google, instagram_hashtag, instagram, directory; with a tolerant label parser), `TherapistLeadType`, `TherapistLeadContactMethod` (phone, instagram_only, email_only), `TherapistLeadSortColumn` (name, followers, found_at, follow_up_date, status).

Behaviour:

- **Stats strip** (`TherapistLeadStatsData`): counts over all leads (not affected by filters): contacted, interested, subscribed currently in that status, overdue (same rule as the Overdue filter, follow-up date passed). Clicking a card sets a filter (`filterByCard`).
- **List**: sort, direction, per page (default 25), filter chips, "more filters" panel (region, import batch, type, source, contact method, status), search.
- **Inline edits**: `UpdateTherapistLeadStatusAction` (a status change stamps `last_contacted_at`; picking the current status changes nothing), `UpdateTherapistLeadFollowUpAction` (blank clears; does not touch status or last contacted).
- **Bulk bar**: set status and/or follow-up date (`BulkUpdateTherapistLeadsAction`, same stamping rule), clear follow-up, export selected as `.xlsx` (`ExportTherapistLeadsAction`, `TherapistLeadsExport`, streamed with `Core/Export/ExportResponse`), bulk delete (`BulkDeleteTherapistLeadsAction`, guarded by `TherapistLeadBulkGuard`).
- **Create/edit modals**: `TherapistLeadContactResolver` normalizes hand-entered contacts; duplicate phone/Instagram/email raise `DuplicateTherapistLead*Exception`.
- **Details drawer**: all fields plus contact links (`TherapistLeadContactLinks`: tel, WhatsApp, Instagram, mailto).
- **Import** (`config/therapist_leads.php`): `.xlsx` up to 5120 KB and 2000 data rows; sheet named `New leads` if present, otherwise the single sheet whose header row has lead columns; sheets `Summary` and `Rejected by model` are ignored; `town_regions` maps towns to regions (Beirut, Mount Lebanon, ...). The file is parsed twice: preview, then again from the same server-side file on confirm (the client preview is never trusted). Preview checks rows in file order: invalid -> phone/email of an existing therapist account -> phone already a lead -> Instagram already a lead -> email already a lead -> repeats an earlier row -> new. `external_id` is never used for matching. Confirm (`ImportTherapistLeadsAction`, one transaction): creates new rows (status Not contacted, batch label), for matching rows fills only that lead's **empty** fields, never touching status, notes, follow-up or last contacted; skips repeats, existing therapists and invalid rows; writes a System Activity entry.
- Row normalizing (`TherapistLeadRowNormalizer`, `TherapistLeadPhoneList`): a phone cell may hold several numbers and faxes ("01/334872 - 03/731930 ; 81/818001 / Fax:01/334872"); split on `;`, `,`, `|` and on `-` or `/` only when surrounded by spaces; a segment starting with Fax and everything after it is a fax; primary = first non-fax mobile, else first non-fax landline, else first fax (warning); the rest go to the notes. Empty phone: use the WhatsApp column when it is a `wa.me`/`api.whatsapp.com` link or digits. Any unusable contact with another valid one: imported without it plus a warning; with none: row invalid. Helpers: `TherapistLeadInstagramHandle`, `TherapistLeadWebsite`, `TherapistLeadEmail`, `TherapistLeadDate`, `TherapistLeadImportBatch`, `TherapistLeadXlsxReader` (+`ITherapistLeadImportReader`).
- Audit: `TherapistLeadAudit`; activity presenter keys `therapist_leads.` (`file, batch, count, status, follow_up_date`) in `ActivityPresenterRegistry`.

Files: `app/Domains/PublicIntake/TherapistLeads/**` (Actions, DTO, Enums, Exceptions, Exports, Interface, Providers/`TherapistLeadsServiceProvider`, Repositories, Services, Support), `config/therapist_leads.php`. UI reference: `app/Filament/Admin/Pages/Leads.php` and `resources/views/filament/admin/pages/leads.blade.php` + `partials/*`. Needs a React admin page and endpoints (list with filters, stats, status/follow-up patch, bulk, import preview/confirm, export, create/update/delete). The existing `AdminLeadController` should be extended.

---

## 10. Patient identity lock and admin "can edit patient identity" switch

**What it is.** Shared identity/contact fields of a patient's user (names, date of birth, gender, phone, email, address...) are shared across therapists, so a therapist may only fill blanks unless an admin granted them the edit permission, and then only when they are the patient's sole therapist.

**Status in from-play.** Missing. Recon docs: `docs/najdi/audits/patient-identity-lock-recon.md` (written for the React branch) and `...-recon-dev.md`.

Rules (`Patients/Services/PatientIdentityService::editableFieldsFor(target, actor)`, single source for the form, validation, the 403 pre-check and the write re-check):

- Admin: every field (basis `admin`). Patient (self): every field (`patient`). A guardian linked and not revoked: every field (`guardian`).
- Therapist: must follow the patient, else nothing. Per field: blank -> editable with basis `blank_fill`; filled and the therapist's switch is ON and no other therapist follows the patient -> editable (`therapist_unlocked`); otherwise locked. Lock reason: none / `locked` / `shared` (switch ON but another therapist follows the patient).
- Each changed field writes one `patient.identity_field_updated` audit row (field name, actor role, basis; **never the value**) via `PatientIdentityAuditService`.
- Phone/email uniqueness: `PatientContactUniquenessService` (422 on `phone` / `email`).
- Guardian hand-off confirmations: `requiresGuardianHandoffConfirmation`, `requiresGuardianPhoneTransferConfirmation`, `shouldSendHandoffActivation` (unclaimed account).
- Admin switch: `therapist_profiles.can_edit_patient_identity` (migration `2026_11_04_000001`, default false), `Therapists/Actions/SetTherapistPatientIdentityPermissionAction`, DTO `SetTherapistPatientIdentityPermissionData`, `TherapistIdentityPermissionRepository` (+interface), audited `therapist.patient_identity_permission_updated`; added to `TherapistAdminDetailData`. UI: switch labelled "Can edit patient identity" on the admin therapist details Profile tab, saves on change.
- Patient UI: locked values must render as plain locked values with a notice (not greyed inputs), per the approved behaviour.
- Related: guardian phone update + optional identity fields (commits 2026-10-07: `edc73ca67`, `7d02fb7d9`), `docs/najdi/audits/admin-guardian-phone-and-optional-identity.md`; Subjective Info hotfix "edits lost when a phone is blank" (`6d2655afd`, Livewire 3.8.11, audit `subjective-info-save-audit.md`).

Files: `Patients/Enums/PatientIdentityEditBasis`, `PatientIdentityLockReason`, `Patients/DTO/Patient/PatientIdentityAccess`, `Patients/Interface/IPatientIdentityAccessRepository` + `Repositories/PatientIdentityAccessRepository`, the services above, `app/Domains/Therapists/*` permission files.

---

## 11. Recent patients in the Physio search bar

**What it is.** When the therapist opens the topbar patient search with an empty query it lists the patients they recently opened; the Patients list also gets a recent-patients dropdown with search.

**Status in from-play.** Missing.

Logic: `Patients/Services/RecentPatientsService`: per-therapist, **session only** (key scoped to the therapist's user id), patient ids only, newest first; dedupe on the real id (EncryptedId gives a new token every encode, so tokens are never stored); returned DTOs carry no profile URL, the action layer adds it. `Actions/RecordRecentPatientAction` is called once from a Physio patient page after access is confirmed; `Actions/ListRecentPatientsAction`; `DTO/Patient/RecentPatientData`; `Interface/IRecentPatientsService` + `IRecentPatientsRepository`, `Repositories/RecentPatientsRepository`. JSON endpoint: `app/Http/Controllers/Patients/RecentPatientsJsonController` (physio-api group, Physio only, called each time the search opens with an empty query), route registered in `routes/web.php`.
UI reference: `resources/views/filament/physio/laralcn/_search-recent-patients.blade.php`, `resources/views/filament/physio/patients/_patients-list-recent.blade.php`. Docs: `docs/najdi/audits/recent-patients-search-recon*.md`.
React port: record on patient page load (API), expose `GET recent patients`, add to the global search dropdown and the Patients list.

---

## 12. Appointment improvements

**Status in from-play.** Partly missing (see file lists).

- **Auto-close backstop sweep.** Every Scheduled appointment already has a delayed job that completes it at its end time. `Actions/SweepOverdueAppointmentsAction` + command `theralink:sweep-overdue-appointments` (scheduled every `appointments.auto_close_sweep.every_minutes` = 5 minutes, `withoutOverlapping`, `onOneServer`) completes Scheduled rows whose end (practice zone) has passed and ended at or after the cutoff (`config/appointments.php`: `cutoff` `2026-11-05 00:00:00` in `Asia/Beirut`, `batch_size` 200). It reads rows by `date` first with two days of slack each side, then checks each end instant in PHP; closing goes through the repository's locked `completeIfScheduled` so the job and the sweep never double-write. Rows that ended before the cutoff are never touched.
- **Appointment clock.** `Interface/Services/IAppointmentClock`: an appointment's `date` + `time` are a wall clock read in the therapist's **current** practice zone (`therapist_profiles.timezone`); `appointment_schedules.timezone` is a display label only. A zone change moves instants without rewriting rows.
- **"Upcoming" rule** (`Support/AppointmentUpcomingRule`): still Scheduled and starting after now in the practice zone. A Scheduled row whose start has passed is neither upcoming nor completed. Counts (SQL) and per-row flags (PHP) compare the same strings so a count and its filter always agree.
- **Chain stats** (`Actions/GetPatientAppointmentChainStatsAction`, `DTO/AppointmentChainStatsData`, `IAppointmentChainStatsRepository` implemented by `AppointmentRepository`): status breakdown for the appointment-chain header, optionally narrowed to one day; `breakdownHeader` decodes HTML entities (fix `2a6f7addd`). Note: `PhysioAppointmentsChainController` exists in `from-play` and already references this domain: check it is wired.
- **PDF exports** of appointments: `Actions/ExportAppointmentsDayPdfAction`, `...WeekPdfAction`, `...MonthPdfAction`; Arabic text shaping `Core/Export/ArabicTextShaper`, `Core/Export/ExportResponse`. In `from-play` print layouts are React (`resources/js/print/*`, `config/dompdf.php` missing there): port as a print report.
- **Patient selection resolver** (`Actions/ResolveAppointmentPatientSelectionAction`, DTOs `ResolveAppointmentPatientSelectionData`, `ResolvedAppointmentPatientSelection`): resolves which patient (and guardian) the appointment form picked. `Exceptions/AppointmentNotEditableException`.
- **Reminder eligibility edge cases**: patient opt-out audit `reminder.skipped_patient_opted_out`, `CancelPatientUpcomingRemindersAction`, "grant auto grace once per plan", "remove unconfirmed" audits (`remove-unconfirmed-*.md`), status source backfill (`status-source-backfill-audit.md`).
- Appointment status changed event: `AppointmentRepository::applyStatus()` records the status event and dispatches `AppointmentStatusChanged` via `DB::afterCommit`, swallowing listener errors with `report()` (a status change must never become an error). Also `AppointmentDeleting` before delete.
- Calendar placeholders and the "Online booked" badge for booking (block 8).

---

## 13. Case referral detail columns

`injuries` gets `referral_diagnosis`, `family_history`, `referral_medication` (migration `2026_11_10_000001`, after `general_health_status`). `Injuries/Services/CaseReferralBackfillService` + command `BackfillCaseReferralDataCommand` copy data from older fields. `Injuries/Actions/CloseCaseAction`, `Injuries/DTO/ResolvedPhysioSessionOwnership`, `Services/PhysioSessionOwnershipContext` (request-scoped authorize+load for patient -> case -> session so the ownership waterfall runs once per request). Also "global documents": a patient-level documents modal (commit `444f1b063`: `InjuryDocumentRepository/Service`, `PatientGlobalDocumentTree`), command `NormalizeInjuryDocumentPaths`. React: add the three fields to the case form/API and the report print.

---

## 14. Maintenance mode

Setting `Settings → General` toggles maintenance mode. `Settings/Services/MaintenanceModeService` is the single decision: while on, only **active, non-deleted admins** use TheraLink; everyone else gets the 503 maintenance page except routes/paths in `config/maintenance.php`. `Core/Auth/Middleware/BlockDuringMaintenance` is the only gate for web requests (web group: login, Fortify, `/livewire/update`, `/broadcasting/auth`, public routes, and the Physio/Patient panels); the session is left as is so a signed-in user resumes after maintenance. `Settings/Actions/SetMaintenanceModeAction`, `IMaintenanceModeRepository`/`MaintenanceModeRepository`, `SettingsServiceProvider`. Command `theralink:maintenance {on|off|status}` (`MaintenanceModeCommand`) is the safety net for a locked-out admin: writes the same setting audited as `settings.updated` with source `artisan`; it **never** uses `php artisan down` (that would stop the scheduler and queue). `from-play` already has `Core/Auth/Services/MaintenanceModeLoginService`; compare. Audit: `maintenance-mode-admin-access-recon.md`. In `bootstrap/app.php` the Twilio webhook CSRF exception is gone.

---

## 15. Role-aware 404 page

A URL no route matches goes to `NotFoundFallbackController` (`Route::fallback`, GET/HEAD) which throws `NotFoundHttpException` so `errors.404` renders inside the route pipeline **with session and auth**, making it role-aware, while removing the middleware that would turn the 404 into a 503/redirect or write `last_seen_at`/activity rows (`RejectSoftDeletedAuthenticatedUser`, `BlockDuringMaintenance`, `RejectExpiredTherapistSubscription`, `RecordUserLastSeen`). A trashed or inactive user gets the guest version. A second route `Route::match(['POST','PUT','PATCH','DELETE','OPTIONS'], '{fallbackPlaceholder}', ...)` with `withoutMiddleware('web')` handles other verbs (no session, no CSRF 419). Because a fallback matches every path it would turn Laravel's 405 into a 404, so the controller does the alternate-verb check itself (skipping fallback routes) and answers 405 with allowed verbs, or 200 + `Allow` for OPTIONS. Guests are sent back to the **localized home** (`PublicLocaleRoute`, `Support/Localization`). Page content: `resources/views/errors/404.blade.php`, `config/not_found_page.php` (neck-stretch timer 20 s, "realign the spine" puzzle: displaced vertebrae count, snap distance, key step, idle hint), `Core/ErrorPages/NotFoundPageContext` (already in `from-play`). Docs: `404-page-redesign-recon.md`. React: render the 404 in the SPA/renderer with the same role logic; keep the fallback routes and the 405/OPTIONS behaviour.

---

## 16. Therapist locations

New actions: `Therapists/Actions/CreateTherapistLocationAction`, `UpdateTherapistLocationAction`, `DeleteTherapistLocationAction`, `SetDefaultTherapistLocationAction`, `CheckTherapistDeletableAction` (+ `DTO/TherapistDeletabilityResult`), `Interface/Repositories/ITherapistLocationRepository`, `Interface/Services/ITherapistLocationService`, `Interface/Support/IGoogleMapsUrlParser` and `IClinicLocationLinkResolver` (map pin from a pasted Google Maps URL, feeds `/map/{code}`). Audits: `clinic-location-map-pin-audit.md`, `location-deletion-fk-options.md`, `clinic-locations-live-refresh.md`, `multi-location-appointments-*.md`. Booking depends on locations (block 8). `PhysioLocationSettingsController` exists in `from-play`: compare with these actions.

---

## 17. Smaller items (verify each against `from-play`; many have backend present but no React parity)

| Item | Where / commit | Note |
|---|---|---|
| Redirect to intended URL after login | `a49659f9d`: `Core/Auth/Middleware/FilamentRedirectToLogin`, `Core/Auth/Responses/LoginResponse` | Re-implement in the SPA login flow |
| Unsaved-changes guard (modals, state) | `e98b0c057`, `f0e6eecc6`: `resources/views/filament/physio/panel-scripts.blade.php`; audit `unsaved-changes-audit.md` | Pure frontend behaviour |
| Exercises: unified forms/rules/picker, attachments, share links, visibility, PDF redesign | `c1adb10f0`, `436d20cca`, `bfd9d0a40`; `Exercises/*` (`AssertExerciseAssignableAction`, `ExerciseNotAssignableException`, share repos/services, `ExerciseLibraryJsonController`, `ExerciseSessionUsageJsonController`) | Backend 22 of 28 present; docs `exercise-*.md` |
| Templates: temporary management hold, responses, fill layout | `7113be882`, `6a3792d51`, `cb05033bf`: `Templates/Support/TemplateFillLayoutResolver`, `TemplateResponseService/Repository`, `TemplateManagementHold` | Check parity |
| Daily AI brief as login summary | `cb05033bf`, `f8fb894d2`: `Livewire/PhysioDailyBriefing`; `Core/AgenticAi/Support/OpenAiCircuitBreaker` (opens after consecutive failures, caps in-flight concurrency, cool-down), `StoreCaseAgentBriefLimitRules`, brief generator services | `DailyBriefingController` exists in from-play |
| Live users (Reverb), notification realtime | `f8fb894d2`, `d8c5b5108`: `UserPresenceRepository`, `Notifications/Support/NotificationInboxRealtime` | |
| Async patient export + auto download | `7d46098c8`: `Exports/*` (all 10 present), `ExportReadyDownloadGate`, migration `2026_10_25_000002_create_patient_export_requests_table` | Policy `PatientExportRequestPolicy` is registered in `AppServiceProvider` on play |
| Performance work #1 to #6 | `987623786`, `a6fd0eaa4`, `b8d84e178`, `b1801d8a5`, `68edb0ddf`; migration `2026_10_25_000001_add_performance_hotpath_indexes`; `PostgresStatementTimeout` (set on `ConnectionEstablished`, `app/Core/Database/PostgresStatementTimeout`); web-vitals beacon `/rum/web-vitals`; SubscriptionExpiryService window filter (only profiles whose end date is within -infinity..+7 days) | Reports in `docs/` performance findings; verify `AppServiceProvider` hooks exist on from-play |
| Admin analytics overhaul, revenue analytics, messaging analytics | `16c1e922b`, `5f3fa1d4b`, `af89479f1`: `Analytics/Admin/*`, `AdminMessagingAnalyticsService`, `AdminRevenueAnalyticsService`, daily snapshot command `CaptureAdminAnalyticsDailySnapshotCommand`, cache observers | Backend 35 of 46 present; missing are the repository interfaces |
| System activity readability | `6c7a8f63f`, `aa7773352`: `Core/Audit/Presentation/*`, `Core/Audit/Services/ActivityDescriptionResolver` | Add presenter keys from blocks 8 and 9 |
| Blog: tests, image upload/delete, translation | `fecd96a52`, `209750f81`: `Blog/Actions/UploadBlogImageAction`, `DeleteBlogImageAction`, `Services/BlogTranslationService` | Mostly present |
| Contact form: honeypot middleware, submission mail | `app/Http/Middleware/RejectContactHoneypot`, `Contact/Actions/SendContactSubmissionAction`, `Contact/Mail/ContactSubmissionMail` | In `from-play` the mail is TSX (`ContactReceivedMail.tsx`): check |
| Public marketing copy | `lang/{en,ar}/public/*.php` (about, contact, entity, features, footer, hero, home, nav, policies, seo, waitlist) | `from-play` moved copy to generated i18n JSON: do not copy PHP lang files, diff the strings |
| Monthly neglected-cases report delivery tracking | `Patients/Models/MonthlyNeglectedCasesReportDelivery` | Check against `NeglectedReportMail.tsx` |
| Data-fix commands | `BackfillLeadingZeroPhoneNumbers`, `BackfillNameMetaphoneCommand`, `BackfillPhoneNormalizedCommand`, `EncryptExistingPatientData`, `MigratePhoneToUsers`, `ReconcilePatientLimitNotificationsCommand` | One-off; port only if the data still needs them |
| Free trial 14 days, nginx re-resolve | `714f82332`: `docker/nginx/default.conf` | Infra |
| CI / deploy | `.github/workflows` changes (build images on Actions, health checks, `compose run` flag fixes, fresh PHP base images) | Infra; not a feature |

---

## 18. Cross-cutting checklist for the port

1. **Environment** (add to `.env.example` / deploy secrets): `META_WA_ACCESS_TOKEN`, `META_WA_PHONE_NUMBER_ID`, `META_WA_WABA_ID`, `META_WA_API_VERSION`, `META_WA_VERIFY_TOKEN`, `META_APP_SECRET`, `META_WA_BASE_URL`, `META_WA_TIMEOUT`, `WHATSAPP_TEST_PHONES`, `BOOKING_ENABLED`, `BOOKING_OTP_ENABLED`, `BOOKING_PHONE_HASH_KEY`, `BOOKING_IP_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY`, `BOOKING_ALLOWED_COUNTRIES`, `BOOKING_DEFAULT_COUNTRY`, Turnstile keys. Remove all `TWILIO_*`, `WHATSAPP_PROVIDER`, `MESSAGE_CHANNEL`. Webhook URL to register in the Meta app: `https://<host>/webhooks/meta/whatsapp`.
2. **Migrations to add** (in order): `2026_10_03_000001..2026_10_05_000005` booking set, `2026_10_25_000001` perf indexes, `2026_10_25_000002` patient exports, `2026_10_31_000001..500001`, `2026_11_01_000001`, `2026_11_02_000001/2`, `2026_11_04_000001`, `2026_11_04_100001/2/3`, `2026_11_05_000001/2`, `2026_11_10_000001`, `2026_11_14_000001`, `2026_11_15_000001/2`. Skip any `from-play` already has (compare filenames). The `2026_10_31_000001_create_whatsapp_messages_table` migration belongs to the abandoned parallel log: do **not** port it (play still has the file, but the model/repository are deleted).
3. **Scheduler entries** (`routes/console.php`): `whatsapp:check-quality` hourly; `theralink:sweep-overdue-appointments` every 5 min; `theralink:prune-appointment-link-codes` 03:30; `theralink:prune-whatsapp-reminder-log` 03:45; `ExpireBookingRequestsJob` every 5 min; `PurgeBookingRequestDataJob` 03:15.
4. **Service-provider wiring**: `AutomationServiceProvider`, `AppointmentsServiceProvider` (new interface bindings for reminder log, link clicks, chain stats = `AppointmentRepository`), `SettingsServiceProvider`, `TherapistLeadsServiceProvider`, `BookingServiceProvider`; event listeners in `AppServiceProvider` (`WhatsAppTemplateAccepted/Refused/StatusReceived/SendDropped/ButtonReplied/MessageFailed`, `TherapistPlanChanged`, `AppointmentStatusChanged`).
5. **Authorization policies** to register: `OutboundMessagePolicy`, `AppointmentReminderMessagePolicy`, `PatientExportRequestPolicy`, `BookingRequestPolicy`.
6. **Rate limiters**: `meta-webhook`, `booking-public` (and the other booking limits), appointment-link throttle (`appointment_links.per_minute`).
7. **Security headers**: `ApplySecurityHeaders` default `strict-origin-when-cross-origin` unless the response already chose; `PrivatePageHeaders` for booking and `/map`, `/contact`; keep `tests/Feature/Security/ApplySecurityHeadersTest` (it asserts which classes may set `Referrer-Policy`).
8. **Tests to port with each block**: copy the matching `tests/Feature/**` and `tests/Unit/**` files from `play` (names mirror the classes). Playwright/browser tests in `tests/Browser/Physio` are Livewire-specific: rewrite for React.
9. **Known traps already hit on play** (avoid on `from-play`): (a) taking one side of a conflicted file silently drops the other branch's additions: `AppointmentReminderService::invalidateKeepingClaim`, the booking scheduler entries, the export policy and the Postgres timeout hook were lost once; (b) mixing `whatsapp:+961...` and plain numbers: the new channel expects plain/E.164; (c) `WhatsAppProvider::isMeta()` no longer exists: remove every call site; (d) `PhysioAppointmentsChainController` on `main`/`play` imports `App\Core\Spa\AppointmentDetailPayload`, a class that exists only on `from-play`.
10. **Reference docs in the repo** (read before each block): `docs/najdi/specs/online-booking-spec.md`, `docs/najdi/audits/whatsapp-to-dev-plan.md`, `therapist-leads-recon.md`, `leads-pipeline-recon.md`, `therapist-reminders-page-recon.md`, `reminders-page-ux-recon.md`, `patient-identity-lock-recon*.md`, `recent-patients-search-recon*.md`, `404-page-redesign-recon.md`, `maintenance-mode-admin-access-recon.md`, `appointment-chain-status-breakdown-recon.md`, `docs/najdi/audits/online-booking-edge-case-matrix.md`.

## 19. Suggested port order

1. Block 1 (Meta-only core) -> 2 (link codes) -> 3 (reminder log) -> 6 (commands/scheduler) -> 7 (plan changes). These share tables, events and listeners, so port them together and run the Automation/Appointments tests.
2. Block 8 (booking messaging conversion plus the missing files).
3. Blocks 4 and 5 (the two WhatsApp pages) once the data exists.
4. Blocks 10, 11, 12, 13, 14, 15, 16.
5. Block 9 (leads), then the smaller items in 17.
