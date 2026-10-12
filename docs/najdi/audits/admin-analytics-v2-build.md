# Admin Analytics v2: build summary

Date: 2026-10-12 · Branch: `play` (main checkout only; `.worktrees/play-analytics` was not touched) · Nothing is committed.

This covers Phase 2A step 3 and the full page build. It replaces the planned `admin-analytics-v2-phase-2a.md`, so the 2A findings you asked for are in section 6.

## 1. Result

- Full Pest suite, run twice in the `pest-sockets` image (`php artisan test --parallel --processes=4 --exclude-testsuite=Browser`): **run 1: 4430 passed, 8 skipped, 1 failed (18026 assertions); run 2: 4429 passed, 8 skipped, 2 failed (18007 assertions).**
- `PanelNavigationSearchIndexBuilderTest` ("physio sidebar pages without patient detail routes", finds a "Templates" item) failed in both runs and fails the same way on the untouched baseline. `EditTemplateResponsesTest` was run five times on the clean baseline (**1 pass, 4 failures**) and five times with this work (**2 passes, 3 failures**); its response-pagination assertion is pre-existing and flaky, and did not fail more often with this work.
- Not verified in a browser. The page renders in Livewire tests and every Blade view compiles (`view:cache`), but nobody has looked at the charts or the layout on screen, in dark mode, or on a phone.
- **Correction (2026-10-12):** the dev database (`therapist`) *was* migrated. All six `2026_10_12_00000x` migrations are in batch 24 of its `migrations` table (Postgres file times 09:19 UTC, during the first build session, from a `php artisan migrate` run in the app container, whose `DB_DATABASE` is `therapist`). Batch 24 also contains the older `2026_10_08_000001_add_status_to_templates_table` and `2026_10_09_000001_add_allows_repeat_to_templates_table`. The migrations are additive and no existing row changed. They are kept. The earlier claim that they ran only on the test database was wrong. Migration `2026_10_12_000007` (below) has **not** run on the dev database.

## 2. Decisions that differ from the brief

1. **`appointment_schedules.status_source` does not exist.** It was added on 2026-09-27 and dropped again by `2026_09_29_000001_drop_appointment_confirmation_columns.php` when the "Unconfirmed" idea was removed. Therapist-confirmed vs auto-completed is therefore derived from `appointment_status_events.source` of the latest `completed` transition (`therapist` = confirmed; `system`, `import`, or no event = auto-completed). Events exist only from 2026-09-27, so older completed rows read as auto-completed, and the sessions chart marks that date. If you want the column back, say so; it is a product decision someone already reversed.
2. **Revenue strip added.** The brief's layout has no revenue. Removing it would have dropped what the page showed before, so a slim per-currency strip sits under the two KPI rows (gross paid, change, average per paying therapist, refunded). It is one `@if` block in `analytics.blade.php` and one `revenue` key in `AdminOverviewAnalyticsService`; delete both to remove it.
3. **Beirut DST.** The repeated hour is 23:00 to 24:00 on Saturday 24 October 2026 (clocks go back at 00:00 on Sunday 25 October), not 00:00 to 01:00. Section 6.4.
4. **Paying** needs a paid, non-demo payment on the therapist's latest plan-bearing subscription. Admin "manual days" subscriptions have `plan_id` null, so the plan and payment facts come from the latest subscription that has a plan, while status and the grace flag come from the latest subscription overall. A paid therapist who later gets a manual extension stays paying. A therapist on an automatic-grace subscription is never paying.
5. **Never activated** (attention reason 5) means: subscribed, not (claimed account and first patient and first appointment), and created 7 or more days ago.
6. **Activity history** (`user_daily_activity`) records therapists only, not patients or admins, to keep the table small.
7. **Segments**: Power needs 10 or more completed sessions per week averaged over the period, counted up to today.
8. **Subscription status donut** slices are disjoint: expiring (0 to 30 days) wins over trial, paying and complimentary; in-grace and cancelled-in-period are not subscribed. The centre shows subscribed therapists.
9. **State comparisons** (subscribed, paying, trials, in grace) compare against the nightly snapshot of the last day of the previous period. Until snapshots exist the change badge and sparkline are omitted. Event metrics (new therapists, new patients, sessions, cases, WhatsApp, AI) compare live.
10. **New patients** counts an account in the bucket of its first link to any therapist (platform view) and rows when one therapist is selected. Cumulative patients uses the same rule with a baseline of accounts first linked before the period.
11. **WhatsApp**: "sent" is a message accepted by Twilio; "failed" includes sends Twilio rejected. Before `outbound_messages` has data, sent and failed come from the audit log (reminders and activation only).
12. Single-series charts (funnel, histograms, weekly area, top therapists) keep a one-entry legend.

