# Subscription billing periods recon — 3-month / 6-month removal

**Date:** 2026-08-07  
**Phase:** 1 (read-only)  
**Scope:** Find every reference to 3-month and 6-month billing periods before permanent removal.

---

## Executive summary

| Area | Finding |
|------|---------|
| **Schema** | `has_3_month` / `has_6_month` on `subscription_plans` and `discount_subscription_plans` (same migration). `subscriptions.duration` stores chosen months (1/3/6/12). `plan_json` snapshots include all four `has_*_month` flags. |
| **Central logic hub** | `SubscriptionPlanPricing::billingPeriodMonths()` returns `[1, 3, 6, 12]` — consumed by preview, public homepage, physio subscribe validation, admin therapist assignment, and DTO guards. |
| **Active subscriptions on 3/6 mo** | **None.** `0` active (`cancelled_at IS NULL`) with `duration = 3` or `duration = 6`. |
| **Plan data with flags set** | **2** plans (`Starter`, `Basic`) have both `has_3_month = true` and `has_6_month = true`. |
| **Discount data** | **0** discounts with `has_3_month` or `has_6_month` set. |
| **Dead code candidate** | `SubscriptionDuration` enum defines `ThreeMonths` / `SixMonths` but has **no production usages** (only listed in project-tree doc). |

### STOP GATE — active subscription flag

**No active subscriptions currently on a 3-month or 6-month term.** Historical `plan_json` rows may still contain `has_3_month` / `has_6_month` snapshot keys from when plans offered all four periods; sampled rows show `duration = 1` with all four flags present in the snapshot. Najdi decision not required for live 3/6-month subscribers, but migration should consider historical `plan_json` shape.

---

## 1. Schema

### 1.1 Migrations

| File | Lines | Notes |
|------|-------|-------|
| `database/migrations/2026_04_29_000028_create_subscription_plans_table.php` | 21–24 | `subscription_plans`: `has_1_month`, **`has_3_month`**, **`has_6_month`**, `has_12_month` |
| Same file | 33–36 | `discount_subscription_plans`: same four boolean columns |
| `database/migrations/2026_04_29_000029_create_subscriptions_table.php` | 17–18 | `subscriptions.duration` (`unsignedTinyInteger`, nullable); `plan_json` (`json`, nullable) |
| `database/migrations/2026_07_20_145726_add_duration_days_to_subscription_plans_table.php` | 14 | `duration_days` added after `has_12_month` (alternative to month flags; unrelated to 3/6 removal but coexists in validation) |

No separate migration adds `has_3_month` / `has_6_month` — they are created in the initial subscription-plans migration above.

### 1.2 Related tables / columns

| Table | Column | Role |
|-------|--------|------|
| `subscription_plans` | `has_3_month`, `has_6_month` | Plan offers 3- or 6-month billing |
| `discount_subscription_plans` | `has_3_month`, `has_6_month` | Discount applies to 3- or 6-month checkout |
| `subscriptions` | `duration` | Integer months at purchase (values observed: 1; schema allows 3, 6, 12) |
| `subscriptions` | `plan_json` | Snapshot at subscribe/assign time; includes `has_1_month`, **`has_3_month`**, **`has_6_month`**, `has_12_month`, plus `id`, `name`, `price`, limits, `duration_days` |
| `subscriptions` | `discount_json` | Snapshot includes same four `has_*_month` flags when discount applied |

**`plan_json` snapshot builders (write path):**

| File | Lines |
|------|-------|
| `app/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentService.php` | 231–234 (plan), 252–255 (discount) |
| `app/Domains/Subscriptions/Services/TherapistSelfSubscriptionService.php` | 159–160 (plan), 179–180 (discount) |
| `app/Domains/Therapists/Services/TherapistService.php` | 576–577 (plan), 597–598 (discount) |

### 1.3 DBML / reference docs

