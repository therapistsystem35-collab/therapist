# Subscription Expiry WhatsApp — Phase 1 Recon

Date: 2026-07-22  
Scope: read-only recon for the proposed therapist WhatsApp alert in the true `< 24 hours` pre-expiry window. No implementation or test changes were made in this phase.

## Executive recommendation

Use a **new independent hourly command** that selects only current subscription expiries satisfying both:

```text
subscription_ends_at > now()
subscription_ends_at < now() + 24 hours
```

The comparisons must be strict, especially the upper bound, because the requirement is **less than** 24 hours. The job should re-check the same conditions immediately before delivery. Keeping a tomorrow-calendar-date guard is also recommended so the template's “expires tomorrow” wording remains true; a normally running hourly scheduler will enter the strict window on the preceding calendar day, while this guard prevents a delayed/recovered scheduler from sending that wording on the expiry date.

This hourly mechanism should be separate from `theralink:check-subscription-expiry`. The existing command and its daily 08:00 schedule should remain unchanged for the 7-day, 1-day, and expired in-app notifications.

A delayed job at `subscription_ends_at - 24 hours` is not recommended here. Unlike an appointment start, `subscription_ends_at` is changed through numerous independent flows: therapist creation, admin plan assignment, self-subscription, manual validity days, the automatic grace process, and cancellation grace. A delayed-job design would have to arm/invalidate/reconcile a correlation token in every write path, including future ones. The hourly database check naturally observes the current timestamp and is substantially less coupled. With a healthy scheduler it will send on the first hourly run inside the window (normally between 23 and 24 hours remaining); the strict execution-time predicate guarantees it never intentionally sends at 24 hours or more.

## 1. Existing expiry mechanism

### Schedule and selection

- `routes/console.php` schedules `theralink:check-subscription-expiry` once daily at `08:00`.
- The application timezone is explicitly `Asia/Beirut` in `config/app.php`.
- `CheckSubscriptionExpiryCommand` loads every unblocked therapist profile having a non-null `subscription_ends_at`, then delegates classification to `SubscriptionExpiryNotificationWindow::resolveNotificationType()`.
- `AdminSetting.expiry_reminders = false` suppresses the entire existing command. The independent WhatsApp check should respect this same setting because the WhatsApp is another expiry reminder, but it must not call or alter the in-app command.

### Exact window math

`SubscriptionExpiryNotificationWindow` currently resolves as follows:

1. `isToday()` **or** `isPast()` => `subscription_expired`.
2. Otherwise, it compares `now()->startOfDay()` with `endsAt->startOfDay()` using `diffInDays()`.
3. Calendar-day difference `<= 1` => `subscription_expiry_1d`.
4. Calendar-day difference `<= 7` => `subscription_expiry_7d`.

Consequently, the 1-day window is exactly “expiry is on tomorrow's local calendar date,” not “less than 24 elapsed hours remain.” It also classifies an expiry later today as expired even though the actual timestamp is still in the future. This behavior is existing in-app behavior and is out of scope for change.

At the fixed 08:00 run, a tomorrow-date expiry can have:

- about **16 hours remaining** if it expires at tomorrow 00:00; or
- up to just under **40 hours remaining** if it expires at tomorrow 23:59:59.

Daylight-saving transitions can shift elapsed-hour extremes by approximately one hour, but do not repair the guarantee. Therefore the daily command cannot be used as the WhatsApp trigger.

### Is the timestamp meaningful in practice?

Yes. The database column is PostgreSQL `timestamp`, and `TherapistProfile` casts it as Laravel `datetime`. Normal subscription creation/assignment uses `now()->addDays(...)` through `SubscriptionDurationCalculator`; it does not call `startOfDay()` or `endOfDay()`. Manual extensions preserve the current expiry's time, and cancellation/grace flows begin from `now()` and preserve that time.

A read-only aggregate against the current Docker database found 9 non-null values, none at midnight; their time components ranged from `16:53:36` to `16:53:42`. This is local/demo data rather than proof of every production row, but it confirms that the application stores meaningful times in practice. For those representative times, the preceding-day 08:00 check would fire about 32 hours 53 minutes before actual expiry.

