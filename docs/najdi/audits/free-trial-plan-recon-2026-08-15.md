# Free Trial Subscription Plan Recon

Date: 2026-08-15

Phase: 1 read-only recon. Product code was not changed.

## Request Summary

Add a seeded "Free Trial" subscription plan that is 3 days, price 0, and admin-assignable only.

Visibility requirements:

- Show in admin subscription plan CRUD/list.
- Show in admin add-therapist plan dropdown.
- Show in admin therapist-details assign/change plan dropdowns.
- Hide from public marketing pricing/homepage plan preview.
- Hide from physio self-service subscription page at `/physio-dashboard/subscription`.
- Do not imply public/self-service signup.

## Docs Checked

The requested short paths were not present:

- `docs/najdi/TheraLink-DB-Reference.md`
- `docs/najdi/TheraLink-PRD.md`

The matching docs in this repo are:

- `docs/[04] Main/TheraLink-DB-Reference.md`
- `docs/[04] Main/TheraLink-PRD.md`

Relevant findings:

- PRD says therapists cannot self-register and are onboarded by admins.
- PRD subscription/billing sections describe admin plan/billing controls plus the physio subscription page.
- DB reference documents subscription plans, subscription snapshots, `therapist_profiles.subscription_ends_at`, and known protected typo columns.
- Protected typo columns are unrelated to this task. Do not touch the known typo schema listed in `docs/[04] Main/TheraLink-DB-Reference.md`.

## Current Subscription Plan Schema / Model

Schema:

- `database/migrations/2026_04_29_000028_create_subscription_plans_table.php:13-25`
  - `name` unique
  - `price` decimal
  - `max_patients`
  - `max_storage_mb`
  - `desc`
  - `is_active`
  - historical `has_1_month`, `has_3_month`, `has_6_month`, `has_12_month`
- `database/migrations/2026_07_20_145726_add_duration_days_to_subscription_plans_table.php:66-68`
  - adds nullable unsigned `duration_days`
- `database/migrations/2026_08_07_002449_drop_three_and_six_month_billing_period_columns_from_subscription_plans.php:90-96`
  - drops `has_3_month` and `has_6_month` from plans/discounts.

Model:

- `app/Domains/Subscriptions/Models/SubscriptionPlan.php:21-32`
  - fillable: `name`, `price`, `max_patients`, `max_storage_mb`, `desc`, `is_active`, `has_1_month`, `has_12_month`, `duration_days`, `features`
- `app/Domains/Subscriptions/Models/SubscriptionPlan.php:34-45`
  - casts: `price` float, boolean period/status fields, integer limits, `duration_days` integer, `features` array.

Existing boolean/status columns are not enough:

- `is_active` must remain true so admins can select/assign the plan.
- Hiding from public/physio while showing in admin requires a new plan-level marker, recommended `is_free_trial` boolean default false.

## Existing Duration-Days Support

Duration-days-only plans are already supported in the main admin assignment paths.

- `app/Domains/Subscriptions/Support/SubscriptionPlanFieldGuard.php`
  - requires at least one month period or `duration_days`.
  - allows `duration_days` 1-1000.
- `app/Filament/Admin/Pages/SubscriptionPlans.php`
  - create/edit form state includes `duration_days`.
  - validation and normalization support plans without monthly periods if duration days is set.
- `app/Filament/Admin/Pages/Therapist/Therapists.php`
  - add-therapist submit recognizes `duration_months` values like `d:3` and validates the selected plan's `duration_days`.
- `app/Domains/Therapists/DTO/CreateTherapistDTO.php`
  - parses `d:{days}` duration values into `durationDays`.
- `app/Domains/Therapists/Services/TherapistService.php`
  - create therapist path adds `durationDays` to `subscription_ends_at` and stores subscription `duration` as null for day-based duration.
- `app/Filament/Admin/Pages/Therapist/TherapistDetails.php`
  - assign-plan modal accepts `d:{days}`, validates against `plan.duration_days`, and passes `durationDays`.
- `app/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentService.php`
  - day-based assignment rejects discounts, uses `SubscriptionDurationCalculator::fromNow($days)`, stores `duration` as null, and logs `duration_days`.

One UI label issue:

- `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php:345-349`
- `resources/views/filament/admin/TherapistPage/partials/add-plan-subscription-modal.blade.php:34-38`

Both dropdown labels currently render `"$x / mo"` for every plan. A zero-dollar 3-day trial would be functionally selectable, but the label would read awkwardly. Phase 2 should adjust only this label display if needed, without changing visibility.

## Public Marketing Pricing Preview Path

Homepage controller:

