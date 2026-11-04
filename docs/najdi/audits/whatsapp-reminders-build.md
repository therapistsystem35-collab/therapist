# WhatsApp Reminders admin page: build report

Date: 2026-11-04. Branch `dev` @ `96d9fbd22` (uncommitted, not staged). Plan: `whatsapp-reminders-admin-page-recon.md`, section 1b.8, with the Phase 2 brief's additions. Nothing touched the VPS. Local dev DB only: the two pending `2026_11_02_*` migrations, the three new migrations, the demo seeder and the backfill.

**Result:** Admin → System → **WhatsApp Reminders** (`/admin-dashboard/whatsapp-reminders`) lists every Meta appointment reminder. For each one it shows:
- who sent it and who it went to;
- the exact message;
- whether Meta accepted or rejected it;
- when it was sent, delivered, read or failed, and why.

Older reminders appear through the backfill, marked "Older record".

## Batch A: capture at send time

- **Tables** (create only): `appointment_reminder_messages`, `appointment_reminder_message_events`, `appointment_link_clicks`.
  - Messages: one row per reminder job. Deferrals and retries of the same job reuse it.
  - Columns are those in recon section 10, plus:
    - `correlation_id`, `source` and `backfill_key`;
    - `attempts` and `deferrals`;
    - `occurred_at` and `closed_at` / `closed_reason`;
    - `last_status_at` and `conversation_origin`;
    - `message_frame`: header, footer and button labels; replaces the planned `button_labels`.
  - Events: append only, unique `dedupe_key`.
  - Clicks: no foreign key, so they outlive the link-code prune.
- **Encryption at rest:** `recipient_phone` and `rendered_text` (`encrypted`), `body_parameters` and the event `raw` (`encrypted:array`). Names, file number and location are stored plain so they can be searched. The phone is searched by its HMAC (`recipient_hash`, the same hash `outbound_messages` uses).
- **Policy:** `AppointmentReminderMessagePolicy` (admin only), registered in `AppServiceProvider` next to `OutboundMessagePolicy`.
- **Config:** `config/whatsapp_reminder_log.php`, literals, no env keys:

  | Key | Value |
  |---|---|
  | retention | 180 days |
  | raw payload retention | 30 days |
  | page sizes | 50 / 100 / 200, default 50 |
  | click fold | 30 s |
  | raw payload cap | 16 KB |

- **Template copy and renderer:**
  - `Automation/Support/WhatsAppTemplateCopy` holds the two approved reminder templates verbatim, plus a sha256 version.
  - `WhatsAppTemplateRenderer` fills `{{n}}` with the exact parameters sent.
  - `whatsapp:check-templates` now also fails when the approved header, body, footer or button labels differ from the copy. Run read-only against Meta today: **all 8 templates pass**.
- **Capture:**
  - `MessageData::$correlationId` is optional and last, so no other call site changed.
  - `AppointmentReminderService::send` creates or reuses the row after `claimForSend`, under Meta only.
  - `MetaWhatsAppChannel` sanitizes once, then dispatches `WhatsAppTemplateAccepted` (wamid + final body parameters, never button codes) or `WhatsAppTemplateRefused` (Graph code, subcode, redacted message, trace id). Both fire inside its existing best-effort `record()`.
  - Appointments listeners fill the row.
  - `SendAppointmentReminderJob` records a `deferred` event once its delayed copy is queued.
  - `IMessageChannel::send()` is unchanged.
- **Closing rows the job abandons:**
  - On the last failure, `recordFinalFailure` closes the row as Rejected, with the Graph code when there is one.
  - Early returns (opted out, past start, no contact, reminders switched off, replaced, appointment closed) close it as **Not sent**.
- **Best effort:** every write goes through `ReminderMessageLogGuard`. A failure is reported to `system_errors`, runs in its own savepoint and is swallowed. Tests show a listener that throws, and a missing table, both still give exactly one send and a completed job.

## Batch B: webhook, statuses, clicks, errors

- **Parser** (`MetaWebhookPayload`): per status it now keeps error message and details, pricing, the conversation origin type, and the raw status without `recipient_id` (capped at 16 KB). Per inbound message: timestamp, `context.id`, and the `button` / `interactive.button_reply` label and payload.
  - Jobs queued before this change still run; the new keys default.