## 3. Migrations (all additive; none changes an existing row)

| File | Does |
|---|---|
| `2026_10_12_000001_add_admin_analytics_foundation_indexes.php` | Indexes: `subscriptions (therapist_id, created_at DESC, id DESC)`, `appointment_schedules (therapist_id, created_at)`, `patients (therapist_id, created_at) WHERE deleted_at IS NULL`, `injuries (therapist_id, created_at)`, `case_agent_brief_requests (created_at)`. `IF NOT EXISTS` throughout. |
| `2026_10_12_000002_create_user_daily_activity_table.php` | New table `user_daily_activity`: unique `(user_id, activity_date)`, index `(activity_date)`. |
| `2026_10_12_000003_add_converted_user_id_to_therapist_leads_table.php` | Nullable FK `therapist_leads.converted_user_id` (null on delete) plus index. |
| `2026_10_12_000004_add_is_grace_to_subscriptions_table.php` | `subscriptions.is_grace boolean default false`. Old rows keep false. |
| `2026_10_12_000005_extend_admin_analytics_daily_snapshots_table.php` | 20 new columns on `admin_analytics_daily_snapshots`: `state_captured`, `complimentary`, `in_grace`, `expiring_7`, `expiring_30`, `cancelled`, `seen`, `new_patients`, `cases_opened`, `sessions_confirmed/auto/missed/cancelled`, `wa_sent/delivered/failed`, `wa_by_template`, `ai_requests/failed/tokens`. Existing rows get zero or false and `state_captured = false`. |
| `2026_10_12_000006_create_outbound_messages_table.php` | New table `outbound_messages` (therapist, user, template key, unique provider SID, status, sent/delivered/failed timestamps). |

### Manual steps on the VPS

Before deploying, run `free -h` on the VPS and confirm it has enough available memory for Redis's 256 MB ceiling. The Redis container restarts during deploy so the new memory settings take effect.

1. Deploy the code, then `php artisan migrate --force`. The index migration builds six indexes with a normal `CREATE INDEX` (not concurrent); on large tables run it in a quiet period.
2. `php artisan config:clear` (new `services.twilio.status_callback_enabled`).
3. Leave `TWILIO_STATUS_CALLBACK_ENABLED=false` until you are ready. To turn on delivery receipts: set it to `true`, run `config:clear`, and make sure the public URL `https://<host>/webhooks/twilio/status` is reachable. The route verifies `X-Twilio-Signature` using `TWILIO_AUTH_TOKEN`, so the URL Twilio signs must equal the URL the app sees (trusted proxy headers are already configured).
4. Nothing to start for snapshots: the existing 00:10 Beirut schedule now writes the wider snapshot. The first state-based sparkline appears the morning after deploy.
5. Optional, after review, never automatic:
   - `php artisan theralink:backfill-therapist-lead-links --dry-run`, then without `--dry-run`. Links leads to therapists by phone and never overwrites a link.
   - `php artisan theralink:backfill-admin-analytics-snapshots --from=2026-09-01 --dry-run`, then without it. Recomputes event columns only; state columns are never backfilled and such rows keep `state_captured = false`.
   Neither command was run.
6. Restart queue workers so they pick up the new `WhatsAppChannel` and `MessageData`.

Test environment note: the app container lacks the sockets extension, so the test runs documented here used the `pest-sockets` image. The app image was intentionally not changed as part of this work.

## 4. Files

### New

Core
- `app/Core/Analytics/DTO/AnalyticsPeriod.php`: shared period (Beirut bounds, storage-zone bounds, calendar-aware previous period, `effectiveTo`, bucket sizing day up to 31 days, week up to 6 months, month above, zero-fill that stops at now).
- `app/Core/Analytics/Support/AnalyticsPeriodResolver.php`: single resolver, no database access.
- `app/Core/Analytics/Support/AnalyticsBuckets.php`: SQL bucket keys, zero-fill, cumulative, percent change.

