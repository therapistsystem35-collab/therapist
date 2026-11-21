# WhatsApp Reminders admin page: recon

# Phase 1b (dev branch)

Date: 2026-11-04. Branch `dev` @ `96d9fbd22` (= `origin/dev` after `git fetch`, 0 ahead / 0 behind). Read only: no code, config, migration or data changed, no branch switch, no commit. DB checks were `SELECT`s on the local dev DB (`therapist`).

**This section supersedes the branch-specific parts of the original recon below** (its sections 0-4, 9, 11, 12 and 13 were written against `work/from-play`, which is not our codebase).

These parts of the original are still valid, because they're Meta-side facts:
- section 5: out-of-order handling proposal;
- section 6: read receipts rule;
- section 7: template copy and buttons, from the Graph API;
- section 8: rendering idea;
- the error catalogue in section 11;
- the data model idea in section 10 (one message table + an append-only events table).

## 1b.0 Corrections to the original recon

| Original said | On dev |
|---|---|
| Admin is a React SPA, Filament gone | Admin is **Filament 4**: `app/Providers/Filament/AdminPanelProvider.php`, custom pages in `app/Filament/Admin/Pages`. |
| Meta writes to `whatsapp_messages` | Meta writes to **`outbound_messages`**. The table `whatsapp_messages` exists in the local DB only because the play migration ran there once. Dev has no migration, model or code for it. |
| `main` (prod) has no Meta code | **Wrong.** I'd read a stale local `main` ref (2026-10-18). `origin/main` is `98faac40d`, "Merge pull request #8 from therapistsystem35-collab/dev", 2026-11-01 11:10 +02:00. Its tree is **identical** to `dev` `96d9fbd22` (`git diff 96d9fbd22 origin/main` is empty). It contains `MetaWhatsAppChannel`, the Meta webhook and `GuardedMessageChannel`. See 1b.7. |
| The contact page fetches JSON, so a click counts twice | On dev the link pages are plain Blade. Opening a link is one request. |
| The booking confirmation shares the link codes | On dev only the reminder builder issues codes (`AppointmentWhatsAppMessageBuilder.php:143-145`), plus `whatsapp:test-template`. There's no booking flow on dev. A click on an appointment's code therefore came from a reminder. |

## 1b.1 Send path, and where the wamid becomes known

```
SendAppointmentReminderJob::handle                       Jobs/SendAppointmentReminderJob.php:53
 └ AppointmentReminderService::send(id, jobId, attempt, deferred)   Services/AppointmentReminderService.php:310
    ├ skip checks: status, opt-out, deferred-past-start (:334-347), no contact (:351), kill switch (:366)
    ├ build message (builder sanitizes once, AppointmentWhatsAppMessageBuilder.php:136-141)
    ├ claimForSend (:385)
    ├ IMessageChannel::send(MessageData{to, therapistId, template, context=appointment}) (:390-398)
    │   = GuardedMessageChannel (bound in AutomationServiceProvider.php:40-49)
    │      ├ budget->acquire (:41) ── over budget → throw WhatsAppSendDeferred (:44), nothing sent
    │      └ MetaWhatsAppChannel::send (:41-114)
    │          ├ payload(): sanitizes AGAIN with the default max length (:144) → final parameters
    │          ├ MetaGraphWhatsAppClient::sendTemplate → post() → messages.0.id (Clients/MetaGraphWhatsAppClient.php:133)  ◀ wamid known here
    │          ├ Graph error: throttle → MessageDeliveryException (:61-73) → Guarded turns it into WhatsAppSendDeferred (:49-61)
    │          │              other → recordFailedSend (:75-83) + system_errors + throw (:99)
    │          └ recordAccepted(wamid, …) (:104-113), returns void
    ├ catch Throwable → restoreClaimForRetry (:400), rethrow
    └ persistSentStateOrFailAfterDelivery → finalizeSuccessfulDelivery (:548-595), audit 'reminder.sent' (masked variables)
```

**Queued / deferred sends.**
- `QueueingMessageChannel` (`Channels/QueueingMessageChannel.php:104-123`) and `SendQueuedWhatsAppJob` are **not on the reminder path**. Their only callers are `NotificationDispatcher.php:30,77`, `SendTherapistActivationMessageAction.php:61` and `SendLoginReadyMessageAction.php:68`.
- A reminder that hits the budget or a Meta throttle throws `WhatsAppSendDeferred` **before or instead of** the Graph call.
- The reminder job catches it (`SendAppointmentReminderJob.php:59-64`) and re-dispatches a **delayed copy of itself** (`Jobs/Concerns/DefersWhatsAppSends.php:61-110`; not `release()`, so no try is used up). After `whatsapp.meta_throttle_max_deferrals` it gives up, writes one failed row (`:112+`) and goes to `failFinally`.
- So the real Graph call **always runs synchronously inside a `SendAppointmentReminderJob` run**, and the wamid is known in the same call stack. Nothing is sent from another job that the reminder service can't see.
- "Queued" in the timeline therefore means:
  - armed (`reminder.armed` audit, job dispatched with a delay);
  - each deferral (`whatsapp.send_deferred` log only today);
  - then accepted or refused.

**What the reminder service can't see today.**
- `IMessageChannel::send()` returns `void` (`Interface/Channels/IMessageChannel.php:11`), so neither the wamid nor the final parameters come back.
- The final, twice-sanitized body parameters exist **only** inside `MetaWhatsAppChannel::payload()` (`:139-183`).
- `MetaWhatsAppApiException::fromGraphError` (`Exceptions/MetaWhatsAppApiException.php:123-140`) keeps `graphCode`, `graphSubcode`, `traceId`, `httpStatus` and a message built from `error.message` + `error_data.details`. The message is redacted of parameters (`MetaWhatsAppChannel.php:59`).
- `MessageData` from the reminder carries `therapistId` and `context`, but no `userId` and no correlation id.

**Capture: recommendation.** Use an **Automation event, with a correlation id on `MessageData`.** Don't change `send()`'s return type.
- A return type change touches the 3 app channels (`GuardedMessageChannel`, `MetaWhatsAppChannel`, `TwilioWhatsAppChannel`) and 12 test fakes (`tests/TestCase.php`, `AppointmentReminderTestHelpers.php`, `WhatsAppSafetyTestHelpers.php`, …).
- The event follows the rules file's "cross-domain through Events" (`.cursor/rules/theralink.mdc:42-62`, guarded by `CrossDomainImportTest`).

The steps:
1. `AppointmentReminderService::send` creates the `appointment_reminder_messages` row as `queued`, right after `claimForSend`. It holds the snapshots: recipient kind, recipient user, phone, names, file no, appointment date/time/location, template, attempt, job id. It passes the row's public id as a new optional last argument `MessageData::$correlationId` (null for every other caller, so no other call site changes).
2. `MetaWhatsAppChannel` dispatches `WhatsAppTemplateAccepted` after `recordAccepted` and `WhatsAppTemplateRefused` after `recordFailedSend`. Both are inside its existing best-effort `record()` wrapper (`:120-134`), so a listener failure can never cause a resend.
   - The events carry: correlation id, context, wamid (or Graph code, subcode, redacted message, trace id), template, language, the **final sanitized body parameters**, and the button indexes.
   - They never carry the button codes.
3. A synchronous Appointments listener fills the row: wamid, `accepted_at`, encrypted `body_parameters`, `rendered_text` (renderer from Batch A), or the send-failed fields.
4. Deferrals: `SendAppointmentReminderJob` records a `deferred` event on the row before re-dispatching. The copy reuses the same row: the job id is the same, and a new attempt row is only created when `claimForSend` succeeds again.

## 1b.2 Log table on dev: `outbound_messages`

Migrations:
- `2026_10_12_000006_create_outbound_messages_table.php`
- `2026_11_01_000001_add_meta_columns_to_outbound_messages_table.php`
- `2026_11_02_000001_add_recipient_hash_to_outbound_messages_table.php`

Full schema on dev:

| Column | Type | From |
|---|---|---|
| id | bigint pk | 10_12 |
| therapist_id | FK users, null on delete | 10_12 |
| user_id | FK users, null on delete | 10_12 |
| channel | varchar(20) default `whatsapp` | 10_12 |
| provider | varchar(20) default `twilio` | 11_01 |
| template_key | varchar(40): `reminder_clinic` / `reminder_private` (`Support/WhatsAppTemplateKey.php:28-33`) | 10_12 |
| context_type, context_id | varchar(40), bigint + index | 11_01 |
| recipient_hash | char(64), HMAC (`WhatsAppRecipientHash`), hidden on the model | 11_02 |
| provider_sid | varchar(191) unique (wamid for Meta) | 10_12, widened 11_01 |
| status | varchar(20): queued, sent, delivered, read, failed | 10_12 |
| error_code | varchar(32) | 10_12 |
| error_title | varchar(255) | 11_01 |
| queued_at, sent_at, delivered_at, failed_at | timestamp | 10_12 |
| read_at | timestamp | 11_01 |
| created_at, updated_at | | 10_12 |

