# TheraLink Subscription & Billing Flow — Full Reference Report

> **Recon date:** 2026-07-09 · **Mode:** read-only codebase audit · **Purpose:** portable blueprint for rebuilding this system on any stack.

---

## A. Executive Summary

TheraLink has a **substantially built** subscription system — far beyond the stale map in the original task brief. The domain layer (`app/Domains/Subscriptions/`) is mature: plan CRUD with discounts, admin assignment, therapist self-subscribe (demo checkout), cancellation with 7-day grace, payment recording, billing history tables, and a daily expiry command. **Access control** is driven by `therapist_profiles.subscription_ends_at`, not `subscriptions.status` alone.

What remains incomplete: **real payment gateway** (only `DemoSubscriptionPaymentGateway` — always `paid`), **`payment_reminder` setting** (stored, never consumed), **automatic renewal** (no job extends subscriptions), **LBP dual-currency in billing** (profile has `currency`/`lbp_rate`; payments are USD-only), **admin dashboard MRR/subscription stats** (hardcoded placeholders), and the legacy `Enums\SubscriptionPlan` enum (unused stub). Admin and physio **Billing pages are live** with real payment data — not static placeholders.

---

## B. Data Model

### ERD (conceptual)

```
subscription_plans (1) ──< subscriptions (N) >── (1) users [therapist_id]
       │                         │
       │                         └──< payments (N)
       │
       └──< discount_subscription_plans (N)

therapist_profiles (1) ── (1) users
  - subscription_ends_at  ← SOURCE OF TRUTH for access
  - max_patients, max_storage  ← derived from assigned plan

add_validity_days ──> users (therapist_id), therapist_profiles
  - manual extensions & cancellation grace periods
```

### `subscription_plans`

| Column | Type | Nullable | Default | Index |
|--------|------|----------|---------|-------|
| id | bigint PK | no | auto | PK |
| name | string | no | — | **unique** |
| price | decimal(10,2) | no | — | — |
| max_patients | unsigned int | no | 100 | — |
| max_storage_mb | unsigned int | no | 1024 | — |
| desc | text | yes | null | — |
| is_active | boolean | no | true | — |
| has_1_month | boolean | no | false | — |
| has_3_month | boolean | no | false | — |
| has_6_month | boolean | no | false | — |
| has_12_month | boolean | no | false | — |
| created_at, updated_at | timestamps | — | — | — |

**Migration:** `database/migrations/2026_04_29_000028_create_subscription_plans_table.php` (also creates `discount_subscription_plans` in same file).

### `discount_subscription_plans`

| Column | Type | Nullable | Default | Index |
|--------|------|----------|---------|-------|
| id | bigint PK | no | auto | PK |
| subscription_plan_id | FK → subscription_plans | no | — | index(subscription_plan_id, is_active) |
| has_1/3/6/12_month | boolean | no | false | — |
| is_active | boolean | no | true | — |
| expiry_date | date | yes | null | index |
| discount_type | string | no | — | — |
| discount_value | decimal(10,2) | no | — | — |
| timestamps | — | — | — | — |

### `subscriptions`

| Column | Type | Nullable | Default | Index |
|--------|------|----------|---------|-------|
| id | bigint PK | no | auto | PK |
| therapist_id | FK → users | no | — | index |
| plan_id | FK → subscription_plans | yes | null | — |
| duration | unsigned tinyint | yes | null | — |
| plan_json | json | yes | null | — |
| discount_json | json | yes | null | — |
| discount_id | FK → discount_subscription_plans | yes | null | — |
| total_price | decimal(10,2) | no | 0 | — |
| **status** | string(20) | no | `'active'` | index *(added later)* |
| cancelled_at | timestamp | yes | null | — |
| notes | text | yes | null | — |
| timestamps | — | — | — | — |

**Schema drift:** `database/migrations/2026_07_04_000001_add_status_to_subscriptions_table.php` adds `status`, backfills `cancelled` where `cancelled_at` set, marks non-latest/expired rows.

### `payments`

| Column | Type | Nullable | Default | Index |
|--------|------|----------|---------|-------|
| id | bigint PK | no | auto | PK |
| subscription_id | FK → subscriptions | no | — | index(subscription_id, status) |
| amount | decimal(10,2) | no | — | — |
| currency | string(3) | no | `'USD'` | — |
| payment_provider | string | no | — | index(payment_provider, status) |
| transaction_id | string | yes | null | **unique** |
| status | enum | no | `'pending'` | — |
| paid_at | timestamp | yes | null | — |
| failed_at | timestamp | yes | null | — |
| invoice_number | string | yes | null | — |
| provider_response | json | yes | null | — |
| notes | text | yes | null | — |
| timestamps | — | — | — | — |

DB enum values: `pending`, `paid`, `failed`, `overdue`, `refunded`.

### `add_validity_days`