Analytics domain (`app/Domains/Analytics/Admin/`)
- Interfaces: `IAdminTherapistFactsRepository`, `IAdminTherapistAnalyticsRepository`, `IAdminPatientAnalyticsRepository`, `IAdminSessionAnalyticsRepository`, `IAdminMessagingAnalyticsRepository`, `IAdminAiAnalyticsRepository`, `IAdminSubscriptionAnalyticsRepository`, `IAdminAnalyticsSnapshotRepository`, `IUserDailyActivityRepository`.
- Repositories: `AdminTherapistFactsRepository`, `AdminTherapistAnalyticsRepository`, `AdminPatientAnalyticsRepository`, `AdminSessionAnalyticsRepository`, `AdminMessagingAnalyticsRepository`, `AdminAiAnalyticsRepository`, `AdminSubscriptionAnalyticsRepository`, `AdminAnalyticsSnapshotRepository`, `UserDailyActivityRepository`.
- Services: `AdminOverviewAnalyticsService` (two KPI rows, revenue strip), `AdminPatientAnalyticsService` (growth), `AdminSubscriptionAnalyticsService` (status donut), `AdminTherapistAnalyticsService` (funnel, segments, histograms, top, attention), `AdminSessionAnalyticsService` (sessions, heatmap), `AdminMessagingAnalyticsService` (WhatsApp and AI).
- Actions: `RecordUserDailyActivityAction`.
- Support: `AdminAnalyticsDefinitions` (constants and rules only; replaces `AdminAnalyticsDefinitionsService`), `AdminAnalyticsTime`, `AdminKpiCard`.

Automation, leads, UI, commands
- `app/Domains/Automation/Models/OutboundMessage.php`, `Interface/Repositories/IOutboundMessageRepository.php`, `Repositories/OutboundMessageRepository.php`, `Actions/ApplyTwilioStatusCallbackAction.php`, `Support/WhatsAppTemplateKey.php`, `Policies/OutboundMessagePolicy.php` (required by the "Models need Policies" architecture test).
- `app/Http/Controllers/Webhooks/TwilioStatusCallbackController.php`.
- `app/Domains/PublicIntake/TherapistLeads/Listeners/LinkTherapistLeadOnTherapistCreatedListener.php`.
- `app/Console/Commands/BackfillAdminAnalyticsSnapshotsCommand.php`, `BackfillTherapistLeadLinksCommand.php`.
- `app/Filament/Concerns/HasAnalyticsPeriod.php`.
- `resources/views/components/admin/analytics-card.blade.php`, `resources/views/filament/admin/pages/analytics/{kpi-row,rows-charts,switcher,scripts}.blade.php`.
- The six migrations in section 3.

Tests
- `tests/Support/admin-analytics-fixtures.php`, `tests/Unit/Core/Analytics/AnalyticsPeriodResolverTest.php`, `tests/Unit/Domains/Analytics/Admin/AdminAnalyticsTimestampWindowTest.php`, `AdminAnalyticsSectionsTest.php`, `tests/Feature/Domains/Analytics/AdminAnalyticsCaptureTest.php`, `tests/Feature/Domains/Automation/OutboundMessageLoggingTest.php`.

### Changed

