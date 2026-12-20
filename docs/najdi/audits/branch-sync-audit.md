# Branch sync audit: what `work/from-play` is missing, and from where

Date: 2026-11-20
HEAD: `work/from-play` at `519cb8433` (local; `origin/work/from-play` is `1073931aa`, one commit behind)
Scope: read-only audit. Nothing merged, pulled, checked out, committed, pushed or deleted. The only write is this file. `git fetch --all` ran once (no prune). The working tree was not touched.

## How to read the numbers

- **Ahead** = commits the branch has that HEAD does not (`git rev-list HEAD..<branch>`). This over-counts, because many of those commits were already brought into HEAD under a different hash.
- **Patch-missing** = commits from `git cherry HEAD <branch>` marked `+`, meaning their patch is not in HEAD. This is the real backlog and the number to use.
- **Behind** = commits HEAD has that the branch does not.
- Every branch shares merge base `e266e62fb` with HEAD. HEAD is 524 commits past that point.
- Path-level conflict counts from `git merge-tree` are mostly modify/delete pairs. HEAD deleted the Filament tree, and the other branches still have it. Treat those counts as "how much Filament is in the way", not as content conflicts.

## Blockers (read first)

1. **A production database dump is in the history of the branches you would merge.** Commit `afb215882` ("soem docs", ali, 2026-10-03) adds `theralink-prod-20260926-184725.sql` (10,319 lines) and `theralink-prod-20260926-185045.json`. It is reachable from `origin/main`, `dev`, `play`, `booking-appointment` and `origin/whatsapp-meta`, and it is in every patch-missing list except `edit-bugs`. It is not an ancestor of HEAD and is not in any current branch tip. Later commits `347869bfe`, `37e2ee2b8` and `1d60ebbc2` ("Stop tracking production database dumps") only removed the files from the tip. A merge or a blanket cherry-pick of the missing range brings the dump into HEAD's history. **Do not take `afb215882` whole.** Also decide whether these `origin/*` refs need cleaning, since the dump is already on the remote.
2. **Appointment PDF export was retired on purpose on HEAD.** Commit `7db208d85` (2026-11-03, "Retire the day, week, and month appointment PDF exports.") removed it. Restoring it reverses a decision, so it needs your call and is not a merge.
3. **Do not merge any branch wholesale.** Every candidate brings Filament back, and HEAD has no `app/Filament` tree. Only port or cherry-pick the backend pieces listed below.
4. **Local `main` is 15 commits behind `origin/main`.** Local `play` and local `booking-appointment` each have one commit (`1d60ebbc2`) that its remote lacks. Check these before any push.

## 1. Inventory

| Branch | Last commit | Last author | Ahead of HEAD | Behind HEAD | Patch-missing | Notes |
|---|---|---|---|---|---|---|
| `main` (local) | 2026-11-10 | Najdi | 125 | 524 | 31 | 15 behind `origin/main` |
| `origin/main` | 2026-11-16 | Hussein Najdi | 140 | 524 | 31 | Source of the WhatsApp reminders page and the therapist leads pipeline |
| `dev` (local = origin) | 2026-11-16 | Najdi | 127 | 524 | 30 | Content almost identical to `origin/main` |
| `play` (local) | 2026-11-01 | Najdi | 156 | 524 | 2 | Local differs from `origin/play` (1 each way) |
| `origin/play` | 2026-11-15 | ali | 156 | 524 | 2 | |
| `booking-appointment` (local) | 2026-11-01 | Najdi | 156 | 524 | 2 | Local is 1 ahead of origin (`1d60ebbc2`) |
| `origin/booking-appointment` | 2026-10-31 | Najdi | 155 | 524 | 1 | |
| `edit-bugs` (= origin) | 2026-10-11 | Najdi | 36 | 524 | 1 | |
| `whatsapp-meta` (= origin) | 2026-11-01 | Najdi | 101 | 524 | 7 | Meta Cloud API migration |
| `whatsapp-meta-only` (= origin) | 2026-11-04 | Najdi | 109 | 524 | 13 | `whatsapp-meta` plus hotfix and tests |
| `hotfix/subjective-save` (= origin) | 2026-11-04 | Najdi | 110 | 524 | 9 | Livewire hotfix |
| `backup/dev-local-2026-11-04` (local only) | 2026-11-04 | Najdi | 112 | 524 | 11 | Local backup of dev, not for merging |
| `origin/feat/react-frontend` | 2026-11-01 | ali | 128 | 524 | 24 | Earlier React tree in `resources/js/app`, not in HEAD |
| `origin/fix/ci-appointment-clock-zone` | 2026-10-25 | ali | 97 | 524 | 3 | CI fix plus base-image pull |
| `origin/fix/deploy-compose-run-flag` | 2026-10-15 | ali | 37 | 524 | 0 | Already fully in HEAD |
| `origin/fix/staging-compose-run-flag` (local = origin) | 2026-10-18 | ali | 39 | 524 | 0 | Already fully in HEAD |
| `origin/work/from-play` | 2026-11-20 | Najdi | 0 | 1 | 0 | HEAD is one unpushed commit ahead |