| Column | Type | Nullable | Default | Index |
|--------|------|----------|---------|-------|
| id | bigint PK | no | auto | PK |
| therapist_id | FK → users | no | — | index(therapist_id, id) |
| therapist_profile_id | unsigned bigint | no | — | — |
| days | unsigned smallint | no | — | — |
| from_date | timestamp | yes | null | *(added 2026-07-04)* |
| to_date | timestamp | yes | null | *(added 2026-07-04)* |
| notes | text | yes | null | — |
| timestamps | — | — | — | — |

**Migrations:** `2026_06_23_000003_create_add_validity_days_table.php`, `2026_07_04_000002_add_from_to_dates_to_add_validity_days_table.php`.

**Notes markers (greppable):**

| Source | `notes` prefix / value |
|--------|------------------------|
| Admin manual days | Free text (optional) |
| Admin referral gift | `Referral gift: ` (+ optional admin note) |
| Pre-expiry auto-grace job | `Auto grace: subscription expiry approaching (scheduled job)` |
| Therapist cancel grace | Cancellation-specific note from cancel service |

### `therapist_profiles` (subscription-relevant)

| Column | Type | Nullable | Default |
|--------|------|----------|---------|
| subscription_ends_at | timestamp | yes | null |
| plan_expiry_popup_acknowledged_at | timestamp | yes | null |
| referral_gift_granted_at | timestamp | yes | null |
| referral_gift_popup_acknowledged_at | timestamp | yes | null |
| max_patients | unsigned int | yes | null |
| max_storage | unsigned int | yes | null |
| currency | string | no | `'USD'` |
| lbp_rate | decimal(15,2) unsigned | no | 90000 |

### Enums

**`PaymentStatus`** (`app/Domains/Subscriptions/Enums/PaymentStatus.php`):

| Case | Value |
|------|-------|
| Pending | `pending` |
| Paid | `paid` |
| Failed | `failed` |
| Overdue | `overdue` |
| Refunded | `refunded` |

**`SubscriptionStatus`** (`app/Domains/Subscriptions/Enums/SubscriptionStatus.php`):

| Case | Value |
|------|-------|
| Active | `active` |
| Cancelled | `cancelled` |
| Expired | `expired` |

**`DiscountType`**: `percentage`, `fixed`

**`Enums\SubscriptionPlan`** — legacy stub with only `Basic`; **not used** by live plan model.

### Models & relationships

| Model | File | Relationships |
|-------|------|---------------|
| `SubscriptionPlan` | `Models/SubscriptionPlan.php` | hasMany `Subscription` (plan_id), hasMany `DiscountSubscriptionPlan` |
| `Subscription` | `Models/Subscription.php` | belongsTo `User` (therapist_id), `SubscriptionPlan`, `DiscountSubscriptionPlan`; hasMany `Payment` |
| `Payment` | `Models/Payment.php` | belongsTo `Subscription` |
| `AddValidityDay` | `Models/AddValidityDay.php` | belongsTo `User`, `TherapistProfile` |
| `DiscountSubscriptionPlan` | `Models/DiscountSubscriptionPlan.php` | belongsTo `SubscriptionPlan` |

### Model fillable & casts (verified)

**`SubscriptionPlan` fillable:** `name, price, max_patients, max_storage_mb, desc, is_active, has_1_month, has_3_month, has_6_month, has_12_month`

**Casts:** `price → float`, `is_active → boolean`, `max_patients/max_storage_mb → integer`, `has_*_month → boolean`

**`Subscription` fillable:** `therapist_id, plan_id, duration, plan_json, discount_json, discount_id, total_price, status, cancelled_at, notes`

**Casts:** `plan_json/discount_json → array`, `discount_id/duration → integer`, `total_price → decimal:2`, `status → SubscriptionStatus`, `cancelled_at → datetime`

**`Payment` fillable:** `subscription_id, amount, currency, payment_provider, transaction_id, status, paid_at, failed_at, invoice_number, provider_response, notes`

**Casts:** `amount → float`, `status → PaymentStatus`, `paid_at/failed_at → datetime`, `provider_response → array`

---

## C. Lifecycle / State Machine

### Subscription access (runtime truth)

| State | Condition | Effect |
|-------|-----------|--------|
| **Active access** | `subscription_ends_at` is null OR future | Therapist can log in and use physio panel |
| **Expired access** | `subscription_ends_at` is past | Login blocked; mid-session logout (`TherapistSubscriptionGuard`) |

`subscription_ends_at = null` = **legacy unlimited** (tested in `TherapistSubscriptionLoginTest`).

### `SubscriptionStatus` (historical row state)