- AI Usage: `app/Core/AgenticAi/DTO/AiUsageFilterData.php`, `Repositories/CaseAgentBriefRequestRepository.php`, `Services/AiUsageAdminService.php`. It now uses `AnalyticsPeriod`; future days are no longer plotted; an invalid unapplied custom range falls back to the pill period instead of throwing.
- Analytics: `app/Filament/Admin/Pages/Analytics.php` (rewritten; no queries), `resources/views/filament/admin/pages/analytics.blade.php` (rewritten), `Services/AdminAnalyticsService.php` (now builds the period and serves cached sections), `Services/AdminAnalyticsSectionCache.php` (configured cache store instead of hard-coded Redis; lock and jitter kept; key prefix `admin-analytics:v3`), `Repositories/AdminAnalyticsRepository.php` (filter options only), `Interface/Repositories/IAdminAnalyticsRepository.php`, `Actions/CaptureAdminAnalyticsDailySnapshotAction.php`, `Actions/ExportAdminAnalyticsAction.php` (KPI rows plus a block per chart), `DTO/AdminAnalyticsExportData.php`, `Models/AdminAnalyticsDailySnapshot.php`, `app/Domains/Exports/Actions/GenerateAdminExportAction.php`, `app/Http/Controllers/Exports/AdminExportController.php` (legacy `weekly|monthly|yearly` presets no longer accepted), `app/Providers/AnalyticsServiceProvider.php` (all bindings).
- Capture: `app/Core/Auth/Middleware/RecordUserLastSeen.php` (daily activity, only on the existing 2-minute write), `app/Domains/Automation/Channels/WhatsAppChannel.php`, `DTO/MessageData.php`, `AutomationServiceProvider.php`, the three senders that now pass a therapist (`AppointmentReminderService`, `SubscriptionExpiryService`, `SendTherapistActivationMessageAction`), `app/Domains/Subscriptions/{Models/Subscription,DTO/AssignManualDaysSubscriptionData,Services/TherapistSubscriptionAssignmentService,Services/SubscriptionExpiryService}.php`, `app/Domains/PublicIntake/TherapistLeads/{Models/TherapistLead,Repositories/TherapistLeadRepository}.php`, `app/Providers/AppServiceProvider.php` (lead listener and policy), `routes/web.php`, `bootstrap/app.php` (CSRF exception for `webhooks/twilio/*`), `config/services.php`, `.env.example`.
- Storage display (B, KB, MB, GB, one decimal): `app/Core/Support/ByteFormatter.php` (new `compact()`), `StorageService.php`, `TherapistUsageFormatter.php`, `AdminDashboardMetricFormatter.php`, `Dashboard.php` (label keys only), and views `dashboard.blade.php`, `storage.blade.php`, `physio/.../profile-panel.blade.php`.
- Dead code removed: `BustAdminBillingCacheListener` line for the dead key, `CACHE_PREFIX`, `inactiveTrials`, unused export DTO fields, hard-coded cache label, legacy preset mapping.
- Tests updated for the new shapes: `AdminAnalyticsSnapshotTest`, `AdminAnalyticsDateRangeTest`, `AdminAnalyticsDefinitionsTest`, `AdminAnalyticsServiceTest`, `ExportAdminAnalyticsActionTest`, `AnalyticsPageTest`, `AiUsageAdminServiceTest`, `AdminExportQueueTest`, `DirectExportTest`.

### Deleted

`AdminAnalyticsFilterData`, `AdminAnalyticsDateRangeResolver`, `AiUsageDateRangeResolver`, `AdminAnalyticsDefinitionsService` (moved to `Support/AdminAnalyticsDefinitions`), `AdminAnalyticsOverviewRepositoryTest` (replaced by `AdminAnalyticsSectionsTest`).

### Kept as asked

`admin_analytics_daily_snapshots` and its model (now read for state sparklines), `DeadVendorAssetGuardTest` (unchanged), Chart.js.

## 5. How it is built

- Page: `Analytics` holds only filter state (`HasAnalyticsPeriod`) and a `ready` map. Nine sections (`kpi_primary`, `kpi_secondary`, `growth`, `engagement`, `sessions`, `distributions`, `usage`, `top`, `attention`) each load through their own `loadSection()` call, one request after another so rows appear as they finish. Each section is cached 120 s (plus jitter, with the existing lock) per section and period fingerprint via `AdminAnalyticsService::section()`.
- Layer chain: Page -> `AdminAnalyticsService` -> six area services -> interface-bound repositories. All SQL is in repositories. Definitions are constants in `AdminAnalyticsDefinitions`; the SQL form of the same rules lives in `AdminTherapistFactsRepository::flags()`.
- Charts: Chart.js through `<x-chart-js-script>`, data in one JSON `<script>` per section, drawn by `scripts.blade.php`. Colours come from `--aa-*` tokens on `.admin-analytics`, with a dark set. The heatmap is HTML with a visually hidden table. Switchers (WhatsApp group, top measure) are buttons on wide screens and a select on narrow ones and switch client-side. Clicking a status-donut slice or legend item filters the Needs attention table in the browser.
- Export: `AdminAnalyticsService::exportBlocks()` returns every section's export blocks; the queued CSV writes KPI rows (value, previous, change) and a titled block per chart, through `SpreadsheetFormulaGuard`.

