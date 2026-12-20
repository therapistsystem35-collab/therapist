# Admin parity audit: Subscription Plans, View mode, Plan Details, Billing, Whish Pay, Company Expenses

Read-only. Nothing edited.

**Path legend (absolute bases)**
- `F/` = `origin/main:app/Filament/Admin/` (main Filament)
- `FV/` = `origin/main:resources/views/filament/admin/` (main Blade)
- `FD/` = `origin/main:app/` (main domain)
- `CSS/` = `origin/main:public/css/filament/Admin/Pages/`
- `R/` = `resources/js/spa/` (React, work/from-play)
- `B/` = `app/` (API, work/from-play)
- `L/` = `lang/en/admin.php`

## Top gaps

1. **Plan form has no "Plan feature access" section** (automation, analytics exports, document exports, 12 analytics metrics, coherence warnings). Missing on create and edit. A plan created in React gets defaults only and cannot be configured there. Edit does round-trip stored features, so nothing is lost. `R/pages/admin/SubscriptionPlans.tsx:164-206`; `FV/pages/partials/subscription-plan-feature-gating-fields.blade.php:1-106`.
2. **Discount `is_active` has no control in React.** `blankDiscount` always sends `is_active: true`, so React-made discounts are always active. `R/pages/admin/PlanDetails.tsx:46`; `FV/pages/partials/discount-form-fields.blade.php:96-113`.
3. **Subscription Plans comparison table is missing in React.** `FV/pages/subscription-plans.blade.php:476-554`.
4. **View mode differs.** React adds a page header Filament does not render, and omits the plan description and the Max patients / Storage meta block. `R/pages/admin/SubscriptionPlansViewMode.tsx:24,46-89`; `FV/pages/subscription-plans-view-mode.blade.php:62-154`.
5. **Discount toggle confirm uses the generic "Confirm" label** (kit default), with no Activate/Deactivate label and no "Close" when blocked. `R/pages/admin/PlanDetails.tsx:223-226`; `R/components/common/modal/ConfirmModal.tsx:56-57`; `FV/pages/partials/toggle-discount-status-confirm.blade.php:33-47`.
6. **Billing amount is not click-to-edit in React.** Filament's amount cell opens the editor; React has only a row action. React adds an Invoice column that Filament's table does not have.
7. **Billing result summary is sr-only in React**, so the visible "N matching · M total (unfiltered)" line is lost. `R/pages/admin/Billing.tsx:114-120`.
8. **Whish amounts differ.** Filament shows `$1.00` (list) and `$1.00 USD` (detail). React shows `$1` / `$1 USD` through `PlatformMoney`. `B/Http/Resources/Admin/Billing/WhishIntentRowResource.php:30`; `WhishIntentDetailResource.php:31`.
9. **Company Expenses has no Apply step and no range error messages.** Filament needs Apply, shows "Incomplete date range" and "Invalid date range", and its empty state is always "No expenses yet". React applies immediately, silently ignores incomplete ranges, and has no inverted-range check. `R/pages/admin/CompanyExpenses.tsx:56-58,165-178,196-205`.
10. **Plan duration is editable only on create.** Plan Details edit has no duration field. React create defaults `has_1_month: true` while Filament defaults both periods off. `R/lib/api/admin/subscriptionPlans.ts:29-31`; `F/Pages/SubscriptionPlans.php:64-65`.
11. **Plan form field constraints and hints are missing in React** (min/max, required, hints, custom placeholders).
12. **Server-side messages differ.** The API uses Laravel default attribute names ("name", "desc", "max storage gb", "duration days") where Filament uses custom labels and messages. `B/Domains/Subscriptions/Requests/AdminSubscriptionPlanRules.php:33-49` has no custom messages for name, desc or duration.

---

## 1. Subscription Plans (incl. add-ons)

**a. Meta**
- Class `F/Pages/SubscriptionPlans.php`; view `FV/pages/subscription-plans.blade.php`; CSS `CSS/subscription-plans.css`.
- Slug default `subscription-plans`. Plan ids are raw ints in the row payload and in the PlanDetails link.
- Nav: group `Business` (`:31`), sort `20` (`:41`), icon `rectangle-stack` (`:29`), label `Subscription Plans`, no badge, no canAccess override.

**b. Data inventory**

| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Plan cards | `planRepository->listFiltered` (name, id order) | rows | `$` + 0/2 dp (`formatPrice`) | "No subscription plans yet" |
| Storage | `max_storage_mb` | int | `N MB` / `N GB` | n/a |
| Max patients | `max_patients` | int | `Up to N` (number_format) | n/a |
| Billing pills | `has_1_month`, `has_12_month` | bool | "Offered" / "Not offered" tooltip | n/a |
| Desc | `desc` | text | fallback `Subscription tier` | fallback |
| Add-ons | `addonCatalogRepository->listAll` (name order) | rows | `$` 0/2 dp + "/ month" | "No add-ons configured" |
| Comparison | same plans | table | Status / Price / Storage / Max patients / 1 month / 12 months | hidden if no plans |

No cache on these reads. Filters are wire-model live (`:43-45`, `FV/.../subscription-plans.blade.php:325,336`).

**c. Tables**
- No table. Card grid, no sort, default order name then id (`FD/Domains/Subscriptions/Repositories/SubscriptionPlanRepository.php:120-124`).
- Filters: status (`all`/`active`/`inactive`), billing (`all`/`1`/`12`). No counts. No pagination.
- No row or bulk actions. No export.

**d. Forms**

Create (`FV/.../add-subscription-plan-modal.blade.php`) and edit (`edit-subscription-plan-modal.blade.php`) share `subscription-plan-form-fields.blade.php`.

