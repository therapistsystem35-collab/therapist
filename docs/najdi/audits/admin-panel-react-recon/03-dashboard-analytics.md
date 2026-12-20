## Admin panel parity recon: Dashboard, Analytics, Storage, AI Usage, Case brief limits

Read-only. Nothing edited. "Main" = Filament reference under `origin/main:`. "Branch" = `(repo root)` (work/from-play). UNVERIFIED = not read or not confirmed.

### Path key (main files cited below)
- `M_AN` = `origin/main:app/Filament/Admin/Pages/Analytics.php`
- `P_AN` = `origin/play:app/Filament/Admin/Pages/Analytics.php`
- `M_DASH` = `origin/main:app/Filament/Admin/Pages/Dashboard.php`
- `M_STOR` = `origin/main:app/Filament/Admin/Pages/Storage/StoragePage.php`
- `M_AIU` = `origin/main:app/Filament/Admin/Pages/AiUsage.php`
- `M_CBL` = `origin/main:app/Filament/Admin/Pages/CaseBriefLimits.php`
- Main Blade under `origin/main:resources/views/filament/admin/pages/` : `dashboard.blade.php`, `analytics.blade.php`, `analytics/kpi-row.blade.php`, `analytics/revenue.blade.php`, `analytics/rows-charts.blade.php`, `analytics/scripts.blade.php`, `storage.blade.php`, `ai-usage.blade.php`, `ai-brief-limits.blade.php`, plus `partials/create-ai-brief-limit-modal.blade.php` and `partials/edit-ai-brief-limit-modal.blade.php`.
- Main services under `origin/main:app/Domains/` and `.../app/Core/AgenticAi/`. Main Analytics services: `Analytics/Admin/Services/` (AdminAnalyticsService, AdminAnalyticsSectionCache, AdminOverviewAnalyticsService, AdminDashboardService). Main Storage: `Storage/Services/StorageService.php`.
- Branch equivalents are the same relative paths under `app/` and `resources/js/spa/`.

### Top findings (priority order)
1. **Analytics therapist filter is the play design, not main.** Main = native select of all therapists (cap 200 only on branch). Branch = typeahead, 8 results, needs 1+ characters. See section 1.
2. **Needs-attention badge colours are broken in React.** `Analytics.tsx:723` tests `row.reason` against `'expired' | 'churn_risk' | 'expiring'`. Real keys are `expiring_inactive`, `paying_inactive`, `in_grace`, `trial_no_patient`, `account_not_claimed`, `no_patient`, `no_appointment`, `reminders_failing`. So every badge renders neutral.
3. **Analytics structure.** Main is one scroll page with a sticky 7-link nav, and loads all 12 sections on mount. React is 5 tabs with sections fetched per open tab, so Revenue, Sessions, Messaging and Top therapists are not visible on first load.
4. **Dashboard lacks Recent activity and Quick actions.** The API has no `recent_activity`, and the Subscriptions-expiring card lacks the "Action" badge.
5. **Storage lacks the disabled "Adjust quota" button,** and React paginates 25 rows where main shows all rows.
6. **AI Usage and Brief limits auto-apply** where main needs an explicit Apply. Main's AI Usage uses weekly/monthly/yearly pills and always-visible date inputs.
7. **Revenue cards drop their `hint` tooltips,** and MRR bridge sub-labels and colours are missing.

---

## 1. Analytics.php: main vs play

| Aspect | Main (`M_AN`, 243 lines) | Play (`P_AN`, 293 lines) |
|---|---|---|
| Therapist filter | Public `$therapistOptions` loaded in `mount()` (`M_AN:42-43, 63`), rendered as `<select>` (`analytics.blade.php:213-222`). Full list from `AdminAnalyticsRepository::filterOptions`. | No `$therapistOptions`. Typeahead via `suggestTherapists()` (`P_AN:72-84`) using `TherapistUserSelectRepository`. |
| Clear therapist | none (select resets) | `clearTherapistFilter()` (`P_AN:86-90`) |
| Selected label | none | `selectedTherapistLabel()` (`P_AN:188-208`) |
| Plan options | public `$planOptions` set in `mount()` (`M_AN:40, 61-63`) | recomputed in `getViewData()` (`P_AN:175`) |
| Shared logic | `loadSection`, `getCacheMetaProperty`, `periodChanged`, `therapistUrls`, `summarize`, sync-load test hook | identical |

Branch follows play: `AdminAnalyticsController::suggestTherapists` (`app/Http/Controllers/Api/Admin/AdminAnalyticsController.php:51-60`), and `Analytics.tsx:258-273` uses `Combobox`. Branch also caps the therapist list at 200 (`app/Domains/Analytics/Admin/Repositories/AdminAnalyticsRepository.php:12, 30`), while main is uncapped (`M_AN` repository has no LIMIT).

---

## 2. Dashboard

**a. Meta**
- Class `M_DASH:20`. View `filament.admin.pages.dashboard` (`M_DASH:26`). CSS `admin-dashboard.css`, bundle DASHBOARD (`AdminStyleRegistry.php:98-109, 152`).
- Route: slug `''`, path `/` (`M_DASH:46-54`), so `/admin-dashboard`. Nav group null (`:24`). Label `Dashboard` (`:28`). Title `Admin Dashboard` (`:30`). Sort 1 (`:34`). Icon `heroicon-o-squares-2x2` (`:22`). Badge: none.

**b. Data inventory**