Only the branches with missing patches need a feature breakdown.

## 2. What each branch has that HEAD does not

### 2a. `origin/main` and `dev` (31 and 30 patch-missing)

Both carry nearly the same set. The one-commit difference is not isolated.

Oldest first, by feature:

**A. Therapist WhatsApp reminders page and log (Filament page + backend)**
- Reminder commits: `ce1ebe8cc` (reminders page with delivery states and date range), `29b941e92` (WhatsApp diagnostic command and services), `f2b12e3f1` (audit and regression test), `438bbafbf` and `21091516d` (console guard fixes), `b6a663643` (flaky test removed), `4d7b2e526` and `ead2b22e5` (tests), `6df8f7dd9` (dev-only demo seeder), `c4a0ca750` (compact admin WhatsApp rows).

**B. WhatsApp Meta Cloud API and sending safety**
- `d9255c94b` (Meta Cloud API: templates, webhook, appointment links, unified outbound log, default provider still twilio), `2622fa49c` (template checks, test-phone allowlist, bidi-safe parameters), `e512df8a3` (shared budget, deferral, quality alerts), `ee91205bf` (skip Lebanese landlines, log silent Meta webhook drops).

**C. Therapist leads pipeline**
- `d6378737c` (pipeline with import, export, bulk actions, stats), `ffc0900e5` (email and phone lists, details drawer), `48956d846` and `fd9b65659` are public 404 work (see E).

**D. Plan-gated physio nav upsell**
- `32e2ccb55` (lock plan-gated nav items behind an upsell dialog).

**E. Public 404 page and guest redirect**
- `fd9b65659` (role-aware 404 with fallback), `48956d846` (guests go back to the localized home).

**F. Injuries referral detail columns**
- `4aa8c470d`.

**G. Filament-only fixes**
- `185a2c831` (recent patients dropdown in Patients list), `2a6f7addd` (breakdown header decodes HTML entities), `4dd9d36cf` and `6d2655afd` (Subjective Info edits lost when phone is blank, Livewire 3.8.11).

**H. Infra, CI and repo hygiene**
- `47c4e09ea` (remove unused grep from settings.json), `5ad7ce7af` (CI fix, untrack SSR build output, drop React API test), `347869bfe` and `37e2ee2b8` (stop tracking dumps), `7493ae970` (CI AppointmentClock zone fix), `b018f888e` (pull fresh base images on deploy), `afb215882` (docs, **contains the production dump**, see Blockers).

Files touched by the 31 `origin/main` commits: 653 unique paths. By area: `app/Domains/Automation` 79, `app/Domains/Appointments` 78, `resources/views/filament` 56, `app/Domains/PublicIntake` 55, `resources/js/generated` 38, `tests/Feature/Domains` 30, `app/Domains/Patients` 24, `app/Domains/Therapists` 18, `app/Filament/Physio` 16, `app/Domains/Subscriptions` 11, `app/Console/Commands` 11, `app/Domains/Injuries` 6, `app/Http/Controllers` 6, migrations (12 files, section 5), `routes/web.php` and `routes/console.php` (new public routes and schedule entries), `config/` (12 files), `lang/` (`whatsapp.php`, `appointment_links.php`), `docs/temp` and `docs/najdi/audits`.

### 2b. `play` and `booking-appointment` (2 and 1 patch-missing)

Both branches are mostly already in HEAD. Their commit lists look large (156 ahead), but 130 of those are patch-equivalent to HEAD. The only patch-missing commits are `afb215882` (dump, see Blockers) and `1d60ebbc2` (stop tracking dumps, local only).