| # | Field | Type | Create default | Rule (main) | Message (main) |
|---|---|---|---|---|---|
| 1 | Plan name | text | '' | required, 3–120, unique | "Plan name must be…"; unique: "The plan name has already been taken." |
| 2 | Price | number 0.01, max 4999.99 | '' | required, numeric, min 0, lt 5000 | Laravel default |
| 3 | Max patients | number 0–4999 | 100 | required, int, min 0, lt 5000 | Laravel default |
| 4 | Max storage (GB) | number 0–100 | 1 | required, int, min 0, max 100 | Laravel default, label "max storage (GB)" |
| 5 | Feature access | 3 toggles + 12 metric checkboxes | automation off, analytics exports off, document exports on, metrics [] | none (warnings only) | coherence warnings (`FD/Domains/Subscriptions/Support/SubscriptionPlanFeatureCatalog.php:160-167`) |
| 6 | 1 month / 12 months | toggles | off / off | boolean; at least one period or duration | "Enable at least one billing period, or set Duration in days." |
| 7 | Description | textarea 1000 | '' | nullable, max 1000 | "Description must not exceed 1000 characters." |
| 8 | Active | checkbox | true | boolean | — |
| 9 | Duration in days | number 1–1000 | null | nullable int 1–1000 | "Duration in days must be a whole number." / "…at least 1." / "…cannot exceed 1000." |

Submit labels: create `Create plan` / busy `Creating…`; edit `Save changes` / `Saving…`. Titles and subtitles:
- Add: "Add subscription plan" / "Configure pricing, limits, and availability for a new tier."
- Edit: "Edit subscription plan" / "Update pricing, limits, and availability."

Add-on edit (`edit-addon-catalog-modal.blade.php`): title "Edit add-on" / "Update monthly pricing and availability."; name read-only; "Monthly price (USD)" required; "Active (available for purchase)"; `Save changes` / `Saving…`.

Validation failure toast: "Please fix the highlighted fields" + up to 4 messages (`F/Pages/SubscriptionPlans.php:407-419`).

**e. Actions**

| Livewire method | Writes | Service/Action | Audit | Toast (success) | Other |
|---|---|---|---|---|---|
| `createPlan` (`:315`) | create | `SubscriptionPlanService::createPlan` | `subscription_plan.created` | "Subscription plan created successfully" | closes modal |
| `updatePlan` (`:356`) | update | `SubscriptionPlanService::updatePlan` | `subscription_plan.updated` | "Subscription plan updated successfully" | — |
| `updateAddon` (`:160`) | price, is_active | `UpdateAddonCatalogAction` | none | "Add-on updated successfully" | no audit, no event |
| View mode | read | `SubscriptionPlanPreviewService::buildPreviewPayload(activeOnly)` | — | — | — |

No confirm step. Cards' Edit uses the in-memory row (`plansById`), no server fetch.

**f. States**
- Status badge: "Active" (success) / "Inactive" (neutral).
- Filter empty: "No plans match this filter" / "Adjust the filters to see matching plans."

**g. Live behaviour**
- `wire:model.live` on filters and on create-form billing and feature toggles (`subscription-plan-billing-period-toggles.blade.php:28`, `subscription-plan-feature-gating-fields.blade.php:42,79`).
- `wire:model.blur` on fields and `updated()` → `validateOnly`, so unique and format errors show inline on blur (`F/Pages/SubscriptionPlans.php:292-300`).
- Alpine modal state and body scroll lock. No poll, lazy load, debounce or chart.

**h. Files**: none on this page.

**i. Logic in page classes**
- Full validation rules, messages and attribute labels live in `F/Pages/SubscriptionPlans.php:201-290` and duplicate `B/Domains/Subscriptions/Requests/AdminSubscriptionPlanRules.php`.
- Blade holds `$formatPrice`, `$formatStorage` and comparison row arrays (`FV/.../subscription-plans.blade.php:19-36,487-530`), duplicating `FD/Domains/Subscriptions/Support/SubscriptionPlanPricing.php`.

**j. Dead / inert**
- `SubscriptionPlanFormMapper::addonToEditFormData` (`FD/Domains/Subscriptions/Support/SubscriptionPlanFormMapper.php:132`) is unused.
- Add-on edits have no audit and no event (both stacks).

**k. Endpoints**

| Action | Endpoint | Status |
|---|---|---|
| Cards + add-ons | GET `/admin/subscription-plans?status&billing` | exists; cards carry `edit` incl. features, `meta.has_any`, `addons` (`B/Http/Controllers/Api/Admin/AdminSubscriptionPlanController.php:35-57`) |
| Preview | GET `/admin/subscription-plans/preview` | exists; same service; ids encrypted; `desc` present but unused by React |
| Create | POST `/admin/subscription-plans` | exists; same service; same audit |
| Update | PUT `/admin/subscription-plans/{plan}` | exists; same service |
| Add-on | PUT `/admin/subscription-plans/addons/{addon}` | exists; same action; no audit |

**l. Parity gaps** (React `R/pages/admin/SubscriptionPlans.tsx` unless noted)

| Area | Filament | React |
|---|---|---|
| Feature access | section + 12 metrics + warnings (create and edit) | missing (`:164-206`) |
| Comparison | table with highlight (`FV/.../subscription-plans.blade.php:476-554`) | missing |
| Section titles | "Plan identity & pricing", "Feature limits", "Billing periods", "Description & status", "Duration in days" | "Plan", "Limits", "Billing periods" (`:176,184,192`; keys from `plan_details`) |
| Modal title / subtitle | "Add subscription plan" / "Configure pricing, limits, and availability for a new tier." | "Add plan" (`:170`), no subtitle |
| Create submit | "Create plan" / "Creating…" | "Save changes" / "Saving…" (`:173`) |
| Active label | "Plan is active and visible to subscribers" | "Active" (`:199`) |
| Billing hint | "Select month billing periods, or set Duration in days below (or both)." | none |
| Name | min 3 / max 120, hint "3–120 characters" | no min, max or hint (`:177-178`) |
| Price | number, step 0.01, min 0, max 4999.99, hint "0 – less than 5,000", placeholder "49.00" | inputMode only; placeholder "0.00" (`:180-181`) |
| Max patients | number 0–4999, hint "0 – 4999", required | no max, no hint, not required (`:185-187`) |
| Max storage | number 0–100, hint "0 – 100", required | no max, no hint, not required (`:188-190`) |
| Description | maxlength 1000, hint "Optional · up to 1,000 characters", placeholder "Short description shown to subscribers (optional)" | no maxlength, no hint, placeholder "What this plan includes" (`:193-195`) |
| Duration | number 1–1000, hint "Optional · 1–1000", placeholder "e.g. 3" | min 1, no max, no hint, placeholder "e.g. 30" (`:196-198`) |
| Billing toggles | On/Off switches | checkboxes (`:200-201`) |
| Create defaults | both periods off | `blankPlan.has_1_month: true` (`R/lib/api/admin/subscriptionPlans.ts:30`) |
| Add-on modal | title "Edit add-on", subtitle "Update monthly pricing and availability.", label "Monthly price (USD)", checkbox "Active (available for purchase)" | title "Edit add-on pricing" (`:211`), label "Price" (`:219`), checkbox "Active" (`:222`) |
| Card | subtitle desc; "Billing periods" pills (Offered / Not offered tooltips); "Included limits" check list ("Up to N patients", "X total storage"); Storage / Max patients meta | PricingCard bullets: desc, "Storage limit: X", "Up to N patients", "1 month: Offered" (`:105-111`) |
| Add-on card | "Catalog key" meta row | "Catalog key: X" bullet (`:145`) |
| Validation | live blur errors | submit-only |
| Plan link | raw int `plan_id` | encrypted id (`:114`); UNVERIFIED that PlanDetails accepts it |
| GB field message | "max storage (GB)" | API: "max storage gb" |

