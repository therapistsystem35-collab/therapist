# Plan: WhatsApp sending safety layer

Phase 1, read only. Nothing is built, committed or pushed. Written 2026-11-01 on whatsapp-meta at 2622fa49.

## Phase 2 status (built 2026-11-02, not committed)

Everything in sections 3 and 5 is built, with the changes listed below. Section 6's tests are written; results are under "Test runs". The Phase 2 prompt overruled this plan in three places: S2 (account_locked is urgent too), the throttle codes (131048 and 80007 added), and the workers (two whatsapp workers).

**Built**

- [x] 3.1 GuardedMessageChannel around the bound provider (Twilio or Meta), plus the `IQueueableMessageChannel` port for synchronous callers
- [x] 3.2 Second, minute and hour windows with the urgent reserve; `whatsapp-otp` and `whatsapp` queues; workers in docker/queue-workers.sh (one whatsapp-otp worker, two whatsapp workers, default and exports unchanged)
- [x] 3.3 Per number: a 10 s gap and 10 per 24 h, standard sends only
- [x] 3.4 `outbound_messages.recipient_hash` and the 24 h unique-recipient gate: alert at 80%, defer new numbers at 95%, OTP and lockout never held
- [x] 3.5 DefersWhatsAppSends (puts a delayed copy back on the queue, so no tries are used up) with deadlines for reminders, OTPs, subscription expiry and the 24 h default
- [x] 3.6 Throttle codes 130429, 131048, 80007 and 131056 are deferred with exponential backoff, at most 6 times. Permanent codes fail at once, including on the reminder job. Throttled sends write no failed row and log `whatsapp.send_throttled`.
- [x] 3.7 Auto-reply draws from the global windows and the cooldown
- [x] 3.8 `phone_number_quality_update` and `account_update` handled; `whatsapp:check-quality` runs hourly and after every quality webhook
- [x] 3.9 Kill switch and patient opt-out re-checked on every deferred run
- [x] Five admin alerts (admin only), the audit catalog, labels and headlines, and `whatsapp:test-template` printing a deferral

**Migrations:** 2026_11_02_000001_add_recipient_hash_to_outbound_messages_table, 2026_11_02_000002_add_whatsapp_account_state_to_admin_settings_table. Both only add columns, and both can be rolled back.

**Different from the plan, and why**

1. **S2:** urgent is `verification_code` and `account_locked`, as the Phase 2 prompt decided. A WhatsApp lockout notice used to run in-process via `afterResponse()`. It is now queued on whatsapp-otp, so the budget can hold it there. An email lockout notice still runs after the response.
2. **Config:** code defaults in config/whatsapp.php. There is no `env()` and nothing in .env.example. The reserve key is `urgent_reserve_percent`, because it covers lockout notices too.
3. **Throttles:** 131048 and 80007 are added. 130429, 131048 and 80007 also start a 30 s cooldown for standard sends. 131056 (pair rate) does not, because it concerns one number only.
4. **Alerts:** the five types share one event class, `WhatsAppAdminAlert`, which has the same shape as BackupFailed. Five near-identical classes would have added nothing.
5. **S1 is reached through a port, not an Action.** The cross-domain guard forbids other domains from importing Automation Actions, so S1 is `IQueueableMessageChannel` (QueueingMessageChannel). The synchronous callers keep their `bool` returns, because about 30 existing tests mock them. An optional `WhatsAppSendReceipt` says whether a `true` meant sent or queued. The queued job writes the original `*_sent` audit once the message goes out.
6. **Queue names are set in each job's constructor, not at the dispatch sites.** Dispatch code is unchanged. A delayed copy of a job queued before the deploy moves onto the new queue.
7. **Therapist activation listener:** it runs on `whatsapp` (`viaQueue()`). When the budget holds the message, it hands it to SendQueuedWhatsAppJob through the action rather than deferring itself.
8. **Past-start check:** it applies only to reminders that were deferred. A reminder that was never held is sent exactly as before.
9. **Bookkeeping failures stay retryable.** A failure to save state after a successful delivery is now `MessageDeliveryException::afterDelivery()`, which is not permanent. Without that, `isPermanent()` would have stopped the retry that reconciles a delivered reminder.
10. **Wider jitter on budget deferrals:** it grows with each deferral, up to 30 s, so a held batch spreads out instead of all coming back in the same second.
11. **Sync queue:** a deferred send on the sync queue throws a LogicException, because there it would re-run and defer forever. Production uses Redis.
12. **Auto-reply is best effort.** A deferred auto-reply relies on the webhook job's three tries; after those it is not sent.
13. **Attempts count, not deliveries.** A throttled attempt still counts against that number's 10 s gap and daily cap.
14. **What the counts include:** the 24 h count leaves out failed sends. A first quality reading of YELLOW or RED raises no alert; only a drop from a known rating does. A tier of `TIER_UNLIMITED` clears the stored limit, so config applies again. Identical `account_update` events are alerted once per hour, so a retried webhook does not alert twice.

**Test runs:** filled in below once they finish.