| Label | Source | Format | Empty |
|---|---|---|---|
| Total therapists | `TherapistService::stats()` = `countByStatus`, cache 60s (`Therapists/Services/TherapistService.php:311-316`) | `number_format` | "No therapists yet" / "Add your first from Therapist Management." |
| Total patients | `AdminPatientService::stats()`, cache 60s (`Patients/Services/AdminPatientService.php:95-100`) | `number_format`; hint `:value active · :value_2 disabled` | "No patients yet" / "They will appear here once therapists add them." |
| Users online | browser presence event, not server data (`Blade:123-129`) | `Live`/`Connecting…` · N therapists · N patients · N admins | "No one connected" |
| Active subscriptions | `countActiveSubscriptions`: `subscription_ends_at > now` (`TherapistRepository.php:228-234`), cache 60s | count | 0 |
| Monthly revenue | `AdminBillingService::monthlyRevenueDashboardStats` (`Subscriptions/Services/AdminBillingService.php:44-85`), cache 60s per `Y-m` key; label via `formatCompactCurrency` (`AdminDashboardMetricFormatter.php:25-38`: $1.2k for >=1000, $N for whole, else 2dp); change `%+.1f%%` | compact | "No prior-month data yet"; change badge success/danger |
| Total storage used | `StorageService::getSystemStats` (cache 60s, key `admin:storage:stats`), `ByteFormatter::compact`; avg = total / therapists, `0 B` when 0 | "X avg · Across N therapists" | 0 B |
| Expiring in 7 days | `countExpiringInSevenDayWindow` via `SubscriptionExpiryNotificationWindow::sevenDayWindowBounds`, excludes blocked users (`TherapistRepository.php:237-246`) | count; static hint "Expires in 2–7 days" + static amber badge "Action" (`Blade:186`) | 0 |
| WhatsApp (24h) | `AuditLogRepository::countAutomatedWhatsAppMessagesSince(now-1d)`, cache 60s | "N activation · N reminders" | 0 |
| Expired subscriptions | `countExpiredSubscriptions`: `subscription_ends_at <= now` (`TherapistRepository.php:248-255`), via `AdminDashboardService::attentionStats` cache 60s (`AdminDashboardService.php:15-17, 30-47`) | Urgent | 0 |
| Payment alerts | Failed or overdue payments created/updated in last 48h, uncached (`PaymentRepository::countFailedOrOverdueSince`) | Review | 0 |
| High storage users | `at_limit_count + near_limit_count` (`AdminDashboardService.php:41-42`) | Monitor; hint "80% or more" | 0 |
| Pending activations | `countPendingActivation`: `account_claimed_at` null (`TherapistRepository.php:257-263`) | New | 0 |
| Recent activity | `AdminDashboardService::recentActivity(5)`, cache 30s (`:49-62`); presenter `AdminDashboardActivityPresenter` (text, meta, `diffForHumans`, badge) | list | "No activity yet" / "Audit events will appear here as admins and therapists use the platform." |
| Quick actions | static links: Review therapists, View billing, System errors, System activity, Open settings (`Blade:278-334`) | link | n/a |

**c. Tables**: none on this page. The online-accounts sheet (`Blade:337-413`) shows Nb, Name (+ "You" badge), Role. Rows are capped by the presence list, not paged.

**d. Forms**: none.

**e. Actions**: `resolveOnlineAccounts(ids)` (`M_DASH:65-73`) calls `AdminUserRepository::listOnlineAccountsByIds`. Read-only. "View" opens the sheet and refreshes on each presence event (`Blade:35-50`).

**f. States**: "Loading…" (sheet, `admin.dashboard.loading`), "No admins or therapists connected" (sheet empty), "Live" / "Connecting…".

**g. Live**: no `wire:poll`. Presence arrives via `window` event `theralink:presence-online` (`Blade:53`). Source channel UNVERIFIED on main; branch `useRealtime.ts:98-99` dispatches it.

**h. Files**: none.

**i. Logic in page**: storage label composition in `getViewData` (`M_DASH:110-133`; duplicated in branch `AdminDashboardHome.php:30-50`). Direct repository call in `resolveOnlineAccounts` (`:65-73`).

**j. Dead items**: none found. "Open settings" and "View" work.

**k. Endpoint status (React)**
- `GET /api/admin/dashboard` (`routes/api.php:142`) → `DashboardController::show` (`app/Http/Controllers/Api/Admin/DashboardController.php:23-37`) → `AdminDashboardHome::read` (`app/Core/Analytics/Services/AdminDashboardHome.php:28-51`). Same services as Filament except `recentActivity`, which is not returned. **Exists but missing `recent_activity`.**
- `POST /api/admin/dashboard/online-accounts` (`routes/api.php:143-144`).

**l. Parity gaps (Dashboard)**
| # | Main | React | Ref |
|---|---|---|---|
| 1 | Recent activity panel: 5 items, text/meta/time/badge, empty copy | absent | `Blade:245-276`; `Dashboard.tsx` none |
| 2 | Quick actions panel: 5 links | absent | `Blade:278-334` |
| 3 | Expiring card has static amber "Action" badge; always amber | tone switches to neutral when count is 0, no badge | `Blade:180-186`; `Dashboard.tsx:217-224` |
| 4 | Monthly revenue: "vs. X prior month" line + coloured change badge | `delta` + `hint` on StatCard (visual UNVERIFIED) | `Blade:156-164`; `Dashboard.tsx:201-209` |
| 5 | Payment alerts has no icon | `BanknoteIcon`, same as Monthly revenue | `Dashboard.tsx:247` |

Matching: section titles, card labels, hints, Urgent/Review/Monitor/New badge text, online sheet columns and strings, `number_format` (en-US).

**m. Readability**: the Payment-alerts and Monthly-revenue icons share a meaning. Recent activity is missing, so the page has no "what happened" signal.

---

## 3. Analytics (main `M_AN`; Blades under `analytics*.blade.php`)

**a. Meta**
- Class `M_AN:18`. View `filament.admin.pages.analytics` (`M_AN:34`). CSS: inline `<style>` in the Blade (`analytics.blade.php:2-166`), not a file. Bundle PCD+MODALS only (`AdminStyleRegistry.php:111`).
- Route slug `analytics` (`M_AN:32`). Group `Business` (`:24`). Label `Analytics` (`:26`). Sort 5 (`:30`). Icon `heroicon-o-chart-bar-square` (`:22`). Badge: none.
- Access: `canAccess` admin (`:52-55`).

**b. Data inventory**

Cache: key `admin-analytics:v{ver}:{section}:{fingerprint}` (`AdminAnalyticsSectionCache.php:57-59`). `[fresh, stale]` seconds (`:31-45`):