Error toast and inline mapping are equivalent (`form: true`, `R/lib/api/mutation.ts:19-27`). Success toasts match.

**m. Readability**
- `SubscriptionPlans.tsx:92-121` and `:152-156` have broken indentation under `QueryBoundary`.
- Hard-coded English not via `t()`: "Subscription tier", "Storage limit:", "Up to", "patients", "Offered", "Not offered", "Monthly add-on for the physio AI chat widget.", "Catalog key:" (`:106-110,144-145`).
- Reuses `admin.plan_details.*` keys for plan form sections (`:176,184,192`).

---

## 2. Subscription Plans View mode

**a. Meta**: `F/Pages/SubscriptionPlansViewMode.php`; view `FV/pages/subscription-plans-view-mode.blade.php`; CSS `CSS/subscription-plans-view-mode.css`; slug `subscription-plans/view-mode` (`:17`); nav hidden (`:19`); title "View mode" (`:23`); `getHeading()` null (`:37-40`), so no page header. Ids raw ints.

**b. Data**: `buildPreviewPayload(activeOnly: true)` (`:64-66`), formatted by `SubscriptionPlanPricing`. Free-trial plans excluded. Sort: paid plans lowest price first, contact plans last, then id. No cache. Empty: "No active plans to preview" / "Activate a subscription plan in management mode to see it here."

**c–h.** No table. Billing SegmentedControl "1 mo" / "N mo" (`:29`). No actions, exports or polling.

**i.** Blade `formatPeriodTab` and `periodLabel` in x-data (`:14-31`) are presentation only.

**j.** Static "Active" badge (`:77`) is always correct because `activeOnly: true`.

**k.** GET `/admin/subscription-plans/preview` exists and uses the same service. `desc` is in the payload but React does not use it.

**l. Gaps** (`R/pages/admin/SubscriptionPlansViewMode.tsx`)
- Filament renders no page header, only the breadcrumb (`FV/.../subscription-plans-view-mode.blade.php:33`). React adds PageHeader "View mode" with subtitle "How active plans look for a selected billing period." (`:24`; key `L:1322`).
- Plan description (or "Subscription tier") under the name is missing (Filament `:71-75`).
- Max patients and Storage meta block (Filament `:130-139`) missing; React shows only the features list.
- Unavailable cards are styled down (`--unavailable`, `:65`); React has no equivalent (UNVERIFIED visual).
- Discount: Filament has a separate tag block (label + "Valid until …"); React repeats the label as a feature bullet and as the action (`:76-88`).
- "Not offered" is hard-coded English (`:49`).
- Empty-state copy matches.

**m.** `SubscriptionPlansViewMode.tsx:76-82` builds features inline; readable.

---

## 3. Plan Details

**a. Meta**: `F/Pages/PlanDetails.php`; view `FV/pages/plan-details.blade.php`; CSS `CSS/plan-details.css` + `CSS/subscription-plans.css`; slug `plan-details?plan_id=<int>` (`:32`); nav hidden (`:34`); title "Plan details" (`:109-111`); `mount` aborts 404 on missing or bad id (`:88-100`). Breadcrumb "Subscription Plans" › plan name (`:122-128`). Raw int id, not encrypted. No group, sort, icon or badge (hidden).

**b. Data**

| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Plan name / price / status / max patients / storage | `findForDisplay` | scalar | `$` 0/2 dp; "N GB"; "Active"/"Inactive" | — |
| Billing periods | `formatBillingPeriods` (`plan-details.blade.php:12-27`) | string | "1 month, 12 months, N days" | "None selected" |
| Subscriptions | `findForDisplay`, all rows (id desc) | rows | therapist truncated 28 / 36 chars; total `$`; created `Y-m-d H:i` | "No subscriptions yet" |
| Discounts | `listForPlan`, **default cap 200** (`FD/Domains/Subscriptions/Repositories/DiscountSubscriptionPlanRepository.php:17,36`) | rows | percent `rtrim` 2 dp + `%`; fixed `$`; expiry `Y-m-d` or "No expiry" | "No discounts yet" / "…match the current filters" |
| Discount counts | `countForPlan`, `hasActiveDiscount` | int / bool | — | — |

No cache.

**c. Tables**
- Subscriptions: Therapist (name + email, truncated), Total price, Created (`Y-m-d H:i`), Details (eye icon). No sort, no search. **No pagination; all rows shown.** "Details" header visible.
- Discounts: Type, Value, Status (switch On/Off), Expiry, Details (eye). Filters: type (`all`/`percentage`/`fixed`, options from `DiscountType::options()`), status (`all`/`active`/`inactive`). Default id desc. Cap 200 rows. Row action: view discount.
- Export: none.

**d. Forms**