## 6. 2A findings

### 6.1 T1 confirmed and fixed (analytics code)

Timestamp columns (`patients`, `payments`, `audit_logs`, and the others checked) are `timestamp without time zone`, the database session zone is UTC, and the app stores Beirut wall-clock time. The old code bound UTC instants, shifting every event window by 2 to 3 hours. `AnalyticsPeriod::storageFrom()/storageTo()` now bind Beirut wall-clock instants. `AdminAnalyticsTimestampWindowTest` keeps all four boundary cases (23:30 the day before, 00:30, 23:30 last evening, 00:30 after) and passes. The snapshot job had the same flaw and is fixed.

### 6.2 Same pattern outside analytics (not fixed, per your instruction)

Search: `->utc()`, `setTimezone('UTC')`, `now('UTC')`, `createFromTimestamp*`, and UTC-zoned Carbon in `app/`. Hits and verdict:

| File and line | What it does | Verdict |
|---|---|---|
| `app/Domains/Appointments/Actions/RearmTherapistUpcomingRemindersAction.php:50,107,183` | `$now->utc()->subDay()->toDateString()` as a lower bound on `appointment_schedules.date` | Binds a **date string** with a deliberate one to two day margin; not the timestamp bug |
| `app/Domains/Appointments/Actions/QueueFixedTimeAppointmentRemindersAction.php:137-138` | `->utc()->subDay()/addDay()->toDateString()` as bounds on `date` | Same as above |
| `app/Domains/Appointments/Services/AppointmentClock.php:196` | Naive wall clock parsed as UTC to get a timestamp for arithmetic | Not bound to a column |
| `app/Filament/Physio/Pages/Appointments.php:382` | FullCalendar wall-clock coercion | Not bound to a column |
| `app/Core/Auth/Models/Session.php:44` | Compares epoch integers | Not a timestamp column |
| Export jobs (`GenerateAdminExportJob.php:64`, `GenerateTherapistExportJob.php:81`, `GeneratePhysioExportJob.php:64`) | Label " UTC" appended to `expires_at->format(...)` | **Display bug, worth a look:** `expires_at` is app-zone wall-clock time, so the text says UTC for a Beirut time |

No other place binds a UTC Carbon to a `timestamp without time zone` column. This was a text search of the app, not a runtime audit; instants built by other means (`AppointmentClock::startAt()`, queue delay maths) were not traced to their SQL.

### 6.3 Storage counter drift (separate finding, not fixed)

On the dev database `therapist_profiles.storage_used_bytes` sums to 4,065 bytes (one therapist) while the `file_usage` ledger holds 3 rows totalling 12,195 bytes for that same therapist. The counter undercounts the ledger by 8,130 bytes. Quota enforcement (`StorageRepository` reservation SQL and `UploadGuard`) relies on the counter, so a therapist can use more than their quota allows. `ReconcileStorageUsage` (scheduled) should repair it, but it skips a therapist with a pending reservation, and nothing was run here. The nightly snapshot's `storage_bytes` reads the ledger, not the counter. The "0 MB" display is explained by tiny data plus one-decimal MB formatting; sizes now adapt.

### 6.4 DST treatment of the repeated hour

Wall-clock storage repeats an hour at the October change. For Beirut in 2026 it is **23:00 to 24:00 on Saturday 24 October** (tz data: transition at 2026-10-24 21:00 UTC; the spring change on 29 March skips 00:00 to 01:00). How the windows treat it:

- Window boundaries are local midnights built from calendar dates, so a boundary is never inside the repeated hour. Rows in the repeated hour carry identical wall-clock strings but fall on the same date (24 October), so they land in the right day bucket and the right period. The window 20 to 27 October is 169 hours long; the test asserts it.
- The previous period is built from dates (7 days before), not by subtracting seconds, so it is always on calendar midnights across both DST changes (T4). `AnalyticsPeriodResolverTest` covers 26 October to 1 November (previous period contains the change) and the spring change.
- Rows within the repeated hour cannot be ordered against each other by their timestamp alone. Nothing here depends on that ordering. Hour-of-day charts built from `created_at` would count that 23:00 hour twice; the session heatmap uses appointment `time`, which is practice wall-clock and unaffected.
- On 29 March local midnight does not exist; the boundary is the next valid instant (01:00) and no row can have a wall-clock time in the skipped hour.