| Status | How reached | Automatic? |
|--------|-------------|------------|
| `active` | Create on assign/subscribe/manual days | On create |
| `cancelled` | `cancelActiveRowsForTherapist()` before new plan; therapist cancel; `markCancelled()` | Manual + automatic on reassignment |
| `expired` | `CheckSubscriptionExpiryCommand` → `markExpired()` on latest plan row when profile end date passed | ✅ Daily 08:00 |

### Payment status

| Status | Coded today? | Trigger |
|--------|--------------|---------|
| `paid` | ✅ | `DemoSubscriptionPaymentGateway::charge()` always creates paid |
| `pending` | 🔶 | Schema + factories; no production path |
| `failed` | 🔶 | Schema + factories only |
| `overdue` | 🔶 | Schema + factories only |
| `refunded` | ❌ | No service path |

### Key transitions

| Transition | Trigger | Status |
|------------|---------|--------|
| Admin creates therapist + plan | `TherapistService::createTherapist()` | ✅ |
| Admin assigns/changes plan | `TherapistSubscriptionAssignmentService::assignPlan()` | ✅ Resets window from **now** |
| Admin adds manual days | `assignManualDays()` | ✅ Extends from current end |
| Admin sends referral gift | `GrantReferralGiftToTherapistAction` → `assignManualDays()` (30 days, `Referral gift: ` notes) | ✅ Extends from current end |
| Pre-expiry auto-grace job | `SubscriptionExpiryGraceService` → `assignManualDays()` (3 days) | ✅ Extends from current end |
| Therapist self-subscribes | `TherapistSelfSubscriptionService::subscribeViaDemoPayment()` | ✅ Resets from now |
| Therapist cancels | `TherapistSubscriptionCancellationService::cancelForTherapist()` | ✅ 7-day grace via `add_validity_days` |
| Expiry notifications | `theralink:check-subscription-expiry` (daily) | ✅ Respects `expiry_reminders` setting |
| Auto-renewal | — | ❌ NOT CODED |
| Payment reminders | — | ❌ `payment_reminder` setting unused |
| Upgrade proration | — | ❌ NOT CODED |
| Failed payment retry | — | ❌ NOT CODED |

---

## D. Code Architecture Map

### Layering (DDD)

```
Filament Pages / Livewire  →  Actions (execute DTO)  →  Services  →  Repositories  →  Models
                                    ↓
                              Payment Gateway (interface)
                              Events → Listeners (audit)
```

### Actions (all `execute()` only)

| File | Purpose | Input DTO | Returns |
|------|---------|-----------|---------|
| `Actions/CreateSubscriptionPlanAction.php` | Create plan | `CreateSubscriptionPlanDTO` | `SubscriptionPlan` |
| `Actions/UpdateSubscriptionPlanAction.php` | Update plan | `UpdateSubscriptionPlanDTO` | `SubscriptionPlan` |
| `Actions/DeleteSubscriptionPlanAction.php` | Delete plan | `DeleteSubscriptionPlanDTO` | void |
| `Actions/CreateDiscountSubscriptionPlanAction.php` | Add plan discount | `CreateDiscountSubscriptionPlanDTO` | `DiscountSubscriptionPlan` |
| `Actions/UpdateDiscountSubscriptionPlanStatusAction.php` | Toggle discount | `UpdateDiscountStatusDTO` | `DiscountSubscriptionPlan` |
| `Actions/AssignPlanSubscriptionToTherapistAction.php` | Admin plan assignment | `AssignPlanSubscriptionData` | `Subscription` |
| `Actions/AssignManualDaysToTherapistAction.php` | Admin manual day extension | `AssignManualDaysSubscriptionData` | `Subscription` |
| `Actions/GrantReferralGiftToTherapistAction.php` | Admin referral gift (1 month) | `GrantReferralGiftData` | `Subscription` |
| `Actions/SubscribeTherapistToPlanAction.php` | Therapist self-subscribe | `SubscribeTherapistPlanData` | `Subscription` |
| `Actions/CancelTherapistSubscriptionAction.php` | Therapist cancellation | `CancelTherapistSubscriptionData` | `Carbon` (new ends_at) |

### Services

| File | Purpose | Key methods |
|------|---------|-------------|
| `Services/SubscriptionPlanService.php` | Plan CRUD + events | `createPlan`, `updatePlan`, `deletePlan` |
| `Services/DiscountSubscriptionPlanService.php` | Discount management | CRUD + status |
| `Services/TherapistSubscriptionAssignmentService.php` | Admin assign plan/days | `assignPlan`, `assignManualDays` |
| `Services/TherapistSelfSubscriptionService.php` | Therapist checkout | `subscribeViaDemoPayment` |
| `Services/TherapistSubscriptionCancellationService.php` | Cancel + grace | `cancelForTherapist` |
| `Services/TherapistSubscriptionAccountService.php` | UI context builder | `buildAccountContext` |
| `Services/TherapistSubscriptionHistoryService.php` | Merged history | `paginateForTherapist` (subscriptions + validity days) |
| `Services/ReferralGiftPopupService.php` | Referral gift login popup | `shouldShowPopup`, `acknowledgePopup` |
| `Services/ExpiryNoticeService.php` | Expiry/grace login popup | `resolveForUser`, acknowledge plan/AI popups |
| `Services/TherapistBillingService.php` | Therapist payments | `paginateForTherapist`, `statsForTherapist` |
| `Services/AdminBillingService.php` | Global payments | `paginateAll`, `statsGlobal` |
| `Services/SubscriptionPlanPreviewService.php` | Plan cards + pricing | `buildPreviewPayload` |