Edit plan (`edit-subscription-plan-modal.blade.php` + `subscription-plan-edit-form-fields-alpine.blade.php`): same field set as Subscription Plans, including the Feature access section (see §1-d) and Duration in days. Title "Edit subscription plan" / "Update pricing, limits, and availability." Submit `Save changes` / `Saving…`.

Add discount (`add-discount-modal.blade.php`, `discount-form-fields.blade.php`): title "Add discount" / "Create a new discount offer for this subscription plan."; submit "Create discount" / "Creating…".
- Discount type: select, options "Percentage" / "Fixed amount", default percentage (`PlanDetails.php:60`).
- Discount value: number, step 0.01, min 0.01; max 100 (percent) or `min(100000, planPrice)` (fixed). Hint "Percentage · 0.01 – 100" or "Fixed amount · 0.01 – $X (plan price)". Placeholder "10" / "49.00". Messages (`PlanDetails.php:421-427`): "Choose a discount type.", "Enter a discount value.", "The discount value must be greater than zero.", "The percentage cannot exceed 100." / "The fixed amount cannot exceed the plan price ($X).".
- Expiry date: optional, `after:today`, message "The expiry date must be in the future." Hint "Optional · leave empty for no expiry".
- Billing periods: 1 month and 12 months, both default off; error "Select at least one billing period for this discount." (`PlanDetails.php:537`).
- "Discount is active and available": checkbox, default on.

**e. Actions**

| Method | Writes | Service / Action | Audit | Toast | Errors |
|---|---|---|---|---|---|
| `updatePlan` (`:255`) | plan | `SubscriptionPlanService::updatePlan` | `subscription_plan.updated` | "Subscription plan updated successfully" | "Please fix the highlighted fields" |
| `confirmDeletePlan` (`:295`) | delete | `SubscriptionPlanService::deletePlan` (discounts then plan, in a transaction) | `subscription_plan.deleted` | "Subscription plan deleted", then redirect to list | danger title "This plan cannot be deleted while subscriptions are linked to it." |
| `createDiscount` (`:526`) | `DiscountSubscriptionPlanRepository::create` directly | none (no Action) | **none** | "Discount created successfully" | "This plan already has an active discount. Deactivate it before creating a new one." |
| `setDiscountActive` (`:570`) | `repo->update` directly | none | **none** | "Discount activated" / "Discount deactivated" | danger title "Cannot activate this discount" + body "Another discount is already active for this plan. Deactivate it first." or "This discount has expired. Update its expiry date before activating it." |

Delete confirm: "Delete subscription plan?", subtitle "Remove {name} permanently.", body "Are you sure you want to delete {name}?" + "You can only delete a plan when no therapist subscriptions reference it. If deletion fails, refresh the page and try again."; buttons Cancel / "Delete plan" / "Deleting…". Delete button is disabled when subscriptions exist (`plan-details.blade.php:290-311`).

Discount toggle confirm: title "Update discount status", subtitle "Confirm before changing this discount's availability.", text "Activate the discount {type · value}?" / "Deactivate the discount …?", hints "It will become available to subscribers immediately." / "Subscribers will no longer be able to use it.". Buttons Cancel / Activate or Deactivate (`toggle-discount-status-confirm.blade.php:43-47`). When blocked: "This discount cannot be activated …" with the reason, the primary button hidden, and "Close" as the cancel label.

View subscription: title "Subscription details", subtitle "Full information for this subscription record.", fields Therapist, Email, Plan, Total price, Discount, Created, Cancelled at, Notes; footer "Close".
View discount: title "Discount details", subtitle "Full information for this discount offer.", fields Type, Value, Status, Expiry date, Billing periods, Created.

**f. States**: plan status Active / Inactive; discount On / Off; subscriptions empty "No subscriptions use this plan yet."; notice "This plan already has an active discount. Deactivate it before creating or activating another."

**g. Live behaviour**: `wire:model.live` on discount type and status filters (`plan-details.blade.php:449,458`), with `resetPage` on change. `updated()` → `validateOnly` on edit and discount fields. Alpine modals and scroll lock. No poll, debounce, lazy load or chart.

**h. Files**: none.

**i. Logic in page class**
- Discount activation rules are duplicated: `setDiscountActive` (`PlanDetails.php:570-621`) versus `B/Domains/Subscriptions/Support/PlanDiscountActivation.php` (used by the API, same strings).
- Billing-period check for discount creation is inline (`PlanDetails.php:535-539`). The API repeats it (`AdminPlanDetailsController.php:129-133`) under key `has_1_month`, not `billing_periods`.
- Validation rules and messages are duplicated (`PlanDetails.php:322-430` vs `AdminSubscriptionPlanRules.php`).
- Money formatting duplicated (`PlanDetails.php:432-437`) and in blade (`plan-details.blade.php:48-67`).

**j. Dead / inert**
- `PlanDetails::updatedDiscountPerPage()` (`:243-246`) references a property that does not exist. `WithPagination` is not used for discounts.
- `DiscountSubscriptionPlanRepository::paginateForPlan` (`:47-50`) is unused; discounts are capped at 200 rows.
- `messages()` key `createDiscountData.is_active.active_exists` (`:428`) has no matching rule; only the manual throw uses it (harmless).

**k. Endpoints**

| Action | Endpoint | Status |
|---|---|---|
| Details | GET `/admin/subscription-plans/{plan}/details?type&status&subscriptions_page` | exists; `SubscriptionPlanDetailsResource`; subscriptions paginated at 25 (Filament shows all); discounts same 200 cap; `can_delete` replaces Filament's `isEmpty` |
| Update | PUT `/admin/subscription-plans/{plan}` | exists (same service) |
| Delete | DELETE `/admin/subscription-plans/{plan}` | exists; 422 with `plan` key carries the message |
| Add discount | POST `/{plan}/discounts` | exists; same validation; `PlanDiscountActivation` |
| Toggle | PATCH `/{plan}/discounts/{discount}` | exists; same messages |