Indexes: `(therapist_id, created_at)`, `(template_key, status, created_at)`, `(created_at)`, `(context_type, context_id)`, `(created_at, recipient_hash)` (11_02).

**At send time:**
- **Accepted** (`Repositories/OutboundMessageRepository.php:15-46`):
  - `status = queued` ("accepted" normalises to queued, `:171-181`);
  - `queued_at = now()` and **`sent_at = now()`** (`:34-35`): our accept time, not Meta's;
  - therapist_id, `user_id` (null for reminders), provider `meta`, template_key, context, recipient_hash, wamid.
- **Refused** (`:48-70`): `status failed`, error_code = Graph code, queued_at and failed_at = now, **no error title or message**.
- Not stored: phone, body parameters, rendered text, recipient kind, Graph message/details/subcode/trace id, attempt, job id.

**On webhook** (`applyStatus`, `:111-160`): `status`, plus `delivered_at` (also set from `read` when missing, `:142-144`), `read_at`, `failed_at`, `error_code`, `error_title`. `sent_at` is **never updated** from Meta, because it is already set at accept (`:137`).

**Other readers:** `AdminMessagingAnalyticsRepository`, `AdminAnalyticsSnapshotRepository`, `TherapistWhatsAppUsageService`. `OutboundMessagePolicy` (admin read-only) is registered at `AppServiceProvider.php:186-187`. Per decision 2 we don't extend this table: the new tables sit beside it, and the existing writes stay as they are.

**Local DB caveat:** `2026_11_02_000001` (recipient_hash) and `2026_11_02_000002` (admin settings WhatsApp account state) are **not run** locally. A Meta send here would fail its `recordAccepted` (swallowed by `record()`). Run `migrate` before Phase 2 testing.

## 1b.3 Meta webhook on dev

| Piece | Where | Does |
|---|---|---|
| Route | `routes/web.php:194-203` | GET verify, POST receive, `throttle:meta-webhook` |
| CSRF | `bootstrap/app.php:44` | `webhooks/meta/whatsapp` exempt |
| Signature | `app/Http/Middleware/VerifyMetaWebhookSignature.php:17-33` | `X-Hub-Signature-256` HMAC-SHA256 of the raw body with `META_APP_SECRET`, `hash_equals`, 401 otherwise. Correct. |
| Controller | `app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php:34-48` | parses, dispatches the job only if there's anything, 200 at once |
| Parser | `app/Domains/Automation/Support/MetaWebhookPayload.php:22-92` | statuses `:57-73`, inbound `:75-87`, account events (`phone_number_quality_update`, `account_update`, matched on the WABA id) `:39-50` |
| Job | `app/Domains/Automation/Jobs/ProcessMetaWhatsAppWebhookJob.php:61-83` | encrypted, 3 tries, backoff 10/60. Statuses, then account events, then inbound |
| Status | `app/Domains/Automation/Actions/ProcessWhatsAppStatusAction.php:21-45` | `applyStatus`. On a change to `failed` with a context → `WhatsAppMessageFailed` → `RecordFailedReminderDeliveryListener` (registered `AppServiceProvider.php:333`) → audit `reminder.delivery_failed` (code + title) |
| Inbound | `app/Domains/Automation/Actions/HandleInboundWhatsAppMessageAction.php:47-105` | auto-reply once per sender per 24 h, through the send budget; logs an `auto_reply` outbound row and the `whatsapp.inbound_autoreplied` audit |

**Kept:** wamid, status, timestamp, `errors[0].code`, `errors[0].title`; for inbound only `from`, `id`, `type`.

**Dropped:** `errors[0].message`, `errors[0].error_data.details`, `errors[0].href`, `pricing` (billable, pricing_model, category, type), `conversation`, the whole raw object, and for inbound `context.id`, `button.text`, `button.payload` and `interactive.*`.

**Button tap → auto-reply: yes.**
- `button` and `interactive` aren't in `IGNORED_TYPES` (`:37`), so a quick reply tap is handled as a person writing in. It gets the auto-reply (subject to the 24 h key and the budget) and is not stored.
- Decision 6 changes this.

**Retry side effect:** if the auto-reply is over budget, the inbound action throws `WhatsAppSendDeferred` (`:61-68`) and the **whole job** retries, so its statuses are applied again. Today that's harmless (no-op on equal rank). The new events table must dedupe on the same input (1b.4).

## 1b.4 Out-of-order logic on dev

`movesForward` (`OutboundMessageRepository.php:162-169`) ranks queued 1 < sent 2 < delivered 3 < read 4 < failed 5 (`:183-193`). `failed` is terminal.

| Case | Result on dev |
|---|---|
| `read` before `delivered` | read applied: `read_at` = t(read), and `delivered_at` = **t(read)** because it was empty (`:142-144`). The late `delivered` ranks lower and is dropped, so **its real time is lost** and `delivered_at` shows the read time. |
| `delivered` after `failed` | dropped (failed terminal) |
| `failed` after `read` / `delivered` | applied (rank 5): status becomes failed, `read_at` / `delivered_at` are kept |
| `delivered` before `sent` | the late `sent` is dropped. `sent_at` was already our accept time anyway, so Meta's sent time is never stored. |
| Duplicate status | equal rank → not forward → no-op, returns null, no second failure event (good) |
| Unknown wamid | null, nothing stored |

The original section 5 proposal fixes all of these: an append-only events table with a dedupe key, first-seen timestamps per status, and status derived from the set of timestamps. It writes to the new tables only, and `outbound_messages` keeps its current behaviour.

## 1b.5 `/map/{code}` and `/contact/{code}` on dev

- **Routes:** `routes/web.php:186-192`. Middleware is `PrivatePageHeaders` and `throttle:appointment-links` (limiter in `AppServiceProvider.php:345`, 30/min per IP from `config/appointment_links.php`), with code pattern `[A-Za-z0-9_-]{22}`.
- **Controller:** `app/Http/Controllers/PublicSite/AppointmentLinkController.php:21-43`.
  - Not found → Blade 404.
  - `redirectUrl` set → `redirect()->away()`. That's the map when the location has a map URL (`ResolveAppointmentMapLinkAction.php:21`).
  - Otherwise → the Blade page `appointment-links.show`.
  - A `?lang=` switch reloads the page and so hits the code again.
- **Resolve** (`AppointmentLinkCodeRepository::findValid`, `:31-48`): on every valid open it overwrites `appointment_link_codes.last_used_at` (`:45`). No count, no first click, no history.
- **Rows:** one per appointment + purpose (`unique(appointment_schedule_id, purpose)`), cascade-deleted with the appointment, pruned daily at 03:30 once expired (`routes/console.php:114`, 7 days after the appointment day).
- **Batch B:** `RecordAppointmentLinkClickAction`, called from the controller after a successful resolve. One row per open in `appointment_link_clicks` with appointment id, purpose, clicked_at, hashed IP and a UA class. `?lang=` reloads are folded within 30 s per appointment + purpose + IP hash. No FK cascade, so the click survives the code prune. Attribution is per appointment (decision 5).

## 1b.6 Filament Admin panel conventions (the page must follow these)

- **Panel** (`app/Providers/Filament/AdminPanelProvider.php`):
  - id `admin`, path `admin-dashboard` (`:38-40`), `->spa()` (`:111`);
  - nav groups People, Library, Content, Business, System, all collapsed (`:61-77`);
  - pages auto-discovered from `app/Filament/Admin/Pages` (`:78-79`);
  - `authMiddleware` includes `EnsureUserIsAdmin` (`:94-98`; `app/Core/Auth/Middleware/EnsureUserIsAdmin.php:18-33`).
- **Rules file** `.cursor/rules/theralink.mdc`:
  - L35 "Custom Pages only — **no** Filament Resources/Widgets".
  - L25/L31: the page is thin. Validate → DTO → Action/Service → Repo; authorize before work.
  - L70: modals are `<x-form-modal>` / `<x-confirm-modal>`, opened and closed by Alpine only, **always mounted** (no `@if` mount).
  - L101-110: filters are Livewire props → repo DTO → `resetPage()`. Period pills are live; a custom range needs **Apply**. `table-overlay` while loading.
  - L116: Tailwind utilities + page CSS in `public/css/filament/`.
  - L118: `<x-ui.empty-state>`, with different copy for true-empty vs filtered.
  - L119: no inline `style=""`, guarded by `InlineStylesGuardTest`.
  - So: **no `StatsOverviewWidget`, no `HasTable`, no Resource, no infolist, no `ViewRecord`, no slide-over.** None exists in the Admin panel apart from the two Blog Resources.
