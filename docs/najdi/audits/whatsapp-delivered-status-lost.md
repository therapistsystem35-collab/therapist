# WhatsApp "delivered"/"read" never recorded: Phase 1 audit

Status: read-only audit. No application code, migration or DB write was changed. One test file was added (section 7).
Prod is not reachable from here, so every production claim below is a hypothesis with a query or check that confirms it.

## Verdict

**No code path in the handler drops a `delivered` that follows a `sent`.** The Pest test in section 7 posts a real-shaped `sent` then `delivered` then `read` for one wamid, with `contacts`, `user_id`, `recipient_user_id` and no `recipient_id`, and all three land.

The premise "sent is recorded from the webhook, so the route works" is **not established by the code**. A row shows "Sent" from the moment Meta accepts the send, with no webhook involved:

- Reminders: `ReminderMessageStatusResolver::resolve` (`app/Domains/Appointments/Support/ReminderMessageStatusResolver.php:22-35`) treats `accepted_at` as accepted-by-Meta and falls through to `ReminderMessageStatus::Sent` when nothing else is set. `accepted_at` is written by `RecordReminderMessageAcceptedAction` at send time.
- `outbound_messages`: `recordAccepted` (`app/Domains/Automation/Repositories/OutboundMessageRepository.php:28-39`) sets `sent_at`, `queued_at` and `last_status_at` to `now()` on accept. `MetaWhatsAppChannel.php:142-151` passes `'accepted'`, which normalizes to `queued`; the row's `status` is `queued` until a webhook moves it, but `sent_at` is already populated. A page that reads `sent_at` shows "Sent" with no webhook at all.

So the most likely explanation is that **no status webhook is being applied at all**, not that only `delivered` is lost. Section 8 gives the queries that tell the two cases apart.

## 1. Path from route to write

| Step | Where | Note |
|---|---|---|
| Route | `routes/web.php:193-202` | `throttle:meta-webhook`, prefix `webhooks/meta/whatsapp`, POST `receive` with `VerifyMetaWebhookSignature`. In `web.php`, so the full `web` group applies. |
| CSRF | `bootstrap/app.php:40-44` | Exempted. |
| Maintenance | `config/maintenance.php:42` | `webhooks.*` stays open. |
| Throttle | `app/Providers/AppServiceProvider.php:370-377` | `Limit::perMinute(600)->by($request->ip())`. Runs before the signature check. A 429 is not logged by the app. |
| Signature | `app/Http/Middleware/VerifyMetaWebhookSignature.php:19-31` | 401 when `META_APP_SECRET` is blank, header lacks `sha256=`, or HMAC of the raw body mismatches. 401 is not logged. |
| Controller | `app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php:34-48` | Decodes, runs `MetaWebhookPayload::extract`, dispatches `ProcessMetaWhatsAppWebhookJob` only if something was extracted, returns `200`. |
| Parser | `app/Domains/Automation/Support/MetaWebhookPayload.php:27-108` | See section 3. |
| Job | `app/Domains/Automation/Jobs/ProcessMetaWhatsAppWebhookJob.php` | `ShouldQueue`, `ShouldBeEncrypted`, 3 tries, backoff 10s/60s, default queue. `docker/queue-workers.sh:30` runs `queue:work redis --queue=default`. |
| Action | `app/Domains/Automation/Actions/ProcessWhatsAppStatusAction.php:31` | Calls `OutboundMessageRepository::applyStatus`, dispatches `WhatsAppStatusReceived`. |
| `outbound_messages` write | `OutboundMessageRepository.php:85-156` | Row looked up by `provider_sid` (the wamid), `lockForUpdate`, rank check. |
| Reminder timeline write | `ApplyReminderMessageStatusListener` (sync, `AppServiceProvider.php:351`) to `ApplyReminderMessageStatusAction` to `AppointmentReminderMessageRepository::appendEvent` | Writes `appointment_reminder_message_events`. |

`outbound_messages` has no event table. Its admin timeline is derived from `sent_at`, `delivered_at`, `read_at`, `failed_at` (`WhatsAppMessageAdminService.php`).

## 2. Findings per checklist item

### 2.1 Dedupe / idempotency: not the cause

- Outbound key is the wamid alone (`provider_sid`), but it is not a dedupe. It is a row lookup followed by a rank check, so a `delivered` is never treated as a duplicate of `sent`.
- Reminder events: `dedupe_key = sha256(wamid|type|timestamp|errorCode)` (`ApplyReminderMessageStatusAction.php:40`). The status type is in the key. `sent` and `delivered` cannot collide.
- Orphans: `whatsapp_orphan_events.dedupe_key = sha256(wamid|status|timestamp|errorCode)` (`ProcessWhatsAppStatusAction.php:86`). Also includes status.
- Worth confirming in prod: the unique index on `outbound_messages.provider_sid`. `2026_10_12_000006_create_outbound_messages_table.php:19` creates it; `2026_11_01_000001_...:24` re-declares the column with `->change()` without `->unique()`. If that dropped the index, `lockForUpdate()->first()` could pick an arbitrary duplicate. Check `\d outbound_messages`.