**l. Gaps** (`R/pages/admin/PlanDetails.tsx`)
- Header: React adds an Active/Inactive badge (`:132`); Filament has none.
- General info "Status" value is hard-coded English (`:147`).
- Edit modal: title "Edit plan" (`:234`), not "Edit subscription plan"; no subtitle; **no Feature access section and no Duration in days field** (`:235-249`).
- Add discount modal: title and submit both "Add discount" (`:257`). Filament has title "Add discount", subtitle, and submit "Create discount"; busy "Adding…" vs "Creating…".
- Discount modal: type label "Type" (Filament "Discount type"); value label "Value" (Filament "Discount value"); no hint; placeholder "e.g. 10" (`:264-266`); no min or max; expiry has no hint; **no "Discount is active and available" control**; default `has_1_month: true` (`:46`) vs Filament off.
- Subscriptions table: Filament shows all rows, truncated names and emails, visible "Details" header. React paginates 25, untruncated, Details header `sr-only` (`:96`).
- Discounts table: Details header `sr-only` (`:115`) vs visible in Filament.
- Discount toggle confirm: label "Confirm" (default), not Activate/Deactivate; blocked state shows a disabled "Confirm" and "Cancel", not "Close" (`:223-226`). Punctuation: React ends with ".", Filament "?".
- View modals: titles "Subscription" / "Discount" with no subtitle; labels hard-coded English (`:217-218`).
- Delete failure: React title "Could not delete the plan" with the server message as body; Filament title is the server message.
- Toggle failure: React title "Could not update the discount"; Filament "Cannot activate this discount" with body.

**m. Readability**
- Long single-line JSX (`:136`, `:163`, `:207`, `:217-218`, `:223-224`).
- Client re-implements server expiry and active-discount rules (`:77-80`).
- `dialogId` derived from title (`:280`).

---

## 4. Billing (page + Livewire AdminPaymentsTable)

**a. Meta**: `F/Pages/Billing.php` (class `:15`, view `:21`, title `:23`, sort `21` (`:25`), icon `banknotes` (`:17`), group `Business` (`:19`); no slug override so slug is `billing`; no label override so "Billing"; no badge; no canAccess (UNVERIFIED whether panel access restricts it)). Livewire `F/Livewire/AdminPaymentsTable.php`; view `FV/livewire/admin-payments-table.blade.php`; edit partial `FV/livewire/partials/edit-payment-amount-modal.blade.php`; CSS `CSS/billing.css`. Payment ids are raw ints (React encrypts them, `B/Http/Resources/Admin/Billing/PaymentRowResource.php:28`).

**b. Data**

| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Total paid | `statsGlobal` → `paymentRepository->statsGlobal` (sum of paid) | float | `$X USD` (`PaymentTableRowFormatter::formatMoney`) | "$0 USD" |
| Paid payments | count status paid | int | `number_format` | 0 |
| Failed payments | count status failed | int | `number_format` | 0 |
| Outstanding | count pending + overdue | int | `number_format` | 0 |
| Stats cache | `admin:billing:stats_global`, **60 s**, busted by `BustAdminBillingCacheListener` on `PaymentAmountUpdated` (`FD/Domains/Subscriptions/Services/AdminBillingService.php:15,37-41`; `FD/Domains/Subscriptions/Listeners/BustAdminBillingCacheListener.php:14`) | — | — | — |
| Therapist | `subscription.therapist.fullName()` | string | truncated 36, title full | "—" |
| Email | therapist email | string | truncated 32 | "—" |
| Plan | `subscription.plan.name` | string | truncated 28 | "—" |
| Amount | `payment.amount` + currency | float | `$X USD` (2 dp if fractional) | — |
| Status | `payment.status` | enum | label + variant (below) | — |
| Billing date | `paid_at ?? created_at` | date | `Y-m-d` | "—" |
| Invoice | `invoice_number` | string | truncated 24 (action menu and modal only) | "—" |

Status labels: Paid (success), Failed (danger), Pending (warning), Overdue (warning), Refunded (gray → neutral) (`FD/Domains/Subscriptions/Support/PaymentTableRowFormatter.php:84-90`).

**c. Tables**
- Columns in order: Therapist (avatar initials, name, email), Plan (chip), Amount (clickable button with pencil), Payment Status, Billing Date, Actions (kebab). No Invoice column.
- Sort: none. Default: `COALESCE(paid_at, created_at)` desc (`FD/Domains/Subscriptions/Repositories/PaymentRepository.php:124`).
- Search: therapist first + middle + last (concatenated) or email, case-insensitive LIKE (`:137-151`). Input placeholder "Search therapist name or email..." (`FV/livewire/admin-payments-table.blade.php:219`), debounce 300 ms.
- Filters: status (All statuses / Paid / Pending / Failed / Overdue / Refunded), plan (All plans plus every plan by name, including inactive; `:169-171`), order (Newest first / Oldest first). "Clear filters" always visible (`:256-262`).
- Count: matching total (`paginator->total()`) and unfiltered `countAll()` (uncached, `:176`). Visible summary: "N payments" when equal, else "N matching · M total (unfiltered)" (`:266-275`).
- Pagination: 25 per page (`:27`); footer label "payments" (`:408`). No per-page selector.
- Row actions: kebab with "Invoice: {invoice}" (text), "Edit amount", "View therapist" (link if profile, else disabled span). No bulk actions. No export.

**d. Forms**: edit amount only.
- Title "Edit payment amount"; subtitle "Correct the recorded charge. This does not refund or re-charge." (`edit-payment-amount-modal.blade.php:2-3`).
- Read-only context: Therapist, Plan, Invoice.
- Amount: text input with `$` prefix and currency suffix, `required`, HTML `pattern="^\d{1,8}(\.\d{1,2})?$"`, title "Enter a non-negative amount with up to two decimal places", placeholder "0.00", hint "Updates the recorded payment only — not the therapist’s plan or access."
- Submit "Save amount" / busy "Saving…".
- Rules (`F/Livewire/AdminPaymentsTable.php:242`): required, numeric, min 0, max 99999999.99, decimal 0,2. Messages: "Enter a payment amount.", "Amount must be a number.", "Amount cannot be negative.", "Amount is too large.", "Amount can have at most two decimal places." (same in `B/Domains/Subscriptions/Requests/AdminBillingRules.php:39-47`).