- **Reference page: System Activity**, `app/Filament/Admin/Pages/SystemActivity.php` (custom `Page`, `WithPagination`, `ValidatesCustomDateRangeApply`):
  - `PER_PAGE_OPTIONS = [100, 200, 500]` (`:22`), group System, sort 33, icon `heroicon-o-clipboard-document-list` (`:24-34`);
  - `#[Url] $perPage` (`:60-61`), `normalizePerPage()` (`:392-397`);
  - filters as public props, `applyFilters()` / `clearFilters()` / `hasActiveFilters()` (`:203-256`);
  - data from `SystemActivityAdminService::paginate` with an out-of-range page reset (`:355-390`);
  - plain-language labels through presenter / label / entity-resolver registries (`app/Core/Audit/Presentation/`).
- **Its Blade** (`resources/views/filament/admin/pages/system-activity.blade.php`):
  - a raw `<table class="system-activity-page__table">` with `data-label` cells and the row number `(currentPage-1)*perPage + index + 1` (`:276-331`, `:291`);
  - a custom pager (`:333-350`);
  - the detail modal partial `partials/system-activity-details-modal.blade.php` uses `<x-form-modal alpine-show=…>` inside `wire:ignore`, filled from a JSON rows payload (`:1-67`, `:354-356`).
- **Stat cards:** hand-written Blade cards, e.g. AiUsage `ai-usage.blade.php:118-147` (`admin-ai-usage__stat`, grid in `ai-usage.css:167-183`).
- **Authorization patterns:**
  - `$this->authorize('viewAny', Model::class)` in `mount()` (SystemErrors `:50`);
  - `authorize('view', $record)` before showing a detail (ContactSubmissions `:154-166`);
  - `canAccess()` returning `isAdmin()` (AiUsage `:67-69`);
  - policies registered with `Gate::policy` in `AppServiceProvider.php:134-225`.
  - New page: an `AppointmentReminderMessagePolicy` (viewAny / view = admin), `authorize('viewAny')` in `mount()` and `authorize('view')` in the detail action, on top of the panel middleware.
- **CSS:** one file per page under `public/css/filament/Admin/Pages/<page>.css`, `@push('styles')` with a filemtime buster (`system-activity.blade.php:17-19`). Classes are page-prefixed BEM under a root class with local CSS variables (`system-activity.css:1-26`). Raw `@media` and `@container main` queries (`system-activity.css:813`, `:833`; the container is defined in `admin-panel.css:52-57`). No `sm:` / `md:` utilities on these pages.
  - Inline `<style nonce>` blocks exist but are the minority (`analytics.blade.php:3`, `storage.blade.php:6`).
  - **Your rule "scoped style blocks" maps to the page CSS file convention.** I'll follow the file convention unless you want an inline `<style nonce>` block.
  - `AdminStyleRegistry.php:95-133` maps the page class to shared bundles (`pcd` + `modals` for list pages), covered by `AdminStyleRegistryTest`.
- **Links:**
  - Patient: `PatientDetail::getUrl(['patient' => EncryptedId::encode($patientId)], panel: 'admin')` (`app/Domains/Patients/Audit/PatientActivityEntityResolver.php:56`; Patient id, `PatientDetail.php:112-125` authorizes `view`).
  - Therapist: `TherapistDetails::getUrl(['therapist_id' => encrypt($therapistProfileId)], panel: 'admin')` (`TherapistActivityEntityResolver.php:55`).
- **Config / schedule:** page sizes are class constants (not config). Config files carry inline-commented literals without `env()` (`config/appointment_links.php:15`). Prune commands are scheduled in `routes/console.php` with a comment line, `dailyAt`, `name`, `withoutOverlapping()` and `onOneServer()` (`:132-137`).

**Detail view: what matches.** Existing pages use neither a slide-over nor a view page. They all use an **always-mounted `<x-form-modal>` opened by Alpine**, and that's what this page uses.
- One deviation is needed. System Activity serialises **every row's details** into a JSON script tag. Here that would put decrypted phone numbers, rendered text and raw payloads of up to 500 rows into the page HTML.
- So the list payload carries list fields only. Opening a row calls a Livewire method `loadDetails(string $encryptedId)` (authorize `view`) that returns the detail array to Alpine (`$wire.loadDetails(id).then(...)`). The modal stays mounted with Alpine open/close, which fits rules L70 and L80.
- Say if you want a dedicated hidden view page instead (like `patient-detail`). It's possible, but no list page does that today.

## 1b.7 Is Meta live on prod?

- `git fetch origin`: `origin/main` = `98faac40d`, "Merge pull request #8 from therapistsystem35-collab/dev", committed 2026-11-01 11:10:48 +02:00, second parent dev `96d9fbd22`.
- The trees are identical, so prod has every Meta file: `MetaWhatsAppChannel`, `MetaWhatsAppWebhookController`, `GuardedMessageChannel`, the 11_01 and 11_02 migrations.
- **Whether prod sends through Meta** depends on `WHATSAPP_PROVIDER` in the prod env (`config/services.php:50`, default `twilio`). I can't confirm that without the server. `AutomationServiceProvider::boot` (`:65-75`) refuses to boot in production with `meta` unless the three META keys are set, so a running prod with `meta` has them.
- **Historic data for the backfill (Batch D):** reminders from the prod deploy of PR #8 onward are Meta rows in `outbound_messages`, if the switch was flipped:
  - available: wamid, template_key, therapist_id, context = appointment, statuses with Meta timestamps (except `sent`), error code + title;
  - also available: the `reminder.sent` audit (masked variables, recipient_kind, appointment_start);
  - before that: Twilio rows (SID, no context, status only if the callback is enabled).
- Nothing gives the text, phone, pricing or raw payloads.

## 1b.8 Phase 2 plan (dev, Filament), on the decisions given

Every new class uses `declare(strict_types=1)`, readonly DTOs in `DTO/`, interfaces in `Interface/`, bindings in the domain ServiceProvider. Migrations are `Schema::create` only. Scoped test runs per step; full suite once at the end.

**Owner domains:**
- Appointments owns the reminder tables, models, repositories, actions, the read service and the policy. Its `AppointmentsServiceProvider` binds them.
- Automation owns template copy, renderer, error catalogue and the webhook events (it stays reminder-agnostic).
- The Filament page lives in `app/Filament/Admin/Pages/WhatsAppReminders.php`.

### Batch A: tables, models, config, template copy and renderer, capture at send time

1. **Migrations** (create only):
   - `appointment_reminder_messages`, `appointment_reminder_message_events`, `appointment_link_clicks`, with the columns from the original section 10;
   - plus `correlation_id` (uuid, unique) on the messages table;
   - plus `deferrals` (smallint) on the messages table;
   - plus event type `deferred`.
   - Events have a unique `dedupe_key`. Clicks have no FK cascade.
2. **Models:**
   - `AppointmentReminderMessage`, `AppointmentReminderMessageEvent`, `AppointmentLinkClick`;
   - `encrypted` cast on `recipient_phone` and `rendered_text`, `encrypted:array` on `body_parameters` and the event `raw`;
   - names, file no and location stored plain;
   - `$hidden` on the hashes.
   - `AppointmentReminderMessagePolicy` (viewAny / view = `isAdmin()`), registered with `Gate::policy` next to `OutboundMessagePolicy`.
3. **Config:** `config/whatsapp_reminder_log.php` with inline-commented literals, no `env()`:
   - `retention_days` 180;
   - `raw_payload_retention_days` 30;
   - `default_per_page` 100;
   - `per_page_options` [100, 200, 500], the same as System Activity;
   - `summary_default_days` 7;
   - `click_fold_seconds` 30.
4. **Template copy + renderer** (Automation):
   - `Support/WhatsAppTemplateCopy` holds the header, body, footer and button labels of `appointment_reminder` and `appointment_reminder_private`, verbatim from section 7, with a sha256 `version`.
   - `Support/WhatsAppTemplateRenderer` substitutes `{{n}}` with the sent parameters and keeps `*bold*` and the U+2068/U+2069 isolates.
   - Extend the existing `whatsapp:check-templates` (`app/Console/Commands/WhatsAppCheckTemplatesCommand.php`) to compare the copy with Graph.
   - Unit tests pin the copy.
5. **Capture at send time** (1b.1):
   - `MessageData::$correlationId` (optional, last);
   - `IAppointmentReminderMessageRepository` + `RecordReminderMessageQueuedAction`, called in `AppointmentReminderService::send` after `claimForSend`;
   - Automation events `WhatsAppTemplateAccepted` / `WhatsAppTemplateRefused`, dispatched by `MetaWhatsAppChannel` inside `record()`;
   - Appointments listeners `RecordReminderMessageAcceptedListener` / `RecordReminderMessageRefusedListener`, registered in `AppServiceProvider` next to `:333`, which fill wamid, parameters, rendered text and errors;
   - a `deferred` event written from `SendAppointmentReminderJob` before re-dispatch.
   - Every write is best effort and never throws into the send.
   - Tests: accepted, Graph refusal (permanent and retryable), throttle deferral then success (one row, deferrals = 1), give-up after max deferrals, the persist-failure recovery path (`tryRecoverPersistAfterSuccessfulDelivery`: no second row), guardian recipient, listener exception doesn't resend, Twilio provider writes nothing.