Goal: every outbound WhatsApp message goes through one shared limiter. The limiter delays messages and never drops them. OTPs are never held up by a batch of reminders. The plan also adds per-recipient caps, a gate on unique recipients in the last 24 hours, correct handling of Meta's throttle and permanent errors, and admin alerts when quality or the messaging limit changes. The kill switch and the per-patient reminder opt-out keep working as they do today.

## 0. Decisions for you

Each has a recommendation. Phase 2 follows the recommendation unless you say otherwise.

| # | Decision | Recommendation |
|---|---|---|
| S1 | Synchronous sends (patient activation, login ready, therapist activation resend) | **Send now when the budget allows; queue when it doesn't.** In the normal case the admin action behaves exactly as today. When the limiter says wait, the same message goes onto the `whatsapp` queue as an encrypted SendQueuedWhatsAppJob, and the caller logs `*_queued` instead of `*_sent`. This reverses part of D8 in whatsapp-to-dev-plan.md, but only when the limiter would otherwise hold up an admin request. The alternative is to queue these sends always, as play did. That is simpler but changes behaviour on every send. |
| S2 | Which sends count as urgent | **`verification_code` only**, as the brief says. account_locked, activation and login_ready go on the normal queue with the reminders. They are low volume and arrive one at a time, and S1 already sends the activation messages without queueing in the normal case. Adding account_locked to the urgent class is a one-line change if you want it. |
| S3 | The 95% pause | **Pause non-urgent sends only to numbers not already messaged in the last 24 hours.** Meta counts unique users, so a second message to a number already counted does not use up more of the limit. Pausing those sends too, as the brief literally says, would delay reminders without protecting the tier. Say so if you want the literal rule. |
| S4 | Where the 24h unique-recipient count lives | **In the database:** a new `outbound_messages.recipient_hash` column (HMAC-SHA256 of the E.164 number, keyed with APP_KEY). The count survives a Redis restart, and Pest can test it with array cache. The cost is one indexed COUNT(DISTINCT) per non-OTP send, on a table that holds about 2,000 rows per day at this volume. |
| S5 | The 2,000 figure | **A config default that Meta can lower.** `WHATSAPP_DAILY_RECIPIENT_LIMIT=2000`. When the webhook or the daily Graph poll reports a lower limit, it is stored in `admin_settings.whatsapp_messaging_limit` and the gate uses the lower of the two. A third-party changelog says Meta removed the 2K and 10K tiers in Q1 2026 and replaced them with "business portfolio pacing". I could not confirm that from Meta's own docs. Check the WhatsApp Manager for your current limit before Phase 2 (section 8). |
| S6 | Per-recipient daily cap | **10 non-OTP messages per number per 24 hours.** A patient with two appointments in a day plus an activation and a login-ready message stays far below 10. A guardian with several children shares one number, and 10 still leaves room. OTPs are not counted here; PasswordRecoveryService already caps them at 3 per hour per user. |
| S7 | Quality colour (GREEN, YELLOW, RED) | **Read it from Graph with a scheduled poll; don't rely on a webhook for it.** Meta's current `phone_number_quality_update` reference documents throughput and limit events (`ONBOARDING`, `THROUGHPUT_UPGRADE`, `current_limit`), not a quality colour. The webhook still triggers an immediate alert and a re-poll. An hourly read-only `GET /{phone_number_id}?fields=quality_rating` supplies the colour. |

## 1. Inventory: every WhatsApp send path today

Every path ends in `IMessageChannel::send()`, bound in [AutomationServiceProvider](../../../app/Domains/Automation/AutomationServiceProvider.php) to TwilioWhatsAppChannel or MetaWhatsAppChannel, except the auto-reply, which calls the Meta client directly.

| # | Message | Template | Entry point | Sync or queued | Tries / backoff | Rate limited today | Kill switch |
|---|---|---|---|---|---|---|---|
| 1 | Appointment reminder (clinic / private) | appointment_reminder, appointment_reminder_private | SendAppointmentReminderJob → AppointmentReminderService::send | Queued on `default`, delayed to the send time | 3, release 60s then 300s | **Yes:** `RateLimited('appointment-reminders')`, `Limit::perSecond(25)` in AppServiceProvider | Yes, re-checked at send time. Opt-out re-checked at send time too. |
| 2 | Patient portal activation | account_activation | AccountActivationService → PatientPortalAccountCreated → SendActivationMessageListener (not queued) → SendPatientActivationMessageAction → NotificationDispatcher | **Sync**, in the admin or physio request | none | Only the business caps in AccountActivationService (1 per patient per hour, a per-sender hourly cap). No throughput limit. | Yes (checked in three places) |
| 3 | Therapist activation | account_activation | TherapistAccountCreated → SendTherapistActivationMessageListener | Queued on `default` | 1 | No | Yes |
| 4 | Therapist activation resend | account_activation | AdminTherapistProfileTab → ResendTherapistActivationAction → SendTherapistActivationMessageAction | **Sync** | none | No | Yes |
| 5 | Login ready (patient or therapist created with an admin-set password) | login_ready | AdminCreatePatientAction, CreateTherapistWithSubscriptionAction → SendLoginReadyMessageAction | **Sync** | none | No | Yes |
| 6 | Password reset OTP | verification_code | PasswordRecoveryService → DispatchPasswordResetOtpJob | Queued on `default`, encrypted | 1 | Per user only: 3 per hour (`password-reset-otp:{id}`). No throughput limit. | **No.** It bypasses the switch on purpose, so a login code always goes out. |
| 7 | Account locked | account_locked | NotifyAccountLockoutAction → DispatchAccountLockoutNotificationJob | Queued on `default` | 1 | No | **No** |
| 8 | Subscription expiry | subscription_expiry | theralink:send-subscription-expiry-whatsapp → SendSubscriptionExpiryWhatsAppJob → SubscriptionExpiryService::sendWhatsAppIfStillDue | Queued on `default` | 1 | No | Yes |
| 9 | Inbound auto-reply (free-form text) | auto_reply | ProcessMetaWhatsAppWebhookJob → HandleInboundWhatsAppMessageAction → `IMetaWhatsAppClient::sendText` | Queued on `default`, encrypted | 3, 10s then 60s | Once per sender per 24h (`Cache::add`). No throughput limit. | No (it answers an inbound message) |
| 10 | Operator test send | any of the 8 | `php artisan whatsapp:test-template` | Sync, CLI | none | Allow-list only (WHATSAPP_TEST_PHONES) | No |