### Repositories

Interfaces in `Interface/Repositories/`, implementations in `Repositories/`, bound in `AppServiceProvider`:

| Interface | Implementation |
|-----------|----------------|
| `ISubscriptionPlanRepository` | `SubscriptionPlanRepository` |
| `ISubscriptionRepository` | `SubscriptionRepository` |
| `IPaymentRepository` | `PaymentRepository` |
| `IDiscountSubscriptionPlanRepository` | `DiscountSubscriptionPlanRepository` |
| `IAddValidityDayRepository` | `AddValidityDayRepository` |

### Gateway

- **Interface:** `Interface/Gateways/ISubscriptionPaymentGateway.php`
  - `charge(Subscription $subscription, float $amount, string $currency = 'USD'): Payment`
- **Implementation:** `Gateways/DemoSubscriptionPaymentGateway.php` (only binding; `PROVIDER = 'demo'`)

### DTOs (all readonly, constructor promotion, no methods)

| DTO | Fields |
|-----|--------|
| `CreateSubscriptionPlanDTO` | name, price, maxPatients, maxStorageMb, desc, isActive, has1/3/6/12Month |
| `UpdateSubscriptionPlanDTO` | same shape as create |
| `DeleteSubscriptionPlanDTO` | planId |
| `CreateDiscountSubscriptionPlanDTO` | planId, discountType, discountValue, periods, expiryDate, isActive |
| `UpdateDiscountStatusDTO` | discountId, isActive |
| `AssignPlanSubscriptionData` | therapistProfileId, therapistUserId, planId, durationMonths, ?discountId |
| `AssignManualDaysSubscriptionData` | therapistProfileId, therapistUserId, days, ?notes |
| `GrantReferralGiftData` | therapistProfileId, therapistUserId, adminUserId, ?notes |
| `SubscribeTherapistPlanData` | therapistProfileId, therapistUserId, planId, durationMonths |
| `CancelTherapistSubscriptionData` | therapistUserId |

### Support / guards

| Class | Role |
|-------|------|
| `Support/SubscriptionDurationCalculator.php` | 30 days/month; `fromNow`, `extensionBase`, `extendFromCurrent` |
| `Support/ReferralGiftSupport.php` | 1-month gift days; `NOTES_PREFIX = 'Referral gift: '` |
| `Support/SubscriptionPlanPricing.php` | Period support, discount math, `formatMoney` ($ prefix) |
| `Support/SubscriptionPlanUsageGuard.php` | Blocks downgrade below current patient/storage usage |
| `Support/SubscriptionPlanFieldGuard.php` | Plan field validation (name 3–120, price 0–5000, etc.) |
| `Therapists/Support/TherapistSubscriptionGuard.php` | Login/access expiry check |
| `Support/PaymentTableRowFormatter.php` | Payment UI rows (therapist + admin variants) |
| `Support/SubscriptionTableRowFormatter.php` | Subscription history rows |
| `Support/ValidityDayRowFormatter.php` | Manual day history rows |

### Policies

| Policy | Rules |
|--------|-------|
| `Policies/SubscriptionPlanPolicy.php` | Admin-only: viewAny, create, update, view, delete |
| `Policies/SubscriptionPolicy.php` | `subscribe` (therapist), `cancel` (own subscription) |

Registered in `AppServiceProvider` against `SubscriptionPlan` and `Subscription` models.

### Events & listeners

| Event | Listener |
|-------|----------|
| `Events/SubscriptionPlanCreated` | `RecordSubscriptionPlanAuditLogs::handleCreated` |
| `Events/SubscriptionPlanUpdated` | `RecordSubscriptionPlanAuditLogs::handleUpdated` |
| `Events/SubscriptionPlanDeleted` | `RecordSubscriptionPlanAuditLogs::handleDeleted` |
| `Events/DiscountSubscriptionPlanCreated` | — |
| `Events/DiscountSubscriptionPlanStatusChanged` | — |

### Console / schedule

| Command | Schedule | Purpose |
|---------|----------|---------|
| `theralink:check-subscription-expiry` | Daily 08:00 (`routes/console.php`) | Expiry notifications + mark subscription expired |

### Cross-domain integration