### Batch B: webhook parsing, status events, button replies, link clicks, error catalogue

6. **Parser:**
   - `MetaWebhookPayload::extract` additionally keeps, per status: `errors[0].message`, `error_data.details`, `href`, `pricing.{billable, pricing_model, category, type}`, `conversation.origin.type`, and the raw status object minus `recipient_id`;
   - per inbound message: `context.id`, `button.{text, payload}`, `interactive.button_reply.{id, title}`;
   - existing keys unchanged.
   - `ProcessMetaWhatsAppWebhookJob` gets the new fields as defaulted properties (the same trick as `$account`, `:32-38`), so queued jobs still run.
7. **Status events:**
   - `ProcessWhatsAppStatusAction` keeps calling `applyStatus` as today, then dispatches `WhatsAppStatusReceived` (Automation).
   - `ApplyReminderMessageStatusAction` (Appointments listener):
     - matches the wamid to a reminder row;
     - inserts an event (dedupe key);
     - sets first-seen timestamps with `COALESCE`;
     - derives the status under `lockForUpdate`;
     - copies pricing from the first status that has it.
   - Tests: read before delivered, delivered after failed, failed after read, duplicate, retry of the whole job, unknown wamid, not a reminder.
8. **Button replies:** the parser dispatches `WhatsAppButtonReplied(contextWamid, text, payload, at)`. `RecordReminderButtonReplyAction` records it on the matching row. `HandleInboundWhatsAppMessageAction` returns early for `button` and `interactive` types, so **no auto-reply** (decision 6). Tests: tap stored and no reply sent; text message still auto-replied.
9. **Link clicks:** `RecordAppointmentLinkClickAction` (Appointments) + `IAppointmentLinkClickRepository`, called from `AppointmentLinkController::respond` when `found`. Tests: one open = one row; a `?lang=` reload within the fold window doesn't add one; not found isn't recorded; the row survives `theralink:prune-appointment-link-codes`.
10. **Error catalogue:** `Automation/Support/WhatsAppErrorExplanation` (the code table from the original section 11) gives a plain-language title and hint, with a fallback for unknown codes. One unit test per code.

### Batch C: Filament admin page, filters, summary cards, detail view, retention prune

11. **Read side:**
    - `IAppointmentReminderMessageReadRepository` + `AppointmentReminderMessageReadRepository`: SQL-bounded paginate, summary counts and option lists.
    - `WhatsAppReminderAdminService`: presents rows with plain labels, names, a masked phone in the list, and patient and therapist URLs.
    - DTOs `WhatsAppReminderFilterData`, `WhatsAppReminderRowData`, `WhatsAppReminderSummaryData`, `WhatsAppReminderDetailData`.
12. **Page** `app/Filament/Admin/Pages/WhatsAppReminders.php`:
    - group System, label "WhatsApp Reminders", the next free sort after System Activity (34 is Notifications, so 33 shared or renumbered: your call), an icon like `heroicon-o-chat-bubble-left-right`;
    - `authorize('viewAny')` in `mount()`;
    - `WithPagination`, `ValidatesCustomDateRangeApply`, `#[Url] perPage` with `PER_PAGE_OPTIONS`;
    - filters as Livewire props + `resetPage()`: status, period pills + custom range with Apply, therapist (searchable combobox), template, error code, has button reply / click, search by name, file no or phone (phone through the hash of the normalised input).
13. **Blade** `resources/views/filament/admin/pages/whatsapp-reminders.blade.php`:
    - `<x-ui.admin-page-header>`;
    - summary cards (Sent, Delivered, Read (reported), Failed, Failure rate) as hand-written `whatsapp-reminders-page__stat` articles;
    - a raw table with row numbers and `data-label` cells. Columns: Sent at, Therapist, Patient (name + file no), Phone (masked), Template, Status badge, Last status time, Error (short);
    - `<x-ui.empty-state>` with filtered and true-empty copy, `table-overlay`, the System Activity pager.
14. **Detail modal:** `partials/whatsapp-reminder-details-modal.blade.php`, an always-mounted `<x-form-modal>` in `wire:ignore`, filled by `$wire.loadDetails(id)` (authorize `view`). It shows:
    - the rendered message with bold and the button chips;
    - the appointment (date, time, location, therapist) and the patient link (`PatientDetail::getUrl` with `EncryptedId`, decision 7);
    - the timeline with exact timestamps and "Read: not reported";
    - the error explanation + Meta code, title, message and details;
    - taps and clicks, pricing;
    - raw payloads in collapsed `<details>`, "Raw data removed after 30 days" once pruned;
    - "Recorded before detailed logging" for backfill rows.
15. **CSS:** `public/css/filament/Admin/Pages/whatsapp-reminders.css`, root `.whatsapp-reminders-page` with local variables and `__` element classes, raw `@media` / `@container main` queries, no responsive utilities, no inline `style=`. Pushed from the Blade, and the page is registered in `AdminStyleRegistry` (`pcd` + `modals`) with its test case.
16. **Retention prune:** `theralink:prune-whatsapp-reminder-log`. It nulls `raw` on events older than `raw_payload_retention_days` and deletes messages (events cascade) and clicks older than `retention_days`. It only touches the three new tables. Scheduled in `routes/console.php` with a comment, `dailyAt('03:45')`, `name`, `withoutOverlapping()`, `onOneServer()`.
17. **Tests:**
    - a Livewire page test: admin sees it, therapist/patient get 403, filters, per page, row numbers, empty states, `loadDetails` authorizes and never returns button codes;
    - summary maths;
    - the prune command;
    - `AdminStyleRegistryTest`, `InlineStylesGuardTest`;
    - playwright-verify of list, filters, modal and narrow width. Screenshots are gitignored and deleted after.

### Batch D: backfill command

18. **Command:** `theralink:backfill-whatsapp-reminder-log {--from=2026-11-01} {--to=} {--execute}`. It's a **dry run by default** and prints what it would insert.
    - Sources, read only:
      - `outbound_messages` with `provider = meta`, `template_key` in (reminder_clinic, reminder_private) and `context_type = appointment`;
      - Twilio reminder rows (decision 3: they only come in here);
      - the matching `reminder.sent` / `reminder.failed_final` / `reminder.delivery_failed` audit rows, joined by appointment id and time.
    - It **inserts only** into the new tables, with `source = backfill`, `rendered_text` / `body_parameters` / `recipient_phone` null, snapshots from the audit row and the appointment. It **never reconstructs text from current data**.
    - It's idempotent: unique on `wamid`, or on `(appointment_id, sent_at, source)` for rows without one.
    - The UI label is "Recorded before detailed logging".
    - Tests: the dry run writes nothing; execute inserts; a re-run inserts nothing; source tables are unchanged (row checksums before and after).
    - **Najdi runs it on the VPS; I never run it there.**

## 1b.9 Open points (small)

| # | Point | My default |
|---|---|---|
| P1 | Detail via `$wire.loadDetails()` into an always-mounted modal, instead of System Activity's all-rows JSON payload (PII) | Yes |
| P2 | Page CSS as a file under `public/css/filament/Admin/Pages/` (the convention) rather than an inline `<style nonce>` block | File |
| P3 | Nav sort: put it after System Activity (33) and before Notifications (34) | Sort 33, label sorts it after "System Activity" |
| P4 | Run the two pending `2026_11_02_*` migrations locally before Phase 2 tests | Yes, local DB only |

---

# Phase 1 (original, `work/from-play`; superseded where Phase 1b says so)

Date: 2026-11-04. Branch `work/from-play` @ `70e94e0b9`. Read only: no code, config, migration or data changed. DB checks were `SELECT`s on the local dev DB (`therapist`). One read-only `GET /{WABA}/message_templates` call to the Graph API to read the approved templates (section 7).

## 0. Things the brief assumes that are no longer true

| Brief says | Reality |
|---|---|
| Admin page in **Filament 4**, scoped style blocks, raw `@media`, no Tailwind responsive utilities | **Filament is gone.** There is no `app/Filament` and no `filament/*` in `composer.json`. The Admin panel is the React SPA (`resources/js/spa/pages/admin/*`, router `resources/js/spa/router.tsx:74-102`). System Activity is `resources/js/spa/pages/admin/SystemActivity.tsx` + `GET /api/admin/system-activity` (`routes/api.php:223`). I propose the page the SPA way (section 11). The style rule maps to: shared components (`DataTable`, `FilterSelect`, `PeriodPicker`, `FormModal`, `Badge`, `DescriptionList`), plain utilities with no `sm:`/`md:`/`lg:` (SystemActivity has none), and page CSS in `resources/js/spa/styles/admin.css` under a page prefix if any is needed. **Confirm** (section 13, D1). |
| "SendAppointmentReminderJob, NotificationDispatcher, WhatsAppChannel" | `NotificationDispatcher` is **not on the reminder path**. It sends only the patient activation message. The reminder path is `SendAppointmentReminderJob` → `AppointmentReminderService::send` → `IMessageChannel` (`MetaWhatsAppChannel` or `TwilioWhatsAppChannel`). There is no class called `WhatsAppChannel` on this branch (renamed `TwilioWhatsAppChannel`). |
| "outbound_messages on dev or on play" | Both tables exist, and the branches disagree on which one Meta writes. `dev` (deploys to **staging**) writes Meta sends into an extended `outbound_messages`. `play` and this branch write them into `whatsapp_messages`. `main` (deploys to **prod**) has no Meta code at all. Section 2. |
| Quick reply taps on the reminder templates | **Neither reminder template has a quick reply button.** Both have URL buttons only, and those URLs already point at our own redirect routes (`/map/{code}`, `/contact/{code}`). So click tracking needs **no template change and no re-approval** (section 7). |
| Variables may not be stored | Confirmed: the body parameters are **not stored** anywhere in full. The `reminder.sent` audit row keeps a **masked** copy (name and phone masked, date and time plain). Rendered text cannot be rebuilt exactly for past sends (sections 1, 8, 9). |