| Section | TTL | Source |
|---|---|---|
| kpi_primary | 120/600 | `AdminOverviewAnalyticsService::primaryRow` (`:38-77`) |
| kpi_secondary + revenue strip | 120/600 | `secondaryRow` (`:83-135`), `revenueStrip` (`:138-160`) |
| revenue | 120/600 | `AdminRevenueAnalyticsService::overview` |
| growth | 600/3600 | `AdminPatientAnalyticsService::growth` + `AdminSubscriptionAnalyticsService::statusChart` (`AdminAnalyticsService.php:138-151`) |
| engagement | 600/3600 | `AdminTherapistAnalyticsService::engagement` |
| therapist_usage | 900/7200 | `AdminUsageAnalyticsService::overview` |
| sessions | 300/1800 | `AdminSessionAnalyticsService::overview` |
| sessions_heatmap | 900/7200 | `AdminSessionAnalyticsService::heatmapSection` |
| distributions | 900/7200 | `AdminTherapistAnalyticsService::distributions` |
| usage | 300/1800 | `AdminMessagingAnalyticsService::usage` |
| top | 300/1800 | `AdminTherapistAnalyticsService::top` |
| attention | 60/300 | `AdminTherapistAnalyticsService::attention` |
| any section, past period | 86400/604800 | `PAST_PERIOD_TTL` (`:50`) |
| filter options | 600/3600 | `FILTER_OPTIONS_TTL` (`:47`) |

Cache note: `Key metrics refresh every N minutes, charts every 5 to 15` (`M_AN:111-112`; same string in `AnalyticsMetaResource.php:44-46`). Past period: `Past period: figures are kept for a day` (`M_AN:111`).

KPI cards (main and branch identical; `AdminOverviewAnalyticsService.php:58-74, 101-117`):
- Row 1: Subscribed therapists (state), Active this week (last seen within 7 days, `ACTIVE_WINDOW_DAYS=7`), Paying therapists (state), New therapists, New patients, Sessions completed (confirmed + auto).
- Row 2: Trials (state), In grace (state), Expiring in 7 days (note "next 7 days", no compare), Cases opened, WhatsApp sent (secondary "N failed" when > 0), AI requests.

Revenue cards (`AdminRevenueAnalyticsService.php:66-84`; all have `hint`): MRR, ARR, Net new MRR, Paying therapists, ARPU, Net revenue retention, Revenue churn, Trial to paid. First four are hero (`revenue.blade.php:72`).

Revenue bridge: Starting MRR, New, Expansion (`upgrades`), Reactivation, Contraction (`downgrades`), Churn, MRR now. Plus cash collected, refunded, plan mix, retention, trial conversion, paid cohorts.

Charts (Chart.js, `scripts.blade.php`): `mrr` stacked bar + line on y1 (165-208); `spark` stepped line (210-228); `growth` bars + two lines (230-247); `status` and `segments` doughnut with `cutout 65%` (129-146, 249-252, 278-281); `funnel` horizontal bar (254-276); `weekly` line with fill origin (283-290); `sessions` stacked bar + marker (292-329); `histogram` bar (331-346); `whatsapp` line or bar by unit (348-368); `ai` stacked bar + line y1 (370-387); `usage-hours` and `usage-days` bar (389-412). Heatmap is an HTML grid (`components/admin/analytics-heatmap.blade.php`).

**c. Tables**
- Plan mix: Plan | Billing | Therapists | MRR | Share of MRR (`revenue.blade.php:150-166`).
- Top therapists: `#` | Therapist (link) | Plan (hidden on mobile) | measure + bar. Measures: sessions, new_patients, cases_opened, whatsapp_sent, ai_requests, active_days, active_hours. Each has a "No therapist has X in this period." message (`rows-charts.blade:254-288`).
- Needs attention: Therapist | Plan | Reason (badge) | Last seen (`Never`) | Subscription ends (`—`). Shows 8, then "View all". Footer "Showing N of M", "Clear filter" (`rows-charts:293-342`).
- Cohort table: First paid | Therapists | Month 0..N (`revenue.blade:207-241`).
- Activity hour/weekday cards, sessions heatmap.

**d. Filters**
- Date presets: `7_days` "7 days", `30_days` "30 days", `90_days` "90 days", `12_months` "12 months", `custom` "Custom" (`analytics.blade:178`). Presets apply at once (`setPeriod`).
- Custom from/to inputs, shown only for custom (`:191-202`). Errors on `dateFrom`/`dateTo`.
- Current plan select, label "Current plan", first option "All plans" (`:203-212`).
- Therapist select, label "Therapist", first option "All therapists" (`:213-222`).
- Compare with previous, default true (`:224-227`).
- Apply button (`:230-233`) applies plan/therapist/compare/custom dates. `wire:model` means these wait for Apply.
- Clear dates (only when custom) → resets to 30 days (`:234-236`).
- Trait defaults: `period='30_days'`, `compare=true` (`HasAnalyticsPeriod.php:14-24`).
- Validation messages: `Choose a valid current plan.` / `Choose a valid therapist.` (`AdminAnalyticsService.php:74, 78`). Toast title `Check the analytics filters` (`M_AN:125`).

**e. Actions and export**
- Export: `x-physio.export-form` to route `filament.admin.exports.analytics` with fields `period, date_from, date_to, compare, plan_id, therapist_id` (`analytics.blade:237-249`). Route `POST /exports/analytics` (`routes/panels.php:42`, name `admin.exports.analytics`).
- Validation (main `AdminExportController.php:31-38`): period in the 5 presets; dates required if custom; `date_format:Y-m-d`; `after_or_equal`; plan_id exists in `subscription_plans`; therapist_id exists in users with role therapist, not deleted.
- Queue toast (main): `Export queued` / `We will notify you when your file is ready.` (`AdminExportController` main `:110-125`). Already running: `Export already in progress` (warning, `:127-142`).
- Audit: `admin.analytics_exported` with `format: csv`, preset, from, to, compare, plan_id, therapist_id (`ExportAdminAnalyticsAction.php:44-60`).
- File: `theralink-admin-analytics-{period}-{Y-m-d}.csv`, MIME `text/csv; charset=UTF-8` (`:78-79`). `period` is the raw preset value, e.g. `30_days`.
- Columns: header `Section, Metric, Value, Currency, Change` (`:24`). Meta rows: Generated at, Period start, Period end (exclusive), Compared with previous period, Current plan filter, Therapist filter (`:25-30`). Then one block per section export: title row, header row, data rows. Blocks include Key metrics (primary) `[Metric, Value, Previous, Change]`, Key metrics (secondary), Revenue `[Currency, Gross paid, Previous, Change, Average per paying therapist, Refunded]`, Subscription status `[Status, Therapists, Share]`, Platform growth, Therapist funnel, Engagement segments, Weekly active therapists, Patients per therapist, Sessions per therapist, Sessions, When sessions happen, WhatsApp messages, AI usage, Top therapists `[Metric, Rank, Therapist, Plan, Value]`, Needs attention, MRR movements / Plan mix / Paid cohorts per currency. Formula guard on columns 0–12 (`:68`).
- Branch: same action and file name (`app/Domains/Analytics/Admin/Actions/ExportAdminAnalyticsAction.php:78`). Branch controller returns JSON `{status, title, body}` and accepts encrypted ids (`app/Http/Controllers/Exports/AdminExportController.php:93-117, 142-148`). Toast text on React side UNVERIFIED (`useQueuePanelExport` not read).