- `app/Http/Controllers/PublicSite/HomeController.php`
  - passes `$previewService->buildPreviewPayload(activeOnly: true)` to the public home view.

Preview service:

- `app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php:27-45`
  - calls `SubscriptionPlanRepository::listAll($activeOnly)`.
  - only filters zero-price plans if `excludeZeroPrice` is true.
  - homepage does not pass `excludeZeroPrice: true`.
  - without a new exclusion, an active price-0 Free Trial can appear in public marketing cards.

Repository:

- `app/Domains/Subscriptions/Repositories/SubscriptionPlanRepository.php:37-48`
  - `listAll(?bool $isActive)` orders all matching plans and only filters `is_active`.
- `app/Domains/Subscriptions/Repositories/SubscriptionPlanRepository.php:50-87`
  - `listActiveForPublicDisplay()` exists and filters active plans, but it is not what the preview service currently uses.

Public Blade:

- `resources/views/public/home.blade.php`
  - includes the public subscription plans partial.
- `resources/views/partials/public-subscription-plans.blade.php`
  - renders whatever plans arrive in `plansPreview`.

Recommended Phase 2 visibility change:

- Add explicit `is_free_trial` filtering in the preview/public display path, preferably inside `SubscriptionPlanPreviewService::buildPreviewPayload()` or a repository public-display query used by that service.
- Keep admin `listAll()` and direct active-plan queries unfiltered so the plan remains admin-visible.

## Physio Self-Service Subscription Path

Page:

- `app/Filament/Physio/Pages/Subscription.php`
  - `getPreviewPayloadProperty()` calls `buildPreviewPayload(activeOnly: true, excludeZeroPrice: true)`.
  - self-service confirm only accepts month periods.

View:

- `resources/views/filament/physio/pages/subscription.blade.php`
  - renders cards from `$this->previewPayload`.

Service guard:

- `app/Domains/Subscriptions/Services/TherapistSelfSubscriptionService.php`
  - rejects inactive/missing plans.
  - rejects price `<= 0` with "Selected plan is not available for self-service checkout."
  - rejects unsupported month periods.

Current behavior likely hides a price-0 trial from the physio cards because `excludeZeroPrice: true` is already passed. Still, Phase 2 should explicitly exclude `is_free_trial` in the preview payload so visibility is intentional and testable.

## Admin Plan CRUD / List

Main admin page:

- `app/Filament/Admin/Pages/SubscriptionPlans.php`
  - uses `ListSubscriptionPlansData` and repository filtering.
  - row payload includes current fields, including `duration_days`.
- `resources/views/filament/admin/pages/subscription-plans.blade.php`
  - renders plan cards/table and edit modal payload.
- `resources/views/filament/admin/pages/partials/add-subscription-plan-modal.blade.php`
- `resources/views/filament/admin/pages/partials/edit-subscription-plan-modal.blade.php`
- `resources/views/filament/admin/pages/partials/subscription-plan-form-fields.blade.php`
- `resources/views/filament/admin/pages/partials/subscription-plan-edit-form-fields-alpine.blade.php`
- `resources/views/filament/admin/pages/partials/subscription-plan-extra-days-fields.blade.php`

Plan details page:

- `app/Filament/Admin/Pages/PlanDetails.php`
- `resources/views/filament/admin/pages/plan-details.blade.php`

These paths should continue to show the Free Trial because they use active/all admin-facing plan queries. If Phase 2 adds a column like `is_free_trial`, include it in row/edit payloads only if the admin UI needs to display a badge or preserve the flag on edit.

## Admin Assignment Dropdowns

Add new therapist:

- `app/Filament/Admin/Pages/Therapist/Therapists.php`
  - `getSelectableSubscriptionPlansProperty()` queries active plans directly.
  - `getPlansPayloadProperty()` includes `duration_days` and discount data.
  - `submitNewTherapist()` validates active plan and `d:{days}` against plan `duration_days`.
- `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php`
  - plan dropdown uses `$this->selectableSubscriptionPlans`.
  - duration dropdown is driven by Alpine payload.

Therapist details assign plan:

- `app/Filament/Admin/Pages/Therapist/TherapistDetails.php`
  - `getSelectableSubscriptionPlansProperty()` queries active plans directly.
  - `getPlansPayloadProperty()` includes `duration_days`.
  - `submitPlanSubscription()` validates `d:{days}` against the selected active plan.
- `resources/views/filament/admin/TherapistPage/partials/add-plan-subscription-modal.blade.php`
  - plan dropdown uses `$this->selectableSubscriptionPlans`.
  - duration dropdown is driven by Alpine payload.

Other subscription admin actions:

- `resources/views/filament/admin/TherapistPage/partials/add-manual-days-subscription-modal.blade.php`
  - no plan dropdown; only adds manual days.