| File | Role |
|------|------|
| `Domains/Therapists/Services/TherapistService.php` | Initial subscription + payment on therapist create; partial plan updates on edit |
| `Core/Auth/Responses/LoginResponse.php` | Blocks expired therapists at login |
| `Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php` | Logs out expired therapists mid-session |
| `Providers/FortifyServiceProvider.php` | Login credential check includes subscription guard |

---

## E. UI / Entry Points

### Admin panel — base path `/admin-dashboard`

| Route | File | What user can do | Status |
|-------|------|------------------|--------|
| `/subscription-plans` | `Filament/Admin/Pages/SubscriptionPlans.php` | Create/edit plans (modal forms) | ✅ |
| `/plan-details?plan_id={id}` | `Filament/Admin/Pages/PlanDetails.php` | Edit plan, manage discounts, delete | ✅ |
| `/subscription-plans/view-mode` | `Filament/Admin/Pages/SubscriptionPlansViewMode.php` | Read-only plan preview | ✅ |
| `/billing` | `Filament/Admin/Pages/Billing.php` + `AdminPaymentsTable` Livewire | Global payment stats + searchable/filterable table | ✅ Live data |
| `/therapists` | `Filament/Admin/Pages/Therapist/Therapists.php` | Create therapist with `plan_id` + `duration_months` + optional discount | ✅ |
| `/therapist-details?therapist_id={encrypted}` | `Filament/Admin/Pages/Therapist/TherapistDetails.php` | Assign plan, manual days, **send referral gift**, view subscription history, renewal date | ✅ |
| System settings (notifications) | `Filament/Admin/Pages/SystemSettings.php` | Toggle `payment_reminder`, `expiry_reminders` | 🔶 Settings only |
| Dashboard subscription/MRR cards | `resources/views/filament/admin/pages/dashboard.blade.php` | — | ❌ Hardcoded `94`, `$48.2k`, `92% renewal` |

### Physio panel — base path `/physio-dashboard`

| Route | File | What user can do | Status |
|-------|------|------------------|--------|
| `/subscription` | `Filament/Physio/Pages/Subscription.php` | View plans, subscribe (demo), cancel, current plan banner | ✅ |
| `/billing` | `Filament/Physio/Pages/Billing.php` + `TherapistPaymentsTable` | Payment history, usage stats/trends | ✅ PRD §4.10 largely met |

### Patient panel

No subscription/billing UI found.

### Error page

`resources/views/errors/402.blade.php` — generic "Payment Required"; not wired to subscription flow.

### Livewire components

| Component | File | Purpose |
|-----------|------|---------|
| `AdminPaymentsTable` | `Filament/Admin/Livewire/AdminPaymentsTable.php` | Paginated global payments with search/status/plan filters |
| `TherapistPaymentsTable` | `Filament/Physio/Livewire/TherapistPaymentsTable.php` | Therapist-scoped payment history |
| `TherapistSubscriptionHistoryTable` | `Filament/Admin/Livewire/TherapistSubscriptionHistoryTable.php` | Admin view of therapist subscription history |
| `SubscriptionHistoryTable` | `Filament/Physio/Livewire/SubscriptionHistoryTable.php` | Physio subscription + validity day history |
| `TherapistValidityDaysTable` | `Filament/Admin/Livewire/TherapistValidityDaysTable.php` | Admin validity day records |
| `PhysioReferralGiftModal` | `Livewire/PhysioReferralGiftModal.php` | One-time celebratory popup after referral gift (physio panel mount) |
| `PhysioExpiryNoticeModal` | `Livewire/PhysioExpiryNoticeModal.php` | One-time expiry/grace popup; defers when referral gift pending |

---

## F. Business Rules

### Plan → storage/patient quota

- On **assign** or **self-subscribe**: `SubscriptionPlanUsageGuard::profileLimitsFromPlan()` sets `max_patients` / `max_storage` on profile (`-1` = unlimited).
- On **therapist create**: copies `plan.max_patients` and `plan.max_storage_mb` directly (no `-1` conversion).
- **Downgrade guard**: cannot assign plan if current patient count or storage bytes exceed plan limits. Different error messages for admin vs therapist audience.

### Duration → dates

- **Months**: only `1, 3, 6, 12` (plan `has_*_month` flags must be true).
- **Days per month**: fixed **30** (`SubscriptionDurationCalculator::DAYS_PER_MONTH = 30`).
- **Admin assign / self-subscribe**: `fromNow(days)` — **ignores remaining time**.
- **Manual days / therapist edit duration**: `extendFromCurrent()` — stacks on current end (or now if lapsed).
- **Therapist create**: `extendFromCurrent(null, days)` ≡ from now.

### Pricing & discounts

- `total = monthly_price × months`; discount subtracts % or fixed amount; floor 0.
- Admin can opt into discount via checkbox; self-subscribe auto-applies active valid discount for the selected period.
- All display uses `$` prefix (`SubscriptionPlanPricing::formatMoney`) — **no LBP on payments**.
- One active discount per plan (`DiscountSubscriptionPlanRepository::findActiveForPlan`).