booking_confirmed has no send path on dev. Only the test command sends it.

One queue worker serves all of this: `queue:work redis --queue=default` in [docker/queue-workers.sh](../../../docker/queue-workers.sh), used by both docker-compose.staging.yml and docker-compose.prod.yml.

## 2. Gaps found

1. **Only reminders are throttled**, and the limiter is per job class with its key hard-coded to `twilio-whatsapp`. A fixed-time reminder batch and an OTP share the `default` queue in FIFO order. A login code queued behind 500 reminders waits for all of them.
2. **The reminder limiter uses up retries.** `RateLimited` releases the job, and Laravel counts a release as an attempt. With `$tries = 3`, a reminder throttled twice fails on its first real error. This is unlikely with one worker today, but it would happen at the new lower caps.
3. **Permanent Meta errors are retried.** `MessageDeliveryException::isPermanent()` and `MetaWhatsAppApiException::PERMANENT_CODES` exist, but nothing calls them. The comment on PERMANENT_CODES says a job "fails at once", but SendAppointmentReminderJob catches every Throwable and retries it twice more (60s, 300s). A 131026 (not a WhatsApp user) is sent three times.
4. **Transient Meta errors are never retried outside reminders.** OTP, lockout, subscription expiry and therapist activation have `$tries = 1`. A 130429 drops the message.
5. **Throttle errors look like failures.** MetaWhatsAppChannel writes a failed `outbound_messages` row and a `whatsapp.send_failed` system error for 130429 and 131056. Admin analytics count each of them as a failed message.
6. **No count of unique recipients.** `outbound_messages` stores user_id and therapist_id but no recipient number. A guardian's number, or a patient without a user row, cannot be counted.
7. **The webhook ignores every field except `messages`.** MetaWebhookPayload::extract skips any other `field` and filters on `value.metadata.phone_number_id`, which account-level fields do not carry.
8. **A deferred reminder can arrive after the appointment.** AppointmentReminderService::send checks status, opt-out and the kill switch, but not whether the start time has passed. Today the delay is at most 6 minutes; once the limiter can hold messages for longer, this needs a check.

## 3. Design

### 3.1 One gate: GuardedMessageChannel

A decorator around whichever provider channel is bound. Every path in section 1 reaches it unchanged, because they all resolve IMessageChannel. Only the auto-reply needs one extra call (3.7).

```
IMessageChannel (bound) = GuardedMessageChannel( TwilioWhatsAppChannel | MetaWhatsAppChannel )

send(MessageData):
  class    = WhatsAppSendClass::for(data)          // Otp | Standard, from data->template->template
  hash     = WhatsAppRecipientHash::of(data->to)   // HMAC of E.164, null if not E.164 (inner channel rejects it)
  decision = WhatsAppSendBudget::acquire(class, hash)
  if denied: throw WhatsAppSendDeferred(reason, retryAfterSeconds)     // nothing sent, nothing logged as failed
  try inner->send(data)
  catch MessageDeliveryException wrapping MetaWhatsAppApiException with a throttle code:
      if 130429: WhatsAppSendBudget::coolDown(seconds)                 // every non-OTP send waits, not only this one
      throw WhatsAppSendDeferred(reason: meta_throughput | meta_pair_rate, retryAfterSeconds: null)
```

The callers already check the kill switch and the opt-out before they call `send()`, so the gate is never reached for a message they would skip (3.8).

### 3.2 Global caps and OTP priority

Three windows, all set in config: 20 per second, 600 per minute, 5,000 per hour. They are implemented with the `RateLimiter` facade (keys `whatsapp:send:sec`, `:min`, `:hour`), the same tool PasswordRecoveryService and FortifyServiceProvider use. It runs on Redis in production and on array cache in Pest.