Nothing in `booking-appointment` is missing from HEAD in terms of commits. Online booking is already in HEAD: `app/Domains/Booking` has 177 files on HEAD (166 on the branch), `routes/booking.php` exists, and `BOOKING_*` env keys are in HEAD's `.env.example`. **Nothing from `booking-appointment` should go to `dev` or `main` until you say so**, and in any case there is nothing to bring.

### 2c. `whatsapp-meta` and `whatsapp-meta-only`

- `whatsapp-meta` (7 patch-missing): `d9255c94b`, `2622fa49c`, `e512df8a3` (the Meta migration), `37e2ee2b8` (dump untracking), `7493ae970` and `b018f888e` (ali's CI commits), and `afb215882` (the dump).
- `whatsapp-meta-only` (13 patch-missing): the seven above, plus `347869bfe` (dump untracking), `4d7b2e526` and `ead2b22e5` (tests), `5ad7ce7af` (CI), `4dd9d36cf`/`6d2655afd` (Livewire hotfix), and `185a2c831` (recent patients dropdown).

**The Twilio-to-Meta work lives on `whatsapp-meta` and `main`, not on `booking-appointment`.** The branch `booking-appointment` does not contain `d9255c94b` at all.

### 2d. `edit-bugs` (1 patch-missing)

- `3c8e9d26c` (Docker: imagick and gd jpeg/webp/freetype in the production image). HEAD's `Dockerfile` already has the same `libwebp-dev`, `libjpeg-dev` and `pecl install redis imagick` lines, so this is probably redundant. Verify the diff before porting.
- Exercise PDF is **already in HEAD**: `app/Domains/Exercises/Actions/ExportExerciseProgramAction.php`, `ExerciseProgramMediaService`, `ImagickExerciseFrameExtractor`, `ExerciseShareController`, `app/Http/Controllers/Exports/PhysioExportController.php`, and `resources/js/print/ExerciseProgram.tsx`. The enum `PhysioExportType::ExerciseProgramPdf` exists on HEAD.
- Exercise edit: 28 of 36 `edit-bugs` commits are already in HEAD by patch.

**Nothing material to bring from `edit-bugs`.**

### 2e. `hotfix/subjective-save` and `backup/dev-local-2026-11-04`

- `hotfix/subjective-save` (9): the Livewire hotfix (`6d2655afd`) and the whatsapp-meta set. Filament only, except the Meta commits, which belong to 2c.
- `backup/dev-local-2026-11-04` (11): a local snapshot of dev from 2026-11-04. Do not merge it. It only shows the state of dev on that day.

### 2f. `origin/feat/react-frontend` (24 patch-missing, ali)

This is an earlier React tree, in `resources/js/app`. HEAD's React tree is `resources/js/spa`, and the two share no paths. The branch contains the "Phase 5 SPA-only cutover", the removal of Filament and Livewire packages (`f7da9b783`, `0d80a9849`), Batch E to H pages and APIs, and `1c3e5d704` ("reminder timing and locations management to physio settings").

HEAD already has `settings/RemindersTab.tsx` and `settings/LocationsPanel.tsx`, so `1c3e5d704` is probably covered in `spa`. **Do not merge this branch.** Use it as reference only.

### 2g. `fix/*` branches

- `origin/fix/ci-appointment-clock-zone` (3): `7493ae970` (CI tz fix, **worth taking by cherry-pick**), `b018f888e` (base-image pull on deploy, worth checking against HEAD's deploy workflow), `afb215882` (**do not take**).
- `fix/deploy-compose-run-flag` and `fix/staging-compose-run-flag`: 0 patch-missing. Already in HEAD.

## 3. Specific checks

### 3.1 Appointments PDF export (day, week, month)

- **On `main`:** `app/Domains/Appointments/Actions/ExportAppointmentsDayPdfAction.php`, `...WeekPdfAction.php`, `...MonthPdfAction.php`. They render DomPDF Blade views at `resources/views/filament/physio/appointments/{day,week,month}-print.blade.php` (86 lines for day). The callers are `app/Domains/Exports/Actions/GeneratePhysioExportAction.php` (dependency injection) and `app/Domains/Exports/Enums/PhysioExportType.php` (cases `AppointmentsDayPdf`, `AppointmentsWeekPdf`, `AppointmentsMonthPdf`). Also `tests/Feature/Domains/Appointments/AppointmentClockEngineTest.php`.
- **Routes:** none specific. They are reached through the physio export flow.
- **On HEAD:** none of these files. The actions were removed in `7db208d85` ("Retire the day, week, and month appointment PDF exports.", 2026-11-03). `PhysioExportType` on HEAD still has `ExerciseProgramPdf`, which `main` lacks.
- **Type:** backend (actions, DomPDF) plus Blade print views. Not React. **Needs your decision** because HEAD retired this on purpose.

### 3.2 WhatsApp reminders page

- **Page (main):** `app/Filament/Physio/Pages/Reminders.php`, with `navigationLabel = 'WhatsApp reminders'`. Also `app/Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php`, `resources/views/filament/physio/pages/reminders.blade.php`, and `resources/views/filament/physio/pages/settings/partials/reminders-panel.blade.php`.
- **Sidebar entry:** the Physio Filament panel item "WhatsApp reminders" (`app/Providers/Filament/PhysioPanelProvider.php`).
- **Backend (main, not on HEAD):** `app/Domains/Appointments/Services/TherapistReminderLogService.php`, `Interface/Repositories/ITherapistReminderReadRepository.php`, `Services/WhatsAppReminderAdminService.php`, `Actions/PruneReminderMessageLogAction.php`, `app/Console/Commands/PruneWhatsAppReminderLogCommand.php`, `config/whatsapp_reminder_log.php`.
- **Jobs and schedule (main):** `theralink:prune-whatsapp-reminder-log` (`prune-whatsapp-reminder-log`) and `whatsapp:check-quality` (`whatsapp-check-quality`). HEAD already has `SendFixedTimeAppointmentRemindersCommand` and `send-fixed-time-appointment-reminders`.
- **Routes:** none for the reminders page itself (Filament).
- **React on HEAD:** no route in `resources/js/spa/router.tsx`, no sidebar item, no page. HEAD only has `settings/RemindersTab.tsx`, which is reminder settings, not the log page.
- **Verdict:** missing from React. The UI is Filament only. The backend (reminder log, delivery states, prune, quality check) is worth porting, and a React page has to be built.

### 3.3 Physio sidebar on `main` against the React shell on HEAD

Items on `main`'s physio panel (`app/Filament/Physio/Pages/` plus `Patients/Pages/`):

| `main` page | HEAD React route | Status |
|---|---|---|
| Dashboard | `/physio-dashboard` index | present |
| Appointments | `appointments` | present |
| Patients (list) | `patients` | present |
| Patient profile, medical history, subjective info | `patients/profile`, `patients/medical-history`, `patients/subjective-info` | present |
| Patient cases, case detail, case documents, appointment chain | `patients/cases`, `patients/case`, `patients/case-documents`, `patients/appointments` | present |
| Patient session detail | `patients/session` | present |
| Exercises, exercise details | `exercises`, `exercises/details` | present |
| Templates | `templates` | present |
| Analysis | `analysis` | present |
| My Income (`Finance/IncomeStatement`) | `income-statement` | present |
| Notifications | `notifications` | present |
| Subscription | `subscription` | present |
| Settings | `settings` | present |
| **WhatsApp reminders** (`Pages/Reminders.php`) | none | **missing** |

**Only the WhatsApp reminders page is missing from the React shell.** Caveat: the physio menu items are built server-side (`resources/js/spa/shells/shared/SidebarNavGroups.tsx` renders them). I checked the router and the Filament pages, not the server menu builder, so the menu's own entries are not confirmed.

### 3.4 Physio routes: `main` against HEAD

- `main` `routes/web.php` has 62 `Route::` lines. HEAD's has 26.
- **Main-only public and guest routes:** `/blog`, `/blog/{slug}`, `/blog/category/{slug}`, `/blog/feed`, `/blog-preview/{post}`, `/sitemap.xml`, `/llms.txt`, `/contact` (GET and POST), `/waiting-list` (POST), `/home`, `/about`, `/policies`, `/media/blog/...`, `/exercises` JSON, `/exercises/{exercise}/session-usage`, `/recent-patients` JSON, `/e/{token}` (exercise share), `/download`, `/media`, `/map/{code}`, `/contact/{code}`, `NotFoundFallbackController`, and a `{locale}` prefix group.
- **Partly on HEAD:** `AppointmentLinkController` (`app/Http/Controllers/PublicSite/`) exists on HEAD and `routes/booking.php` is on HEAD. I did not confirm that HEAD serves the same map and contact URLs.
- **Missing from HEAD:** the blog routes and the public-site routes that `main` serves from Blade (blog, contact, waiting list, sitemap). HEAD has `app/Domains/Blog` (34 files on HEAD, 32 on main), so the blog domain is there but the public routes were not confirmed.
- **Physio API:** `main` uses `physio-api` and `admin-api` prefixes in `web.php`. HEAD serves the physio API from `routes/api.php` (325 `Route::` lines). Not reconciled endpoint by endpoint.

### 3.5 Migrations on other branches and absent from HEAD

Present on `main` and `dev`, absent from HEAD (by filename):

| Migration | Table or column |
|---|---|
| `2026_11_01_000001_add_meta_columns_to_outbound_messages_table` | `outbound_messages`: `provider` (default twilio), `context_type`, `context_id`, `error_title`, `read_at`, index `outbound_messages_context_index` |
| `2026_11_02_000001_add_recipient_hash_to_outbound_messages_table` | `outbound_messages`: index `outbound_messages_created_recipient_index` on `created_at` and `recipient_hash` |
| `2026_11_02_000002_add_whatsapp_account_state_to_admin_settings_table` | `admin_settings`: `whatsapp_quality_rating`, `whatsapp_account_checked_at` |
| `2026_11_04_000001_add_can_edit_patient_identity_to_therapist_profiles_table` | `therapist_profiles`: `can_edit_patient_identity` boolean |
| `2026_11_04_100001_create_appointment_reminder_messages_table` | new table `appointment_reminder_messages` (`correlation_id` unique, and more) |
| `2026_11_04_100002_create_appointment_reminder_message_events_table` | new table `appointment_reminder_message_events` (`type`, `occurred_at`, `received_at`, error fields) |
| `2026_11_04_100003_create_appointment_link_clicks_table` | new table `appointment_link_clicks` (`purpose`, `user_agent_class`, `clicked_at`, indexes) |
| `2026_11_05_000001_add_detail_columns_to_outbound_messages_table` | `outbound_messages`: `error_message`, `error_details`, `pricing_category`, `billable`, `last_status_at` |
| `2026_11_05_000002_create_whatsapp_orphan_events_table` | new table `whatsapp_orphan_events` (`wamid`, `type`, `occurred_at`, error fields) |
| `2026_11_14_000001_add_therapist_appointment_index_to_appointment_reminder_messages_table` | index on `appointment_reminder_messages` |
| `2026_11_15_000001_add_pipeline_fields_to_therapist_leads_table` | `therapist_leads`: `type`, `city`, `region`, `instagram_handle`, `website`, and more |
| `2026_11_15_000002_add_email_to_therapist_leads_table` | `therapist_leads`: `email` |

`whatsapp-meta` and `whatsapp-meta-only` carry only the first three. `play`, `booking-appointment`, `edit-bugs`, `hotfix/subjective-save` and `feat/react-frontend` add no migrations that HEAD lacks. HEAD has its own `2026_10_*` migrations (for example `outbound_messages`, `blog_*`, `appointment_link_codes`), which are already in HEAD.

### 3.6 Config, env and scheduled commands

- **Config files on `main` but not on HEAD:** `config/appointments.php`, `config/physio.php`, `config/therapist_leads.php`, `config/whatsapp.php`, `config/whatsapp_reminder_log.php`, `config/not_found_page.php`. Also Filament and Livewire config (`filament.php`, `livewire.php`, `laralcn-ui.php`, `vendor-assets.php`, `cdn-resources.php`, `dompdf.php`). The last group is expected, since HEAD dropped Filament.
- **Env keys in `.env.example`:** `main` adds `FILTER_DEBUG_LOGGING`, `LOG_STACK`, `WHATSAPP_TEST_PHONES`. HEAD has keys `main` lacks: `BOOKING_*` (enabled, allowed countries, hash keys, manage token, OTP), `RENDERER_URL` and `RENDERER_TOKEN`, `RUM_LOG_DAYS`, `THERALINK_RUM_*`, `TURNSTILE_ENABLED`, `DB_STATEMENT_TIMEOUT`, `DB_IDLE_IN_TRANSACTION_SESSION_TIMEOUT`, `MESSAGE_CHANNEL`, `TWILIO_STATUS_CALLBACK_ENABLED`, `AVATARS_DISK`, `CSP_STRICT_REPORT_ONLY`, and the Twilio keys. `main` has a separate `env/` folder (`env/.env.example`, `env/.env.testing.example`) that HEAD does not. Note: `main`'s root `.env.example` lacks the Twilio and booking keys. I did not check whether `env/.env.example` is the intended source.
- **Scheduled commands on `main` but not on HEAD:** `theralink:sweep-overdue-appointments` (`sweep-overdue-appointments`), `whatsapp:check-quality` (`whatsapp-check-quality`), `theralink:prune-whatsapp-reminder-log` (`prune-whatsapp-reminder-log`), `clean-livewire-tmp` (Livewire, Filament-only, skip).
- **Scheduled commands on HEAD but not on `main`:** `booking-expire-requests` and `booking-purge-request-data` (online booking, not on `main`).
- **Artisan commands on `main` but not on HEAD:** `SweepOverdueAppointmentsCommand`, `WhatsAppCheckQualityCommand`, `PruneWhatsAppReminderLogCommand`, `WhatsAppBackfillLogCommand`, `WhatsAppCheckTemplatesCommand`, `WhatsAppDiagnoseCommand`, `WhatsAppTestTemplateCommand`, `BackfillCaseReferralDataCommand`, `BackfillNameMetaphoneCommand`, `BackfillPhoneNormalizedCommand`, `EncryptExistingPatientData` (check before porting this one: it touches patient data), `MigratePhoneToUsers`, `MaintenanceModeCommand`, and others.

### 3.7 Online booking and the Twilio-to-Meta migration on `booking-appointment`

- **Online booking:** already in HEAD. HEAD has `app/Domains/Booking` (177 files), `routes/booking.php`, `SendBookingConfirmedWhatsAppJob`, `RecordFailedBookingConfirmationListener`, and `BOOKING_*` env. `booking-appointment` has no commits HEAD lacks, apart from the dump-related pair.
- **Twilio-to-Meta:** **not on `booking-appointment`.** `d9255c94b` is not an ancestor of that branch. The migration lives on `whatsapp-meta` (commits `d9255c94b`, `2622fa49c`, `e512df8a3`) and on `main` and `dev`.
- **Already in HEAD:** `app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php`, the Meta route at `routes/web.php:99` (`webhooks/meta/whatsapp`), `META_WA_*` keys in `.env.example`, `WHATSAPP_PROVIDER` (default twilio). HEAD has its own Meta webhook, so the `main` version is not a clean replacement. The Twilio file count is 30 on HEAD and 7 on `main`.

### 3.8 Exercise PDF and exercise edit on `edit-bugs`

- **Exercise PDF:** already in HEAD (see 2d). Nothing to bring.
- **Exercise edit:** 28 of 36 `edit-bugs` commits are already in HEAD by patch. Nothing material is missing.
- **`edit-bugs` path differences:** the tree differs from HEAD in 769 `resources/js/spa` paths, but that reflects HEAD's SPA being newer than `edit-bugs`, not missing work. Confirm before dismissing, since path-level differences are not commit-level differences.

## 4. The other direction: what HEAD has that `dev` and `main` do not

- **React SPA:** `resources/js/spa` (router, pages, shells, components). Not on `main` or `dev`.
- **No Filament:** HEAD has no `app/Filament` tree. `main` has `app/Filament/{Admin,Physio,Patient}` and `app/Providers/Filament`. HEAD also dropped `resources/views/filament` and the Livewire and Filament config.
- **Online booking:** `app/Domains/Booking` (177 files), `routes/booking.php`, booking env keys, booking schedule jobs. Not on `main`.
- **Renderer and print:** `resources/js/renderer`, `resources/js/print` (React print templates: `ExerciseProgram`, `CaseReport`, `PatientCaseReport`, `PatientRecord`, `PatientSessionReport`, `TherapistExportCaseReport`, `IncomeStatementReport`, `AnalyticsReport`), `config/renderer.php`, and `RENDERER_*` env.
- **Public site in React:** `resources/js/site`. Not on `main`.
- **Infrastructure:** `app/Core/Database/PostgresStatementTimeout.php`, `THERALINK_RUM_*`, Turnstile, `DB_STATEMENT_TIMEOUT`.
- **Commit gap:** HEAD is 524 commits past the merge base, and `main` is 125 commits ahead of HEAD (about 31 patch-missing).

## 5. Conflict preview

Command: `git merge-tree --write-tree HEAD <branch>`. This does not change the working tree. It reads committed HEAD only, so uncommitted files are never part of it.

| Branch | Clean? | Conflicting paths | Overlap with uncommitted changes |
|---|---|---|---|
| `origin/main` | No | 1502 | 0 |
| `dev` | No | 1502 | 0 |
| `play` | No | 1654 | 0 |
| `origin/booking-appointment` | No | 1654 | 0 |
| `edit-bugs` | No | 228 | 0 |
| `origin/whatsapp-meta` | No | 1297 | 0 |
| `origin/whatsapp-meta-only` | No | 1420 | 0 |
| `origin/feat/react-frontend` | No | 820 | 0 |
| `origin/fix/ci-appointment-clock-zone` | No | 1174 | 0 |

**No branch merges cleanly.** Most of these paths are Filament modify/delete pairs, which keep HEAD's deletion. Cherry-picking the small backend commits will have far fewer conflicts than these counts suggest.

**Overlap with your uncommitted changes:** 0. I also checked whether each branch touches any of your uncommitted paths (`git diff --name-only e266e62fb <branch>`), and none does. `feat/react-frontend` uses `resources/js/app`, which is separate from your `resources/js/spa`. Your uncommitted files and untracked directories (`resources/js/spa/components/common/appointments/`, `.../exercises/`, `resources/lang-parts/`, `docs/najdi/audits/case-detail-readability-recon.md`, `docs/najdi/translations.md`) do not appear in any branch's diff.

## 6. Recommendation (recommend only, nothing done)

### 6a. Feature table

| Feature | Source branch | Type | Needed for the React redesign | How to bring it | Conflict risk |
|---|---|---|---|---|---|
| CI tz fix (`AppointmentClock` zone assertion) | `origin/fix/ci-appointment-clock-zone` | backend, tests | yes | cherry-pick `7493ae970` | low |
| Migrations for reminder log, outbound messages, orphan events, appointment link clicks | `main` (also `whatsapp-meta` for the first three) | backend | later (needed with reminders) | port the migration files, check the table names against HEAD | low (new files), medium for `outbound_messages` alterations |
| Meta sending safety layer (budget, deferral, quality alerts) and template checks | `whatsapp-meta` / `main` (`e512df8a3`, `2622fa49c`) | backend | yes (messaging is in the React flows) | port by hand; HEAD already has its own Meta webhook, so diff against it first | high (shared Automation files) |
| Meta Cloud API commit `d9255c94b` | `whatsapp-meta` / `main` | backend | yes, as part of the above | port by hand, not cherry-pick | high |
| Skip Lebanese landlines and log silent Meta webhook drops (`ee91205bf`) | `main` | backend | yes | cherry-pick if it applies cleanly, else by hand | medium |
| Therapist WhatsApp reminders: log, read repository, admin service, prune command, config | `main` | backend (plus a new React page) | later | port the backend by hand; build a new React page. Do not port `Filament/Physio/Pages/Reminders.php` | medium |
| Therapist reminders page UI (React) | none (must be built) | frontend | later | build from `main`'s Filament page as a reference, matching the design | n/a |
| Therapist leads pipeline (import, export, stats, email, phone lists) | `main` (`d6378737c`, `ffc0900e5`) | backend (domain already in HEAD) | later, only if the admin side is in the React plan | port the domain actions by hand; skip the Filament page | medium |
| Appointments PDF export (day, week, month) | `main` (`ExportAppointments*PdfAction`, DomPDF Blade views) | backend, Filament view | no, unless you reverse `7db208d85` | restore only if you decide to, from `main`'s action files. Ask first | low to restore, but a product decision |
| Plan-gated nav upsell (`32e2ccb55`) | `main` | Filament only | no for the Filament UI. Whether the React shell gates plan-locked nav items is not confirmed (`app/Core/Spa/PhysioFeatureLock.php` is on `main`, not on HEAD) | skip the UI. Check the React plan-gate behavior separately | n/a |
| Public 404 and guest redirect (`fd9b65659`, `48956d846`) | `main` | both | later (check the public site plan) | port by hand if the public site is in scope | low |
| Injuries referral columns (`4aa8c470d`) | `main` | backend and migration | check (data model) | cherry-pick after checking what HEAD already has | medium |
| Livewire hotfix for Subjective Info (`6d2655afd`) and recent patients dropdown (`185a2c831`) | `hotfix/subjective-save`, `main` | Filament only | no | skip | n/a |
| Breakdown header decoding (`2a6f7addd`) | `main` | Filament only | no | skip | n/a |
| Docker imagick and gd (`3c8e9d26c`) | `edit-bugs` | infra | probably already in HEAD | diff `Dockerfile` first; likely skip | low |
| Deploy base-image pull (`b018f888e`) | `origin/fix/ci-appointment-clock-zone` | infra | check against HEAD's deploy workflow | cherry-pick if HEAD lacks it | low |
| Untrack dumps and `.gitignore` (`347869bfe`, `37e2ee2b8`, `1d60ebbc2`) | `main`, `play`, `booking-appointment` | repo hygiene | yes | cherry-pick, **but only after `afb215882` is dealt with** | low |
| `afb215882` ("soem docs") | `main`, `dev`, `play`, `booking-appointment`, `whatsapp-meta` | **contains production dump** | no | **do not take**. If you want its docs changes, hand-copy them | n/a |
| React SPA earlier tree, batches E to H, Phase 5 cutover | `origin/feat/react-frontend` | frontend | no (HEAD's `spa` supersedes it) | reference only | n/a |
| Online booking | `booking-appointment` | both | already in HEAD | nothing to bring | n/a |

### 6b. Suggested order

1. **Decide on the dump first (blocker).** Decide whether to rewrite the `origin/*` branches, or exclude `afb215882` from every cherry-pick list.
2. Cherry-pick the CI tz fix `7493ae970` onto HEAD, after checking it applies.
3. Check whether HEAD's deploy workflow already pulls base images. Cherry-pick `b018f888e` only if it does not.
4. Cherry-pick the repo-hygiene commits (`347869bfe`, `37e2ee2b8`) only after step 1.
5. Port the backend migrations that the Meta and reminder work needs, one migration at a time, verifying table names and indexes against HEAD.
6. Port the Meta sending safety layer and template checks by hand. Diff against HEAD's Meta webhook controller first.
7. Port the therapist reminders backend (log, read repository, admin service, prune command). Then build a React reminders page to match the design.
8. Decide on the leads pipeline and the appointment PDF. Both need your product call.

### 6c. Standing rules applied

- **Never push to `main`.** Nothing here pushes.
- **Never merge `play` into `dev`.** `play` contributes two commits, which are not needed.
- **Each feature branch is merged into each branch separately.** Nothing here is merged.
- **Nothing from `booking-appointment` goes to `dev` or `main` until you say so.** It has nothing HEAD lacks, apart from the dump pair.
- **Do not merge `main` wholesale.** That brings Filament back. Port backend pieces only, as the table shows.

## 7. What I could not determine

- **Server-built physio menu:** the sidebar comparison (3.3) uses the router and the Filament pages. The menu builder on the server was not read.
- **Public-site routes on HEAD:** whether HEAD serves the blog, contact, waiting-list and `/map/{code}` and `/contact/{code}` URLs. The blog domain and `AppointmentLinkController` are on HEAD, but I did not confirm the route wiring.
- **`dev` versus `origin/main`:** the patch-missing sets differ by one commit. I did not isolate it.
- **`.env` source of truth:** `main` has both a root `.env.example` (missing Twilio and booking keys) and an `env/` folder. I could not tell which is current.
- **Patch-id matching is not proof of equality.** A commit HEAD carries under another hash may still differ in content (the Meta controller is an example). Each port needs a file-level diff.
- **Conflict counts are path counts, not content conflicts.** Most are Filament deletions.
- **Who can read the dump:** the dump is on `origin/*` refs. I cannot tell from git who has access to the remote, or whether it has been mirrored anywhere else.
- **Local versus remote drift:** I did not decide which side of `main`, `play` and `booking-appointment` to trust. The table shows both.
- **`backup/dev-local-2026-11-04`** is local only. I did not look for its contents beyond the commit list.

## 8. Uncommitted work (not touched)

Your working tree has 21 modified or deleted tracked files and 5 untracked paths (plus this report, which is new). None of them overlaps with any branch's changed paths (section 5). They are listed in `git status` at the start of the session, and they are not part of this recommendation.