### Ownership / scoping

- Subscriptions keyed by `therapist_id` → `users.id`.
- Payments scoped through `subscription.therapist_id`.
- Only **one logical active plan row** at a time; reassignment bulk-cancels prior `active` rows.
- Admin-only plan/discount mutation; therapist can subscribe/cancel own account.

### Access enforcement

- `TherapistSubscriptionGuard::isExpired()` checks `therapistProfile.subscription_ends_at`.
- Enforced at: Fortify login, `LoginResponse`, `EnsureUserIsPhysioTherapist` middleware.
- Blocked message: *"Your subscription has expired. Contact your administrator to renew access."*

### Validation rules (representative)

**Therapist create** (`TherapistValidationRules`):
- `plan_id`: required, integer, exists:subscription_plans,id
- `duration_months`: required, integer, in:1,3,6,12
- `discount_id`: nullable, exists:discount_subscription_plans,id

**Admin plan assign** (`TherapistDetails::planSubscriptionRules`):
- Same as above plus `include_discount` in:0,1

**Manual days** (`TherapistDetails::manualDaysRules`):
- `days`: required, integer, min:1, max:1000
- `notes`: nullable, string, max:500

**Referral gift** (`TherapistDetails::referralGiftRules`):
- Fixed 30 days (not admin-configurable)
- `notes`: nullable, string, max:500 (stored as `Referral gift: {note}`)

**Physio subscribe** (`Subscription::confirmSubscribe`):
- `planId`: required, integer, exists:subscription_plans,id
- `durationMonths`: required, integer, in:1,3,6,12

**Plan create** (`SubscriptionPlanFieldGuard`):
- name: 3–120 chars; price: 0–5000; max_patients < 5000; max_storage_mb ≤ 102400; at least one billing period enabled

### Side effects by operation

| Operation | DB changes | Other effects |
|-----------|------------|---------------|
| Assign plan | New subscription row, cancel prior active, update profile ends_at + quotas, demo payment row | Audit log `therapist.subscription_assigned`, info log |
| Manual days | New subscription row (plan_id=null), add_validity_days row, extend ends_at | Audit log `therapist.subscription_manual_days` |
| Referral gift | Same as manual days (30 days; notes `Referral gift: …`); sets `referral_gift_granted_at`; in-app `referral_gift_granted` | Popup on therapist next login |
| Self-subscribe | Same as assign plan | Audit log `therapist.subscription_subscribed_demo` |
| Cancel | Mark subscription cancelled, reset ends_at to now, add 7-day grace validity row | Audit log `therapist.subscription_cancelled` |
| Create therapist | User + profile + subscription + payment | Audit `therapist.created`, stats cache bust |
| Expiry command | Mark latest plan subscription `expired` | In-app notifications to therapist + admin (deduped per day) |
| Plan CRUD | Plan/discount rows | Events → audit logs |

---

## G. Gaps & Placeholders (as of this recon)

- ❌ **Real payment provider** — `DemoSubscriptionPaymentGateway` only; no Stripe/etc.; always succeeds as `paid`.
- ❌ **`payment_reminder`** — stored in `admin_settings`, no job/command references it anywhere.
- 🔶 **`expiry_reminders`** — works via `CheckSubscriptionExpiryCommand`; in-app notifications only (no email/SMS).
- ❌ **Automatic renewal** — therapist must re-subscribe or admin re-assigns.
- ❌ **Payment failure / overdue / refund flows** — enum exists, no business logic.
- ❌ **LBP billing** — profile `currency`/`lbp_rate` unused in subscription domain.
- ❌ **Admin dashboard revenue/MRR** — hardcoded `94` active subs, `$48.2k` MRR, `92% renewal` in blade.
- ❌ **Legacy `Enums\SubscriptionPlan`** — dead code with single `Basic` case.
- 🔶 **Therapist create** — subscription row missing `duration` field (shows `—` in history).
- 🔶 **Therapist edit plan path** (`TherapistService::updateTherapist`) — updates existing row / extends dates; inconsistent with assign flow (no new payment, different extension semantics).
- 🔶 **402 error page** — exists but not integrated with subscription gate.
- 🔶 **Invoice download/PDF** — invoice numbers generated (`INV-{year}-{subscriptionId}`), no download UI.
- ✅ **Tests** — 23 subscription-related test files (see Test Inventory below).

### Seeders

| Seeder | Purpose |
|--------|---------|
| `SubscriptionPlanSeeder` | Starter ($15), epic ($30), trail ($0 free tier) |
| `DemoTherapistAccountSeeder` | Demo therapist with subscription |
| `DemoAdminSeeder` | Sample `AddValidityDay` record |
| `TransactionTestSeeder` | Test payment data |