- **Reserve for OTPs.** Standard sends may use only `(100 − reserve_percent)%` of each window, which is 18/s, 540/min and 4,500/h at the default reserve of 10%. OTPs may use the full window. A reminder batch therefore always leaves room for login codes.
- **A separate queue and worker for OTPs.** DispatchPasswordResetOtpJob moves to `whatsapp-otp`, which has its own worker. All other send jobs move to `whatsapp`, which also has its own worker. An OTP never waits in FIFO order behind a reminder, and a slow Graph call on a bulk send cannot hold up a login code. The `default` queue is left for emails and exports.
- **Check, then count.** acquire() checks every window it uses with `tooManyAttempts`, then calls `hit` on all of them. Between the check and the hit, a second worker can also pass, so a window can go over by at most the number of workers (two). That is negligible against Meta's own throughput limit (80 messages per second by default). A Lua script could make the check atomic, but Pest could not run it, so it isn't worth it.
- **Retry time.** `availableIn()` on whichever key is full.

Throughput note: one worker sends one message per Graph round trip (about 0.3–0.5s), so 2–3 per second. The caps are ceilings and will rarely bind on today's single bulk worker. To clear a large fixed-time batch faster, add bulk workers; the caps then stop Meta's limits from being hit.

### 3.3 Per recipient (Standard only)

- **Spacing:** at most 1 message per number per 10 seconds (`whatsapp:send:rcpt:{hash}:gap`, decay 10s). Waiting this out avoids Meta's 131056 pair rate limit in the first place.
- **Daily cap:** at most 10 per number per 24 hours (`whatsapp:send:rcpt:{hash}:day`, decay 86,400s, decision S6). When the cap is hit, the message waits until `availableIn()`.
- **OTPs** skip both rules. PasswordRecoveryService's 3 per hour per user stays as it is.

### 3.4 Unique recipients in 24 hours

- Every accepted or failed send records `recipient_hash` in `outbound_messages` (decision S4). Auto-replies are recorded with `recipient_hash` null. A user starts that conversation, so Meta does not count it toward the business-initiated limit.
- `WhatsAppRecipientWindow::count()`: `COUNT(DISTINCT recipient_hash)` over the last 24 hours, `recipient_hash IS NOT NULL`. `contains(hash)`: an EXISTS on the same window. Both use a new index on `(created_at, recipient_hash)`.
- `limit` = min(config `whatsapp.daily_recipient_limit`, `admin_settings.whatsapp_messaging_limit` when set) (decision S5).
- **At 80% and above:** an in-app admin alert, `WHATSAPP_RECIPIENTS_80`, sent at most once per 24 hours (deduplicated with `Cache::add`). Nothing is paused.
- **At 95% and above:** a Standard send to a number **not** already in the window is deferred (decision S3), with alert `WHATSAPP_RECIPIENTS_95`, once per 24 hours. The retry time is when the oldest send in the window passes 24 hours, re-checked at least every 15 minutes. OTPs always go out and are still counted.
- The check runs inside acquire() for Standard sends only. OTPs only write their row.

### 3.5 Deferral: delay, never drop, never use up retries

Releasing a job counts as an attempt (gap 2), so a deferred job is **dispatched again** instead of released.

- New `WhatsAppSendDeferred` exception (reason, retryAfterSeconds).
- New trait `DefersWhatsAppSends` for the send jobs. On WhatsAppSendDeferred it dispatches a copy of the job with `deferrals + 1` on the same queue, with a delay, and deletes the current job. The job's `attempts()` and `$tries` then count only real failures.
- The delay depends on the reason:
  - Budget reasons (`window_*`, `recipient_gap`, `recipient_daily`, `recipients_95`, `cooldown`): the retryAfter from the budget, plus up to 1 second of jitter.
  - `meta_throughput` (130429): `min(300, 2 · 2^n)` seconds plus jitter.
  - `meta_pair_rate` (131056): `min(600, 10 · 2^n)` seconds plus jitter.
  - After 6 Meta-throttle deferrals the job stops and counts it as a final failure, which is the job's existing failure path. Budget deferrals are not capped by count; each job's own deadline below caps them.
- Deadlines that stop a deferred message from going out when it no longer makes sense:
  - **Reminder:** stop once the appointment start time has passed, and log `reminder.skipped_deferred_past_start` (gap 8). The opt-out and the kill switch are re-checked on every run because `send()` runs from the top each time.
  - **OTP:** stop once `otp_expires_at` has passed or the code was cleared (a newer OTP replaced it).
  - **Subscription expiry:** the existing `sendWhatsAppIfStillDue` check.
  - **Others:** stop after 24 hours.
- **The reminder claim.** AppointmentReminderService already calls `restoreClaimForRetry` on any Throwable from `send()`. The job dispatched again keeps the same `jobId`, so `reminder_job_id` still matches.
- **Sync callers (S1)** catch WhatsAppSendDeferred and dispatch `SendQueuedWhatsAppJob(MessageData, kind, deferrals)`. The job is encrypted because MessageData carries activation tokens. It re-checks the kill switch before every send.
- **The test command** prints "deferred: <reason>, retry in Ns" and exits 1. It never queues anything.

### 3.6 Meta errors