| File | Lines |
|------|-------|
| `docs/[01] Database/theralink.dbml` | 752–753 (`subscription_plans`), 765–766 (`discount_subscription_plans`) |
| `docs/[08] Sweid/[03] Database/[02] 2026-06-30-tables-with-columns.md` | 581–582, 592–593 |
| `docs/[04] Main/TheraLink-DB-Reference.md` | 160, 237 (mentions billing-period flags generically) |

---

## 2. Models / DTOs / Enums

### 2.1 Models

| File | Lines | Notes |
|------|-------|-------|
| `app/Domains/Subscriptions/Models/SubscriptionPlan.php` | 29–30 (`$fillable`), 44–45 (`casts`) | |
| `app/Domains/Subscriptions/Models/DiscountSubscriptionPlan.php` | 16–17 (`$fillable`), 30–31 (`casts`) | |

### 2.2 DTOs

| File | Lines | Properties / mapping |
|------|-------|---------------------|
| `app/Domains/Subscriptions/DTO/CreateSubscriptionPlanDTO.php` | 17–18, 44–45, 62–63 | `has3Month`, `has6Month` |
| `app/Domains/Subscriptions/DTO/UpdateSubscriptionPlanDTO.php` | 17–18, 46–47, 65–66 | same |
| `app/Domains/Subscriptions/DTO/CreateDiscountSubscriptionPlanDTO.php` | 16–17, 32–33, 47–48 | same |

### 2.3 Enums

| File | Lines | Notes |
|------|-------|-------|
| `app/Domains/Subscriptions/Enums/SubscriptionDuration.php` | 9–10 | `ThreeMonths = 3`, `SixMonths = 6`, `TwelveMonths = 12` — **no `OneMonth` case**; **not referenced** elsewhere in `app/` or `tests/` (only in `docs/[08] Sweid/.../project-tree-1.md:311`) |

### 2.4 Support / guards / pricing (domain layer)

| File | Lines | Role |
|------|-------|------|
| `app/Domains/Subscriptions/Support/SubscriptionPlanPricing.php` | 17–19 | `billingPeriodMonths()` → `[1, 3, 6, 12]` |
| Same | 26–27 | `billingPeriodFieldForMonths()` maps 3 → `has_3_month`, 6 → `has_6_month` |
| `app/Domains/Subscriptions/Support/SubscriptionPlanFieldGuard.php` | 37, 47–51, 64–69, 80–81, 109–110, 125–126, 145–146, 166–167, 206 | Validates at least one period; reads/writes all four flags |
| `app/Domains/Subscriptions/Support/SubscriptionPlanAuditSerializer.php` | 27–28 | Audit log payload |
| `app/Domains/Subscriptions/Repositories/SubscriptionPlanRepository.php` | 62–63, 72–73, 106–107 | Select lists + `listFiltered()` match on 3/6 columns |
| `app/Domains/Subscriptions/DTO/PublicSubscriptionPlanData.php` | 66, 94 | Iterates `billingPeriodMonths()` for labels |
| `app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php` | 40, 73, 109, 116 | Builds preview payload periods and per-period pricing |

---

## 3. Filament forms (Add / Edit subscription plan)

### 3.1 Shared toggle partial

| File | Lines | Content |
|------|-------|---------|
| `resources/views/filament/admin/pages/partials/subscription-plan-billing-period-toggles.blade.php` | 7–12 | Toggle array: 1 / **3** / **6** / 12 months |
| Same | 19–51 | Checkbox inputs bound via `wire:model.live` or Alpine `x-model` |

### 3.2 Included from

| File | Line |
|------|------|
| `resources/views/filament/admin/pages/partials/subscription-plan-form-fields.blade.php` | 114 (`@include` billing-period toggles) |
| `resources/views/filament/admin/pages/partials/discount-form-fields.blade.php` | 85 (discount billing-period toggles — same partial) |

### 3.3 Livewire page state / persistence