- **Statuses:** `ProcessWhatsAppStatusAction` still updates `outbound_messages` exactly as before, then raises `WhatsAppStatusReceived` for every status. `ApplyReminderMessageStatusAction` then:
  - appends the event, with the dedupe key wamid + status + Meta timestamp + code;
  - keeps each status timestamp first-seen;
  - works the status out again from all timestamps under `lockForUpdate`;
  - copies pricing from the first status that carries it.

  Read before delivered keeps the real delivered time; a delivered after failed stays failed; duplicates and whole-job retries add nothing.
- **Button taps:**
  - `ProcessWhatsAppButtonReplyAction` raises `WhatsAppButtonReplied`.
  - `RecordReminderButtonReplyAction` puts the tap on the reminder's timeline.
  - `button` and `interactive` are now in `IGNORED_TYPES`, so **a tap gets no auto-reply**. Typed messages still do.
- **Link clicks:**
  - `AppointmentLinkTarget` carries the appointment id.
  - The controller calls `RecordAppointmentLinkClickAction`: one row per open; a reopen from the same IP hash within 30 s counts once; the user agent is classed as mobile, desktop or bot.
  - Unknown codes are not recorded.
- **Errors:** `WhatsAppErrorExplanation` gives a plain label, an explanation and what to do for 34 Meta codes. There is a fallback for unknown codes, and "Could not be sent" for a refusal that never reached Meta.

## Batch C: the admin page

- **Page:** `App\Filament\Admin\Pages\WhatsAppReminders` (custom Page, group System, sort 33, so it sits after System Activity and before Notifications).
  - `authorize('viewAny')` in `mount()`; `loadDetails()` authorizes `view` on the row.
  - Filters, period and page size are `#[Url]` properties, and `remindersPage` is in the URL, so a filtered view reloads or shares as is.
- **Read side:**
  - `IAppointmentReminderMessageReadRepository`: bounded queries; list rows select no encrypted column.
  - `WhatsAppReminderAdminService`: rows, summary, options, detail.
  - Bound in `AppointmentsServiceProvider`.
- **Header:** title, subtitle, period pills (Today, 7 days, 30 days, 90 days, Custom with Apply).
- **Summary cards:**
  - Sent (accepted by Meta), Delivered, Read (reported, "at least X% of delivered").
  - Failed, split into "Rejected by Meta" and "Failed after sending".
  - Failure rate, and top failure reason.
  - Each card sets the filter whose table total equals its count. Sent, Delivered and Read count rows that reached that stage; the Failed and Failure rate cards set "Rejected or failed".
- **Filters:** search (name, file number, or phone by hash), status, therapist (searchable), template, error reason (only reasons present), source. There is a Clear filters button, and removable chips under the bar.
- **Table:**
  - Columns: #, Sent (time and relative), From, To (Guardian tag), Appointment, Message (Clinic or Private), Status (icon + word, 3-step bar with "n/3", "Older record" tag), Last update, Reason, View.
  - Problem rows get a red left edge.
  - The page scrolls, not the table, so the header sticks to the top of the content pane.
  - Below 66rem of content width the table turns into two-column cards.
  - Pager in System Activity's style.
  - Two empty states: no reminders yet, and none match these filters.
- **Detail modal:** an always-mounted `<x-form-modal>` filled by `$wire.loadDetails(id)`, so no decrypted data sits in the page for other rows. Two columns on wide screens.
  - Left: the WhatsApp-style bubble (header, body with `*bold*` as bold, Arabic half right to left, footer, Map and Therapist chips). An older record says "Message text was not stored for reminders sent before detailed logging".
  - Right:
    - From and to, linked to TherapistDetails and to PatientDetail via `EncryptedId`, with recipient kind and full phone;
    - appointment;
    - timeline ordered by Meta's time, with "Read: not reported" and its tooltip;
    - problem box with Meta's code, title, message, details and the reference link;
    - patient actions (link opens, taps);
    - pricing;
    - raw Meta data per event in a closed `<details>`, or "Raw data removed after 30 days".
  - Button codes are never stored, so they can never be shown.