---

## H. Portable Blueprint (stack-agnostic)

### Core entities (minimal required fields)

```
Plan
  id, name, monthlyPrice, maxPatients, maxStorageMb
  enabledPeriods: [1, 3, 6, 12]
  isActive, description?

Discount
  planId, type (percentage|fixed), value
  enabledPeriods, expiryDate?, isActive

Subscriber (TherapistProfile)
  userId, subscriptionEndsAt?, maxPatients, maxStorage

Subscription (event log)
  subscriberId, planId?, durationMonths?
  planSnapshot JSON, discountSnapshot JSON?
  totalPrice, status (active|cancelled|expired)
  cancelledAt?, notes?, createdAt

Payment
  subscriptionId, amount, currency, provider, transactionId
  status (pending|paid|failed|overdue|refunded)
  paidAt?, failedAt?, invoiceNumber?, providerResponse?

ValidityExtension
  subscriberId, days, fromDate, toDate, notes?
  (covers manual admin extensions + cancellation grace)
```

### Full intended state machine (including NOT-YET-BUILT parts)

```
[No subscription]
  --assign/subscribe--> [Active access]

[Active access]
  --time passes (endsAt past)--> [Expired access]
  --cancel--> [Cancelled subscription row] + [Grace access 7 days]
  --new plan (admin/self)--> [Cancelled old rows] + [New active row] (window resets from now)
  --manual days (admin)--> [Extended access] (stacked on current end)
  --referral gift (admin)--> [Extended access] (+30 days; notes `Referral gift: `)
  --auto-renew (NOT IN THERALINK)--> [Extended access] (stack from current end)

[Expired access]
  --subscribe/assign--> [Active access] (window resets from now)

[Payment]
  pending --success--> paid
  pending --fail--> failed
  pending --past due date--> overdue
  paid --refund--> refunded (NOT IN THERALINK)
```

### Operation sequences

#### 1. Create a plan
1. Validate name uniqueness, price bounds, at least one billing period.
2. Persist plan.
3. Emit `PlanCreated` → audit log.

#### 2. Assign subscriber to plan (admin)
1. Validate plan active, period supported, optional discount valid for period.
2. Assert current usage fits plan limits (patients, storage).
3. Begin transaction.
4. Cancel all `active` subscription rows for subscriber.
5. Create subscription with plan/discount JSON snapshots.
6. Charge via payment gateway → create payment row.
7. Set `subscriptionEndsAt = now + (months × 30 days)`.
8. Set profile quotas from plan.
9. Commit → audit log.

#### 3. Record a payment
1. Gateway processes charge (or webhook confirms).
2. Create/update payment with status, transaction ID, invoice number.
3. Link to subscription.

#### 4. Renew (manual in TheraLink; auto in greenfield)
- **TheraLink today:** same as assign/subscribe (resets window from now).
- **Greenfield recommendation:** decide explicit policy — extend vs reset; support auto-renew flag on subscription.

#### 5. Expire
1. Daily job scans profiles where `subscriptionEndsAt <= today`.
2. Send reminders at 7d, 1d, and on expiry (respect settings toggle).
3. Mark latest plan subscription row `expired`.
4. Access guard blocks login on next request.

#### 6. Upgrade / downgrade
- **TheraLink:** treated as new assignment (cancel old, create new, reset window, new payment).
- **Greenfield:** consider proration, mid-cycle quota changes, and whether to extend vs replace.

#### 7. Cancel (therapist-initiated)
1. Find latest cancellable active plan subscription.
2. Mark cancelled with `cancelledAt`.
3. Reset `subscriptionEndsAt` to now.
4. Add 7-day grace via validity extension.
5. Set new `subscriptionEndsAt = now + 7 days`.
6. Audit log.

### Recommended generic architecture

```
// Application layer
AssignSubscriptionAction(AssignSubscriptionData): Subscription
RecordPaymentAction(RecordPaymentData): Payment
CancelSubscriptionAction(CancelSubscriptionData): DateTime
RenewSubscriptionAction(RenewSubscriptionData): Subscription  // TheraLink missing

// Domain services
SubscriptionService
PaymentService
PlanService
SubscriptionPricingService
SubscriptionUsageGuard

// Infrastructure
ISubscriptionRepository
IPaymentRepository
IPaymentGateway          // Stripe, demo, etc.
INotificationGateway

// Jobs
ExpireSubscriptionsJob()       // TheraLink: CheckSubscriptionExpiryCommand
SendPaymentRemindersJob()      // TheraLink missing
ProcessPaymentWebhookJob()     // TheraLink missing

// UI
AdminPlansPage, AdminBillingPage, AdminTherapistSubscriptionPanel
SubscriberPlansPage, SubscriberBillingPage
```

### What to improve vs copy as-is