### 2.2 Queue jobs: not the cause

No `ShouldBeUnique`, `uniqueId`, `WithoutOverlapping`, `RateLimited` or `Cache::lock` anywhere on this path, and nothing keyed by wamid. No `failed()` method on the job. Failures surface only through `Queue::failing` (`AppServiceProvider.php:426-434`, written to `system_errors`).

### 2.3 Payload parsing: not the cause, one silent drop worth logging

- Loops every `entry[]`, every `changes[]`, every `statuses[]` (`MetaWebhookPayload.php:37,40,62`). No `[0]` indexing, except `errors[0]` (line 69), which only matters for `failed`.
- Never reads `contacts`, `user_id`, `recipient_user_id`, `username` or `recipient_id`. `recipient_id` is stripped from the stored raw object (line 160). The BSUID rollout does not affect status parsing, and the test confirms it.
- Rows are matched by wamid only, never by phone number, so a missing `recipient_id` cannot break matching.
- **Silent drops** (no log): wrong `object` (line 33); `metadata.phone_number_id` not equal to `META_WA_PHONE_NUMBER_ID` (lines 57-58, which drops sent, delivered, read and inbound alike); a status with empty `id` or non-string `status` (lines 65-67); malformed JSON.

### 2.4 Status ordering: not the cause, two edge cases

- Ranks: queued 1, sent 2, delivered 3, read 4, failed 5 (`OutboundMessageRepository.php:244-254`). `movesForward` requires a strictly higher rank. Delivered after sent moves. Same-timestamp is irrelevant because timestamps are never compared (test in section 7 covers equal timestamps).
- Edge 1: `delivered` arriving before `sent` is kept; the late `sent` is ignored. Harmless.
- Edge 2: `read` arriving before `delivered` sets `delivered_at` to the read time, and the late `delivered` is dropped (already noted in `whatsapp-reminders-admin-page-recon.md`). Wrong timestamp, but it does not explain "never delivered".
- A `failed` row is terminal; nothing moves it. Expected.
- Reminder side is order independent: `ReminderMessageStatusResolver` derives status from timestamps.

### 2.5 Error handling: partially swallowed

- Outbound path: no try/catch. Exceptions retry 3 times, then land in `failed_jobs` and `system_errors`. Check both in prod.
- Reminder path: `ReminderMessageLogGuard::attempt` (`app/Domains/Appointments/Support/ReminderMessageLogGuard.php:25-43`) catches everything, reports `whatsapp.reminder_log_failed` to `SystemErrorReporter`, returns `null`.
- **Silent no-op:** `AppointmentReminderMessageRepository::withLocked` (lines 101-112) returns `null` when no reminder row has that wamid, with no log and no orphan record. Outbound has the orphan mechanism, reminders do not. A status arriving before the reminder row has its wamid is lost for the reminder timeline. This race would lose early events (`sent`) more than `delivered`, so it does not match the symptom, but it is a real gap.

### 2.6 HTTP response and logging

- 200 is returned **after dispatch, before processing**. Processing is queued.
- Not logged anywhere: 401 signature failures, 429 throttles, malformed JSON, wrong `object`, phone_number_id mismatch, skipped statuses.
- The raw request body is never logged. Per-status raw objects are kept (without `recipient_id`) in `appointment_reminder_message_events.raw` and `whatsapp_orphan_events.raw`, cleared after 30 days (`config/whatsapp_reminder_log.php:19`).
- `storage/logs` in this dev sandbox has no webhook entries. That says nothing about prod.

### 2.7 A silent drop that fits "sent works, delivered does not"

The per-IP throttle at 600/min. `trustProxies(at: '*')` (`bootstrap/app.php:25-31`) means `$request->ip()` is whatever the proxy chain reports. If prod sees Meta behind one load-balancer IP, every webhook POST shares one bucket, and each message generates up to three POSTs (sent, delivered, read). Bursts such as a morning reminder batch would 429 the later events. Nothing logs it. This is the leading code-level hypothesis if section 8 shows `sent` rows are being applied but `delivered` is not.

## 3. Ranked hypotheses

1. **No status webhook is applied at all.** "Sent" is the accept-time state. Causes: `META_APP_SECRET` mismatch (401), `META_WA_PHONE_NUMBER_ID` not equal to the sending number's id, Meta subscription or callback URL, `messages` field not subscribed.
2. **Throttle 429 on later events** (section 2.7).
3. **Meta is not sending delivered or read.** `read` is only sent when the recipient has read receipts on, so "never read" can be normal. "Never delivered" should not be.
4. **Handler logic.** Ruled out by the test, other than the reminder `withLocked` gap (2.5) and the `provider_sid` index check (2.1).

## 4. What to check in production (read-only, for the user to run)