## 1. Reminder send path

```
schedule / arm ─▶ SendAppointmentReminderJob (tries 3, backoff 60/300, RateLimited 'appointment-reminders')
                   └▶ AppointmentReminderService::send(appointmentId, jobId, attempt)
                        ├ eligibility, recipient (patient or guardian), admin "WhatsApp reminders" switch
                        ├ AppointmentReminderTemplateResolver (location_type → clinic | private)
                        ├ AppointmentWhatsAppMessageBuilder::build → variables (Twilio) + WhatsAppTemplateMessage (Meta)
                        ├ claimForSend (claim token on appointment_schedules.reminder_job_id)
                        ├ IMessageChannel::send(MessageData)  ── Meta: MetaWhatsAppChannel → MetaGraphWhatsAppClient
                        └ markSentIfCurrent → reminder_sent_at, audit 'reminder.sent'
```

| Step | Where |
|---|---|
| Job | `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php:50-86`. Final failure → `recordFinalFailure` (audit `reminder.failed_final`). |
| Service | `app/Domains/Appointments/Services/AppointmentReminderService.php:315` (`send`), `:378-386` (the `MessageData`), `:536` (`finalizeSuccessfulDelivery`), `:406` (`recordFinalFailure`). |
| Recipient | `AppointmentReminderRecipientResolver.php:30-47`: the patient's phone, else the first active guardian's. Kind is `patient` or `guardian`. |
| Builder | `app/Domains/Appointments/Support/AppointmentWhatsAppMessageBuilder.php:51-147`. |
| Channel | `app/Domains/Automation/Channels/MetaWhatsAppChannel.php:34-82`, payload `:87-131`. |
| Client | `app/Domains/Automation/Clients/MetaGraphWhatsAppClient.php:169-207`: `POST /{v26.0}/{phone_number_id}/messages`, returns `messages.0.id` (the wamid). |

**What is sent (Meta):**
- Template name: `appointment_reminder` (clinic) or `appointment_reminder_private` (home/online). Language `en` (`WhatsAppTemplate.php:220-235`). Both templates carry both languages in one body.
- Body parameters:
  - Clinic: 12. `1` name, `2` date `M j, Y`, `3` time `g:i A`, `4` therapist display name, `5` location address, `6` contact phone, then `7-12` the Arabic half (same name, Levantine date and time from `LevantineArabicDate`, same therapist, address, phone).
  - Private: 10, the same minus the address.
  - They are sanitized twice: in the builder (`:136`) and again in the channel (`MetaWhatsAppChannel.php:92`, with the default max length). The **exact** values the patient got are only known inside the channel.
- Button parameters (URL suffix):
  - Clinic: `0` map code, `1` contact code.
  - Private: `0` contact code.
  - A code is 22 chars, derived by HMAC from appointment id + purpose (`AppointmentLinkCodeService.php:30-46`).
- `MessageData` also carries `therapistId` and `context = (appointment, appointmentId)`.

**What is stored at send time:**

| Data | `whatsapp_messages` (this branch, play) | `outbound_messages` (dev) | `reminder.sent` audit row | `appointment_schedules` |
|---|---|---|---|---|
| wamid | yes, `provider_message_id` unique | yes, `provider_sid` | **no** | no |
| Template | Meta name | `template_key` `reminder_clinic` / `reminder_private` | `template` | no |
| Body variables | **no** | **no** | **masked** copy (`content_variables`, `:565`, masking at `:809-861`): name masked, date and time plain, phone and address masked | no |
| Button codes | no | no | no ("never stored") | `appointment_link_codes` keeps the code's sha256 only |
| Recipient phone | **no**: sha256 + masked (`+961 70 ***111` style) | no: HMAC hash only | no | no |
| Recipient kind (patient/guardian) | no | no | yes, `recipient_kind` | no |
| Therapist id | **no** | yes | via `auditable` = appointment | `therapist_id` |
| Patient / user id | no | `user_id` (null for reminders) | via appointment | `patient_id` |
| Appointment id | `context_type='appointment'`, `context_id` | same (dev migration) | `appointment_id` | the row itself |
| Send-time failure (Graph rejected) | **not recorded** (only `system_errors` `whatsapp.send_failed` and, after the last try, `reminder.failed_final`) | recorded (`recordFailedSend`) | `reminder.failed_final` | `reminder_job_id` restored for retry |

**Flags:**
1. **The body parameters are not stored, so the message text cannot be rebuilt later.** The audit copy is masked by design. Section 8 proposes storing the rendered text (encrypted) at send time.
2. **`IMessageChannel::send()` returns `void`** (`IMessageChannel.php:11`). The reminder service never learns the wamid, so it cannot tie its own audit row to the message. The only join is `context_id = appointment_id`, and that is ambiguous when one appointment has several messages (re-armed reminder after a reschedule, the booking confirmation, a retried send).
3. The Meta log on this branch has **no therapist id**. It must be read through the appointment, which can be reassigned or deleted. If the appointment is deleted, `context_id` points at nothing.
4. The `whatsapp_messages` migration docblock says, on purpose: "No phone number and no message text". The brief asks for both, which reverses that decision. **Decision D2.**

## 2. Logging tables: dev, play, main, and the local DB

| Ref | Deploys to | Meta code | Meta writes to | Twilio writes to |
|---|---|---|---|---|
| `main` (`1d60ebbc2`) | **prod** (`deploy.yml`, push to main) | none | n/a | `outbound_messages` (base schema) |
| `dev` (`96d9fbd22`) | **staging** (`deploy-staging.yml`, push to dev) | yes, plus the safety layer (`GuardedMessageChannel`, `QueueingMessageChannel`) | `outbound_messages` + `2026_11_01_000001_add_meta_columns…` + `2026_11_02_000001_add_recipient_hash…` | `outbound_messages` |
| `play` / this branch | not deployed | yes | `whatsapp_messages` (`2026_10_31_000001`) | `outbound_messages` (base schema) |

`WHATSAPP_PROVIDER` defaults to `twilio` in `config/services.php` on every branch. What staging and prod actually run is in their server env. I can't see it, and I don't SSH.

**Schemas:**

| Column | `outbound_messages` base (main, play) | + dev migrations | `whatsapp_messages` (play) |
|---|---|---|---|
| id, timestamps | ✓ | | ✓ |
| provider | — | `provider` default `twilio` | `provider` |
| provider id | `provider_sid` 64, unique | widened to 191 | `provider_message_id` 191, unique |
| template | `template_key` 40 (internal key) | | `template` 64 (Meta name) |
| therapist / user | `therapist_id`, `user_id` FKs | | — |
| context | — | `context_type`, `context_id` + index | same |
| recipient | — | `recipient_hash` (HMAC) | `recipient_hash` (sha256), `recipient_masked` |
| status | `status` (queued/sent/delivered/read/failed) | | `status` default `accepted` |
| errors | `error_code` 32 | `error_title` 255 | `error_code` 20, `error_title` 255 |
| times | `queued_at`, `sent_at`, `delivered_at`, `failed_at` | `read_at` | `sent_at`, `delivered_at`, `read_at`, `failed_at` |

**Local dev DB** (shared by every branch checked out here):
- Both tables exist.
- The dev migration `2026_11_01_000001` has run (batch 29), so `outbound_messages` has the Meta columns, but this branch has no such migration file.
- `2026_11_02_000001` has **not** run.
- `outbound_messages`: 31 rows, all `provider=meta`, 2026-10-31 23:18 to 2026-11-01 00:51, written by `dev` code:
  - all have `context_type` null and `therapist_id` null, so they're `whatsapp:test-template` runs, not real reminders;
  - 12 accepted with a wamid but never updated (no public webhook locally);
  - 17 failed with Graph `190` (token);
  - 2 failed with `132001` (template does not exist).
- `whatsapp_messages`: **0 rows**.
- Audit: 99 `reminder.sent` rows, all seed data. The payload is only `{"channel":"whatsapp"}` and the latest is 2026-10-31 18:00.