**e. Actions**
- `updatePaymentAmount` (`F/Livewire/AdminPaymentsTable.php:121-152`) → `UpdatePaymentAmountAction`, which writes `amount` rounded to 2 dp. Audit `payment.amount_updated` via `B/Core/Audit/Listeners/RecordPaymentAmountAuditLogs.php` on the same event. Toast "Payment amount updated". Validation failure toast "Please fix the highlighted fields" with the first messages. Dispatches `admin-payment-amount-updated` (no-op listener on Billing page).
- React `PUT /admin/billing/payments/{payment}` uses the same action, same audit, same cache bust.

**f. States**: badge labels above. Empty: "No payments yet" / "Payments will appear here once therapists are billed." or "No payments match the selected filters" / "Try adjusting or clearing your filters."

**g. Live behaviour**: `wire:model.live` on all filters (`:220,226,238,248`); `debounce.300ms` on search; `resetPage` on change. Alpine kebab placement and close-on-outside-click (`billing.blade.php:6`; table partial `:100-200`); amount input focus and select (`:70-77`). No poll, lazy load or charts.

**h. Files**: none.

**i. Logic in classes**
- Page: stats formatting (`Billing.php:59-70`) uses `PaymentTableRowFormatter` (domain, fine).
- Livewire: status whitelist and plan filter normalisation (`AdminPaymentsTable.php:209-234`) duplicate repository logic; `paymentRowsById` presentation mapping (`:185-207`); validation rules and messages duplicated (`:239-258`).

**j. Dead / inert**
- `Billing::refreshBillingStats` (`:44-48`) is a no-op `#[On('admin-payment-amount-updated')]`; stats re-render anyway.
- `AdminPaymentsTable::refreshPayments` (`:154-158`) is a no-op on `therapist-subscriptions-changed`. Other components dispatch that event; this one does nothing with it.

**k. Endpoints**

| Action | Endpoint | Status |
|---|---|---|
| List + stats + meta + plan options | GET `/admin/billing?search&status&plan&order&page` | exists; `PaymentPageResource` returns stats (`total_paid_formatted` via `PlatformMoney`, USD), `meta.unfiltered`, `plans` (name order); `data` rows match the table |
| Edit amount | PUT `/admin/billing/payments/{payment}` | exists; same Action |

**l. Gaps** (`R/pages/admin/Billing.tsx`)
- Amount is not click-to-edit. Filament's amount cell (`:327-335`) opens the editor with a pencil icon and aria "Edit amount for {name}". React shows plain text; edit is only via a row action.
- Extra "Invoice" column (`:90`); Filament's table has no invoice column.
- Row actions: Filament kebab (three dots) with "Invoice: …" line, "Edit amount", "View therapist" (disabled span when no profile). React: visible primary "Edit amount" plus menu item "View therapist" (omitted when no profile) (`:56-62`).
- Visible result summary missing: React only has `sr-only` (`:114-120`).
- Status filter order: Filament All, Paid, Pending, Failed, Overdue, Refunded; React All, Paid, Failed, Pending, Overdue, Refunded (`:131-135`).
- Order options: Filament "Newest first" / "Oldest first" (hard-coded in blade, `:249-250`); React "Newest" / "Oldest" (`L:321-322`).
- Search placeholder: Filament "Search therapist name or email..." (`:219`); React "Search payments…" (`L:302`).
- Clear: Filament always visible; React only inside FilterBar when active.
- Truncation: Filament truncates therapist to 36, email to 32, plan to 28 (with title); React shows full names and plan (`:76,81`).
- Edit modal: Filament title "Edit payment amount" with subtitle; submit "Save amount"; React title "Edit amount" (`:181`), no subtitle, submit "Save changes" (`:183`, `L:330`).
- Amount input: no `pattern` in React (`:199`).
- Stats: Filament has four stat cards with icons; React uses `SummaryStrip` with the same four labels (`:108-111`). Visual only.

**m. Readability**: `Billing.tsx:114-120` sr-only summary logic; `:169` mobile row; `:60` items built inline.

---

## 5. Whish Pay

**a. Meta**: `F/Pages/WhishPay.php`; view `FV/pages/whish-pay.blade.php`; CSS `CSS/whish-pay.css`; slug `whish-pay` (`:34`); nav label `Whish Pay` (`:30`), group `Business` (`:28`), sort `22` (`:36`), icon `beaker` (`:26`); `canAccess` admin only (`:46-51`). Ids are the `external_id` string.

**b. Data**
- Config card: enabled, credentials ready, API base, websiteUrl, public callback base, currency, example callback (`getConfigSummaryProperty`, `:89-103`). Secret never shown.
- Recent intents: latest 15 by id (`:112`). Row: `purpose · $X.XX · status` (2 dp, no currency code, `whish-pay.blade.php:97`); last error truncated to 120 (`:99-101`).
- Selected intent: status, purpose, amount `$X.XX {currency}` (`:138`), collect URL (link "Open payment link"), last error (or "—"), payer phone (or "—"), "payment #N · subscription #N" (or "—"), event log (reverse order, pretty JSON payload), last provider response (pretty JSON).
- No cache.

**c. Tables**: none. Lists only: 15 recent intents. No sort, search, filter or pagination.

**d. Forms**: none.

**e. Actions**

| Method | Service | Writes | Audit | Toast / panel |
|---|---|---|---|---|
| `payOneDollarTest` (`:133-177`) | `WhishCheckoutService::startCheckout` (purpose AdminTest, 1.0, invoice "TheraLink admin Whish $1 test", context source admin_whish_pay_page) | intent; redirect to collect URL | none in page | failure: title "Whish checkout failed", body = exception message |
| `refreshSelectedStatus` (`:179-221`) | `WhishCheckoutService::refreshStatus` | intent events | none in page | panel success "Status refresh OK — collect status processed. See event log below." + notification "Status refreshed" body "Intent {id} is now {status}."; failure "Status refresh failed" |
| `selectIntent` (`:127`) | none | — | — | — |

Empty-selection error: "Select an intent first." (`:184`).