| File | Lines | Notes |
|------|-------|-------|
| `app/Filament/Admin/Pages/SubscriptionPlans.php` | 66–67, 96–97 | Default form data |
| Same | 146–147 | `billingPeriodDefaults()` |
| Same | 178–179 | `planToEditFormData()` |
| Same | 202–203 | `editFormDataToDto()` / create mapping |
| Same | 645–646 | `billingPeriodFilter` match includes `'3'`, `'6'` |

### 3.4 Plan details (discount create/edit on plan page)

| File | Lines |
|------|-------|
| `app/Filament/Admin/Pages/PlanDetails.php` | 59–60, 71–72 (defaults), 203–207 (discount period labels: "3 months", "6 months") |
| `resources/views/filament/admin/pages/plan-details.blade.php` | 18–22 (PHP period list), 216–217 (Alpine draft flags) |

---

## 4. View mode / display (admin plan cards)

### 4.1 Page + service

| File | Lines | Notes |
|------|-------|-------|
| `app/Filament/Admin/Pages/SubscriptionPlansViewMode.php` | 58–68 | Delegates to `SubscriptionPlanPreviewService::buildPreviewPayload()` |
| `resources/views/filament/admin/pages/subscription-plans-view-mode.blade.php` | 8 | Fallback `$periods = [1, 3, 6, 12]` |
| Same | 28–29, 39–48 | Tab buttons: `formatPeriodTab()` → `1 mo`, `3 mo`, `6 mo`, `12 mo` |
| Same | 21–27, 84–119 | Per-plan pricing from `plan.periods[selectedMonths]` |

### 4.2 Management page (non-view-mode) filters + card badges

| File | Lines | Notes |
|------|-------|-------|
| `resources/views/filament/admin/pages/subscription-plans.blade.php` | 38–42 | `$billingPeriodOptions` includes 3 / 6 months |
| Same | 82–83, 110–111, 162–163 | Alpine draft defaults / hydration |
| Same | 314–316 | Filter `<select>` options: "3 months", "6 months" |
| Same | 514, 521 | Card badge checks `has_3_month`, `has_6_month` |

### 4.3 Public homepage (related display surface)

| File | Lines |
|------|-------|
| `resources/views/partials/public-subscription-plans.blade.php` | 3 (fallback periods), 40+ (toggle loop) |
| `public/js/filament/public/home-plans.js` | 17 (fallback `[1,3,6,12]`), 25–27 (`formatPeriodTab`) |

---

## 5. Physio-side subscribe flow (`/physio-dashboard/subscription`)

**Yes — 3-month and 6-month selection is exposed** when plans have the corresponding flags.

| File | Lines | Notes |
|------|-------|-------|
| `app/Filament/Physio/Pages/Subscription.php` | 238, 247 | Validates `durationMonths` against `SubscriptionPlanPricing::billingPeriodMonths()` (`in:1,3,6,12`) |
| `resources/views/filament/physio/pages/subscription.blade.php` | 9 | Fallback periods `[1, 3, 6, 12]` |
| Same | 61–63, billing bar | Period tab UI (`1 mo` / `N mo`) — same pattern as admin view mode |
| `resources/views/filament/physio/pages/partials/subscription-plan-card.blade.php` | — | Card uses `selectedMonths` from parent Alpine state (no hard-coded periods) |
| `resources/views/filament/physio/pages/partials/subscribe-confirmation-modal.blade.php` | 26 | "Billing period" label (dynamic from selection) |
| `resources/views/filament/physio/pages/partials/subscribe-thank-you-modal.blade.php` | 49 | Same |

**Admin therapist assignment (also offers 3/6 when plan supports):**

| File | Lines |
|------|-------|
| `app/Filament/Admin/Pages/Therapist/Therapists.php` | 609–613 (`planDurations()`) |
| `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` | 796, 816 (`billingPeriodMonths()` loops) |

---

## 6. Seeders / factories