- **New `MetaWhatsAppApiException::isThrottle()`** for 130429 (throughput) and 131056 (pair rate). Both are retried with backoff, per 3.5.
- **Permanent errors are never retried.** Every send job checks `MessageDeliveryException::isPermanent()` before its retry logic. For a permanent error, SendAppointmentReminderJob goes straight to `recordFinalFailure` and `fail()` (gap 3). Jobs with `$tries = 1` already fail; they keep doing so.
- **MetaWhatsAppChannel** writes no failed `outbound_messages` row for throttle codes, and logs `whatsapp.send_throttled` at info level instead of `whatsapp.send_failed` at error level (gap 5). If a throttled send finally gives up, the job writes the failed row once, through `recordFailedSend`.
- **Not in the brief, flagged for review:** 131048 (spam rate limit) and 80007 (WABA rate limit). They stay as they are: transient, normal job retries, not backed off. Say if you want them treated as throttles.
- Twilio's own rate-limit errors (for example 63018) are out of scope. Twilio sends still pass through the gate, so the caps apply under both providers.

### 3.7 Inbound auto-reply

HandleInboundWhatsAppMessageAction calls `WhatsAppSendBudget::acquire(Standard, null)` before `sendText`. With a null recipient, only the global windows and the cooldown apply. On a deferral it calls `Cache::forget` on its once-per-24h key and throws. ProcessMetaWhatsAppWebhookJob already retries (10s, 60s), and both its steps are safe to repeat.

### 3.8 Quality and account webhooks

- **Meta app dashboard (you):** subscribe the `phone_number_quality_update` and `account_update` fields next to `messages`.
- **MetaWebhookPayload::extract** returns a third list, `account`: `{field, event, current_limit, max_daily_conversations_per_business, raw_keys}`. For these two fields it matches `entry.id` against `META_WA_WABA_ID` instead of `value.metadata.phone_number_id`, because account fields do not carry metadata. Unknown keys are ignored, and the payload is not stored.
- **ProcessMetaWhatsAppWebhookJob** passes each account event to a new HandleWhatsAppAccountEventAction:
  - `phone_number_quality_update`: store the new limit in `admin_settings.whatsapp_messaging_limit` (`max_daily_conversations_per_business` when present, otherwise the number in `current_limit` such as `TIER_2K` → 2000). If it changed, raise the `WHATSAPP_LIMIT_CHANGED` admin alert (old limit → new limit). Then dispatch a quality poll (below).
  - `account_update`: raise `WHATSAPP_ACCOUNT_UPDATE` with the event name (for example `ACCOUNT_VIOLATION` or `DISABLED_UPDATE`). Every account_update event matters to an admin.
- **Quality colour (S7):** a new `whatsapp:check-quality` command, scheduled hourly and also dispatched after any quality webhook. It calls `GET /{phone_number_id}?fields=quality_rating` and stores the result in `admin_settings.whatsapp_quality_rating`. A move from GREEN to YELLOW or RED, or from YELLOW to RED, raises `WHATSAPP_QUALITY_DROPPED`; going back to GREEN raises nothing. The call is read-only and needs the same token as sending. The command does nothing when WHATSAPP_PROVIDER is not meta.
- The alerts use the existing system notification path: the NotifiableEvent classes, SystemNotificationType with `['admin']` routing in SystemMessageBuilder, and the inbox, the same way BackupFailed works.

### 3.9 Kill switch and reminder opt-out

- **No change to either.** `whatsapp_reminders_enabled` and `patients.appointment_reminders_enabled` stay where they are checked today, before `send()`.
- **Deferred messages re-check both on every run:**
  - Reminders, because `send()` runs from the top.
  - SendQueuedWhatsAppJob checks the kill switch itself.
  - Subscription expiry re-enters `sendWhatsAppIfStillDue`.
  - So switching WhatsApp off stops queued and deferred messages too.
- **OTP and lockout keep bypassing the switch, as today.**

## 4. Config

New file `config/whatsapp.php`:

```php
return [
    'limits' => [
        'per_second' => (int) env('WHATSAPP_LIMIT_PER_SECOND', 20),
        'per_minute' => (int) env('WHATSAPP_LIMIT_PER_MINUTE', 600),
        'per_hour' => (int) env('WHATSAPP_LIMIT_PER_HOUR', 5000),
        'otp_reserve_percent' => (int) env('WHATSAPP_OTP_RESERVE_PERCENT', 10),
    ],
    'recipient' => [
        'min_gap_seconds' => (int) env('WHATSAPP_RECIPIENT_GAP_SECONDS', 10),
        'daily_cap' => (int) env('WHATSAPP_RECIPIENT_DAILY_CAP', 10),
    ],
    'daily_recipient_limit' => (int) env('WHATSAPP_DAILY_RECIPIENT_LIMIT', 2000),
    'alert_percent' => 80,
    'pause_percent' => 95,
    'meta_throttle_max_deferrals' => 6,
    'queues' => ['otp' => 'whatsapp-otp', 'standard' => 'whatsapp'],
];
```

`.env.example` gains the env keys, commented, with these defaults.

## 5. Changes, file by file

**new** means a new file. **edit** means a change to an existing file, with what changes.

### a. The gate