**f. States**: flash types info / error / success; empty "No Whish intents yet" / "Start with Pay $1 to create the first intent."; detail empty "Select an intent" / "Choose an intent to inspect errors and the event log."; "No events recorded."

**g. Live behaviour**: `wire:loading` labels "Starting Whish…" and "Checking…" (`:72,82`). No poll.

**h. Files**: none.

**i. Logic in class**: `payOneDollarTest` and `refreshSelectedStatus` duplicate the API logic (`B/Http/Controllers/Api/Admin/AdminWhishPayController.php:48-96`), including the invoice text and messages.

**j. Dead**: none found.

**k. Endpoints**

| Action | Endpoint | Status |
|---|---|---|
| Page | GET `/admin/whish-pay?external_id` | exists; `WhishPayPageResource`: config, flash, 15 intents, selected detail |
| Test charge | POST `/admin/whish-pay/test-checkout` | exists; same service; 422 on `checkout` |
| Refresh | POST `/admin/whish-pay/intents/{externalId}/refresh` | exists; 422 on `external_id` |

Latest-intent fallback when no external_id is given: present in both (`AdminWhishPayController.php:40`).

**l. Gaps** (`R/pages/admin/WhishPay.tsx`)
- Amounts: list "`$1.00`" (Filament) vs "`$1 USD`" (React, `WhishIntentRowResource.php:30`); detail "`$1.00 USD`" vs "`$1 USD`" (`WhishIntentDetailResource.php:31`).
- List meta: Filament shows last error on its own red line; React joins "summary — last_error" into one meta line (`:133`).
- Layout order: Filament is header → flash → Configuration card first → test-payment buttons ("Pay $1 (test)", "Check status") → Recent / Follow-up. React is header (Pay button in header actions, `:113`) → Recent / Follow-up (Check status in card header, `:145`) → Configuration last (`:156-171`).
- Refresh success: Filament shows a persistent panel message "Status refresh OK — collect status processed. See event log below." and a notification body "Intent X is now Y.". React shows only the toast title "Status refreshed" (`R/lib/api/admin/billing.ts:120-127`).
- Flash tone: React maps only error → danger; success flash renders neutral (`:116`).
- Enabled / Credentials: Filament plain "yes"/"no"; React colored badges (`:21`). Visual only.
- Labels and empty copy match (`L:1746-1788`).

**m. Readability**: `WhishPay.tsx:173` passes `unread` to mean "selected"; `:84-93` `showNewest` logic is dense.

---

## 6. Company Expenses

**a. Meta**: `F/Pages/CompanyExpenses.php`; view `FV/pages/company-expenses.blade.php`; CSS `CSS/company-expenses.css` + `CSS/form-modal.css`; slug `company-expenses` (`:47`); nav label `Company Expenses` (`:45`), group `Business` (`:43`), sort `23` (`:53`), icon `receipt-percent` (`:41`); canAccess = policy `viewAny` (`:148-153`). Ids raw ints.

**b. Data**

| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Category | `expense.category.name` | string | badge | "—" |
| Payee | `payee` | string | bold | — |
| Description | `description` | text | truncated 60, title full | hidden if blank |
| Amount | `amount` | decimal | `CurrencyFormatter::format(…,'USD')` → `$1,234.50` | — |
| Paid | `paid_at` | date | `M j, Y` | "—" |
| Category filter options | `categoryRepository->listActive` (name order) | rows | — | — |
| Result set | `expenses->paginate(10)`, paid_at desc, id desc | rows | — | "No expenses yet" (even when filtered) |

No cache.

**c. Tables**
- Columns: Category, Payee (+ description), Amount, Paid, Actions (edit pencil aria "Edit {payee}", delete trash aria "Delete {payee}", both visible).
- Sort: none. Search: none.
- Filters (draft → **Apply**): Category (All categories + active categories); Paid date (All time / Last 7 days / Last 30 days / Last 90 days / Custom range). Custom needs From and To. "Clear" is visible when active. Apply and Clear are buttons (`:252-255`).
- Pagination: 10 per page (`:39`), Laravel links (`:330-334`).
- Export: none.

**d. Forms**

Create modal: title "Record expense", subtitle "Log a company operating expense.", submit "Record expense" / "Saving…". Fields: Category (select, "— Select —", required); Payee (text, max 255, placeholder "Cloudflare, Twilio, freelancer…"); Amount (USD) (number, step 0.01, min 0.01); Paid date (date, required); Description (textarea, max 5000, hint "Optional", placeholder "Invoice notes, plan tier, billing period…").

Edit modal: title "Edit expense", subtitle "Update expense details.", submit "Save changes" / "Saving…". Same fields; Description has no "Optional" hint.

Rules (`F/Pages/CompanyExpenses.php:687-717`): category required and in active list (edit also allows the current inactive category); payee required, max 255; description nullable, max 5000; amount required, min 0.01, max 99999999.99; paid_at required date. Messages: "Category is required.", "Please select a valid category.", "Payee is required.", "Amount is required.", "Paid date is required.". Live `updated()` → `validateOnly` on blur (`:280-289`).

Categories modal: title "Manage categories", subtitle "Add or deactivate expense categories used in the ledger.". Add: input "New category name" (max 255), button "Add" / "Adding…", error "Category name is required.". Existing: rows; active rows show pencil and eye-slash (aria "Deactivate {name}"); inactive rows show an "Inactive" badge and "Reactivate". Inline edit: "Edit category" heading, name input, "Active" checkbox, "Save". Close button.

Delete confirm: title "Delete expense?", body "Delete expense for {payee}? This cannot be undone.", buttons Cancel / "Delete" / "Deleting…".

**e. Actions**

| Method | Action | Success toast | Failure |
|---|---|---|---|
| `createExpense` (`:291`) | `CreateCompanyExpenseAction` (`Auth::id()`) | "Expense recorded" | "Could not record expense" + exception |
| `updateExpense` (`:325`) | `UpdateCompanyExpenseAction` | "Expense updated" | "Could not update expense" + exception |
| `confirmDeleteExpense` (`:387`) | `DeleteCompanyExpenseAction` | "Expense deleted" | "Could not delete expense" + "An unexpected error occurred. Please try again." |
| `createCategory` (`:425`) | `CreateExpenseCategoryAction` | "Category created" | "Could not create category" + exception |
| `updateCategory` (`:463`) | `UpdateExpenseCategoryAction` | "Category updated" | "Could not update category" + exception |
| `deactivateCategory` (`:538`) | `UpdateExpenseCategoryAction` (is_active false) | "Category deactivated" | — (no confirm) |