**f. States (exact text, main)**
- Loading: shimmer skeleton blocks (no text).
- Each card empty state: e.g. "No MRR movement" / "No paid subscription started, changed or ended in this period."; "No growth data" / "Nothing was recorded in this period."; "No funnel data"; "No engagement data"; "No subscribed therapists"; "No activity recorded in this period"; "No messages"; "No AI requests"; "No activity"; "Nothing needs attention" / "No therapist matches an attention rule right now."; "No paid cohorts"; "No recurring revenue yet".
- Revenue empty copy: "No therapist has a real paid subscription for these filters. Demo payments do not count, so a test setup that only uses the demo provider shows nothing here."
- Filter error: error bag + toast (see d).
- Weekly sparkline placeholder: "Weekly activity will appear once therapists have been tracked."

**g. Live**: no `wire:poll`. Sections load via `$wire.loadSection(key)` one at a time in order (`M_AN:182-184`), each dispatching `admin-analytics-updated`. Charts destroyed on `livewire:navigate` (`scripts:572-575`). Re-render on theme class change (`scripts:592-594`). Resize observer (`:577-590`). Attention filter toggles rows client side (`scripts:512-536`).

**h. Files**: export only (see e). No signed URLs.

**i. Logic inside page class**
- `therapistUrls()` builds TherapistDetails URLs with `encrypt()` (`M_AN:208-229`).
- `summarize()` builds the period summary text `M j, Y` (`:231-242`).
- `getCacheMetaProperty()` owns the cache label copy (`:98-114`).
- `periodChanged()` owns the warning notification (`:116-131`).
- `queueSections()` injects a JS chain (`:172-185`), plus a test-only sync branch (`:193-200`).
- Blade: money formatting duplicated in `revenue.blade.php:1-45`; attention-badge and status classes in Blade.

**j. Dead items**: none found on main. The attention "View all" and "Clear filter" buttons are wired.

**k. Endpoints (branch)**
- `GET /api/admin/analytics` (`routes/api.php:224`) → meta (period summary, cache, plans, selected therapist, section keys).
- `GET /api/admin/analytics/therapists` (`:225`) → typeahead.
- `GET /api/admin/analytics/sections/{section}` (`:226`) → one section.
- All sections exist. Same `AdminAnalyticsService` as main. **Differences**: therapist typeahead (play design), 200-row cap on filter options, encrypted plan and therapist ids.

**l. Parity gaps (Analytics)**

Structure and navigation
| # | Main | React | Ref |
|---|---|---|---|
| 1 | Single page, sticky nav with 7 anchors: Overview, Revenue, Growth, Engagement, Sessions, Messaging & AI, Therapists | 5 tabs (`?tab=`): Overview, Revenue, "Growth & engagement", Usage, Therapists | `analytics.blade:259-263`; `Analytics.tsx:79-85` |
| 2 | All 12 sections load on mount | only the open tab's sections fetch | `M_AN:57-66`; `Analytics.tsx:198-199` |
| 3 | Therapist activity heatmap sits under Engagement; distributions also under Engagement | heatmap moves to Usage; distributions move to Growth & engagement; extra heading "Therapist activity" | `rows-charts:104-158`; `Analytics.tsx:576-581` |
| 4 | KPI row 2 has only `aria-label` | visible `h3` "More key metrics" | `kpi-row.blade:7`; `Analytics.tsx:302` |
| 5 | Sections load one at a time | 4 parallel | `M_AN:182-184`; `analytics.ts:214` |

Filters
| # | Main | React | Ref |
|---|---|---|---|
| 6 | Plan/therapist/compare/custom dates require Apply | applies immediately; no Apply button | `analytics.blade:230`; `Analytics.tsx:215, 252-278` |
| 7 | Visible label "Current plan" | `FilterSelect` has no label | `analytics.blade:204`; `Analytics.tsx:252-256` |
| 8 | Therapist = select, full list (uncapped on main) | typeahead, 8 results, needs typed text; placeholder `Search therapists…` hard-coded English | `analytics.blade:213-222`; `Analytics.tsx:258-273` |
| 9 | Clear dates only when custom | Clear always shown in custom mode | `analytics.blade:234`; `DateRangeFilter.tsx:68-70` |
| 10 | Therapist "Show in Therapists" (slice filter stays on the page) | button switches tabs | `rows-charts:242`; `Analytics.tsx:519` |