| File | Change |
|---|---|
| config/whatsapp.php | **new** (section 4) |
| app/Domains/Automation/Enums/WhatsAppSendClass.php | **new**: `Otp`, `Standard`. `for(MessageData)` returns Otp for `WhatsAppTemplate::VerificationCode` and Standard otherwise. `queue()` returns the queue name from config. |
| app/Domains/Automation/Support/WhatsAppRecipientHash.php | **new**: `of(string $to): ?string`. Normalises with WhatsAppRecipientNumber::toE164, then `hash_hmac('sha256', $e164, config('app.key'))`. |
| app/Domains/Automation/Services/WhatsAppSendBudget.php | **new**: `acquire(WhatsAppSendClass, ?string $hash): WhatsAppSendDecision` and `coolDown(int $seconds)`. Uses RateLimiter for the windows and recipient keys, WhatsAppRecipientWindow for the 24h gate, and raises the 80% and 95% alerts. |
| app/Domains/Automation/DTO/WhatsAppSendDecision.php | **new**: `allowed`, `reason`, `retryAfterSeconds`. |
| app/Domains/Automation/Repositories/WhatsAppRecipientWindow.php + Interface/Repositories/IWhatsAppRecipientWindow.php | **new**: `count()`, `contains(hash)`, `oldestAt()`, `limit()`. |
| app/Domains/Automation/Exceptions/WhatsAppSendDeferred.php | **new**: reason and retryAfterSeconds. Not a MessageDeliveryException, so no existing `catch (MessageDeliveryException)` handles it as a failure by mistake. |
| app/Domains/Automation/Channels/GuardedMessageChannel.php | **new**: the decorator (3.1). |
| app/Domains/Automation/AutomationServiceProvider.php | **edit**: wrap the provider match in `new GuardedMessageChannel($inner, $app->make(WhatsAppSendBudget::class))`. Bind IWhatsAppRecipientWindow. |
| app/Domains/Automation/Support/WhatsAppBackoff.php | **new**: `delay(reason, deferrals): int` with jitter (3.5). |
| app/Domains/Automation/Jobs/Concerns/DefersWhatsAppSends.php | **new**: the trait from 3.5. Requires `withDeferral(int): static` and `deferralDeadlinePassed(): bool`. |

### b. Meta errors and logging

| File | Change |
|---|---|
| app/Domains/Automation/Exceptions/MetaWhatsAppApiException.php | **edit**: `THROTTLE_CODES = [130429, 131056]` and `isThrottle()`. Update the docblock, which lists 130429 and 131056 under "keeps the normal retries". |
| app/Domains/Automation/Exceptions/MessageDeliveryException.php | **edit**: `isThrottle()`, delegating to the previous exception the same way `isPermanent()` does. |
| app/Domains/Automation/Channels/MetaWhatsAppChannel.php | **edit**: for throttle codes, no `recordFailedSend` and log `whatsapp.send_throttled` at info level. Pass the recipient hash to `recordAccepted` and `recordFailedSend`. |
| app/Domains/Automation/Channels/TwilioWhatsAppChannel.php | **edit**: pass the recipient hash on accepted and failed rows. |
| app/Domains/Automation/Interface/Repositories/IOutboundMessageRepository.php, Repositories/OutboundMessageRepository.php | **edit**: a nullable `?string $recipientHash = null` last parameter on `recordAccepted` and `recordFailedSend`, so every existing call still compiles. |
| app/Domains/Automation/Models/OutboundMessage.php | **edit**: `recipient_hash` fillable, hidden from serialisation. |
| database/migrations/2026_11_02_000001_add_recipient_hash_to_outbound_messages_table.php | **new**: `recipient_hash` char(64), nullable, plus index `(created_at, recipient_hash)`. Additive; existing rows stay null and age out of the 24h window in a day. |

### c. Send paths