```sql
-- Does the pipeline apply any status? queued with last_status_at = queued_at means no webhook ever applied.
SELECT status, count(*), max(last_status_at), max(delivered_at) FROM outbound_messages WHERE provider = 'meta' GROUP BY status;

-- Reminder timeline: events only come from webhooks, accept-time rows do not create them.
SELECT type, count(*), max(received_at) FROM appointment_reminder_message_events GROUP BY type;

-- Failures
SELECT count(*), max(failed_at) FROM failed_jobs WHERE payload LIKE '%ProcessMetaWhatsAppWebhookJob%';
SELECT * FROM system_errors WHERE kind IN ('Queue job failed', 'whatsapp.reminder_log_failed') ORDER BY id DESC LIMIT 50;

-- Statuses that reached us but had no row
SELECT status, count(*), max(created_at) FROM whatsapp_orphan_events GROUP BY status;

-- Unique index still there?
\d outbound_messages
```

Also: LB/nginx access log for `POST /webhooks/meta/whatsapp` by status code (429 and 401 are invisible to the app); Meta App Dashboard > WhatsApp > Configuration (callback URL, `messages` subscribed, delivery attempts and failures).

Reading the results: events table has `sent` events but no `delivered` means throttle or Meta. No events at all means signature, phone_number_id or subscription.

## 5. Not verified

- Production data, env values (`META_APP_SECRET`, `META_WA_PHONE_NUMBER_ID`), proxy topology and Meta dashboard state.
- Whether the admin page's "Sent" figure comes from `sent_at` or `status`. Check the Sent filter in `OutboundMessageReadRepository.php` (around lines 202-212) and `WhatsAppMessageAdminService.php`.
- The real Meta BSUID payload shape. The test uses the field names given in the task; confirm against a captured prod payload once raw logging exists.

## 6. Phase 2 proposal (not started)

1. **Raw webhook log first.** In the controller, before any filtering, store one row per POST: received_at, HTTP outcome (accepted, bad_signature, bad_object, phone_mismatch, no_events), every wamid and status found, and the raw body with the recipient number redacted. Keep 30 days (reuse the `whatsapp_reminder_log.php` retention). Log 401 and 429 too by moving a lightweight log line into the signature middleware and a limiter response callback. This alone answers hypotheses 1 and 2 within a day.
2. **Order-safe status events keyed by wamid + status.** New table `whatsapp_status_events` with unique `(wamid, status)`, `occurred_at`, `received_at`. Each status upserts its own event; the row's current status and `sent_at`/`delivered_at`/`read_at` are derived from the events (same approach as `ReminderMessageStatusResolver`), so arrival order cannot mislabel timestamps. This also fixes edge 2 (read before delivered) and gives `outbound_messages` a real timeline.
3. **Full payload iteration, with a record of what was skipped.** Parsing already iterates everything; add an explicit "skipped" counter with reason to the raw log instead of silent `continue`. Tolerate absent `recipient_id` and carry `user_id` / `recipient_user_id` through to the raw object.
4. **Reminder orphan replay.** When `withLocked` finds no reminder row, store an orphan event (as outbound does) and replay it when `accepted` is recorded.
5. **Throttle.** Key the limiter on something that does not collapse to the LB IP (or raise the ceiling), and log 429s. Decide after step 1 shows whether it is happening.
6. **"Not delivered after N hours" state.** Add `whatsapp.delivery_overdue_hours` (default 6, env `WHATSAPP_DELIVERY_OVERDUE_HOURS`) to `config/whatsapp.php`. A message is overdue when accepted/sent, `delivered_at` and `failed_at` are null, and `sent_at` is older than N hours. Show it as a distinct badge and a filter on the Admin WhatsApp Messages page (`app/Filament/Admin/Pages/WhatsAppMessages.php`, where reminders appear), add it to the counts in `WhatsAppMessageAdminService.php:98-110`, and exclude it from "Sent" so it cannot hide behind a green state. Computed at query time, no new column.
7. **Fix the "Sent" label** so the page distinguishes "accepted by Meta" from "Meta confirmed sent" (webhook applied).

Suggested Phase 2 order: 1 and 7 (visibility), then read the production evidence, then 2 to 6 as the evidence dictates. Steps 2 and 5 may turn out unnecessary.

## 7. Test

`tests/Feature/Domains/Automation/MetaWhatsAppDeliveredAfterSentTest.php`

- Creates an accepted row, posts a signed `sent` payload, then `delivered`, then `read`, for the same wamid. Payloads include `contacts[].user_id`, `contacts[].profile.username`, `statuses[].user_id`, `statuses[].recipient_user_id`, and no `recipient_id`.
- Second case: `delivered` with the same timestamp as `sent`.
- Helpers are prefixed `bsuid` so they do not clash with the file-scope helpers in `MetaWhatsAppWebhookTest.php`.

Result (`docker exec myproject-app-1 php artisan test tests/Feature/Domains/Automation/MetaWhatsAppDeliveredAfterSentTest.php`): **2 passed, 10 assertions. Delivered lands.** Run on the dev DB-backed test database; the queue is synchronous in tests, so this exercises route, middleware, parser, job, action and repository together. It does not exercise the throttle, a real proxy, or Meta.