- **CSS:** `public/css/filament/Admin/Pages/whatsapp-reminders.css`.
  - Root `.whatsapp-reminders-page` with BEM elements; brand colours (#4eae92, #2080be, #0a304f) and status tones as local variables, with `.dark` overrides.
  - Raw `@media` / `@container main` queries; no Tailwind responsive utilities, no `style=`.
  - Registered in `AdminStyleRegistry` (pcd + modals).
- **Retention:** `theralink:prune-whatsapp-reminder-log`, scheduled daily at 03:45 with `withoutOverlapping()->onOneServer()`. It clears raw payloads after 30 days and deletes rows, timelines and clicks after 180 days. It only touches the three new tables.

## Batch D: backfill

`theralink:backfill-whatsapp-reminder-log {--from=2026-11-01} {--to=} {--execute}`. It's a dry run by default.
- **Sources (read only):**
  - Meta reminder rows in `outbound_messages` (with appointment context): wamid, statuses, error code and title;
  - `reminder.sent` and `reminder.failed_final` audit rows not already covered. A Twilio send is matched to its Twilio outbound row for delivered or failed.
- **Writes:** it inserts only, with `source = backfill`; rows show as "Older record". It never writes text, parameters or phone, and never updates any row.
- **Idempotent:** a send already in the log, or within 10 minutes for the same appointment, is skipped, and the unique `backfill_key` / wamid backs that up.
- Tests checksum `outbound_messages`, `audit_logs` and `appointment_schedules` before and after: unchanged.

**Local DB (dry run, then `--execute`):**
```
Dry run, nothing is written: 2026-11-01 to 2026-11-04 (Asia/Beirut)
Read 0 Meta reminder row(s) from outbound_messages and 0 reminder audit row(s).
Skipped 0 source row(s) already in the log.
Would insert 0 row(s). Run again with --execute to insert them.

Backfilling 2026-11-01 to 2026-11-04 (Asia/Beirut)
Read 0 Meta reminder row(s) from outbound_messages and 0 reminder audit row(s).
Inserted 0 row(s); 0 were already in the log.
```
The local DB has no real reminders since Nov 1. Its 31 outbound rows are `whatsapp:test-template` sends with no appointment. A dry run from 2026-10-01 finds 30 `reminder.sent` audit rows, but those are seed data, so I didn't insert them.

**On the VPS (you run it):**
1. `php artisan migrate`
2. `php artisan theralink:backfill-whatsapp-reminder-log` (dry run, read the table it prints)
3. `php artisan theralink:backfill-whatsapp-reminder-log --execute`

## Local demo data

`database/seeders/Local/WhatsAppReminderDemoSeeder.php`. That folder is git-excluded through `.git/info/exclude`, like `RecentActivityDemoSeeder`, so it isn't in your change list. It returns at once outside `isLocal()` and replaces only its own rows (job id or backfill key "demo"). It creates 14 reminders on physio@example.com's appointments, covering:
- read, and delivered with read not reported;
- rejected with 190 and with 132001;
- failed with 131026 and with 131049;
- delayed twice, queued, not sent;
- a guardian recipient, Arabic names;
- three older records.

No WhatsApp is sent.

## Screenshots (playwright-verify, deleted after)

Desktop 1920, 1440 and 1280, phone 390 and 900, light and dark. List, card click to filter, reload restoring the filter, detail modal on a failed and a read reminder. No console or Alpine errors.

Findings from the review, and what I changed:
- The table first scrolled inside its own 72vh box, so only about 5 rows showed and the last one was cut off. The page now scrolls and the header sticks.
- At 1280 px the columns overlapped: the Clinic badge broke letter by letter and View overflowed. The column shares were rebalanced, and cards now start below 66rem.
- The filters wrapped onto a half-empty second row. They now fit on one row from 66rem up.
- The summary cards wrapped 5 + 1. All six now fit on one row.
- Row numbers of 10 and up broke onto two lines.
- The modal had no inner padding and was capped at 680 px. It now has padding and goes up to 68rem.

Dark mode: the page and the modal switch with the `.dark` class. The Admin panel itself has `darkMode(false)`, so dark mode only appears where the shell adds `.dark`. The page is ready for it.

## Tests

New (scoped runs, all passing):

| File | Tests |
|---|---|
| `tests/Feature/Domains/Appointments/WhatsAppReminderLogCaptureTest.php` | 12: accepted (snapshots, encryption at rest, rendered text), button codes never stored, permanent refusal, retryable refusal then success (one row), throttle deferral then success (same row), give up after max throttles, persist-failure recovery (no second row, no resend), guardian recipient, a throwing listener and a missing table still send once, Twilio writes nothing, a delayed reminder past the start becomes Not sent |
| `tests/Feature/Domains/Appointments/WhatsAppReminderLogWebhookTest.php` | 16: timeline + pricing + raw without the number, read before delivered, delivered after failed, failed after read, duplicate delivery, whole-job retry, old job payload, non-reminder and unknown wamids, quick reply tap and interactive reply (stored, no auto-reply), typed message still auto-replied, clicks (fold, map redirect, unknown code, bot UA, survives code prune) |
| `tests/Feature/Filament/Admin/WhatsAppRemindersPageTest.php` | 18: admin access, therapist and patient refused, loadDetails policy, cards equal table totals after clicking, card and reason clicks set filters, every filter, search by name, Arabic name, file number and phone, URL filters restore (and bad values are ignored), page sizes and row numbers, period pills and custom range, both empty states, no phone or text in the list, detail payload (message HTML, links, problem, pricing, raw) with no hash, correlation id, backfill key, parameters or job id, "Read: not reported" (never "Unread"), older record without text, tampered id, problem row marking, modal always mounted, no `style=` and no responsive utilities in the page's views |
| `tests/Feature/Console/WhatsAppReminderLogCommandsTest.php` | 6: prune (raw after 30, rows and clicks after 180), scheduled, backfill dry run writes nothing, execute inserts once and leaves sources unchanged (checksums), skips a live row and leaves it unchanged, bad date refused |
| `tests/Unit/Domains/Automation/Support/WhatsAppTemplateRendererTest.php` | 4 |
| `tests/Unit/Domains/Automation/Support/WhatsAppErrorExplanationTest.php` | 34 codes + unknown + 3 "not sent" |
| `tests/Unit/Domains/Appointments/Support/ReminderMessageStatusResolverTest.php` | 10 states + last update |

Changed: `WhatsAppCheckTemplatesCommandTest` (the fixture now carries the real copy, plus a copy-drift test), `MetaWhatsAppWebhookTest` (one exact inbound array assertion gained the new keys), `AdminStyleRegistryTest` (one case).

Scoped regression run before the full suite: Automation, Appointments, Console, Admin pages, Auth, architecture and unit folders gave **1529 passed, 2 skipped, 0 failed**.

**Full suite** (`artisan test --parallel --processes=4 --exclude-testsuite=Browser`; dev still has the Browser suite, and without the flag the run dies on Playwright):

| Run | Passed | Skipped | Failed | Total |
|---|---|---|---|---|
| 1 | 5036 | 8 | 10 | 5054 |
| 2 | 5040 | 8 | 6 | 5054 |
| 3 (after the UI fixes) | 5040 | 8 | 6 | 5054 |
| 4 (straight after run 3) | 5040 | 8 | 6 | 5054 |

**Runs 3 and 4, back to back after the last change, are identical: 5040 passed, 8 skipped, 6 failed out of 5054.** Every failure in all four runs is outside this work:
- `tests/Feature/Api/PhysioAppointmentsChainTest` (6, every run): an untracked folder left over from the React/play work. Dev has no `/api/physio` routes, so these can't pass on this branch.
- `tests/Feature/Filament/Physio/PatientAppointmentsChainBreakdownTest` (4, run 1 only): another session's uncommitted appointment-chain change, edited while run 1 was going. It passed in runs 2 to 4.

I left both untouched.

## Files

**Added:**
- app/Console/Commands/BackfillWhatsAppReminderLogCommand.php, PruneWhatsAppReminderLogCommand.php
- app/Domains/Appointments/Actions:
  - ApplyReminderMessageStatusAction, BackfillReminderMessageLogAction, CloseReminderMessageAction, PruneReminderMessageLogAction;
  - RecordAppointmentLinkClickAction, RecordReminderButtonReplyAction;
  - RecordReminderMessageAcceptedAction, RecordReminderMessageDeferredAction, RecordReminderMessageQueuedAction, RecordReminderMessageRefusedAction.
- app/Domains/Appointments/DTO: ReminderMessageBackfillResult, ReminderMessageLogPruneResult, WhatsAppReminderFilterData
- app/Domains/Appointments/Enums: ReminderMessageEventType, ReminderMessageStatus
- app/Domains/Appointments/Interface/Repositories: IAppointmentLinkClickRepository, IAppointmentReminderMessageReadRepository, IAppointmentReminderMessageRepository, IReminderBackfillSourceRepository
- app/Domains/Appointments/Listeners: ApplyReminderMessageStatusListener, RecordReminderButtonReplyListener, RecordReminderMessageAcceptedListener, RecordReminderMessageRefusedListener
- app/Domains/Appointments/Models: AppointmentLinkClick, AppointmentReminderMessage, AppointmentReminderMessageEvent
- app/Domains/Appointments/Policies/AppointmentReminderMessagePolicy
- app/Domains/Appointments/Repositories: AppointmentLinkClickRepository, AppointmentReminderMessageReadRepository, AppointmentReminderMessageRepository, ReminderBackfillSourceRepository
- app/Domains/Appointments/Services/WhatsAppReminderAdminService
- app/Domains/Appointments/Support: ReminderMessageLogGuard, ReminderMessageSnapshot, ReminderMessageStatusResolver
- app/Domains/Automation/Actions/ProcessWhatsAppButtonReplyAction
- app/Domains/Automation/DTO: RenderedWhatsAppTemplate, WhatsAppErrorExplanationData
- app/Domains/Automation/Events: WhatsAppButtonReplied, WhatsAppStatusReceived, WhatsAppTemplateAccepted, WhatsAppTemplateRefused
- app/Domains/Automation/Support: WhatsAppErrorExplanation, WhatsAppTemplateCopy, WhatsAppTemplateRenderer
- app/Filament/Admin/Pages/WhatsAppReminders.php
- config/whatsapp_reminder_log.php
- database/migrations/2026_11_04_100001_create_appointment_reminder_messages_table.php, _100002_create_appointment_reminder_message_events_table.php, _100003_create_appointment_link_clicks_table.php
- public/css/filament/Admin/Pages/whatsapp-reminders.css
- resources/views/filament/admin/pages/whatsapp-reminders.blade.php, partials/whatsapp-reminder-details-modal.blade.php
- the 7 test files listed above
- database/seeders/Local/WhatsAppReminderDemoSeeder.php (git-excluded)

**Changed:**
- app/Console/Commands/WhatsAppCheckTemplatesCommand.php
- app/Domains/Appointments/Actions/ResolveAppointmentContactLinkAction.php, ResolveAppointmentMapLinkAction.php
- app/Domains/Appointments/DTO/AppointmentLinkTarget.php
- app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php
- app/Domains/Appointments/Providers/AppointmentsServiceProvider.php (this file already had another session's uncommitted line; I only added bindings)
- app/Domains/Appointments/Services/AppointmentReminderService.php
- app/Domains/Automation/Actions/HandleInboundWhatsAppMessageAction.php, ProcessWhatsAppStatusAction.php
- app/Domains/Automation/Channels/MetaWhatsAppChannel.php
- app/Domains/Automation/DTO/MessageData.php
- app/Domains/Automation/Jobs/ProcessMetaWhatsAppWebhookJob.php
- app/Domains/Automation/Support/MetaWebhookPayload.php
- app/Filament/Admin/Support/AdminStyleRegistry.php
- app/Http/Controllers/PublicSite/AppointmentLinkController.php
- app/Providers/AppServiceProvider.php
- routes/console.php (also already had another session's uncommitted lines; I only added the prune schedule)
- the three test files listed above

**Migrations:** three, all `Schema::create`. No existing table or row is changed. Locally I also ran the two pending `2026_11_02_*` migrations, as the brief asked. I left `2026_11_04_000001_add_can_edit_patient_identity_to_therapist_profiles_table` (another piece of work) pending.

## Differences from the plan

1. **Status "Not sent"**: added, plus "Rejected or failed" in the status filter. Otherwise a job that stops after a deferral (opted out, past the start, switched off, replaced) would show "Delayed" forever.
2. **One row per reminder job, not per attempt.** A refusal followed by an accepted retry stays one row, with both on the timeline.
3. **`message_frame`** (header, footer, button labels) instead of `button_labels`, so the preview has no hardcoded text. `rendered_text` holds the body only.
4. **New webhook fields live inside the existing status and inbound arrays** of the job, not as new properties. Old payloads are read with defaults.
5. **Per-page options are 50 / 100 / 200, default 50** (brief), not System Activity's 100 / 200 / 500.
6. **Sent, Delivered and Read filters are reached stages** (Delivered includes Read), so each card equals the table total after it is clicked.
7. **The message preview keeps the 📍 from the approved template text.** It's part of what the patient received; the page itself uses no emojis.
8. **Each guarded write runs in its own savepoint.** A failed log write inside a caller's transaction would otherwise leave Postgres aborted. Found by the missing-table test.
9. **The full suite is not fully green:** 6 failures in the untracked `tests/Feature/Api/` folder (React/play leftovers). Runs 1 and 2 differed because of another session's in-progress edits; runs 3 and 4 are identical.

Not committed, not staged.