### Notification persistence and current dedupe

The command still does **not** use `INotificationService`/`NotificationService`. It creates `Notification` models directly in `createIfNotDuplicate()`.

Current dedupe is daily only:

- therapist: same `to_user_id` + notification `type` + `created_at >= today()`;
- admin: the same fields plus exact `message`, allowing one admin notification per therapist/message.

That means the same in-app window can notify again on a later day. In particular, the 7-day window can repeat daily and an expired notification can repeat daily. This daily inbox dedupe must **not** gate WhatsApp. The WhatsApp requires its own once-per-expiry-event idempotency because coupling it to today's in-app row is timing-dependent and repeated checks would otherwise be spammy.

## 2. Timing mechanism details

### Recommended hourly flow

Add a separate scheduled command, hourly, with overlap protection and single-server protection where the deployment supports it. Its candidate query should require:

```text
subscription_ends_at > current instant
subscription_ends_at < current instant + 24 hours
subscription calendar date = tomorrow in Asia/Beirut
linked therapist user is not blocked
```

The first two predicates are the authoritative safety boundary. The date predicate preserves the Twilio template's literal “tomorrow” claim and intentionally declines to send a stale alert after the calendar has crossed into the expiry date. The queued handler must reload the profile and repeat the predicates against the profile's **current** `subscription_ends_at`; this prevents a queued message from being sent after renewal, cancellation, grace, or another timestamp change.

The hourly cadence provides up to roughly one hour of threshold-entry latency but never requires sending early. No polling schedule can guarantee delivery during scheduler/provider outages; the code-level guarantee is that every attempted send passes the strict `< 24h` and future-expiry checks at execution.

### Why not attach WhatsApp to the current daily 1-day branch?

At 08:00 it can be roughly 16–40 hours before expiry, and the current code discards time-of-day for classification. Adding a precise conditional inside that daily branch would avoid early sends but would entirely miss subscriptions whose strict 24-hour interval begins after 08:00 and ends before the next 08:00. A separate hourly trigger is therefore necessary.

### Why not delayed dispatch?

The appointment reminder implementation is safe because it has explicit arm/invalidate/reconcile behavior and a persisted `reminder_job_id` correlation token. Subscription expiry currently has no equivalent lifecycle. Implementing it correctly would touch every expiry mutation path and require stale delayed jobs to self-cancel. That is disproportionate for one alert and easier to regress when a new subscription mutation path is introduced.

## 3. WhatsApp infrastructure to reuse

### Channel and payload

- `IMessageChannel::send(MessageData)` is the existing outbound abstraction.
- `WhatsAppChannel` prefixes `whatsapp:` when needed and sends Twilio `contentSid` plus JSON-encoded `contentVariables`.
- Therapist activation uses the same pattern through `SendTherapistActivationMessageAction`.
- The new payload should use the therapist's trimmed display name with the same `Therapist` fallback used by the expiry command:

```php
variables: ['1' => $therapistName]
```

- Use `users.phone` directly. `TherapistProfile::getPhoneAttribute()` itself simply proxies to `user->phone`; therapists have no guardian relationship and no patient/guardian fallback is applicable. A missing/blank phone should be a non-fatal skipped/failed delivery outcome, not a fallback lookup.

### Exact environment/config convention

The user-provided examples do not match the current tree's exact historical names. The current environment variables are purpose-based:

- `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID`
- `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID`
- `TWILIO_WHATSAPP_OTP_TEMPLATE_SID`
- `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` (present in config; not currently listed in `.env.example`)
- `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`

The matching new name should be exactly:

```dotenv
TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID=HX3714384b3731ffa26888e4694293d62a
```

The matching `config/services.php` key should be:

```php
'whatsapp_subscription_expiry_template' => env(
    'TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID',
    '',
),
```

and call sites should read `config('services.twilio.whatsapp_subscription_expiry_template')`.