| File | Lines | Sets `has_3_month` / `has_6_month` |
|------|-------|--------------------------------------|
| `database/seeders/SubscriptionPlanSeeder.php` | 33–34, 46–47 | Both `true` for Starter and Basic |
| `database/seeders/DemoAdminSeeder.php` | 127–128 | `has_3_month => true`, `has_6_month => false` |
| `database/seeders/DemoAdminAnalyticsSeeder.php` | 54–55 | Both `true` |
| `database/factories/SubscriptionPlanFactory.php` | 30–31 | Random booleans for both |
| `app/Console/Support/ExpiryQaAccountProvisioner.php` | 164–165 | Both `false` |

No `DiscountSubscriptionPlanFactory` exists; discounts created inline in tests/seeders.

---

## 7. Existing data (read-only queries, Docker app container, 2026-08-07)

Queries run via `php artisan tinker` against the local database.

### 7.1 `subscription_plans`

| Metric | Count |
|--------|-------|
| Rows with `has_3_month = true` | **2** |
| Rows with `has_6_month = true` | **2** |

| id | name | has_3_month | has_6_month |
|----|------|-------------|-------------|
| 1 | Starter | true | true |
| 2 | Basic | true | true |

### 7.2 `discount_subscription_plans`

| Metric | Count |
|--------|-------|
| `has_3_month = true` | **0** |
| `has_6_month = true` | **0** |

### 7.3 `subscriptions`

| Column | Values checked | Active (`cancelled_at IS NULL`) | All rows |
|--------|----------------|----------------------------------|----------|
| `duration` | `3` | **0** | **0** |
| `duration` | `6` | **0** | **0** |

Sample `plan_json` (2 rows inspected): `duration = 1`, snapshot flags  
`{"has_1_month":true,"has_3_month":true,"has_6_month":true,"has_12_month":true}`.

**Interpretation:** No live 3/6-month subscriptions; historical snapshots may still list removed flags until rewritten (not required for Phase 1).

---

## 8. Tests

Tests that **assert or depend on 3-month / 6-month behavior** (not merely setting flags to `false`):

### 8.1 Explicit 3/6-month behavior assertions

| File | Lines | What it tests |
|------|-------|---------------|
| `tests/Feature/Filament/Admin/SubscriptionPlansPageTest.php` | 28–29, 44–45, 82–83 | Create plan with `has_3_month=true`, `has_6_month=false`; edit payload defaults include `has_6_month=true` |
| Same | 168 | Edit persists `has_6_month` true |
| Same | 486–487, 550–551 | Discount/plan scenarios with both flags true |
| `tests/Feature/Filament/Physio/SubscriptionSubscribeFlowTest.php` | 35–36, 49, 55, 68–69 | Subscribe with `durationMonths=3`; expects `periodLabel` "3 months", 90-day end date |
| `tests/Feature/Filament/Physio/SubscriptionPageTest.php` | 185, 198–209, 226, 296–297 | Displays "3 months"; discount `periods_label` "3 months" |
| `tests/Feature/Public/HomepageTest.php` | 51–52, 62 | Asserts `3 mo` tab visible |
| `tests/Unit/Domains/Subscriptions/Support/SubscriptionPlanPricingTest.php` | 18, 28, 44–45, 78–79 | Pricing calc for 3- and 6-month totals; period support flags |
| `tests/Unit/Domains/Subscriptions/Actions/UpdateSubscriptionPlanActionTest.php` | 23–24, 35 | Updates `has_6_month` to true |
| `tests/Unit/Domains/Subscriptions/DTO/UpdateSubscriptionPlanDTOTest.php` | 18–19, 35–36, 59–60 | DTO round-trip for both flags true |
| `tests/Unit/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentServiceTest.php` | 35–36, 54–55 | Assign with 3-month duration |
| `tests/Unit/Domains/Subscriptions/Services/TherapistSelfSubscriptionServiceTest.php` | 47–48, 58–59 | Self-subscribe 3-month |
| `tests/Unit/Domains/Subscriptions/Services/TherapistSubscriptionAccountServiceTest.php` | 26, 40, 105, 147 | `duration_label` "3 months" / "6 months" |
| `tests/Unit/Domains/Subscriptions/Support/SubscriptionDurationCalculatorTest.php` | 10 | `daysFromMonths(3)` → 90 |
| `tests/Feature/Filament/Admin/SubscriptionPlansViewModePageTest.php` | 40, 62–63, 74–75 | Plans seeded with `has_3_month` for view mode |