**Other places a reminder leaves a trace:**

| Where | What |
|---|---|
| `appointment_schedules.reminder_job_id` | armed job id, or a claim token while sending. Cleared on success. |
| `appointment_schedules.reminder_sent_at` | set once on success. Never cleared by a later Meta "failed". |
| `audit_logs` `reminder.*` | `armed`, `armed_immediate_fixed_time_fallback`, `sent` (masked variables, template, recipient_kind, appointment_start), `failed_final` (redacted error, failure_reason), `delivery_failed` (from the webhook, `RecordFailedReminderDeliveryListener.php:32-45`: error_code, error_title), `skipped_no_contact`, `skipped_patient_opted_out`, `skipped_whatsapp_reminders_disabled`, `skipped_feature_gate`, `mark_failed_after_delivery`, re-arm rows |
| `system_errors` | `whatsapp.send_failed` (redacted Graph error, graph_code), `whatsapp.message_record_failed` |
| `appointment_link_codes` | one row per appointment + purpose, `last_used_at` = the last click. Pruned 7 days after the appointment day. |
| `notifications` | nothing for reminders |
| `jobs` / `failed_jobs` | the job payload (ids only). 0 rows locally. |

Also on this branch, admin messaging analytics (`AdminMessagingAnalyticsRepository`) read `outbound_messages`, so **Meta sends on this branch don't appear in the admin analytics**. That's outside this feature, but the new page must not assume one log.

## 3. Meta webhook handler

| Piece | Where | Does |
|---|---|---|
| Route | `routes/web.php:102-110` | `GET /webhooks/meta/whatsapp` (verify), `POST` same (receive), `throttle:meta-webhook`, CSRF-exempt |
| Signature | `app/Http/Middleware/VerifyMetaWebhookSignature.php:17-33` | `X-Hub-Signature-256` = HMAC-SHA256 of the raw body with `META_APP_SECRET`, `hash_equals`, 401 otherwise. Correct. |
| Controller | `app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php:34-47` | parses, 200 at once, dispatches the job |
| Parser | `app/Domains/Automation/Support/MetaWebhookPayload.php:123-176` | keeps only `messages` changes for our phone number id |
| Job | `app/Domains/Automation/Jobs/ProcessMetaWhatsAppWebhookJob.php:47-62` | encrypted, 3 tries |
| Status | `app/Domains/Automation/Actions/ProcessWhatsAppStatusAction.php:83-104` → `WhatsAppMessageRepository::applyStatus` (`:51-87`) | updates one row. On the first `failed` with a context → `WhatsAppMessageFailed` event → audit `reminder.delivery_failed` |
| Inbound | `app/Domains/Automation/Actions/HandleInboundWhatsAppMessageAction.php:38` | auto-reply once per sender per 24 h. Nothing about the message is stored. |

**Kept vs dropped from a status object:**

| Field | Kept? |
|---|---|
| `id` (wamid), `status`, `timestamp` | kept |
| `errors[0].code`, `errors[0].title` | kept (code truncated to 20) |
| `errors[0].message`, `errors[0].error_data.details`, `errors[0].href` | **dropped**: these are the "details in plain language" the brief asks for |
| `pricing` (`billable`, `pricing_model`, `category`, `type`) | **dropped** |
| `conversation` (id, origin type, expiry) | **dropped** |
| `recipient_id` (phone) | dropped (good) |
| the raw object | **dropped**: nothing raw is stored |

**Inbound `type: "button"` (quick reply tap):**
- The parser keeps only `from`, `id`, `type` (`:166-170`). It **drops `context.id`** (the wamid replied to) and **drops `button.text` / `button.payload`**.
- The action then treats the tap as a person writing in and **sends the auto-reply** (`button` is not in `IGNORED_TYPES`, `:29`).
- Net effect: a tap is **not persisted** and can't be matched. `interactive.button_reply` is the same.
- Today this is moot for reminders (no quick replies, section 7). A tap on another business-initiated message would behave the same way.

## 4. Matching events back to the message

