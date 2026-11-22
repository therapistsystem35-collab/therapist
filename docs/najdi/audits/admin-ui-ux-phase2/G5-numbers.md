# G5 Numbers report

## Files changed
- pages/admin/Analytics.tsx: AdminStatCard grids (auto columns), deltas with period, refresh note in InfoTip, AdminCheckbox, FilterBar admin, four TableFrame tables become DataTable admin.
- pages/admin/analyticsFormat.ts: new `tidyChange` helper.
- pages/admin/AiUsage.tsx, CaseBriefLimits.tsx, CompanyExpenses.tsx, SubscriptionPlans.tsx, SubscriptionPlansViewMode.tsx, PlanDetails.tsx.
- lib/api/admin/subscriptionPlans.ts: added optional `months` to `PreviewPeriod` (type only; the payload already sends it).
- Tests updated: Analytics, AiUsage, CaseBriefLimits, SubscriptionPlans, SubscriptionPlansViewMode, PlanDetails (CompanyExpenses unchanged).
- lang/en/admin.php and lang/ar/admin.php: groups analytics, ai_usage, case_brief_limits, company_expenses, subscription_plans, subscription_plans_view_mode, plan_details (English values in both).

## Parity tables (summary)
Analytics: every card, chart, table column, filter and action kept. KPI and revenue cards: same label/value/note, delta now `delta` + period. Tables keep all columns. The "N failed" text on the WhatsApp KPI card is now a danger badge (same text). WhatsApp panel "Failed" card gains a hint "of N sent" (same numbers). No removals.
AI usage: all six stats, three charts, table kept. No-data state: zeros in one compact row plus one EmptyState (token trends and table hidden because they only repeat "no data"). Token trends with no data in any of the three: one EmptyState instead of three. Removed duplicate: nothing removed on populated pages.
Brief limits: count (SummaryStrip + sr-only copy merged into one visible live line), usage, status badge, row actions kept.
Company expenses: count line replaces SummaryStrip; all columns and filters kept.
Subscription plans: cards, filters, add-ons, comparison kept; comparison is now a DataTable.
Plan preview: all facts kept except two exact duplicates (below).
Plan details: all fields kept except the duplicate Status row.

## Relabels (old to new)
- Analytics meta line "Last 30 days · Updated 2 min ago" to "Last 30 days" plus an info button "About the refresh time" holding the server text.
- Analytics deltas: "↑ +5%" shown as "+5%" with "vs previous period" (or "vs 40 in the previous period"); "↓ -100.0%" to "-100%".
- AI usage subtitle: "OpenAI case-brief requests across all therapists — tokens, status, and spend over time." to "Case-brief requests sent to OpenAI across all therapists, with tokens and status over time."
- "Prompt / input" to "Sent to the model"; "Completion / output" to "Returned by the model".
- "Case brief OpenAI calls will appear here after a generate." to "Requests to OpenAI appear here after a brief is generated."
- "Cached for N minutes" (server text) to "Refreshes every N minutes" (from cache.seconds).
- Requests section heading "Requests" to "Request log"; new line "Showing This month" / "from to to" for the range.
- Brief limits subtitle to "Choose which therapists can generate case briefs, set a request limit, and turn access on or off."; empty text to "Add a therapist to let them generate case briefs. They will see their remaining requests in the sidebar."; confirm button "Confirm" to "Activate" / "Deactivate"; empty-state button is secondary.
- Company expenses subtitle to "Track operating costs such as hosting, subscriptions and contractors."; new "Date range" label; empty-state button secondary.
- Subscription plans: "View mode" button to "Plan preview"; "No add-ons configured" to "No add-ons yet"; "Seed the add-on catalog to manage pricing here." to "Add-ons you offer alongside plans will appear here."; comparison ticks to "Included" / "Not included".
- Plan preview: title and breadcrumb "View mode" to "Plan preview"; toggle "1 mo / 12 mo" to "1 month / 12 months".
- Plan details: subscriptions column "Created" to "Started"; "Details" header now screen-reader only; the eye icon to a labelled "View" button; empty discounts description to "Add a discount to offer subscribers a lower price."