- Referral gift and quota-limit modals do not select subscription plans.
- Therapist list filter uses `$this->selectableSubscriptionPlans` and will likely include Free Trial. That seems consistent with admin visibility unless Phase 2 decides trial should not be a filter option.

## Seed Data

Current seeder:

- `database/seeders/SubscriptionPlanSeeder.php`
  - seeds Starter and Basic with monthly/yearly periods.
  - no Free Trial record currently exists.

Recommended Free Trial seed/update:

- `name`: `Free Trial`
- `price`: `0`
- `duration_days`: `3`
- `has_1_month`: `false`
- `has_12_month`: `false`
- `is_active`: `true`
- `is_free_trial`: `true`
- set sensible `max_patients`, `max_storage_mb`, `desc`, and default feature flags.

Because `name` is unique and the seeder already uses upsert-style logic, use `updateOrCreate(['name' => 'Free Trial'], [...])`.

## Proposed Migration

Add a new boolean marker:

```php
Schema::table('subscription_plans', function (Blueprint $table): void {
    $table->boolean('is_free_trial')->default(false)->after('duration_days');
});
```

Down migration:

```php
Schema::table('subscription_plans', function (Blueprint $table): void {
    $table->dropColumn('is_free_trial');
});
```

Notes:

- Do not alter `is_active`; the trial must be active for admin assignment.
- Do not add or change protected typo columns.
- Consider whether an index is needed. It is not required for current small plan tables, but harmless if public filtering is frequent.

## Files Likely Needing Phase 2 Changes

Schema/model/data:

- New migration under `database/migrations`.
- `app/Domains/Subscriptions/Models/SubscriptionPlan.php`
  - add `is_free_trial` to fillable and casts.
- `database/seeders/SubscriptionPlanSeeder.php`
  - seed/update the active 3-day Free Trial plan.
- `database/factories/SubscriptionPlanFactory.php`
  - default `is_free_trial` false after the column exists.

Visibility/filtering:

- `app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php`
  - exclude `is_free_trial` plans from public/physio preview payload.
- Optionally `app/Domains/Subscriptions/Repositories/SubscriptionPlanRepository.php`
  - if using `listActiveForPublicDisplay()`, add `is_free_trial` selection/filtering and route preview service through it.

DTO/audit/snapshots:

- `app/Domains/Subscriptions/DTO/CreateSubscriptionPlanDTO.php`
- `app/Domains/Subscriptions/DTO/UpdateSubscriptionPlanDTO.php`
  - only needed if admins can create/edit the flag through the CRUD form or if the seeder/action uses DTOs.
- `app/Domains/Subscriptions/Support/SubscriptionPlanAuditSerializer.php`
  - add `duration_days` (currently missing) and `is_free_trial` if audit snapshots should fully reflect plan state.
- `app/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentService.php`
- `app/Domains/Therapists/Services/TherapistService.php`
- `app/Domains/Subscriptions/Services/TherapistSelfSubscriptionService.php`
  - consider adding `is_free_trial` to `plan_json` snapshots for traceability. Assignment already stores `duration_days`.

Admin label polish:

- `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php`
- `resources/views/filament/admin/TherapistPage/partials/add-plan-subscription-modal.blade.php`
  - avoid rendering `/ mo` for duration-days-only plans.

Tests:

- Public homepage test for hiding Free Trial.
- Physio subscription page/preview test for hiding Free Trial.
- Admin subscription plans page test for showing Free Trial.
- Add-therapist plan payload/dropdown test showing Free Trial and duration option `d:3`.
- Therapist details assignment test assigning Free Trial sets `subscription_ends_at` to now + 3 days and creates a subscription with null month duration and total price 0.
- Seeder/model test for `is_free_trial` and duration-days-only support if existing coverage does not already cover it.

## Test / Regression Risks

- Public homepage currently requests all active plans; an active zero-price trial can leak there unless filtered.
- Physio page currently filters zero-price cards and self-service rejects price <= 0, but explicit `is_free_trial` exclusion should still be tested.
- Admin plan dropdown labels currently say `/ mo` for all plans, which is misleading for a 3-day trial.
- Any update form that omits `is_free_trial` could accidentally reset it if DTO/update payload includes the field incorrectly. Prefer not exposing the flag in generic CRUD unless needed; if it is included, preserve it carefully.
- Audit serializer currently omits `duration_days`; if plan audit completeness matters, add both `duration_days` and `is_free_trial`.
- Keep existing homepage edits and public CSS changes from the separate “Getting Started” task untouched.

## Stop Gate

Recon is complete. Wait for explicit sign-off before Phase 2 implementation.
