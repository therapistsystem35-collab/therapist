# Admin business

Business nav group: Analytics, AI Usage, AI Brief Limits, Subscription Plans (+ details/view mode/addons/discounts), Billing, Whish Pay, Company Expenses.

### Feature: Admin analytics

#### Purpose

Platform/therapist usage and business health for a selected period. Deferred section loads.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/analytics` |
| Nav | Business · **Analytics** · sort 5 |
| Gate | `isAdmin()` |

#### UI structure

Period pills **7 days** / **30 days** / **90 days** / **12 months** / **Custom**; plan/therapist filters; **Compare with previous**; **Apply**; **Export**. Sticky section nav. Chart.js sections loaded via `loadSection`.

#### User operations

##### Apply filters / load sections

- `HasAnalyticsPeriod` default `period=30_days`, `compare=true`.
- Validation: “Choose a valid date range.” · “Choose both custom dates.” · “Use valid calendar dates.” · “The end date must be on or after the start date.” · “Custom ranges cannot be longer than 24 months.” · valid plan/therapist messages.
- Bad filters toast title **Check the analytics filters**.
- Processing: `AdminAnalyticsService` (read-only; no CRUD Actions).
- Export: `filament.admin.exports.analytics`.

Exact KPI card labels from domain payloads — **Unverified** if hardcoded elsewhere.

#### States

Section skeletons until `ready[$key]`; cache meta copy for past vs live periods.

#### Related features

Therapist details links; Analytics domain services.

#### Code references

- `app/Filament/Admin/Pages/Analytics.php`
- `app/Domains/Analytics/Admin/Services/*`

---

### Feature: AI usage

#### Purpose

OpenAI case-brief request log across therapists — tokens, status, spend (no clinical payloads).

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/ai-usage` |
| Nav | Business · sort 6 |
| Authz | `viewAny` `CaseAgentBriefRequest` |

#### UI structure

Period **Weekly** / **Monthly** / **Yearly**; custom range Apply/Clear; request/status filters; summary cards; charts; paginated table 20/page.

#### User operations

##### Filter dashboard

- `AiUsageAdminService::getSummary` + charts; custom range notify **Incomplete date range** / **Invalid date range** (`ValidatesCustomDateRangeApply`).
- Cache TTL 60s. No write Actions.

#### States

Empty “No AI requests yet” / “No requests in this period”.

#### Related features

AI brief limits; CaseAgentBriefRequest.

#### Code references

- `app/Filament/Admin/Pages/AiUsage.php`
- `AiUsageAdminService`, `AiUsageFilterData`

---

### Feature: AI brief limits

#### Purpose

Per-therapist case-brief access: request cap + active/inactive.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/ai-brief-limits` |
| Nav | Business · **AI Brief Limits** · sort 7 |
| Authz | `viewAny` `CaseAgentBriefLimit` |

#### UI structure

Header **Add access**. Filters Search/Status Apply/Clear. Table Usage + Edit/Activate|Deactivate. Pattern A modals. EncryptedId on row ops.

#### User operations

##### Add / Edit / Toggle

- Create: Therapist*; Request limit* (default `config('services.openai.brief_request_limit', 40)`); limit 1…`MAX_LIMIT` **500**. Messages: **Select a therapist.** Eligible: “That therapist cannot be added, or already has a limit.”
- `CreateCaseAgentBriefLimitAction` → **Case brief access added.** Busy **Add access** / **Adding…**.
- Update: `UpdateCaseAgentBriefLimitAction` → **Request limit updated.** Min = max(1, used).
- Toggle: `ToggleCaseAgentBriefLimitStatusAction` → **Case brief access is active/inactive.** Confirm **Change access**.

#### States

Empty “No case brief access yet” / filtered no-match. Paginate 15.

#### Related features

AI usage; physio case brief.

#### Code references

- `app/Filament/Admin/Pages/CaseBriefLimits.php`
- Create/Update/Toggle CaseAgentBriefLimit Actions

---

### Feature: Subscription plans

#### Purpose

Manage tiers (limits, pricing, features), add-on pricing, plan details (discounts), and public-style view mode.

#### Access and navigation

| Item | Value |
|---|---|
| List | `/admin-dashboard/subscription-plans` · Business sort 20 |
| Details | `plan-details?plan_id=` hidden nav |
| View mode | `subscription-plans/view-mode` hidden |
| Authz | `SubscriptionPlanPolicy` / `AddonCatalogPolicy` |

#### UI structure

List: **Add plan** · **View mode**; status/billing filters; plan cards; comparison matrix; add-ons **Edit pricing**. Pattern A add/edit plan + addon. Details: general info, subscriptions, discounts. View mode: read-only preview via `SubscriptionPlanPreviewService`.

#### User operations

##### Create / update plan

- Fields: Plan name · Price · Max patients · Max storage (GB) · features · **1 month** / **12 months** · Duration in days · Description · Active.
- Constraints (`SubscriptionPlanFieldGuard`): name 3–120; price ≥0 & `<5000`; max_patients 0…`<5000`; storage 0–100 GB; desc ≤1000; duration_days 1–1000; ≥1 period or duration — “Enable at least one billing period, or set Duration in days.”; unique name.
- `SubscriptionPlanService::createPlan|updatePlan` → **Subscription plan created/updated successfully**.

##### Addon pricing

- `UpdateAddonCatalogAction` → **Add-on updated successfully**.

##### Plan details — discounts / delete

- Edit plan same constraints. Delete → **Subscription plan deleted** or `This plan cannot be deleted while subscriptions are linked to it.`
- Create discount (repository create, not named Action) → **Discount created successfully**. Types Percentage/Fixed; value rules; expiry `after:today`; ≥1 billing period; one active discount.
- Toggle `setDiscountActive` → **Discount activated/deactivated**.

##### View mode

- Read-only cards; **Not offered** if period unavailable; empty “No active plans to preview”.

#### States

Active/Inactive; empty “No subscription plans yet” / filter miss; addons “No add-ons configured”.

#### Related features

Therapist assign plan; physio subscription; public home preview.

#### Code references

- `SubscriptionPlans.php`, `PlanDetails.php`, `SubscriptionPlansViewMode.php`
- `SubscriptionPlanService`, `UpdateAddonCatalogAction`, discount repository

---

### Feature: Billing

#### Purpose

Global therapist payment tracking; only write found is edit amount.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/billing` (Filament default slug) |
| Nav | Business · sort 21 |

#### UI structure

Stats: Total paid · Paid · Failed · Outstanding. Livewire `AdminPaymentsTable`: search, status, plan, order; **Edit amount**; View therapist. 25/page.

#### User operations

##### Save amount

- **Edit amount** → `submitEditAmountFromClient` → `UpdatePaymentAmountAction`.
- Rules: amount required, numeric, min 0, max 99999999.99, decimal:0,2. Messages: “Enter a payment amount.” etc.
- **Results:** **Payment amount updated**. `PaymentPolicy::update` → admin.
- No refund/status-change UI on this page.

#### States

Stat cards cached 60s. Outstanding aggregation meaning **Unverified**.

#### Related features

Therapist details; payments domain.

#### Code references

- `app/Filament/Admin/Pages/Billing.php`
- `UpdatePaymentAmountAction`, `AdminBillingService`

---

### Feature: Whish Pay

#### Purpose

Admin sandbox: $1 test checkout, intent list, status refresh, config dump.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/whish-pay` |
| Nav | Business · sort 22 |
| Gate | `isAdmin()` |

#### UI structure

Configuration panel (Enabled, credentials ready, URLs — no secrets). **Pay $1 (test)** / Starting Whish… · **Check status**. Recent intents + follow-up detail.

#### User operations

##### Pay $1 test

- `WhishCheckoutService::startCheckout` purpose `AdminTest`, amount 1.0, invoice “TheraLink admin Whish $1 test” → redirect collect URL.
- Fail toast **Whish checkout failed**.

##### Refresh status

- `refreshSelectedStatus` → **Status refreshed** / **Status refresh failed**; need selected intent.

#### States

Empty “No Whish intents yet”. Session `whish_flash`.

#### Related features

Physio subscription Whish callbacks `/whish/redirect/*`.

#### Code references

- `app/Filament/Admin/Pages/WhishPay.php`
- `WhishCheckoutService`, `WhishPayClient`, `config('services.whish.*')`

---

### Feature: Company expenses

#### Purpose

Operating cost ledger + expense categories.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/company-expenses` |
| Nav | Business · sort 23 |
| Authz | `viewAny` CompanyExpense |

#### UI structure

CTAs **Categories** · **Record expense**. Filters Category + paid date presets/custom Apply/Clear. Table 10/page. Pattern A expense + category modals.

#### User operations

##### Record / edit / delete expense

- Fields: Category* · Payee* · Amount (USD)* · Paid date* · Description max 5000.
- Validation: category in active ids; payee 1–255; amount 0.01–99999999.99; paid_at required. Messages “Category/Payee/Amount/Paid date is required.”
- Actions: Create/Update/DeleteCompanyExpenseAction → **Expense recorded/updated/deleted**.

##### Categories

- Create/Update/deactivate → Create/UpdateExpenseCategoryAction → **Category created/updated/deactivated**.

#### States

Empty “No expenses yet” (no separate filtered empty copy).

#### Related features

Does not post into therapist income statement.

#### Code references

- `app/Filament/Admin/Pages/CompanyExpenses.php`
- `app/Domains/CompanyExpenses/*`