## Removed duplicates
- Plan preview: "Up to N patients" and "X total storage" lines (same facts as "Max patients: Up to N" and "Storage: X"); the "N% off" footer tag (same as the "N% off · Valid until" line).
- Plan details: "Status: Active" row in General information (same as the badge under the title).
- Plan preview: second navigation path (breadcrumb parent link) removed; the back link stays.
- Brief limits: sr-only count paragraph merged into the visible count.

## "$360 for 1 month" trace (item 17)
Not reproducible from current code or data. I called `SubscriptionPlanPreviewService::buildPreviewPayload()` against the dev DB: period "1" gives Starter $15 (discounted $12.75) and Basic $30; period "12" gives Starter $180 / $153 and Basic $360 / $360. The page reads `plan.periods[String(months)]` and labels it from the same `months` state, so $360 can only appear under "for 1 month" if the 12-month entry is shown under a 1-month label. The before screenshot's numbers ($180 struck, $153, $360) are exactly the 12-month entries. Likely cause: the screenshot was taken from an older or stale built bundle, or after the toggle state changed. Client hardening done: the "for N months" label now comes from the period object (`period.months`), so a total cannot carry another period's name. No stored price touched. Needs backend: nothing proven; if it still shows live, send the raw `/api/admin/subscription-plans/preview` response.

## Test changes
- Analytics.test: "Last 30 days · Updated 2 min ago" to "Last 30 days" plus button "About the refresh time"; button "Clear" to "Clear all" (x2).
- AiUsage.test: "Cached for 5 minutes" to "Refreshes every 5 minutes"; added "Showing This month"; fresh install no longer shows "No token history yet" (one "No AI requests yet" heading); "Clear" to "Clear all" (x2).
- CaseBriefLimits.test: confirm button "Confirm" to "Deactivate".
- SubscriptionPlans.test: link "View mode" to "Plan preview" (x2); "No add-ons configured" to "No add-ons yet"; "Clear" to "Clear all".
- SubscriptionPlansViewMode.test: breadcrumb expectation now `[{url:null,label:'Plan preview'}]`; removed assertions for the two removed duplicate lines; radio "12 mo" to "12 months".
- PlanDetails.test: "Clear" to "Clear all".

## Needs backend
- Analytics refresh note ("Charts refresh every 5 to 15"), sessions note and KPI notes are server text; unit wording must change server side.
- Analytics WhatsApp failure rate: payload has total and failed only on the channel card; the KPI card only sends "N failed" text. A numeric failure rate on the KPI card needs a field.
- AI usage: exact range for presets (only `period_label`); no cost figure in the payload.
- Company expenses: a total for the selected range (not computed client side).
- Subscription plans: no "highlighted" flag on plans (no card is highlighted now); no create-add-on endpoint, so the add-ons empty state has no button.

## Needs from another group
- G0: none blocking. Used `primary`, `sticky`, ListRow `status`, FilterBar admin, status keys `active`/`inactive`. The `current` / `highlighted` keys are unused because the data marks no plan.
- Date range segmented control wraps at 375 below the FilterBar drawer; it is stacked in the phone drawer and forced to one line from 768 up with a wrapper class in my page. A native single-row option in PeriodPicker would be cleaner.

## Skipped
- Tabs on Analytics keep the shared default Tabs (same as Therapist Details); no change needed for size.
- Sparkline "no data" note for flat zero lines (spark shape not verified).
- Hiding Type/Status filters on an empty discounts list (ruled out by the brief).
- Per-card feature list cut on plan cards (would remove data).
- Comparison highlight column: removed because no plan is marked by data.

## Results
- `npx tsc --noEmit`: only the 4 known failures (physio exercises x2, booking mobile test, LocationFormModal). None in my files.
- oxlint on my files: only pre-existing a11y warnings (role img/region/status).
- Vitest, 9 files: 92 tests passed (Analytics, analyticsFormat, analyticsCharts, AiUsage, CaseBriefLimits, CompanyExpenses, SubscriptionPlans, SubscriptionPlansViewMode, PlanDetails).
- i18n:export ran in the container (it had been stopped; `docker start myproject-app-1` was needed). `php -l` clean on both lang files.