### 6.5 Other findings

- `PatientFactory` creates an extra therapist profile on every call, even when `therapist_id` is passed (its definition evaluates `TherapistProfile::factory()->create()` eagerly). That polluted therapist counts in tests; the new tests use `aaPatient()` instead. Worth fixing in the factory.
- The delivered line on the WhatsApp chart stays "not tracked" until `TWILIO_STATUS_CALLBACK_ENABLED=true` and receipts arrive.
- The storage numbers in this document come from the local development database only. Production was not reachable and was not touched.

## 7. Open points for you

1. Check the page on screen (light and dark, phone, tablet). I could not.
2. Decide whether to keep or remove the revenue strip (section 2, item 2).
3. Confirm the `status_source` workaround (section 2, item 1), or bring the column back.
4. Decide whether to fix the " UTC" label on export expiry times and the `PatientFactory` side effect.
5. Delete `.worktrees/play-analytics` when ready (it has no commit that is not on `play`).


## 8. Fix pass and "When therapists use TheraLink" (2026-10-12)

Nothing is committed. No command that writes to the dev database was run in this pass; all tests and screenshots use the test database.

### 8.1 Safety

- **Test database guard moved before boot.** `tests/Pest.php` calls `assertSafeTestDatabase()` (`tests/Support/assert-test-database.php`) before any app boot or `RefreshDatabase` migration. The effective database name must end in `_test`, `_testing` or `_testing_iso` (the Browser isolation DB); `therapist` and anything else throws. Covered by `tests/Unit/Core/Testing/TestDatabaseGuardTest.php`. The old guard in `tests/TestCase.php` ran after `migrate:fresh` and is kept as a second line.
- The "Analytics Therapist 1 to 8" and "Analytics Patient 1 to 20" users on the dev database come from `database/seeders/DemoAdminAnalyticsSeeder.php` (a manual `db:seed`). They were kept.

### 8.2 Data bugs

1. **Paying vs revenue.** All 22 payments on the dev database have `payment_provider = 'demo'`. The 540.00 USD was payments 21 (180, 27 Sep) and 22 (360, 3 Oct) in the 30-day window. Paying = 0 was correct; revenue and refunds included demo payments. `AdminSubscriptionAnalyticsRepository::revenue()` and `refunds()` now apply the same exclusion as the paying definition (null or non-`demo` provider). The average per paying therapist is `null` when no therapist paid; the page shows "No paying therapists in this period".
2. **Status donut.** Slices now partition the subscribed therapists exactly (only subscribed rows are counted; auto-grace stays in, post-expiry grace and cancelled are out). Cancelled in the period is returned as `status.cancelled` and shown under the donut ("N cancelled in this period"). Percentages use the subscribed total.
3. **Funnel.** With zero leads in the period the Leads step is dropped and the note "No linked leads in this period" is shown. Each step has `conversion` (of previous) and `of_first`.
4. **Needs attention.** "Never activated" is replaced by the first missing step, in order: "Account not claimed", "No patient yet", "No appointment yet" (keys `account_not_claimed`, `no_patient`, `no_appointment`). Same 7-day, subscribed rule.
5. **KPI change badge.** `AnalyticsBuckets::change()` returns "No change" (grey, no percent, no arrow) when current equals previous, including 0 and 0.
6. **Export expiry label.** The three export jobs now say "Beirut time" instead of "UTC".
7. **PatientFactory.** `therapist_id` is a lazy closure, so no extra therapist profile is created when a therapist id is passed.

### 8.3 Visual changes

Filter bar (one row, 40 px buttons, inline icons, summary line under it, presets become a select under 40rem), KPI cards with a fixed label / value / badge / sparkline layout (state metrics: dashed placeholder and "Trend from <tomorrow>"; event metrics: bar sparkline; state metrics: line sparkline, tension 0), full-width revenue strip with one cell per currency, WhatsApp bars on day buckets and tension-0 lines with points otherwise, chart instances destroyed before every render and on Livewire navigation (one chart and one tooltip per canvas), growth right axis `suggestedMax = max * 2.5` with 30% bars, donut legends as label / "count · percent" grid rows, histogram padding and full bin labels, top therapists bar thickness 28 and height `bars x 44 + 60` (min 160), integer ticks on count axes, empty cards fill the height of their row. The sessions and usage heatmaps share `resources/views/components/admin/analytics-heatmap.blade.php`.

