# Recon: Admin Plans Purchasing Kill Switch

Date: 2026-08-12

Scope: recon only. No application code changed.

## 1. AdminSetting Model & Storage

- `app/Domains/Settings/Models/AdminSetting.php` is mapped to `admin_settings`.
- Current `$fillable` fields:
  - `maintenance_mode`
  - `payment_reminder`
  - `expiry_reminders`
- Current casts:
  - `maintenance_mode` => `boolean`
  - `payment_reminder` => `boolean`
  - `expiry_reminders` => `boolean`
- The `admin_settings` schema is created by `database/migrations/2026_05_10_193000_create_admin_settings_table.php`:
  - `id`
  - `maintenance_mode` boolean default `false`
  - `payment_reminder` boolean default `true`
  - `expiry_reminders` boolean default `true`
  - timestamps
- The singleton pattern is still exactly the explicit `id = 1` pattern, not `firstOrCreate`:
  - `app/Domains/Settings/Repositories/AdminSettingRepository.php` calls `AdminSetting::query()->find(1)`, then creates `new AdminSetting`, assigns `$setting->id = 1`, fills defaults, and saves.
  - `database/seeders/AdminSettingSeeder.php` uses the same pattern.
- I found no Redis/cache wrapper around `admin_settings` reads. Searches for `AdminSetting`, `admin_settings`, `Cache::remember`, and `Cache::forget` show settings reads go directly through `AdminSettingRepository` / `IAdminSettingService`, while unrelated Redis/cache usage exists for analytics, patients, storage stats, rate limits, etc.
- Because `admin_settings` is not cached, there is no settings cache key/TTL and no existing cache bust on settings save.

## 2. Existing Settings UI Pattern To Follow

- Admin Settings page:
  - Component: `app/Filament/Admin/Pages/SystemSettings.php`
  - View: `resources/views/filament/admin/pages/settings.blade.php`
  - Slug: `settings`
  - Navigation group: `System`
- Existing General Settings state:
  - `public array $formGeneral = ['maintenance_mode' => false]`
  - `mount()` loads `$service->getOrCreate()` and assigns `formGeneral.maintenance_mode`.
  - `saveGeneral()` authorizes `update` on the singleton row, validates `generalValidationRules()`, then calls `UpdateGeneralSettingsAction`.
  - `generalValidationRules()` currently contains only `formGeneral.maintenance_mode => ['boolean']`.
  - Validation attributes map `formGeneral.maintenance_mode` to `maintenance mode`.
- Existing Blade pattern:
  - General Settings form submits through Alpine `requestSettingsSave('saveGeneral', 'General Settings', $el)`.
  - Maintenance mode is rendered as `<input id="maintenance-mode" type="checkbox" wire:model.live="formGeneral.maintenance_mode" />` inside the existing `tm-toggle` markup.
  - Save uses the shared settings confirmation modal.
- Existing DTO/action/service flow:
  - `UpdateGeneralSettingsDTO::fromArray()` casts `maintenance_mode` to bool.
  - `UpdateGeneralSettingsAction::execute()` delegates to `IAdminSettingService::updateGeneral()`.
  - `AdminSettingService::updateGeneral()` builds a field diff, persists via repository, and writes one `settings.updated` audit entry when something changed.
- Maintenance mode does more than save a flag:
  - `app/Core/Auth/Services/MaintenanceModeLoginService.php` reads `IAdminSettingService::getOrCreate()->maintenance_mode`.
  - `app/Providers/FortifyServiceProvider.php` blocks login when maintenance mode is enabled unless the email is in `config/maintenance.php`.
  - `app/Core/Auth/Responses/LoginResponse.php` repeats the maintenance check after login and logs out blocked users.
  - This is login gating, not middleware gating across already-authenticated requests.

## 3. Physio Subscription Page Structure

- Route/page location:
  - Filament page component: `app/Filament/Physio/Pages/Subscription.php`
  - View: `resources/views/filament/physio/pages/subscription.blade.php`
  - Slug: `subscription`, under the physio panel, producing `/physio-dashboard/subscription`.
- Page data sources:
  - `getPreviewPayloadProperty()` calls `SubscriptionPlanPreviewService::buildPreviewPayload(activeOnly: true, excludeZeroPrice: true)` for storefront plans.
  - `getAccountContextProperty()` calls `ITherapistSubscriptionAccountService::buildAccountContext($user)` for current plan/account state.
  - `getUsageStatsProperty()` and `getUsageTrendsProperty()` call `ITherapistUsageService` for storage/patient usage and patient chart data.