Per the task, Phase 2 should add the supplied value to `.env` and `.env.example`. No unrelated environment values should be exposed or changed.

## 4. Queueing and failure isolation

The actual send should be a queued `ShouldQueue` job/listener, consistent with the current `SendTherapistActivationMessageListener`, which implements `ShouldQueue`, uses one try, and has a 60-second timeout.

Current failure conventions are layered:

- `WhatsAppChannel` converts Twilio and content-variable JSON errors to `MessageDeliveryException`, and makes its LogBull write best-effort.
- The current therapist activation listener catches broad `Throwable`, writes `therapist.activation_message_failed` to LogBull in a nested best-effort catch, and returns so the failure does not escape the listener.

The subscription-expiry job should use the latter broad-catch boundary, not catch only `MessageDeliveryException`. That ensures a channel/client runtime error, configuration error, model race, or logging/audit error cannot affect the daily in-app command, subscription status, or other therapists. Each therapist should have an independent queued job. Failure logging itself must be inside a nested `try/catch (Throwable)` so logging cannot mask the delivery failure.

The independent scheduler should only identify/dedupe/dispatch candidates. It should not perform network delivery inline and should continue dispatching other candidates if one dispatch operation fails.

## 5. Durable duplicate prevention

Do not use the in-app notification row or a cache lock as the durable marker. Recommend a small delivery-ledger table keyed by the immutable event identity:

```text
(therapist_profile_id, captured_subscription_ends_at)
```

with a database unique constraint on that pair and fields sufficient to record `queued`, `sent`, `failed`/`skipped`, timestamps, and (if useful) an attempt count or redacted failure class. The scheduler should atomically insert/claim this row before dispatch. Concurrent or repeated hourly checks will then lose the unique-key race and will not enqueue another send for the same expiry event. If renewal or a manual extension changes `subscription_ends_at`, the new timestamp is a new legitimate expiry event.

The queued job should carry the ledger identifier and captured expiry, reload the current profile, and decline delivery if the timestamp no longer matches or the strict window is no longer valid. It should terminally update that same row. This is stronger than a successful-send audit lookup because it prevents duplicate jobs while the first job is merely queued/in flight, is safe across processes/restarts, and preserves failure history.

This design provides an at-most-once provider call per captured expiry event. Absolute exactly-once external delivery is not mathematically possible across an ambiguous network timeout unless Twilio offers and the integration uses a provider idempotency key; avoiding automatic retries after an ambiguous provider failure is the conservative anti-duplicate behavior. A new expiry timestamp legitimately creates a new event.

## 6. Audit convention

Use `IAuditLogService`/`AuditLogService`; do not create `AuditLog` inline. On a confirmed successful provider call, record:

```text
therapist.subscription_expiry_whatsapp_sent
```

This matches `therapist.activation_message_sent`. The target should be the therapist user or profile consistently with the chosen domain service, with non-sensitive metadata such as captured expiry timestamp, template name, channel, and only the last four phone digits. Do not store the full phone number or message body in audit metadata.

The sent marker should be persisted independently of the audit write so an audit subsystem failure cannot cause a successfully delivered WhatsApp to be attempted again. Audit failure should be logged best-effort and must not escape the queued job.

## Phase 2 implementation outline (pending approval)

1. Add the exact environment and service config keys above.
2. Add the delivery-ledger migration/model with its database unique constraint.
3. Add an hourly, overlap-protected candidate command that leaves the daily in-app command unchanged.
4. Atomically claim one ledger event per profile/expiry and dispatch an independent queued job.
5. Revalidate current expiry and the strict future/`<24h`/tomorrow predicates in the job; resolve `users.phone`; send template variable `{"1": "<therapist name>"}`.
6. Catch `Throwable`, log without rethrowing, terminally record outcome, and audit successful sends through `AuditLogService`.
7. Add only the focused tests requested and run only their test path/filter inside Docker.

## Stop gate

Phase 1 is complete. Await explicit approval before implementing Phase 2.