- **Statuses:** yes. Every status carries the wamid, and `provider_message_id` is unique. An unknown wamid is a no-op (`applyStatus` returns null). Example: a status for a message sent before the log existed, or a message whose `recordAccepted` failed (it's swallowed, `MetaWhatsAppChannel.php:70-81`).
- **Quick reply taps:** possible through `messages[].context.id` = the original wamid. Today it's dropped in the parser.
- **URL button clicks:** never come from Meta per message. They hit our `/map/{code}` and `/contact/{code}`. The code maps to an **appointment + purpose**, not to a message (section 7).
- **Reminder ↔ message:** today only through `context_id = appointment_id`. Phase 2 should store the wamid on our own reminder row at send time, so the match is exact.

## 5. Out-of-order statuses

**Today** (`WhatsAppMessageRepository::movesForward`, `:89-100`) one row holds the "latest" status, and a status that ranks lower is **discarded, timestamp included**:
- `read` before `delivered` → `delivered_at` stays **null forever** on this branch. `dev` sets `delivered_at` from `read` when missing.
- `delivered` before `sent` → `sent_at` lost.
- Anything after `failed` → dropped (fine).
- A `failed` after `read` would overwrite `read` as the status. It's rare but Meta allows it for some error classes.
- Meta retries webhook deliveries, so duplicates arrive too.

**Proposal:**
1. Append every status to an **events table**, never updating it.
   - Dedupe key: `(wamid, event_type, provider_timestamp)`, unique, insert-or-ignore.
   - Meta's own `timestamp` is the event time; `received_at` is when we got it.
2. On the message row, each status timestamp column is **first-seen and written only when null**: `sent_at = COALESCE(sent_at, :t)` and so on. Arrival order then doesn't matter, and nothing is ever overwritten.
3. The **current status** is derived from which timestamps are set, not from the last event: `failed` if `failed_at`, else `read` if `read_at`, else `delivered`, else `sent`, else `accepted`, else `queued`. It's stored denormalised for filtering and recomputed on each event inside the same row lock (`lockForUpdate`, as today).
4. `read` implies delivered: if `read` arrives and `delivered_at` is null, the timeline shows "Delivered (not reported separately)" and `delivered_at` stays null. No invented timestamp.
5. The timeline in the UI is the events table sorted by provider timestamp, so a late event still appears in its true place.

## 6. Read receipts off

Meta sends no "read receipts disabled" signal. A recipient with read receipts off produces `sent` → `delivered` and then nothing. That can't be told apart from "not opened yet". So:
- `read_at` set → **Read at …**
- `delivered_at` set, `read_at` null → **Read: not reported** with a tooltip: "WhatsApp only reports reads when the patient has read receipts on. This does not mean the message is unread."
- Never show "Unread" anywhere, and never count "not read" as a failure.
- The summary card is "Read (reported)", and the read rate is shown as "at least X%".

## 7. Buttons on the reminder templates (from the Graph API, 2026-11-04)

Both templates are `APPROVED`, category `UTILITY`, language `en`.

| Template | Header | Footer | Buttons |
|---|---|---|---|
| `appointment_reminder` (id 1323026083204218) | "Appointment Reminder · تذكير بالموعد" | "Automated message · رسالة تلقائية" | 0: **URL** "Map · الخريطة" → `https://theralink.cloud/map/{{1}}`. 1: **URL** "Therapist · المعالج" → `https://theralink.cloud/contact/{{1}}` |
| `appointment_reminder_private` (id 1904975267547815) | same | same | 0: **URL** "Therapist · المعالج" → `https://theralink.cloud/contact/{{1}}` |

No quick reply buttons, so the brief's item 7 (taps) doesn't apply to reminders today. Phase 2 still parses `button` / `interactive` + `context.id` into the events table, so a future quick reply works without new plumbing (and stops triggering the auto-reply for taps; D7).

**URL clicks already pass through our own redirect.**
- Route: `AppointmentLinkController` (`app/Http/Controllers/PublicSite/AppointmentLinkController.php:19-48`) → `AppointmentLinkCodeRepository::findValid`.
- `findValid` overwrites `appointment_link_codes.last_used_at` on every open (`AppointmentLinkCodeRepository.php:45`).
- So **no template change and no re-approval are needed.** What's missing is a per-click log.

Limits of what exists:
- One code per **appointment + purpose**, the same for every reminder of that appointment **and** for the `booking_confirmed` message (`AppointmentLinkCodeService.php:17-20`, by design). A click can be tied to an appointment, not to a message.
- `last_used_at` only keeps the latest click: no count, no first click.
- The row is deleted 7 days after the appointment (prune command), and `appointment_link_codes` cascades on appointment delete.
- The contact page is the SPA shell, which then fetches the same URL as JSON. Both hit `findValid`, so logging there would count one click twice. The map link redirects straight away.
- Link-preview bots can open the URL. Count only GET opens with a browser UA, or label them "opened".

**Proposal:**
- A new append-only `appointment_link_clicks` table: appointment id, purpose, clicked_at, ip hash, UA class. **No FK cascade**, so it survives the code prune.
- Written by a new action called from the controller, only on the non-JSON request.
- The admin page attributes a click to the latest reminder message for that appointment sent before the click, and labels it "after the reminder" vs "after the booking confirmation" by the same rule.
- Exact per-message attribution is possible later **still without re-approval**. The template URL is `/{{1}}`, so the suffix can be a per-message code, but that changes the deterministic-code design (a retried send must reuse it). Not in this scope unless you want it (D6).

## 8. Rendering the message text

The approved copy (section 7, from Graph):
- Clinic body: `Hello *{{1}}*, this is a reminder that you have an appointment on *{{2}}* at *{{3}}* with *{{4}}*.\n\n📍 Location: *{{5}}*\n\nPlease arrive on time.\nFor questions or rescheduling, contact your therapist directly at *{{6}}*.\n\n━━━━━━━━━━\n\nمرحباً *{{7}}*، نذكّرك بموعدك يوم *{{8}}* الساعة *{{9}}* مع *{{10}}*.\n\n📍 المكان: *{{11}}*\n\nيرجى الحضور في الموعد المحدد.\nللاستفسار أو تغيير الموعد، يرجى التواصل مباشرة مع المعالج على *{{12}}*.\n\nشكراً لكم،\nفريق TheraLink`
- Private: the same without the location lines, `{{1}}`-`{{10}}`, "Please be ready on time." / "يرجى الاستعداد في الموعد المحدد."

The repo doesn't hold this copy on this branch. `dev` has it in the old Blade preview, copied by hand.

**Proposal: render once, at send time, inside the Meta channel**, because only there are the final sanitized parameters known (section 1):
1. A `WhatsAppTemplateCopy` support class with the header, body, footer and button labels of the two reminder templates, plus a `version` string (sha256 of the copy).
2. A `WhatsAppTemplateRenderer` that substitutes `{{n}}` with the exact parameters sent and keeps WhatsApp's `*bold*` markers. The UI renders `*x*` as bold; nothing else is interpreted.
3. Stored on the message row:
   - `rendered_text` (header + body + footer);
   - `button_labels` (json);
   - `body_parameters` (json);
   - `template_copy_version`.
   - Text and parameters are **encrypted** (`encrypted` / `encrypted:array` casts), since they hold the name, phone and address.
4. A guard so the copy can't silently drift from Meta:
   - a read-only `whatsapp:check-templates`-style check (dev already has one: `WhatsAppCheckTemplatesCommand`) compares `WhatsAppTemplateCopy` with Graph;
   - a unit test pins the copy.
   - A template edited in Manager later doesn't change stored rows; new sends get a new version.
5. Button URL suffixes (codes) are **not** stored, as today.

## 9. Historic data (2026-11-01 to now)

I can't read staging or prod. Prod DB isn't reachable, and I don't SSH. What each environment can have:

| Env | What exists for a reminder | Can show | Can't show |
|---|---|---|---|
| **prod** (`main`, Twilio only) | `outbound_messages` row (therapist_id, template_key, Twilio SID, status; delivered/failed only if `TWILIO_STATUS_CALLBACK_ENABLED`, default false), `reminder.sent` / `reminder.failed_final` audit | sent time, therapist, appointment (from the audit), template, masked variables, final failure reason | wamid, Meta statuses, read, pricing, raw payloads. The `outbound_messages` row has **no appointment id** on main's schema, so it can only be joined to the audit by therapist + template + time (fuzzy). |
| **staging** (`dev`) | if `WHATSAPP_PROVIDER=meta` there: `outbound_messages` with wamid, therapist_id, context (appointment), statuses, error code and title; failed sends too; audit rows | most of the timeline and the error code and title | rendered text, phone, pricing, error details, raw payloads, button clicks (only `last_used_at`, until pruned) |
| **local / play** | `whatsapp_messages` (0 rows locally), audit rows (seed data only) | nothing real | everything |

Gaps for every past row: the exact text (only masked variables), the phone used (only a hash and mask; today's phone may differ), the recipient kind (in the audit only), pricing, error message/details, raw payloads, per-click history.

**Backfill proposal:** a read-only, idempotent command that **inserts** into the new tables from the audit + whichever log the environment has, with `source = 'backfill'` and `rendered_text = null`. It never updates or deletes an existing row in any table.
- The UI labels those rows "Recorded before detailed logging": no text, no timeline beyond the stored timestamps.
- I'd **not** reconstruct text from today's appointment data. It would show a name, time or phone that may not be what was sent.
- **D5:** backfill at all, or start the page at go-live.

## 10. Data model: recommendation

**Recommended: one message row per reminder send + an append-only events table.** Both are new tables owned by the Appointments domain (reminders) and fed by the Automation webhook through events.

Why not a single table with status timestamps:
- It can't hold repeated events: Meta retries, several failures, several clicks.
- It has nowhere for the raw payloads or the error details per event.
- It can't show a true timeline when events arrive out of order (section 5).

Why not events only: the list, filters and summary cards would aggregate events on every page load. The message row keeps denormalised timestamps and status for indexed filtering.

Why new tables instead of extending `whatsapp_messages` or `outbound_messages`:
- `dev` and `play` disagree on the log table (section 2), and extending either one bakes that fork into this feature.
- The brief adds PII (text, phone). It's safer in a reminder-only table with its own retention than in the shared log that also holds OTP and activation sends.
- The existing logs and their analytics stay as they are.

**`appointment_reminder_messages`** (one row per send attempt that reached the channel):

| Column | Type | Note |
|---|---|---|
| id | bigint | |
| appointment_schedule_id | bigint, FK `nullOnDelete` | the row survives an appointment delete |
| therapist_id | FK users `nullOnDelete` | snapshot at send |
| patient_id | FK patients `nullOnDelete` | |
| recipient_user_id | FK users `nullOnDelete` | patient or guardian user |
| recipient_kind | varchar(10) | patient / guardian |
| recipient_phone | text, **encrypted** | E.164 as sent (D2) |
| recipient_hash | char(64) | for search by number without decrypting |
| therapist_name, patient_name, patient_file_no, location_name | varchar, snapshot | names as at send. `patient_name` encrypted? (D2) |
| appointment_date, appointment_time, location_type, therapist_location_id | snapshot | |
| provider | varchar(20) | meta (twilio if D4 includes it) |
| template | varchar(64) | Meta name |
| template_copy_version | char(64) | |
| language | varchar(10) | |
| rendered_text | text, encrypted | |
| body_parameters | text, encrypted json | |
| button_labels | json | not sensitive |
| wamid | varchar(191), unique nullable | null when Graph refused |
| status | varchar(20) | derived (section 5) |
| queued_at, accepted_at, sent_at, delivered_at, read_at, failed_at | timestamp | first-seen |
| error_code, error_title | varchar | latest failure |
| error_message, error_details | text | from Graph / webhook |
| pricing_category, pricing_model, pricing_type | varchar | from the first status that carries pricing |
| billable | boolean nullable | |
| attempt | smallint | job attempt |
| job_id | varchar | the arming job id, ties the row to the audit rows |
| source | varchar(10) | `live` / `backfill` |
| created_at, updated_at | | |

Indexes: `(created_at)`, `(therapist_id, created_at)`, `(status, created_at)`, `(template, created_at)`, `(error_code)`, `(appointment_schedule_id)`.

**`appointment_reminder_message_events`** (append only):

| Column | Type |
|---|---|
| id | bigint |
| message_id | FK `cascadeOnDelete` (retention prunes the pair) |
| type | `queued`, `accepted`, `send_failed`, `sent`, `delivered`, `read`, `failed`, `button_reply`, `link_click` |
| occurred_at | provider timestamp (or ours for our own events) |
| received_at | |
| error_code, error_title, error_message, error_details | nullable |
| button_text, button_payload | nullable |
| raw | text, **encrypted json**, with `recipient_id` / `from` removed |
| dedupe_key | char(64) unique: sha256(wamid, type, occurred_at[, button payload]) |

Clicks: either rows in the events table (type `link_click`, attributed as in section 7) **or** the standalone `appointment_link_clicks` table with the page doing the attribution. I recommend the standalone table plus attribution in the read repository, so the public link route doesn't depend on the reminder log.

Config (defaults in PHP, no env keys), new `config/whatsapp_reminder_log.php`:
- `retention_days` → 180;
- `raw_payload_retention_days` → 30 (raw cleared earlier than the row);
- `per_page_options` → [50, 100, 200];
- `default_per_page` → 100;
- `summary_default_days` → 7.

Daily prune command scheduled in `routes/console.php`.

All migrations are `Schema::create` only. No change to `whatsapp_messages`, `outbound_messages`, `appointment_schedules`, `audit_logs` or any existing row.

## 11. Admin page proposal (React SPA, Admin only)

> **Superseded** by 1b.6 and Batch C (Filament 4). Only the error-code catalogue below still applies.

- **Route:** `/admin-dashboard/whatsapp-reminders`, nav item "WhatsApp Reminders" under the System group next to System Activity.
- **API** (`auth:sanctum` + admin, policy `viewAny` / `view`):
  - `GET /api/admin/whatsapp-reminders`: cursor paged like System Activity, with filters.
  - `GET /api/admin/whatsapp-reminders/summary`
  - `GET /api/admin/whatsapp-reminders/{message}`
  - `GET /api/admin/whatsapp-reminders/options`: therapists, templates and error codes present.
- **Table:** row number (`#`, from the offset as in SystemActivity), Sent at, Therapist, Patient (name + file no), Phone (masked in the list, full in the detail), Template ("Clinic reminder" / "Private reminder"), Status badge, Last status time, Error (short plain label).
- **Filters:**
  - status;
  - date range (`PeriodPicker` + custom range, same copy helpers);
  - therapist (`Combobox`);
  - template;
  - error code;
  - has a button reply or click;
  - search by patient name / file no / phone. Phone is searched by the hash of the normalised input; names are searched against the unencrypted snapshot (D2).
- **Summary cards** for the selected range: Sent, Delivered, Read (reported), Failed, Failure rate = failed / (accepted + send-failed).
- **Detail** in `FormModal` like System Activity (or a slide-over if you prefer, D8). Sections:
  - **Message:** the rendered text with bold markers, the buttons as chips, the template and copy version.
  - **Appointment:** date, time, location, therapist. Link to the admin patient detail page (`/admin-dashboard/patient-detail?…`): there is no admin appointment page, D9.
  - **Timeline:** the events sorted by provider time, each with an exact timestamp and timezone. "Read: not reported" per section 6.
  - **Error:** plain-language explanation from a code catalogue, plus Meta's title, message and details, and a link to Meta's error reference.
  - **Buttons:** taps and clicks with time.
  - **Pricing:** category, billable, model.
  - **Raw payloads:** a collapsed `<details>` per event, pretty JSON.
- **Plain language:** labels like "Delivered to the patient's phone"; names instead of ids; "Recorded before detailed logging" for backfill rows.
- **Error catalogue:** `WhatsAppErrorExplanation` support class. It's copy, not tunable, so it isn't config. It covers the codes we can expect:

  | Code | Meaning |
  |---|---|
  | 131026 | not on WhatsApp / can't receive |
  | 131049 | Meta limited marketing/engagement |
  | 131050 | user stopped marketing |
  | 131056 | pair rate limit |
  | 131000 | generic |
  | 131008 / 131009 | parameter missing / invalid |
  | 131030 | recipient not allowed (test number) |
  | 131031 | account locked |
  | 131042 | payment issue |
  | 132000 | parameter count |
  | 132001 | template missing |
  | 132012 | parameter format |
  | 132015 / 132016 | template paused / disabled |
  | 133010 | sender number not registered |
  | 130429 / 131048 | rate / spam limits |
  | 190 | access token |
  | 368 | policy block |

  Unknown code → "WhatsApp reported error {code}" + Meta's title.

DDD layout, following the Booking and Automation conventions:
- `Appointments/Interface/Repositories/IAppointmentReminderMessageRepository` (write) and `IAppointmentReminderMessageReadRepository` (admin queries), bound in `AppointmentsServiceProvider`.
- Actions: `RecordReminderMessageQueuedAction`, `RecordReminderMessageAcceptedAction`, `RecordReminderMessageSendFailedAction`, `ApplyReminderMessageStatusAction`, `RecordReminderButtonReplyAction`, `RecordAppointmentLinkClickAction`.
- `AdminWhatsAppReminderService` (list / summary / detail DTOs), `AdminWhatsAppRemindersController` thin.
- Automation stays reminder-agnostic. It dispatches new `WhatsAppStatusReceived` and `WhatsAppButtonReplied` events (the wamid, the status, the error object, pricing, the raw object without the phone), and an Appointments listener records them when the wamid belongs to a reminder row.

## 12. Phase 2 scope, in small steps

> **Superseded** by Phase 1b section 1b.8 (Batches A to D, dev / Filament). Kept for history only.

Each step lands with its own tests and is mergeable alone.

1. **Migrations + models.** Create `appointment_reminder_messages`, `appointment_reminder_message_events`, `appointment_link_clicks`; models with encrypted casts; `config/whatsapp_reminder_log.php`. Create only. Test: the schema exists, the casts encrypt at rest.
2. **Template copy + renderer.** `WhatsAppTemplateCopy` (the two reminder templates, verbatim from section 7), `WhatsAppTemplateRenderer`. Unit tests: clinic and private, Arabic half, bidi-safe parameters, fallbacks.
3. **The channel returns the send result.**
   - `IMessageChannel::send()` returns a `WhatsAppSendResult` (wamid, final parameters, provider) instead of `void`. Callers that ignore it keep working.
   - Twilio returns its SID.
   - Tests on both channels.
4. **Capture at send time.**
   - `AppointmentReminderService::send` writes the queued row before the channel call, then accepted (wamid, rendered text, snapshots) or send-failed (Graph code, title, message, details).
   - A record failure never throws (same rule as `MetaWhatsAppChannel.php:68-81`) and never causes a resend.
   - Tests: success, Graph refusal, retry attempts, persist-failure recovery path, guardian recipient.
5. **Webhook parsing.**
   - `MetaWebhookPayload` additionally keeps `errors[0].message` / `error_data.details`, `pricing`, `conversation.origin.type`, the raw status minus `recipient_id`, and inbound `context.id` + `button` / `interactive.button_reply`.
   - The job dispatches the domain events.
   - The existing `whatsapp_messages` update is unchanged.
   - Tests with Meta's sample payloads, including out-of-order and duplicate deliveries.
6. **Status listener.** Append the event (dedupe key), first-seen timestamps, derived status, pricing. Tests: read-before-delivered, delivered-after-failed, duplicate, unknown wamid.
7. **Button reply** (future-proof): record taps by `context.id`; D7 decides whether taps still trigger the auto-reply.
8. **Link clicks.** `RecordAppointmentLinkClickAction` from `AppointmentLinkController` on non-JSON requests only. Test: one click = one row; JSON fetch not counted; survives the code prune.
9. **Error catalogue.** `WhatsAppErrorExplanation` + unit test per code.
10. **Admin API.** Read repository, service, controller, routes, policy, cursor paging, filters, summary. Feature tests: admin only (therapist / patient 403), filters, summary maths, detail payload never exposes button codes.
11. **SPA page.** Route, nav, `queryKeys`, page + detail modal. Vitest for status labels ("Read: not reported"), summary rate, timeline sort. playwright-verify: list, filters, detail; screenshots deleted after.
12. **Retention prune** command + schedule + test.
13. **Optional backfill** command (D5): insert-only, idempotent, `source=backfill`. Test: re-run inserts nothing; source rows unchanged (checksums before/after).
14. **Full suite** at the end, per your test-scope preference: scoped runs per step, the full suite once at the end.

## 13. Decisions I need from you

> **Superseded:** these were decided in the Phase 1b brief (Filament 4 page; encrypted phone/text/parameters, names plain; Meta only, Twilio via backfill; backfill last and run by Najdi; clicks per appointment; no auto-reply on taps; patient link; 180 / 30 day retention). Remaining small points are in 1b.9.

| # | Decision | Recommendation |
|---|---|---|
| D1 | Filament 4 no longer exists. Build the page in the React SPA following System Activity? | **Yes** |
| D2 | Storing the recipient phone and rendered text reverses the "no phone, no text" rule in the `whatsapp_messages` design. OK, encrypted at rest, admin only, with retention? Are names in the list snapshot plain (searchable) or encrypted (no name search)? | **Yes, encrypted phone/text/parameters; names plain** (they're already plain in `users`) |
| D3 | Which branch is the target? This work sits on `work/from-play` (`whatsapp_messages`), while staging runs `dev` (`outbound_messages`). The new tables avoid the fork, but the webhook and channel edits must land on whichever branch ships. | Build on this branch, keep the edits small so they port to `dev` |
| D4 | Include Twilio reminder sends (prod is still Twilio on `main`)? They have no read, no pricing, and a status only if the callback is on. | **Meta only**; show Twilio rows only through the backfill, if D5 |
| D5 | Backfill Nov 1 → now from the audit + logs (no text, labelled), or start at go-live? | **Backfill, insert-only, labelled**; no reconstructed text |
| D6 | Click attribution per appointment (now, no template change) or per message (new per-message code, still no re-approval, changes the code design)? | **Per appointment** now |
| D7 | Should a quick-reply tap stop triggering the auto-reply? | **Yes**, a tap isn't a question |
| D8 | Detail as a modal (System Activity style) or a full page? | **Modal**, like System Activity |
| D9 | "Link to the appointment": there's no admin appointment page. Link to the admin patient detail page? | **Yes** |
| D10 | Retention: 180 days for rows, 30 for raw payloads? | **Yes** |