- Page sections in `resources/views/filament/physio/pages/subscription.blade.php`:
  - Lines 6-15 prepare `$previewPayload`, `$accountContext`, `$periods`, `$plans`, `$hasActiveSubscription`, cancellation values.
  - Lines 17-86 define page-level Alpine state. Plan-card/storefront state includes `selectedMonths`, `periods`, `plans`, `pendingPlan`, `periodLabel()`, `planPeriod()`, `planById()`, `planPeriodById()`, `pendingPeriodPricing()`, `newAccessEndsLabel()`, `formatPeriodTab()`, `openSubscribeModal()`, and `closeSubscribeModal()`. Cancel modal state is also in the same Alpine object.
  - Lines 87-92 render the page title/subtitle.
  - Lines 94-98 include `filament.physio.pages.partials.subscription-overview`.
  - Lines 99-114 render the billing-period toggle (`1 mo` / `12 mo`).
  - Lines 116-134 render the paid plan storefront: empty state or grid of `subscription-plan-card` partials.
  - Lines 136-149 render the cancel-subscription footer, when cancellable.
  - Lines 151-167 render Subscription history and mount `App\Filament\Physio\Livewire\SubscriptionHistoryTable`.
  - Lines 170-177 include subscribe confirmation, subscribe thank-you, and cancel-subscription modals.
- Overview/current plan/storage/patient usage:
  - `resources/views/filament/physio/pages/partials/subscription-overview.blade.php` renders the top overview row.
  - It includes `current-subscription-banner` for current plan + storage usage.
  - It renders the patient usage card and patient trend chart.
  - `current-subscription-banner.blade.php` has both the current-plan branch and the "No active plan" branch, each with storage usage.
- Subscription history:
  - `resources/views/filament/physio/livewire/subscription-history-table.blade.php` renders filters, empty state/table, pagination, and validity note modal.
- Storefront plan cards:
  - `resources/views/filament/physio/pages/partials/subscription-plan-card.blade.php` renders each plan card, pricing for the selected period, discounts, plan limits/features, and the `Subscribe` button.
- Separability:
  - The billing toggle and plan cards are cleanly adjacent in the Blade template and can be hidden together.
  - The storage/current-plan/patient usage overview is before the storefront block and does not depend on storefront markup.
  - Subscription history is after the cancel footer and does not depend on storefront markup.
  - The billing-period toggle is scoped to the plan-card pricing and subscribe modal. I found no usage of `selectedMonths` outside plan cards/modal/new access estimate.
  - Because `x-data` currently mixes storefront and cancel modal state, the future implementation should either leave harmless unused storefront methods in the Alpine object or split/guard carefully. Hiding only the toggle/cards while leaving the subscribe modal rendered would be untidy; the subscribe confirmation and thank-you modals should hide with the storefront block. The cancel modal must remain.
- Backend route/action note:
  - `Subscription::confirmSubscribe()` still authorizes `SubscriptionModel::class` via `SubscriptionPolicy::subscribe()` and calls `SubscribeTherapistToPlanAction`.
  - Per the requested UI-only scope, the new flag should not be added to `SubscriptionPolicy`, `SubscribeTherapistToPlanAction`, or `TherapistSelfSubscriptionService`.

## 4. Other Plan Data / Subscribe UI Touchpoints

Therapist-facing or user-facing findings:

- `/physio-dashboard/subscription` is the primary therapist storefront with `Subscribe` buttons and plan cards.
- `resources/views/livewire/physio-expiry-notice-modal.blade.php` contains a "Go to Subscription" button, not a plan list or direct subscribe CTA. It routes users to the subscription page.
- `app/Domains/Therapists/Support/TherapistSubscriptionGuard.php` allowlists `/physio-dashboard/subscription` for locked-out therapists and uses the message "Your subscription has expired. Choose a plan to restore access." This is copy/redirect behavior, not a rendered storefront.
- `resources/views/filament/physio/pages/partials/current-subscription-banner.blade.php` contains copy like "Choose a plan below..." when no active plan and renewal/cancel copy when cancelled. This would become stale if plans are hidden, but it is part of current plan/usage overview rather than the storefront block. Najdi should decide whether wording may be adjusted in implementation; the kill-switch requirement says not to hide this section.
- `resources/views/livewire/physio-referral-gift-modal.blade.php` shows only a gift/free-month notice, no subscribe CTA.
- `resources/views/public/home.blade.php` includes `partials.public-subscription-plans`. This is a public homepage plan preview, not therapist-facing `/physio-dashboard/subscription`. It should be listed for product decision, but it is outside the stated target page.

Admin-side findings that should stay functional:

- Admin plan CRUD/list page: `app/Filament/Admin/Pages/SubscriptionPlans.php` with view `resources/views/filament/admin/pages/subscription-plans.blade.php`.
- Admin plan detail page: `app/Filament/Admin/Pages/PlanDetails.php` with view `resources/views/filament/admin/pages/plan-details.blade.php`.
- Admin view-mode preview page: `app/Filament/Admin/Pages/SubscriptionPlansViewMode.php` with view `resources/views/filament/admin/pages/subscription-plans-view-mode.blade.php`.
- Admin therapist assignment flows:
  - `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php`
  - `resources/views/filament/admin/TherapistPage/partials/add-plan-subscription-modal.blade.php`