Layout breakpoints: card rows, the preset select and the switchers use viewport media queries at 70rem and 40rem. The KPI column count and the single-row filter bar use the page container (58rem), because the sidebar takes about 290 px from a 1440 px screen. The donut legend sits beside the donut at 70rem and up only when the card itself is 24rem wide, otherwise under it (a one-third card at 1440 px with the sidebar open is too narrow for side by side without wrapping labels).

### 8.4 New section: "When therapists use TheraLink"

- **Migration** `2026_10_12_000007_create_user_activity_hours_table.php` (additive): `user_activity_hours (user_id, activity_date, hour 0-23, hits)`, unique `(user_id, activity_date, hour)`, index `(activity_date, hour)`, check on the hour range. **Not run on the dev database; run it only with approval.**
- **Write path:** `RecordUserLastSeen` calls `RecordUserActivityHourAction` inside the existing 2-minute throttled write. It upserts the current hour (`hits + 1`) through `IUserActivityHoursRepository`, in the therapist's practice zone (`therapist_profiles.timezone`, falling back to Asia/Beirut), therapists only, and swallows and reports any failure so the request is never blocked. History starts at deploy; no backfill.
- **Read path:** `IAdminUsageAnalyticsRepository` / `AdminUsageAnalyticsRepository` and `AdminUsageAnalyticsService`, loaded as its own lazy section `therapist_usage` directly after Engagement (live query with the 120 s section cache; not added to the nightly snapshot). Cache key prefix is now `admin-analytics:v4`.
- **Charts:** heatmap (Monday to Sunday by 00 to 23, cell = therapists active summed over dates), "By hour" bars, "By weekday" bars (distinct therapist-days), peak bars in dark teal, the summary line, "Tracking started on <date>", and a single-therapist mode titled "When <name> uses TheraLink". "Active hours" is added to the Top therapists switcher. Three blocks (hour by weekday, by hour, by weekday) were added to the CSV export.

### 8.5 Responsive verification

Screenshots (JPEG, full page) are in `docs/najdi/audits/analytics-v2-screens/`, named `analytics-<width>-<light|dark>-sidebar-<open|collapsed>.jpg` (widths 375, 768, 1024, 1440; the sidebar is a drawer under 1024, so it is collapsed only at 1024 and 1440). The folder is in `.gitignore`.

How it was done: a temporary test (deleted) rendered the page with fixture data on the test database and saved the HTML; Playwright loaded that HTML from the dev nginx static assets, so nothing touched the dev database.

Results at every width and mode: no horizontal page scroll; no canvas wider than its card; no clipped legend text; half-width cards stack under 70rem; switchers are selects under 40rem; filter buttons are 40 px; on 375 px every button, select and link is at least 40 px (the compare checkbox is 20 px inside a 40 px label). Only the heatmaps scroll inside their cards (all widths up to 768; the 1/2-width sessions heatmap also at 1440 with the sidebar open). Chart widths follow the sidebar (growth chart 690 px open, 786 px collapsed, 690 px reopened). The funnel text was clipped at 375 px and was shortened on narrow canvases; the engagement card showed an empty gap with no tracked weeks and now shows a note.

Limits: the admin panel has Filament dark mode off (`darkMode(false)`), so dark mode was checked by forcing the `dark` class and `data-theme`; the page chrome stays light in those shots. Two `403 /broadcasting/auth` console messages come from the static dump having no session, not from the page.

### 8.6 Tests

New: `tests/Unit/Domains/Analytics/Admin/AdminAnalyticsFixPassTest.php` (paying and revenue consistency, donut sum, funnel with and without leads, attention wording, "No change", factory, activity hours: one write per throttle window, practice zone, fallback zone, therapists only, never blocks, heatmap distinct counts, single therapist, tracking start, top and export) and `TestDatabaseGuardTest.php`. Updated: the attention wording and cache-key prefix assertions. Full suite results are in the final report of this pass.