| File | Change |
|---|---|
| app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php | **edit**: remove the `RateLimited('appointment-reminders')` middleware. Use DefersWhatsAppSends, `int $deferrals = 0` in the constructor, and `onQueue('whatsapp')`. Check `isPermanent()` before `release()` (gap 3). The deadline is the appointment start (passed in or looked up). |
| app/Domains/Appointments/Services/AppointmentReminderService.php | **edit**: in `send()`, after the opt-out check, skip and log `reminder.skipped_deferred_past_start` when `starts_at` has passed. Dispatch with `->onQueue('whatsapp')` at the two dispatch sites (lines 282 and 759). |
| app/Providers/AppServiceProvider.php | **edit**: delete the `appointment-reminders` RateLimiter. |
| app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php | **edit**: queue `whatsapp-otp`, DefersWhatsAppSends, a `deferrals` constructor argument added last, and a deadline of `otp_expires_at`. On a final throttle failure it takes the existing failure branch (clears the OTP, audits). |
| app/Core/Auth/Services/PasswordRecoveryService.php | **edit**: dispatch `->onQueue('whatsapp-otp')` (lines 179 and 237; the email OTP stays on `default`). |
| app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php | **edit**: queue `whatsapp` for the WhatsApp channel, DefersWhatsAppSends, a 24h deadline. Today it catches every Throwable and records it as a failure; WhatsAppSendDeferred must be caught first. |
| app/Domains/Subscriptions/Jobs/SendSubscriptionExpiryWhatsAppJob.php | **edit**: queue `whatsapp`, DefersWhatsAppSends. Do not mark the row failed on a deferral. The deadline is `sendWhatsAppIfStillDue`. |
| app/Domains/Subscriptions/Services/SubscriptionExpiryService.php | **edit**: dispatch `->onQueue('whatsapp')` (line 300). Let WhatsAppSendDeferred pass through without marking the delivery sent. |
| app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php | **edit**: `public string $queue = 'whatsapp'`, DefersWhatsAppSends. |
| app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php | **edit**: S1. Catch WhatsAppSendDeferred, dispatch SendQueuedWhatsAppJob, and return true with the `therapist.activation_message_queued` audit. |
| app/Domains/Automation/Services/NotificationDispatcher.php | **edit**: S1 for patient activation, as above, with `patient.portal_activation_queued`. |
| app/Core/Auth/Actions/SendLoginReadyMessageAction.php | **edit**: S1, with `therapist.login_ready_message_queued` and `patient.login_ready_message_queued`. |
| app/Domains/Automation/Jobs/SendQueuedWhatsAppJob.php | **new**: ShouldBeEncrypted, queue `whatsapp`. Re-checks the kill switch, then `send()`. DefersWhatsAppSends, 24h deadline. Gets the same audit `*_sent` key as the original caller on success, so the activity log reads the same. |
| app/Domains/Automation/Actions/HandleInboundWhatsAppMessageAction.php | **edit**: the budget call from 3.7. |
| app/Console/Commands/WhatsAppTestTemplateCommand.php | **edit**: print the deferral and exit 1. |
| app/Core/Audit/Support/AuditActionCatalog.php, ActivityLabels.php | **edit**: the new `*_queued`, `reminder.skipped_deferred_past_start`, `whatsapp.*` audit actions and their labels. |
| docker/queue-workers.sh | **edit**: two more processes: `queue:work redis --queue=whatsapp-otp --sleep=1 --max-time=3600` and `queue:work redis --queue=whatsapp --sleep=3 --max-time=3600`. The comment block explains why. Jobs set their own `$tries`, which override the CLI `--tries`. |

### d. Quality, account and alerts

| File | Change |
|---|---|
| app/Domains/Automation/Support/MetaWebhookPayload.php | **edit**: return the `account` list (3.8). Add a WABA id parameter. The `messages` handling is unchanged. |
| app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php | **edit**: pass the WABA id. Dispatch when any of the three lists is non-empty. |
| app/Domains/Automation/Jobs/ProcessMetaWhatsAppWebhookJob.php | **edit**: an `array $account = []` constructor argument added last, so jobs already queued in the old shape still deserialise. Handle it after statuses and inbound. |
| app/Domains/Automation/Actions/HandleWhatsAppAccountEventAction.php | **new**: 3.8. |
| app/Domains/Automation/Interface/Clients/IMetaWhatsAppClient.php, Clients/MetaGraphWhatsAppClient.php | **edit**: `phoneNumberQuality(): ?string`, a GET on `{phone_number_id}?fields=quality_rating`. |
| app/Console/Commands/WhatsAppCheckQualityCommand.php | **new**: `whatsapp:check-quality`. |
| routes/console.php | **edit**: `Schedule::command('whatsapp:check-quality')->hourly()->withoutOverlapping()`. |
| database/migrations/2026_11_02_000002_add_whatsapp_account_state_to_admin_settings_table.php | **new**: `whatsapp_messaging_limit` (int, nullable), `whatsapp_quality_rating` (string(10), nullable), `whatsapp_account_checked_at` (timestamp, nullable). |
| app/Domains/Settings/Models/AdminSetting.php, Services/AdminSettingService.php | **edit**: casts plus `whatsAppMessagingLimit()` and `recordWhatsAppAccountState(...)`. |
| app/Domains/Notifications/Enums/System/SystemNotificationType.php | **edit**: `WHATSAPP_RECIPIENTS_80`, `WHATSAPP_RECIPIENTS_95`, `WHATSAPP_QUALITY_DROPPED`, `WHATSAPP_LIMIT_CHANGED`, `WHATSAPP_ACCOUNT_UPDATE`, each with a label. |
| app/Domains/Notifications/Messages/System/SystemMessageBuilder.php | **edit**: route all five to `['admin']`, with titles and messages. No phone numbers or hashes in the text. |
| app/Domains/Notifications/Events/System/WhatsApp*.php | **new**: five NotifiableEvent classes, shaped like BackupFailed. |

## 6. Tests

Pest runs with array cache and the sync queue (phpunit.xml). Deferral tests therefore use `Queue::fake()` and assert the re-dispatch, its queue and its delay. RateLimiter works on array cache. Per the test-scope preference, Phase 2 runs these files and the existing WhatsApp ones at the end, not the full suite.