Values and formats
| # | Main | React | Ref |
|---|---|---|---|
| 11 | Revenue cards show `i` hint tooltips (8 cards) | `hint` not rendered | `revenue.blade:75-77`; `Analytics.tsx:382-396` |
| 12 | Hero: first 4 revenue cards get 2rem value and 44px spark | no hero sizing | `revenue.blade:72, CSS 112-114` |
| 13 | MRR bridge: small sub-labels `upgrades`, `downgrades`, counts as `N therapists` | `New (N therapists)` text; no `upgrades` or `downgrades` | `revenue.blade:122-128`; `Analytics.tsx:408-416` |
| 14 | MRR bridge colour: gains green, losses red, zero muted, closing row bold with top border; Refunded red when > 0 | plain rows, no colours | `revenue.blade:140`; CSS `:126-134` |
| 15 | Plan mix as a table with column headers | flex rows, no headers, text `N% of MRR` | `revenue.blade:150-166`; `Analytics.tsx:431-444` |
| 16 | Top therapists as table with `#` and measure column headers | flex rows, `N.` text, no headers | `rows-charts:260-285`; `Analytics.tsx:683-697` |
| 17 | Needs-attention badge tone by reason (amber for expiring/in grace/paying inactive; red for reminders failing) | tests `expired`/`churn_risk`/`expiring`, which never occur. **All badges neutral. Bug.** | `rows-charts:321`; CSS `:92-97`; `Analytics.tsx:723` |
| 18 | KPI note shown with change (e.g. "Tracking started …") | note dropped when a change exists | `kpi-row.blade:19-31`; `Analytics.tsx:337-341` |
| 19 | WhatsApp "N failed" as red text | Badge | `kpi-row.blade:32-34`; `Analytics.tsx:354` |
| 20 | Dates `M j, Y` for "Tracking started on Sep 27, 2026." and delivery | raw ISO `2026-09-27` | `rows-charts:97, 213`; `Analytics.tsx:559, 603, 640` |
| 21 | Sessions card description: "therapist-confirmed" | lang text "confirmed by the therapist" | `rows-charts:171`; `lang/en/admin.php:206` |
| 22 | Error: toast "Check the analytics filters" + field message | inline Alert with server message or generic fallback | `M_AN:125`; `Analytics.tsx:92-96, 285` |
| 23 | Loading: shimmer | `StatCard` label "Loading", value "—" | `kpi-row:9-11`; `Analytics.tsx:359` |
| 24 | Export queued/warning toasts (Filament) | JSON → `useQueuePanelExport` (UNVERIFIED text) | `AdminExportController` main `:110-142` |
| 25 | Charts: colours from `--aa-*` hex palette; re-render on theme change | colours from `--chart-*` tokens; theme re-render UNVERIFIED | `analytics.blade:4-5`; `analyticsCharts.ts:17-31` |
| 26 | Summary: `M j, Y to M j, Y compared with …` (main `summarize()`) | `meta.summary` from `AnalyticsMetaResource.php:57-66` (date format `DisplayDate::FORMAT`, value UNVERIFIED) | `M_AN:231-242` |