**Audit: none for any company-expense write.** No audit listener or call in `FD/Domains/CompanyExpenses` (UNVERIFIED that no observer exists elsewhere). React uses the same Actions (`B/Http/Controllers/Api/Admin/AdminCompanyExpenseController.php:76-172`).

Custom range messages (shared concern `F/Concerns/ValidatesCustomDateRangeApply.php:33-35,44-47`; constants in `FD/Core/Support/CustomDateRange.php`): "Incomplete date range" / "Set both From and To dates, then click Apply — or use a period pill." and "Invalid date range" / "From date must be on or before To date.".

**f. States**: empty "No expenses yet" / "Record your first operating expense to start tracking company costs." (always, even when filtered).

**g. Live behaviour**: `wire:model.live` on draft filters (`:218,228,240,244`), which have no effect until Apply. Apply → `applyFilters`. `updated()` → `validateOnly` on create and edit fields. Alpine modal and scroll lock; `x-loading.table-overlay`. No poll, lazy load, debounce or charts.

**h. Files**: none.

**i. Logic in class**
- `resolvedDateRange()` (`:578-589`) recomputes presets. The domain already has `CompanyExpenseDateWindow::bounds` (`FD/Domains/CompanyExpenses/Support/CompanyExpenseDateWindow.php`), which the API uses.
- Validation rules and messages duplicated (`:687-717` vs `B/Domains/CompanyExpenses/Requests/CompanyExpenseRules.php`).
- `editableCategoryIds` (`:669-682`) duplicates the API's allow-list in `update()` (`AdminCompanyExpenseController.php:98-102`).
- `expenseDataFromForm` (`:630-641`) duplicates the controller's `validatedExpense` (`:177-189`).

**j. Dead / inert**
- No dead fields found. The category filter excludes inactive categories, but existing expenses in an inactive category still show its name.

**k. Endpoints**

| Action | Endpoint | Status |
|---|---|---|
| List + categories + filters + meta | GET `/admin/company-expenses?category&preset&date_from&date_to&page` | exists; `CompanyExpenseListResource` returns expenses, all categories, applied filters, `meta` |
| Create | POST `/admin/company-expenses` | exists; same Action |
| Update | PUT `/admin/company-expenses/{expense}` | exists; same Action |
| Delete | DELETE `/admin/company-expenses/{expense}` | exists; same Action |
| Category create / update / deactivate | POST `…/categories`, PUT `…/categories/{category}`, POST `…/categories/{category}/deactivate` | exist; same Actions |

Date-range and category validation errors come back as 422 on `date_from` and `category` (`AdminCompanyExpenseController.php:202-228`).

**l. Gaps** (`R/pages/admin/CompanyExpenses.tsx`)
- No Apply button. Every filter applies at once (`:82-96,165-178`). Filament applies only on Apply, with a draft state.
- Incomplete custom range: React silently sends `preset: 'all'` (`:56-58`); Filament shows "Incomplete date range". Inverted range: no client check (server 422 on `date_from`; UNVERIFIED how the table error renders).
- Empty state: React has a filtered variant ("No expenses match these filters" / "Try a different category or date range.", `:196-205`); Filament always shows "No expenses yet". React also adds a "Record expense" action in the empty state.
- Summary strip "Expenses: N" (`:154`) is not in Filament.
- Row actions: Filament has two visible icon buttons; React has a primary "Edit" plus a menu item "Delete" (`:112-117`).
- Edit subtitle: Filament "Update expense details."; React "Update this operating expense." (`L:655`).
- Edit form description: React shows the "Optional" hint; Filament's edit form does not (its create form does) (`:336` vs `FV/pages/partials/company-expense-edit-form-fields-alpine.blade.php:75`).
- Category rename input: React placeholder "Category name" (`:299`); Filament has none.
- Category list aria labels: Filament "Edit {name}" / "Deactivate {name}"; React keys `edit_name` / `deactivate_name` (values UNVERIFIED).
- Delete failure body: Filament "An unexpected error occurred. Please try again."; React body is the server message (`mutationFailure`).
- Pagination footer: Filament uses Laravel links; React uses the DataTable cursor pager (UNVERIFIED visual).
- Amounts and dates match (`CurrencyFormatter`, `M j, Y`, 60-char description).

**m. Readability**: `CompanyExpenses.tsx:82-96` (filter reset logic); `:112-117` and `:126-139` (inline columns); `:312-341` ExpenseFields is clear; `:283` inline category edit object.

---

## Cross-page notes
- **Live validation**: Filament validates on blur on plans, plan details and company expenses (`updated()` hooks); React validates on submit only.
- **Audit coverage (both stacks)**: plan create / update / delete (`subscription_plan.*`) and payment amount (`payment.amount_updated`). Not audited on either: add-on pricing, discount create and toggle, company expenses. Whish actions UNVERIFIED for internal service logging.
- **Unused domain code**: `DiscountSubscriptionPlanRepository::paginateForPlan` and `SubscriptionPlanFormMapper::addonToEditFormData` (see above).
- **Feature toggles are enforced**, not dead (`FD/Domains/Subscriptions/Models/SubscriptionPlan.php:50-69`; `FeatureAccessService`; `B/Http/Controllers/Exports/PhysioExportController.php:241,253`).
- **Therapist link encoding**: Filament's billing row link uses Laravel `encrypt()` on the profile id (`FV/livewire/admin-payments-table.blade.php:382`); React uses `EncryptedId` (`PaymentRowResource.php:29`). UNVERIFIED that React therapist-details accepts this.
- **Visual parity**: `CSS/*.css` and the stat-card, pill and tag styling were not compared pixel by pixel. Items marked "visual" need a render check.