- These are separate admin-management surfaces and should not be gated by the new flag. Admins must still be able to create/edit/delete plans and assign plans to therapists.

## 5. Audit Logging

- Existing `AdminSetting` changes are audited by `App\Domains\Settings\Services\AdminSettingService`.
- `applyUpdateWithAudit()`:
  - builds a field-level diff from incoming values,
  - skips persistence/audit if there is no diff,
  - calls the repository update,
  - calls `IAuditLogService::log('settings.updated', $updated, null, [], $diff)`.
- The actual write to `audit_logs` is centralized in `app/Domains/System_Loggings/Services/AuditLogService.php`, which creates the `AuditLog` model with actor, action, entity, old/new values, IP, and user-agent.
- `audit_logs` schema supports `user_id`, `action`, `entity_type`, `entity_id`, `old_values`, `new_values`, `ip_address`, `user_agent`, timestamps, and indexes.
- Existing presentation support already recognizes `settings.updated`:
  - `ActivityDescriptionResolver` describes it as system settings updated with changed fields.
  - `ActivityLabels` labels it as "Settings Updated".
  - `AdminDashboardActivityPresenter` categorizes it as platform settings/config activity.
- New toggle should flow through the same `UpdateGeneralSettingsDTO` -> `UpdateGeneralSettingsAction` -> `AdminSettingService::updateGeneral()` path so it is audited automatically as another field in the existing `settings.updated` diff. No direct `AuditLog::create()` should be added.

## Proposed Field Name

Recommended field name: `plans_purchase_enabled`.

Rationale:

- Boolean reads naturally as an enabled/default-on storefront flag.
- Default `true` matches current behavior.
- It is narrow enough to describe purchasing/storefront visibility without implying plan CRUD, route blocking, or payment processing shutdown.

Alternative: `plan_purchasing_enabled` is grammatically cleaner, but `plans_purchase_enabled` matches the prompt example and makes the setting label "Plans Purchasing" straightforward.

## Proposed Implementation Plan (No Diffs)

Files likely to touch:

- Add migration:
  - Add `plans_purchase_enabled` boolean default `true` to `admin_settings`.
- Settings domain:
  - `app/Domains/Settings/Models/AdminSetting.php`: add fillable + boolean cast.
  - `app/Domains/Settings/Support/AdminSettingDefaults.php`: default `plans_purchase_enabled => true`.
  - `app/Domains/Settings/DTO/UpdateGeneralSettingsDTO.php`: add readonly bool, `fromArray()`, and `toArray()` entry.
  - `app/Domains/Settings/Interface/Services/IAdminSettingService.php` and `AdminSettingService.php`: add a small read method such as `plansPurchaseEnabled(): bool` or `isPlansPurchaseEnabled(): bool` so UI code does not reach directly into the model.
- Admin settings UI:
  - `app/Filament/Admin/Pages/SystemSettings.php`: include `formGeneral.plans_purchase_enabled` in defaults, mount assignment, validation attributes, and boolean rules.
  - `resources/views/filament/admin/pages/settings.blade.php`: add a second toggle beside Maintenance mode using the existing `tm-toggle` pattern. Suggested label: `Plans purchasing`; toggle text can follow the current pattern (`Enable`) or be adjusted to show Enabled/Disabled if desired.
- Physio subscription UI:
  - `app/Filament/Physio/Pages/Subscription.php`: inject/use `IAdminSettingService` or a dedicated settings read service and expose a computed property like `getPlansPurchaseEnabledProperty(): bool`.
  - `resources/views/filament/physio/pages/subscription.blade.php`: wrap the billing-period bar, plan empty/grid, subscribe confirmation modal, and subscribe thank-you modal in the flag. Leave overview/current plan/storage/patient usage, cancel subscription, cancel modal, and subscription history rendered.
  - Do not add the flag to `confirmSubscribe()`, `SubscriptionPolicy`, `SubscribeTherapistToPlanAction`, `TherapistSelfSubscriptionService`, payment gateway, admin plan CRUD, or admin assignment flows.
- Tests to add/update:
  - Settings page test for default-on mount and saving off/on.
  - Settings action/service test that the new field persists and remains singleton.
  - Audit expectation that `settings.updated` includes `plans_purchase_enabled` when changed.
  - Physio subscription page rendering test: enabled shows billing toggle/Subscribe plan cards; disabled hides billing toggle/cards/subscribe modal while still showing current plan/storage/patient usage and subscription history.
  - A guard/regression test that direct `confirmSubscribe()` behavior is not blocked by this UI flag, if Najdi wants explicit proof of UI-only semantics.

Stop gate: wait for Najdi sign-off before implementing.