Matching: section titles and descriptions (except #21), card labels, KPI values and formats (`formatCount`, `analyticsFormat.ts:5-34` mirrors Blade rounding), preset labels, Export label, Compare label, chart types, tooltip texts.

**m. Readability (React)**
- Five tabs hide Revenue, Sessions and Top therapists until clicked. Combined with the sticky-nav loss, scanning is slower.
- Plan mix and Top therapists lose column headers; numbers cannot be compared against the measure name.
- Attention badges are all grey, so priority is invisible.
- Raw ISO dates in "Tracking started on …".
- Parenthesised counts: `New (2 therapists)` vs main's stacked label.
- Hard-coded English placeholder `Search therapists…` (`Analytics.tsx:270`).
- Plan select has no visible label.

---

## 4. Storage

**a. Meta**
- Class `M_STOR:19` (`Storage\StoragePage`). View `filament.admin.pages.storage`. CSS `storage.css` (`storage.blade.php:3`) plus inline `<style>` (`:6-49`). PCD bundle (`AdminStyleRegistry.php:124`).
- Route slug `storage` (`M_STOR:23`). Group `System` (`:27`). Label `Storage` (`:29`). Sort 31 (`:33`). Icon `heroicon-o-circle-stack` (`:25`). Badge: none.

**b. Data inventory**

| Label | Source | Format | Empty |
|---|---|---|---|
| TOTAL USED (`storage.blade:75`) | `getSystemStats().total_used_bytes`, `ByteFormatter::compact`; cache 60s (`M` StorageService `:31-33, 133-140`) | compact bytes; sub "Across N therapists" (`:81`) | 0 B |
| NEAR LIMIT (`:87`) | `near_limit_count` (>= 80 and < 95) | number; "Utilization above 80%" (`:92`) | 0 |
| AT LIMIT (`:97`) | `at_limit_count` (>= 95) | number; "Utilization above 95%" (`:102`) | 0 |
| THERAPIST | `full_name` + email or `—`; initial avatar | text | — |
| FILES | `file_count` | `number_format` | — |
| USED | `storage_used_bytes` compact | compact | — |
| QUOTA | `max_storage` (null → default); `>=1024` → `round(mb/1024,1) GB`, else `N MB` (`storage.blade:54-60`) | — | — |
| USAGE | `used_percent` raw; label `N%` + "Utilized" caption; bar width `min(100, p)` | percent (float cast, `:172, 217`) | — |
| STATUS | `>=95 full`, `>=80 warning`, else `normal` (`:173-174`); badge text uppercase | text | — |

Row query (`StorageRepository.php:182-211`): sorted `used_percent DESC NULLS LAST, id`. `getSystemStats` (`:158-…`) gives totals and counts.

**c. Table**
- Columns in order: THERAPIST, FILES, USED, QUOTA (hidden under 1024px, `:39, 155`), USAGE (min 160px), STATUS, ACTIONS (right).
- Sortable: no. Default sort: used % desc, then id.
- Search: `wire:model.live.debounce.300ms`, placeholder `Search by name, email, phone...` (`:113-114`). Matches name, email, phone, id (SQL, `StorageRepository.php:198-208`).
- Filters: none beyond search. "Clear filters" always visible (`:119-128`).
- Pagination: none (all rows).
- Row actions: "Adjust quota" disabled with title `Adjust quota is not available from this page yet` (`:238-246`); "View" → TherapistDetails (`:247-250`).
- Export: none.
- Mobile (<641px): cards with `used / quota`, percent, status, "N files", Adjust (disabled) and View (`:260-339`).

**d. Forms**
- Quota modal included (`:341-349`) but **never opened**. `openQuotaModal`, `closeQuotaModal`, `saveQuota` are unreferenced in the Blade. Dead code.
- If it were reached: quota must be 1024–102400 MB, messages `Storage quota must be between 1 GB (1024 MB) and 100 GB (102400 MB).` (`/…/app/Domains/Storage/Services/StorageService.php:71-75`) and `Storage quota cannot be set below current usage ({N} MB).` (`:80-86`). `Storage quota updated.` (`M_STOR:139`). `Therapist not found.` (`:122`). Audit `therapist.storage_quota_changed` (`StorageService.php:96-105`).

**e. Actions**: View only. Adjust is disabled.

**f. States**: empty "No therapists found." / "Try adjusting your search." (`:133-141`, mobile `:333-337`). No loading or error states.

**g. Live**: debounce 300ms search. No poll.

**h. Files**: none.

**i. Logic in page**: `saveQuota()` contains validation messages, decode, authorize and error mapping (`M_STOR:111-143`). Quota label formatting and status thresholds live in Blade (`storage.blade:51-60, 173-174, 264-265`).

**j. Dead items**: "Adjust quota" (disabled), the quota modal and its three methods, `therapistFileCount()`.

**k. Endpoint (React)**
- `GET /api/admin/storage` (`routes/api.php:241`) → `AdminStorageController::index` (`app/Http/Controllers/Api/Admin/AdminStorageController.php:25-36`) → `StorageService::pageTherapistsWithUsage(search, page, 25)` (`app/Domains/Storage/Services/StorageService.php:167-183`). Same totals (`StorageOverviewResource.php:35-43`). Search is an in-memory filter over a 30s-cached full list (`StorageService.php:143-195`).
- No update endpoint (comment `AdminStorageController.php:21`). **Exists. Missing quota update (only needed if Adjust quota is built).**

**l. Parity gaps (Storage)**
| # | Main | React | Ref |
|---|---|---|---|
| 1 | Disabled "Adjust quota" button with tooltip | absent | `storage.blade:238-246`; `Storage.tsx:36-41` |
| 2 | Three stat cards, large values, amber/red value colours | `SummaryStrip` with combined labels: `Total used (Across N therapists)`, `Near limit (Utilization above 80%)`, `At limit (Utilization above 95%)` | `storage.blade:71-104`; `Storage.tsx:77-80` |
| 3 | USAGE shows `N%` with "Utilized" caption | `Meter` with `valueText` only; no caption | `storage.blade:215-220`; `Storage.tsx:55` |
| 4 | Percent is a PHP float | raw DB string `used_percent_label` (`StorageOverviewResource.php:64`); PG numeric may show extra decimals (UNVERIFIED) | |
| 5 | All rows, no paging | 25 per page, prev/next (`Storage.tsx:100`; `StorageService.php:167`) | |
| 6 | "Clear filters" always visible | only when search active | `storage.blade:119-128`; `Storage.tsx:86-89` |
| 7 | Mobile card: `used / quota`, percent, status, files, buttons | list row: `used / quota · STATUS` only | `storage.blade:260-339`; `Storage.tsx:99` |
| 8 | QUOTA column hidden below 1024px | not handled (UNVERIFIED) | `storage.blade:39` |
| 9 | Column headers uppercase literal | sentence case from lang (display UNVERIFIED) | `storage.blade:146-164`; `lang/en/admin.php:1247-1251` |

Matching: empty copy, search placeholder, status badge text and colours, View target.

**m. Readability**: summary text is small and reads like a sentence, while main uses large numbers. Quota column visibility unhandled at mid widths.

---

## 5. AI Usage

**a. Meta**
- Class `M_AIU:17` (`final`). View `filament.admin.pages.ai-usage`. CSS `ai-usage.css` (`ai-usage.blade:3`). PCD bundle (`AdminStyleRegistry.php:112`).
- Slug `ai-usage` (`M_AIU:34`). Group `Business` (`:26`). Label `AI Usage` (`:28`). Sort 6 (`:32`). Icon `heroicon-o-cpu-chip` (`:24`). Badge: none.
- Default period `monthly` (`:38`). PER_PAGE 20 (`:22`).

**b. Data inventory**

| Label | Source | Format | Empty |
|---|---|---|---|
| Requests | `AiUsageAdminService::getSummary` (`origin/main:app/Core/AgenticAi/Services/AiUsageAdminService.php:68-81`), cache 60s | number; trend `+N vs prior period` / `0 vs prior period` (`:290-304`) | 0 |
| Total tokens | summary `total_tokens` | number; trend as above | 0 |
| Input tokens | `prompt_tokens` | number; hint "Prompt / input" | 0 |
| Output tokens | `completion_tokens` | number; hint "Completion / output" | 0 |
| Successful | `success_count` | number; "N failed" | 0 |
| Therapists | `therapist_count` | number; "With at least one request" | 0 |
| Tokens over time (line) | `getDailyChart`, cache 60s; prompt and completion | — | "No token history yet" / "Charts appear after the first case brief generate." |
| By request (donut) | `getLabelChart`; label display + colour; value = tokens, or request count when tokens = 0 (`:191-215`) | — | "No request split yet" / "Each generate stores two OpenAI requests." |
| Requests over time (bar) | daily `requests` | — | "No request history yet" / "Bars appear after the first case brief generate." |
| Table: When | `created_at` `M j, g:i A` in app timezone (`:226`) | — | — |
| Table: full time | `toDayDateTimeString()` (`:227`) in `<time datetime>` | — | "Time not recorded" |
| Table: Therapist | `fullName()` or `Therapist #id` (`:228-230`) | — | — |
| Table: Request | `AiUsageLabel::display` | — | — |
| Table: Status | `Success` or `Failed` (`:234`) | badge | — |
| Table: Model, Input, Output, Total | raw; `number_format` | — | — |
| Table: Duration | `N.Ns` when >= 1000 ms, else `Nms` (`:306-313`) | — | — |

Cache note: `Metrics cached for N minute(s)` (`M_AIU:93-104`).

**c. Tables**: 9 columns in order: When, Therapist, Request, Status, Model, Input, Output, Total, Duration. Not sortable. No search. Pagination: 20 per page, Laravel numbered links (`ai-usage.blade:284-288`). Row actions: none. Export: none.

**d. Forms / filters**
- Period pills: Weekly, Monthly, Yearly (`ai-usage.blade:26-50`).
- Custom date range: From and To always visible, `wire:model.live`. Apply disabled until `canApplyCustomDateRange()` (`:68-77`). Clear only when both set (`:78-87`).
- Incomplete range toast: `Incomplete date range` / `Set both From and To dates, then click Apply — or use a period pill.` Invalid order toast: `Invalid date range` / `From date must be on or before To date.` (`/…/app/Filament/Concerns/ValidatesCustomDateRangeApply.php:30-46`).
- Request pills: All, Clinical tools (`request_1`), Clinic card (`request_2`) (`:96-98`).
- Status pills: All, Success, Failed (`:104-106`).
- Pills apply immediately.

**e. Actions**: `setPeriod` (`M_AIU:114-121`), `updatedPeriod`, `clearDateRange` (`:131-137`), `updatedLabelFilter` / `updatedStatusFilter` (`:139-151`). Page reset on each change. No writes. No audit.

**f. States (exact)**
- Charts: "Loading chart…" until loaded (`ai-usage.blade:172, 190, 208`).
- Empty table: "No AI requests yet" / "Case brief OpenAI calls will appear here after a generate." or "No requests in this period" / "Try a wider date range or clear the request filters." (`:234-240`).
- Live region: `AI usage updated for {period} period.` (`:17-21`).
- Table caption (sr-only): `OpenAI case-brief requests, newest first. Clinical payloads are not shown.` (`:244`).

**g. Live**: no poll. Charts load after first render via `$wire.loadChartSeries` (`M_AIU:162-166`), synchronous only in tests and console (`:226-229`). Chart.js via `<x-chart-js-script>` (`:305`). Line: prompt and completion, `tension 0.3`, `pointRadius 3`, fill (`scripts:384-400`). Bar: requests, `borderRadius 6`, `maxBarThickness 36` (`:436-441`). Donut: `borderWidth 0` (`:463-494`). Theme tokens `--admin-dash-primary` (#3e6ab3 fallback), `--admin-dash-success-accent` (#4caf93), `--admin-dash-muted`, `--admin-dash-border` (`:313-332`).

**h. Files**: none.

**i. Logic in page**: `hasActiveFilters()` (`M_AIU:188-195`); `getViewData()` page-reset retry (`:200-224`); `getCacheMetaProperty()` copy (`:93-104`); `shouldLoadChartsSynchronously()` (`:226-229`). Blade trend class logic (`ai-usage.blade:125, 132`).

**j. Dead items**: none found.

**k. Endpoint (React)**
- `GET /api/admin/ai-usage` (`routes/api.php:229`) → `AdminAiUsageController::index` (`app/Http/Controllers/Api/Admin/AdminAiUsageController.php:27-60`). Same `AiUsageAdminService`, same cache, same formats. `period` defaults to `monthly` (`:32`). `CustomDateRange` pair → 422 on `date_from` (`:65-77`). **Exists, matches.**

**l. Parity gaps (AI Usage)**
| # | Main | React | Ref |
|---|---|---|---|
| 1 | From/To inputs always visible | "Custom" pill; inputs appear on choose; Apply disabled instead of toast | `ai-usage.blade:52-89`; `AiUsage.tsx:181`; `DateRangeFilter.tsx:45-66` |
| 2 | Request and Status are pill groups | `FilterSelect` dropdowns | `ai-usage.blade:93-108`; `AiUsage.tsx:182-201` |
| 3 | Clear removes date range only | Clear resets period, request and status to defaults | `ai-usage.blade:131-137`; `AiUsage.tsx:142-146` |
| 4 | Charts show "Loading chart…" text | skeleton, no text | `ai-usage.blade:172`; `AiUsage.tsx:40-46` |
| 5 | Table has sr-only caption | none | `ai-usage.blade:244` |
| 6 | Numbered pagination (Laravel `links()`) | prev/next only (cursor mode) | `ai-usage.blade:284-288`; `AiUsage.tsx:260-270` |
| 7 | Theme colours `--admin-dash-*` | `--chart-1`, `--chart-panel-success`, `--chart-border` (values UNVERIFIED) | `ai-usage.blade:325-330`; `AiUsage.tsx:31-37` |
| 8 | Custom range toasts | none (Apply disabled) | `ValidatesCustomDateRangeApply.php:30-46` |

Matching: all summary labels and hints, all empty-state copy, column order and labels, status badge text, trend semantics, `Requests` count text.

**m. Readability**: filter pills vs dropdowns change scan speed. Trend chips are coloured and carry a sign, which is fine. Status badge is text, so no colour-only issue.

---

## 6. Case brief limits

**a. Meta**
- Class `M_CBL:33` (`final`). View `filament.admin.pages.ai-brief-limits`. CSS `ai-brief-limits.css` plus `form-modal.css` (`ai-brief-limits.blade:8-9`). Bundles PCD and MODALS (`AdminStyleRegistry.php:114`).
- Slug `ai-brief-limits` (`M_CBL:50`). Group `Business` (`:42`). Label `AI Brief Limits` (`:44`). Sort 7 (`:48`). Icon `heroicon-o-sparkles` (`:40`). Badge: none.
- PER_PAGE 15 (`:38`). `canAccess` uses `viewAny` policy (`:103-108`).

**b. Data inventory**

| Label | Source | Format | Empty |
|---|---|---|---|
| Therapist name, email | `users.first_name/last_name/email` joined to limit (`CaseAgentBriefLimitRepository.php:127-175`) | text | — |
| Usage `used / request_limit` | `CaseAgentBriefUsageRepository::usedCount` | `N / M` | — |
| Status | enum `status_label` | badge (active/inactive) | — |
| Eligible therapists (create) | users with no limit, ordered first_name, last_name; label `First Last · email` (else email, else `User #id`) (`CaseAgentBriefLimitRepository.php:97-120`) | option | — |
| Default request limit | `usageRepository->defaultLimit()` (prefills 40 per UI) | number | — |
| Max limit | `CaseAgentBriefLimit::MAX_LIMIT` = 500 (`Models/CaseAgentBriefLimit.php:14`) | — | — |
| Summary | `N therapists` (+ ` with active filters`) (`ai-brief-limits.blade:185-191`) | count | 0 |

Search: name, email; LOWER LIKE (`CaseAgentBriefLimitRepository.php:152-155`). Order: `id DESC` (`:160`).

**c. Table**
- Columns: Therapist (name + email under it), Usage, Status, Actions (right, `sr-only` header).
- Sortable: no. Default sort: newest limit first.
- Filters: search (live, debounced 300ms, Enter applies) and Status select (`all`, `active`, `inactive`). **Both apply only on Apply** (`ai-brief-limits.blade:139-170`). Clear appears only when filters are active.
- Pagination: 15, numbered links.
- Row actions: Edit (opens modal), Deactivate / Activate (opens confirm).
- Export: none.

**d. Forms**

Create (`partials/create-ai-brief-limit-modal.blade.php`):
- Title `Add case brief access`. Subtitle `Choose a therapist and how many case brief requests they can use.`
- Therapist (required, select, placeholder `Select a therapist`, `wire:model.blur`).
- Request limit (required, integer, min 1, max 500, step 1, default 40, `wire:model.blur`).
- Submit `Add access` / busy `Adding…`.
- Validation (`StoreCaseAgentBriefLimitRules.php:33-37`): `Select a therapist.`, `Enter a request limit.`, `Limit must be a whole number.`, `Limit must be at least 1.`, `Limit must not exceed 500.`.
- Eligibility failure: `That therapist cannot be added, or already has a limit.` (`M_CBL:191-196`; API `AdminCaseBriefLimitController.php:81-85`).
- Live validation on blur through `updated()` (`M_CBL:165-175`).
- Submit sends `createData` through Livewire; API send: `{therapist_id, request_limit}`.

Edit (`partials/edit-ai-brief-limit-modal.blade.php`):
- Title `Update request limit`. Subtitle `The new limit cannot be below requests already used.`
- Shows therapist name. Request limit field: min = `max(1, used)`, max 500, hint `Cannot be below the N requests already used.`
- Submit `Save changes` / `Saving…`.
- Messages (`UpdateCaseAgentBriefLimitRules.php:36-41`): `Enter a request limit.`, `Limit must be a whole number.`, `Limit cannot be below the N requests already used.` (or `Limit must be at least 1.`), `Limit must not exceed 500.`.
- Action exception (`Exceptions/CaseAgentBriefLimitBelowUsageException.php:15-16`): same wording.

Toggle (`ai-brief-limits.blade:284-320`):
- Title `Change access`. Text `Deactivate case brief access for {name}? The sidebar meter and case brief button will hide.` / `Activate case brief access for {name}?`. Buttons `Cancel`, `Confirm` (busy `Saving…`).

**e. Actions and writes**
- Create: `CreateCaseAgentBriefLimitAction` (`origin/main:app/Core/AgenticAi/Actions/CreateCaseAgentBriefLimitAction.php:20-45`). Errors: `That therapist already has a case brief limit.` (`:29`), `Enter a request limit between 1 and 500.` (`:35`). Dispatches `CaseAgentBriefLimitCreated`.
- Update: `UpdateCaseAgentBriefLimitAction` (`:22-48`). Floor = `max(1, used)`. Dispatches `CaseAgentBriefLimitUpdated`.
- Toggle: `ToggleCaseAgentBriefLimitStatusAction`. Dispatches `CaseAgentBriefLimitUpdated`.
- Toasts (main): `Case brief access added.`, `Request limit updated.`, `Case brief access is active.` / `Case brief access is inactive.`. Failures: first validation message as toast (`M_CBL:184, 236`); `That limit could not be found.`.
- Audit log: none. The three events are dispatched but grep found no listener in main `app/`. UNVERIFIED for auto-discovered listeners outside `app/`.

**f. States (exact)**
- Empty, no filter: `No case brief access yet` / `Add a therapist to give them the sidebar meter and case brief button.` + Add access.
- Empty, filtered: `No therapists match your filters` / `Try a different name or clear the status filter.`
- Summary: `N therapists[ with active filters]`.

**g. Live**: debounce 300ms search. Table overlay during updates (`ai-brief-limits.blade:216`). No poll.

**h. Files**: none.

**i. Logic in page**
- Eligibility re-check in `createLimit` duplicates the API rule (`M_CBL:189-196`).
- `updateLimitFromClient` takes the payload, computes min from usage, and owns the 404 path (`M_CBL:220-263`).
- Live rule copy in `updated()` (`:165-175`).
- Pagination reset retry (`:303-313`).
- `normalizeStatusFilter` (`:348-351`).

**j. Dead items**: none found.

**k. Endpoints (branch)**
- `GET /api/admin/ai-brief-limits` (`routes/api.php:230`) → `AdminCaseBriefLimitController::index` (`app/Http/Controllers/Api/Admin/AdminCaseBriefLimitController.php:43-71`). Returns rows, eligible therapists, default limit, max limit, filters.
- `POST` (`:231`), `PUT /{limit}` (`:232`), `POST /{limit}/toggle` (`:233`).
- React (`resources/js/spa/lib/api/admin/caseBriefLimits.ts:43-84`) uses all four. **Exists, matches.** Branch uses `CreateCaseAgentBriefLimitRules` (`app/Core/AgenticAi/Requests/CreateCaseAgentBriefLimitRules.php:17-37`) with flat field names, and the same messages.

**l. Parity gaps (Brief limits)**
| # | Main | React | Ref |
|---|---|---|---|
| 1 | Search and Status need Apply (Enter also applies) | auto-apply on change | `ai-brief-limits.blade:139-170`; `CaseBriefLimits.tsx:109-126` |
| 2 | Visible summary paragraph `N therapists[ with active filters]` | `SummaryStrip` "Therapists: N" plus sr-only paragraph | `ai-brief-limits.blade:185-191`; `CaseBriefLimits.tsx:104-107` |
| 3 | Create fields validate on blur, inline | server 422 only (client rules UNVERIFIED) | `M_CBL:165-175`; `CaseBriefLimits.tsx:159-167` |
| 4 | Create request-limit has no placeholder | placeholder `e.g. 40` | `ai-brief-limits.blade:38-49`; `CaseBriefLimits.tsx:166` |
| 5 | Failure toast = first validation message | toast title from `kit.request_failed.fields`, body up to 4 messages | `M_CBL:184, 236`; `mutation.ts:22-24` |
| 6 | Pagination numbered links | prev/next | `ai-brief-limits.blade:273-276`; `CaseBriefLimits.tsx:137` |
| 7 | Edit min computed server-side from used | `min_limit` from API; equality with `max(1, used)` UNVERIFIED | `M_CBL:228, 334` |

Matching: all modal titles and subtitles, button labels, toasts, toggle copy, empty copy, column names, usage format, search placeholder (`Therapist name or email…`), filters labels, pagination size.

**m. Readability**: status badge is text. Actions column is ghost-style buttons, same as main.

---

## Unverified items
- Chart colour values (main `--aa-*` / `--admin-dash-*` vs React `--chart-*`).
- React export toast text (`useQueuePanelExport` not read).
- Presence event source on main (Echo channel).
- Export storage path and cleanup (`RequestAdminExportAction` and job not read).
- `DisplayDate::FORMAT` value (affects Analytics summary).
- PG numeric string precision for Storage `used_percent`.
- Dark-mode chart re-render on React.
- `CaseAgentBriefLimitStatus::label()` text.
- Whether React `useFormModal` does client-side checks.
- React i18n keys not individually checked (for example `type_a_name_to_search`).
- Storage quota modal partial `filament.shared.adjust-storage-quota-modal` not read.