### 8.2 Tests using flags as fixture data only (`false` or incidental)

| File | Notes |
|------|-------|
| `tests/Feature/Filament/Admin/TherapistDetailsSubscriptionAssignmentTest.php` | Flags set false throughout |
| `tests/Unit/Domains/Subscriptions/DTO/CreateSubscriptionPlanDTOTest.php` | Flags false |
| `tests/Unit/Domains/Subscriptions/Actions/CreateSubscriptionPlanActionTest.php` | `has3Month`/`has6Month` false in DTO |
| `tests/Feature/Domains/Batch3ValidationFixesTest.php` | 39–40 uses `has_3_month=true`; billing-period validation block 277+ |
| `tests/Feature/Domains/Subscriptions/SubscriptionPlanWorkflowTest.php` | 268 discount with `has_3_month=true` in delete cleanup test |
| `tests/Unit/Domains/Subscriptions/Models/SubscriptionPlanFeaturesTest.php` | 82–83, 97–98 all four flags true for migration backfill fixture |
| `tests/Unit/Domains/Subscriptions/Services/FeatureAccessServiceTest.php` | 153–154 passes flags into DTO helper |

---

## 9. Docs (informational — update separately)

| File | Lines | Mention |
|------|-------|---------|
| `docs/[06] Reports/subscription-flow-report.md` | 46–47, 178, 420, 520 | Column defs; "only 1, 3, 6, 12"; enabledPeriods |
| `docs/[10]TheraLink-QA-docs/Admin/04-subscription-plans.md` | 31 | QA scenario: disabling `has_6_month` while therapist subscribed at 6 mo |
| `docs/[05] Najdi/audits/batch3-validation-findings.md` | 106 | Form field inventory |
| `docs/[12] najdi/audits/plan-feature-gating-recon.md` | 25–26, 44, 129 | Schema + form toggles |
| `docs/najdi/audits/homepage-redesign-recon.md` | 74, 103, 201, 213 | Public periods `[1,3,6,12]`, test expects `3 mo` |
| `docs/[12] najdi/audits/home-part2-luxury-recon.md` | 117 | "$45 for 3 months" copy example |
| `docs/[12] najdi/audits/policies-page-lean-recon.md` | 149 | Policy copy "1, 3, 6, or 12 months" |
| `resources/views/public/policies.blade.php` | 316 | Live policy copy: "1, 3, 6, or 12 months" |

---

## Phase 3 implementation touch list (preview — pending approval)

Central change: collapse `SubscriptionPlanPricing::billingPeriodMonths()` to `[1, 12]` and remove columns/DTO properties — expect ~40+ files from sections 1–8 above.

**Suggested order after approval:**

1. Migration: drop `has_3_month`, `has_6_month` from `subscription_plans` and `discount_subscription_plans`; optionally backfill Starter/Basic rows (currently both true).
2. Domain: `SubscriptionPlanPricing`, `SubscriptionPlanFieldGuard`, DTOs, repositories, snapshot builders, `SubscriptionDuration` enum (remove or repurpose).
3. Filament: toggle partial, `SubscriptionPlans`, `PlanDetails`, therapist assignment duration lists, billing-period filter options.
4. Views: admin view mode, physio subscription, public homepage JS/partial, policies copy.
5. Seeders/factory: stop setting removed flags.
6. Tests: update/remove 3/6-specific cases; full suite via Docker (no `--parallel`).

---

## Phase 2 — STOP GATE

**Awaiting explicit approval from Najdi before Phase 3.**

Active-subscription blocker: **clear** (zero active 3/6-month subs). Flag for Najdi: two seeded plans (Starter, Basic) still offer 3/6 months; historical `plan_json` snapshots contain the old flags.