| File | Covers |
|---|---|
| tests/Unit/Domains/Automation/WhatsAppSendBudgetTest.php | **new**. Windows: the 21st Standard send in a second is deferred with `window_second`, retryAfter ≥ 1; likewise for minute and hour (small config values in the test). Reserve: with the Standard share used up, an OTP still passes. Per recipient: a second Standard send to the same number within 10s is deferred with `recipient_gap`, a send to another number passes; the 11th send to one number in 24h is deferred with `recipient_daily`; OTPs skip both. Cooldown: after `coolDown(30)` Standard sends are deferred and OTPs pass. |
| tests/Feature/Domains/Automation/WhatsAppRecipientWindowTest.php | **new**. Distinct count over 24h ignores rows older than 24h and auto-reply rows. At 80% exactly one admin alert, none twice in a day. At 95% a new number is deferred, a number already in the window passes, and an OTP to a new number passes and is counted. The limit is the lower of config and `admin_settings.whatsapp_messaging_limit`. |
| tests/Feature/Domains/Automation/GuardedMessageChannelTest.php | **new**. A denied send never reaches the inner channel and writes no outbound row. An accepted send stores recipient_hash and never the number in clear. 130429 from a faked IMetaWhatsAppClient triggers cooldown and a `meta_throughput` deferral. 131056 gives `meta_pair_rate`. 131026 is rethrown as a permanent MessageDeliveryException. Twilio-bound sends still pass through the caps. |
| tests/Unit/Domains/Automation/WhatsAppBackoffTest.php | **new**. The exponential sequence, the caps (300 and 600), jitter within bounds. |
| tests/Feature/Domains/Appointments/AppointmentReminderTest.php | **edit**. A deferral re-dispatches on `whatsapp` with the same jobId and `deferrals + 1`, the claim is restored, and `attempts()` is not consumed. A permanent 131026 fails at once (recordFinalFailure, one Graph call, not three). 130429 six times ends in final failure. A deferred reminder after `starts_at` is skipped with the audit. **The opt-out still skips a deferred reminder.** **The kill switch still skips a deferred reminder.** |
| tests/Feature/Auth/PasswordResetOtpQueueTest.php (or the existing OTP test file) | **new or edit**. The OTP is dispatched on `whatsapp-otp`. A full Standard budget and the 95% pause do not delay it. It is dropped once `otp_expires_at` has passed. **It still sends with the kill switch off.** |
| tests/Feature/Domains/PatientPortal/ActivationMessageTest (existing file) | **edit**. Normal case: sent synchronously, `patient.portal_activation_sent`. Budget full: SendQueuedWhatsAppJob dispatched, `*_queued` audit, the caller still reports success. The queued job does not send once the kill switch is off. The same cases for login ready and the therapist resend. |
| tests/Feature/Domains/Subscriptions (existing file) | **edit**. A deferral does not mark the delivery failed or sent; the re-dispatch goes on `whatsapp`. |
| tests/Feature/Domains/Automation/MetaWhatsAppWebhookTest.php | **edit**. A `phone_number_quality_update` with the WABA id stores the limit, raises WHATSAPP_LIMIT_CHANGED once, and dispatches the quality poll. The same limit twice raises nothing. A foreign WABA id is ignored. `account_update` raises WHATSAPP_ACCOUNT_UPDATE. Existing `messages` cases stay green. A job serialised without `account` still runs. |
| tests/Feature/Console/WhatsAppCheckQualityCommandTest.php | **new**. GREEN to YELLOW alerts, YELLOW to RED alerts, RED to GREEN does not, no Graph call under twilio. |
| tests/Feature/Domains/Automation/OutboundMessageLoggingTest.php | **edit**. A 130429 writes no failed row. A final throttle give-up writes exactly one. |
| tests/Feature/Console (test-template command test) | **edit**. The command prints a deferral and exits 1 without queueing. |
| tests/Unit/Domains/Automation/MetaWebhookPayloadTest (or existing coverage) | **edit**. The account list, the WABA filter, unknown keys dropped. |

## 7. Rollout

1. Deploy with WHATSAPP_PROVIDER unchanged. The gate and the caps apply to Twilio sends too, so this is the first real check.
2. The new workers start from docker/queue-workers.sh with the image; no server edit is needed. Delayed reminders already on `default` still run there and still pass through the gate.
3. Subscribe `phone_number_quality_update` and `account_update` in the Meta app dashboard (you).
4. Staging check: send a burst with the test command on a test number and watch it defer at the per-recipient gap. Run `whatsapp:check-quality` once by hand and confirm it stores a rating.

## 8. Open questions

- **The 2K tier.** Messaging limits moved from each phone number to the business portfolio on 2025-10-07. A third-party changelog says the 2K and 10K tiers were removed in Q1 2026. Read the current limit in WhatsApp Manager and set `WHATSAPP_DAILY_RECIPIENT_LIMIT` to it. The gate takes the lower figure if Meta reports a lower one.
- **Webhook field names.** Meta's `phone_number_quality_update` page notes that `current_limit` and `old_limit` are deprecated in favour of `max_daily_conversations_per_business`. The parser reads both. Re-check the payload against Meta's page when building it. Neither name has been seen from our own webhook yet.
- **131048 and 80007:** whether they should be backed off like 130429 (3.6).

Sources: [Meta phone_number_quality_update reference](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/phone_number_quality_update), [Meta: upcoming messaging limits changes](https://developers.facebook.com/documentation/business-messaging/whatsapp/upcoming-messaging-limits-changes/), [Webex Connect changelog on the 2K and 10K tier removal](https://help.webexconnect.io/changelog/whatsapp-supports-business-portfolio-pacing-relaxing-messaging-limit-tiers-and-text-truncation-on-marketing-messages).