| Copy as-is | Improve in greenfield |
|------------|----------------------|
| DDD Actions → Services → Repositories | Add webhook-driven payment confirmation |
| Plan snapshots in JSON columns | Add explicit `starts_at` / `ends_at` on subscription rows |
| `subscription_ends_at` denormalized on profile | Keep as cache OR derive from active subscription |
| 30-day month convention | Document clearly; consider calendar-month billing |
| Demo payment always succeeds | Full pending → paid/failed lifecycle with retries |
| In-app expiry notifications | Email/SMS; implement `payment_reminder` |
| Admin billing table (good) | Add export, refunds, manual payment recording, MRR dashboard |
| Usage guard before downgrade | Also handle upgrade quota expansion immediately |
| Cancellation 7-day grace | Make grace period configurable; clarify admin vs therapist cancel |

---

## I. Open Questions

1. **Single active subscription?** Code enforces one `active` row per therapist (bulk cancel on reassignment). Historical rows accumulate indefinitely.
2. **Duration always whole months for plans?** Yes (1/3/6/12). Manual extensions use integer days (1–1000).
3. **`subscription_ends_at = null`?** Treated as unlimited access — intentional for legacy accounts?
4. **Reassignment window reset?** Admin assign and self-subscribe **always reset from now**; manual days **stack**. Is that deliberate for renewals?
5. **Therapist create missing `duration` on subscription row** — bug or acceptable omission?
6. **Therapist edit plan path** in `TherapistService::updateTherapist` diverges from `AssignPlanSubscription` — which is canonical going forward?
7. **Should cancellation grace (7 days) apply after admin-initiated changes?** Currently only therapist cancel flow creates grace.
8. **LBP dual currency:** Should payments store/display LBP or remain USD with profile `lbp_rate` for other features only?
9. **Free plans (`price = 0`):** Excluded from physio self-subscribe (`price <= 0` guard) but assignable by admin — intentional?
10. **Subscription row vs profile end date:** Two sources of truth — should greenfield consolidate?

---

## Appendix: Test Inventory

| Area | Files | Key assertions |
|------|-------|----------------|
| Plan CRUD | `SubscriptionPlansPageTest`, `SubscriptionPlanWorkflowTest`, unit DTO/action tests | Validation, create/update/delete, delete blocked when subscriptions linked |
| Admin assign | `TherapistDetailsSubscriptionAssignmentTest`, `TherapistDetailsSubscriptionsTest` | Plan assign resets ends_at from now, manual days stack, validity day records |
| Referral gift | `ReferralGiftFlowTest` | 30-day grant, `Referral gift: ` marker, notification, popup once, ordering before expiry popup |
| Physio subscribe/cancel | `SubscriptionPageTest`, `SubscriptionSubscribeFlowTest`, `SubscriptionCancelFlowTest` | Demo payment, grace period, plan cards, zero-price exclusion |
| Expiry / login popups | `ExpiryNoticeFlowTest`, `ReferralGiftFlowTest` | Grace/AI expiry modal; referral gift defers expiry modal |
| Billing | `BillingPageTest` (admin + physio) | Stats, filters, scoping, pagination, truncation, empty states |
| History | `SubscriptionHistoryTableTest` | Merged subscription + validity day rows |
| Expiry command | `CheckSubscriptionExpiryCommandTest` | Marks expired when past; skips active |
| Login guard | `TherapistSubscriptionLoginTest` | Blocks expired, allows null ends_at, mid-session logout |
| Pricing/guards | `SubscriptionPlanPricingTest`, `SubscriptionPlanUsageGuardTest`, `SubscriptionDurationCalculatorTest` | Math, usage limits, date arithmetic |
| Services | Unit tests for assignment, cancellation, self-subscribe, account context | Transaction side effects, audit payloads |
| Repository | `SubscriptionRepositoryTest` | CRUD, markCancelled, markExpired, cancelActiveRows |

**No dedicated `*Payment*Test` files** — payment assertions live inside `BillingPageTest` suites.

---

## Appendix: Corrections to Original Known Context (§1)

| Original claim | Actual state |
|----------------|--------------|
| Admin Billing is static placeholder | ❌ Wrong — live `AdminBillingService` + `AdminPaymentsTable` with real data |
| Therapist Billing (PRD §4.10) not started | ❌ Wrong — `/physio-dashboard/billing` and `/subscription` are built |
| No renewal/expiry job | ❌ Wrong — `CheckSubscriptionExpiryCommand` runs daily; marks expired + notifies |
| `expiry_reminders` orphaned | ❌ Wrong — consumed by expiry command; only `payment_reminder` is orphaned |
| Subscription only via therapist create | ❌ Wrong — also admin assign, manual days, physio self-subscribe, cancel |
| Domain is just 3 models | ❌ Wrong — 89+ files in Subscriptions domain including discounts, validity days, 9 actions, 10 services |
