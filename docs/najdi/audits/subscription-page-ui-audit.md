# Physio subscription page UI audit

Date: 2026-10-17  
Scope: Phase 1 read-only reconnaissance for `/physio-dashboard/subscription`  
Implementation status: **No Phase 2 application code has been changed.**

## 1. Source map

### Filament page and Livewire component

- Page class: `app/Filament/Physio/Pages/Subscription.php`
  - Filament slug: `subscription` in the Physio panel, yielding `/physio-dashboard/subscription`.
  - View: `filament.physio.pages.subscription`.
  - The page hides Filament's default heading and renders its own in-page header.
- History component: `app/Filament/Physio/Livewire/SubscriptionHistoryTable.php`
  - View: `resources/views/filament/physio/livewire/subscription-history-table.blade.php`.
  - Paginates 10 combined subscription/validity-day records per page.

### Blade views and partials

- Main view: `resources/views/filament/physio/pages/subscription.blade.php`
- Current overview wrapper and patient trend: `resources/views/filament/physio/pages/partials/subscription-overview.blade.php`
- Current/last subscription and storage usage: `resources/views/filament/physio/pages/partials/current-subscription-banner.blade.php`
- Catalog plan card: `resources/views/filament/physio/pages/partials/subscription-plan-card.blade.php`
- Subscribe confirmation modal: `resources/views/filament/physio/pages/partials/subscribe-confirmation-modal.blade.php`
- Subscribe success modal: `resources/views/filament/physio/pages/partials/subscribe-thank-you-modal.blade.php`
- Cancel confirmation modal: `resources/views/filament/physio/pages/partials/cancel-subscription-modal.blade.php`
- History table: `resources/views/filament/physio/livewire/subscription-history-table.blade.php`
- Shared modal behavior used by the page: `resources/views/filament/physio/partials/modal-draft-js.blade.php` and the `x-form-modal` / `x-confirm-modal` components.

### Styling

There is **no scoped `<style>` block in the page Blade**. The main view pushes an external stylesheet:

- `public/css/filament/Physio/Pages/subscription.css` (1,725 lines)

The stylesheet is mostly page-prefixed through `.plans-view-mode`, `.physio-subscription-*`, and `.physio-subscribe-*`, and contains raw `@media` and `@container` queries. Shared page-header styles are in:

- `public/css/filament/Physio/physio-panel.css`
- `public/css/filament/shared/manrope.css`

The subscription stylesheet also contains an apparently unused `physio-subscription-addons` block. No add-on markup is rendered by the current subscription page. This should be checked and removed as dead page CSS in Phase 2 if repository-wide references confirm it is unused.

## 2. Livewire contract inventory

These names are the UI contract that Phase 2 must preserve.

### Page public properties

| Property | View use |
|---|---|
| `subscribeLocked` | Live-entangled into Alpine; prevents opening/submitting renewal and drives locked state/copy. |
| `subscribeThankYouOpen` | Live-entangled into Alpine; controls the success modal. |
| `subscribeThankYou` | Live-entangled array used by the success modal (`planName`, `periodLabel`, `totalLabel`, `endsAtLabel`). |

### Page computed properties read by Blade

| Property | Blade expression / purpose |
|---|---|
| `previewPayload` | `$this->previewPayload`; billing periods and plan-card payload. |
| `accountContext` | `$this->accountContext`; current plan, dates, status, cancellation state. |
| `usageStats` | `$this->usageStats`; patient and storage usage. |
| `usageTrends` | `$this->usageTrends`; 30-day patient series used by Chart.js. |
| `plansPurchaseEnabled` | `$this->plansPurchaseEnabled`; gates catalog and subscribe UI. |
| `subscribeLockedMessage` | `$this->subscribeLockedMessage`; renewal-lock explanation. |

### Page actions/methods invoked from the view

| Method | Binding/caller |
|---|---|
| `confirmSubscribe(planId, durationMonths)` | `$wire.confirmSubscribe(pendingPlan.id, selectedMonths)` in the subscribe confirmation modal. |
| `cancelSubscription()` | `$wire.cancelSubscription()` in the cancel confirmation modal. |
| `closeSubscribeThankYou()` | `$wire.closeSubscribeThankYou()` when dismissing the success modal. |
| `resetSubscribeModal()` | `$wire.resetSubscribeModal()` in Alpine and `wire-reset-method="resetSubscribeModal"` on `x-form-modal`. |
| `resetCancelSubscriptionModal()` | `$wire.resetCancelSubscriptionModal()` in Alpine and `wire-reset-method="resetCancelSubscriptionModal"` on `x-form-modal`. |
| `refreshSubscribeLock()` | Called by the page lifecycle/actions rather than a direct view binding; it maintains the public `subscribeLocked` property. |

### Page event/listener contract

- Page dispatches `therapist-subscriptions-changed` after subscribe/cancel; the history component listens with `#[On('therapist-subscriptions-changed')]` and resets pagination.
- Page dispatches `close-subscribe-modal`; Alpine listens with `x-on:close-subscribe-modal.window`.
- Page dispatches `close-cancel-subscription-modal`; Alpine listens with `x-on:close-cancel-subscription-modal.window`.
- `x-effect` calls `window.theralinkBodyScrollLock.syncOwner('subscription', ...)` while any page modal is open.
- The history note modal separately calls `syncOwner('subscription-history', validityNoteModalOpen)`.

### History component properties, actions, and bindings

| Contract | Binding/use |
|---|---|
| `subscriptionRecordTypeFilter` | `wire:model.live`; All / subscriptions / validity days. |
| `subscriptionOrderFilter` | `wire:model.live`; newest / oldest. |
| `subscriptionDateFilter` | `wire:model.live`; all dates / a specific date. |
| `clearFilters()` | `wire:click="clearFilters"`. |
| `gotoPage` | Passed to `x-ui.pagination-numbered` as `on-page="gotoPage"` (provided by Livewire pagination). |
| `refreshSubscriptions()` | `#[On('therapist-subscriptions-changed')]`. |
| `updatedSubscriptionRecordTypeFilter()`, `updatedSubscriptionOrderFilter()`, `updatedSubscriptionDateFilter()` | Livewire update hooks; each resets the page. |

### Other wire directives that must survive markup changes

- Plan rows use `wire:key="physio-plan-card-{id}"`.
- Chart wrapper uses `wire:ignore` and a payload-derived `wire:key`.
- JSON chart payload uses `wire:ignore` and a payload-derived `wire:key`.
- History rows use `wire:key="physio-history-{record_type}-{id}"`.
- The history component is mounted with `@livewire(SubscriptionHistoryTable::class)`.

## 3. Where the requested UI is currently rendered

| UI | Current location |
|---|---|
| Page title/subtitle | `subscription.blade.php`, custom `.plans-view-mode__header`. There is no header action. |
| Current/last plan | `current-subscription-banner.blade.php`. |
| Current status badge (`Active`, `Cancelled`, `Expired`) | `current-subscription-banner.blade.php`, derived from account context. |
| Catalog `Active` badges | Every `subscription-plan-card.blade.php`, regardless of the user's current plan; this is an active-catalog badge, not a current-plan marker. |
| “Renewal locked” notice | Once above the billing toggle in `subscription.blade.php`; repeated again as the CTA label and helper text inside every catalog card. |
| Billing period toggle | Always-visible catalog section in `subscription.blade.php`; Alpine `selectedMonths`, default `1`. |
| Plan cards | `subscription-plan-card.blade.php`, in the always-visible `.plans-view-mode__grid`. |
| Standalone cancel button | `subscription.blade.php` below the catalog cards. |
| Cancel confirmation | `cancel-subscription-modal.blade.php`. It already explains the 7-day grace period, uses a danger confirm button, neutral “Keep subscription,” loading copy, and the existing `cancelSubscription` action. |
| Storage usage | Embedded inside `current-subscription-banner.blade.php`. |
| Patient usage | Separate patient card in `subscription-overview.blade.php`; there is no patient meter, only summary/caption. |
| New-patient chart | Chart.js line chart in `subscription-overview.blade.php`, using the existing 30-day daily labels/values. |
| Billing/subscription history | Section shell in `subscription.blade.php`; filter/table/empty state/pagination/note modal in `subscription-history-table.blade.php`. |

## 4. Public marketing pricing cards

### Source and data flow

- Public controller: `app/Http/Controllers/PublicSite/HomeController.php` calls `SubscriptionPlanPreviewService::buildPreviewPayload(activeOnly: true)`.
- Public view include: `resources/views/public/home.blade.php` includes `resources/views/partials/public-subscription-plans.blade.php`.
- Shared DB-backed card payload: `app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php`.
- Plan name, DB description (`desc`), monthly price, patient limit, storage limit, active state, supported periods, and discounts originate from `subscription_plans` / `discount_subscription_plans` through repositories and the preview service.
- Important: although `desc` is in the shared payload, **the public regular plan cards do not render it**.
- Public section labels, feature wording, CTA wording, accessibility labels, and custom-card copy come from `lang/{locale}/public/features.php`.
- Tier-specific feature selection and recommendation rules are hardcoded by plan name in the public Blade (`Starter` and `Basic`).
- The final “Custom” clinic card is static Blade + translations, not a `subscription_plans` record.

### Billing toggle behavior

- Periods come from `SubscriptionPlanPricing::billingPeriodMonths()` through the shared preview payload (currently the UI is designed for 1 and 12 months).
- Default is 1 month.
- Buttons display `1 mo` and `{n} mo` in English (localized alternatives in Arabic), use `aria-pressed`, and are grouped under a localized billing-period label.
- The public JavaScript payload contains each paid plan's period pricing. Switching updates availability, base/discounted display price, supporting price, discount badge, active button state, and `aria-pressed` without reloading.

### Regular DB-backed public card anatomy, in order

1. Optional **Recommended** badge: hardcoded when the plan name is case-insensitively `Basic`.
2. Plan name: DB `subscription_plans.name`.
3. Description/tagline: **none rendered** for regular plans. DB `desc` is present in the service payload but unused by this public partial.
4. Price:
   - Zero-price record: `Contact us`.
   - Unsupported selected period: `Not offered` plus “This plan is not available for {period}.”
   - Supported period: base display price; when discounted, base is struck through and discounted display price follows; then `/ month`.
   - For 12 months, supporting note is `billed annually · {total}`.
5. Optional active discount/promo block: tag SVG, discount label, and expiry label (`Valid until …` or `No expiry date`). It is not literally labeled “Promo.”
6. Feature list, in this exact order:
   - `Up to {patients} patients · {storage} storage` for paid plans, or tailored capacity/storage copy for zero-price plans.
   - `Appointments and patient records`.
   - `Cases and session notes`.
   - `Progress tracking and reports`.
   - Starter only: `Partial practice analytics`.
   - Starter only, shown unavailable with an X icon: `WhatsApp appointment reminders`.
   - Basic only: `Full practice analytics`.
   - Basic only, visually highlighted with a check icon: `WhatsApp appointment reminders`.
7. CTA: `Discuss this plan`, primary style, right-arrow glyph, linking to the localized contact page.

Icons are inline SVG symbols: check for included features, X for an unavailable feature, tag for an active discount, and an arrow in the CTA. The public card has no separate “Popular” badge; **Recommended on Basic** is its popularity/recommendation treatment. Promo presentation is the discount block itself.

### Static Custom clinic card, in order

1. `For clinics` label.
2. Name: `Custom`.
3. Price: `Contact us`.
4. Lede/description: `We design and build a TheraLink system around how your clinic works.`
5. Features:
   - `Workflows tailored to your clinic`.
   - `Custom features and integrations`.
   - `Dedicated setup with your team`.
   - `Support as your practice grows`.
6. CTA: `Contact us`, secondary style, right-arrow glyph.

## 5. Public versus in-panel plan cards

Both use `SubscriptionPlanPreviewService`, but the panel calls it with `excludeZeroPrice: true`; the public page does not.

| Field/behavior | Public card | Current panel card | Difference |
|---|---|---|---|
| Included catalog | Active non-trial records, including zero-price/contact records | Active non-trial records with zero-price records removed | Panel omits DB contact/custom plans. |
| Static Custom card | Always appended | Not shown | Public-only hardcoded card. |
| Sort | Shared paid-price ascending, contact last | Same shared sort after zero-price removal | Same for paid records. |
| Name | DB name | DB name | Same source. |
| Description | Not rendered for regular plans | DB `desc`, hidden behind Show/Hide description | Content/presentation mismatch; Phase 2's “same public description” instruction cannot literally be met because public has none. |
| Recommendation/popular badge | `Recommended` only when name is Basic | None | Missing in panel. |
| Catalog active badge | None | `Active` on every card | Panel adds a misleading catalog-state badge. |
| Promo treatment | Tag block with label/expiry when selected period has discount | `Promo` pill plus the same tag block with label/expiry | Panel duplicates promo signaling. |
| Price and strike-through | Shared period fields; strike-through + discounted display price | Same shared period fields; strike-through + discounted display price | Substantively aligned. |
| Annual note | `billed annually · {total}` | Same supporting label | Same source/copy. |
| Unavailable state | `Not offered` and selected-period explanation | Same English copy | Aligned in English; public is localized, panel is hardcoded English. |
| Zero-price price | `Contact us` | Not applicable because excluded | Public-only. |
| Limits presentation | First list item combines patients and storage | Separate two-column metadata plus two duplicated feature items | Panel repeats limits and uses different structure/copy (`total storage`). |
| Core feature list | Appointments/records; cases/session notes; progress/reports | Absent | Missing in panel. |
| Tier analytics | Partial for Starter, Full for Basic | Absent | Missing in panel. |
| WhatsApp reminders | Starter unavailable/X; Basic highlighted/check | Absent | Missing in panel. |
| Feature icons | Inline SVG check/X | Heroicon checks only | Different icon source and no unavailable state. |
| CTA | `Discuss this plan` → contact page | `Subscribe` → existing confirmation/checkout action | Wording and behavior intentionally differ; copying the public CTA wording would obscure the panel's actual transaction. |
| Locked state | None | Button becomes `Renewal locked`, disabled, with per-card repeated message | Panel-only account state; currently duplicated. |
| Localization | All display copy localized | Hardcoded English | Panel does not mirror public localization. |
| Current-plan marker | None | None; all cards say `Active` | Neither identifies the user's actual current plan in the catalog. |

### Phase 2 content-source implication

The reusable DB payload contains only limits, DB description, pricing, periods, and discount information. The public feature wording/order, Basic recommendation, Starter/Basic branching, CTA, and static Custom card are Blade/translation logic. Reusing the same payload alone will not produce public-card parity. Per the task rule, panel data should remain DB-backed; no public content should be duplicated into backend data. A UI-only implementation can read the same translation keys and reproduce the public presentation logic in the panel Blade, while retaining the existing subscribe action. The CTA wording conflict is called out below.

## 6. Why usage can show 620 while the plan says “Up to 500”

This is intentional data separation, not a formatting bug:

- The catalog/current plan base limit comes from `subscription_plans.max_patients` (or the subscription's `plan_json` snapshot as a fallback). The current Basic plan has a base/snapshot limit of **500**.
- The usage card calls `TherapistUsageService::snapshotForTherapist()`, which reads the therapist profile's effective `therapist_profiles.max_patients`. That effective limit is **620** for the local `physio@example.com` account.
- `TherapistQuotaLimitService::addLimit()` increments the profile limit and creates a `quota_limits` record. The local account has one patient quota record of **+120**, note `Demo patient quota extension.`
- Therefore: **500 base plan + 120 extra quota = 620 effective patient capacity**.
- The current page does not expose this breakdown. Admin detail already derives it using `QuotaLimitRepository::sumNumberForTherapist()` and `TherapistUsageFormatter::formatPatientLimitBreakdown()`.

No data or derivation was changed.

## 7. UI UX Pro Max review of the current page

The skill was loaded before reconnaissance. Focused local searches were run for modal keyboard/focus and destructive confirmation, pricing-card touch targets/hierarchy, responsive tables, dashboard charts, and Laravel/Blade guidance.

### What is working

- Semantic page/section/card headings are generally ordered logically (`h1`, `h2`, card `h3`).
- Subscribe and cancel are button controls rather than clickable generic containers.
- Cancellation already requires confirmation, has neutral/destructive action separation, prevents duplicate submission, and shows loading text.
- Subscribe similarly prevents duplicate submission and shows loading feedback.
- Empty history, filtered-empty history, unavailable plan periods, and empty patient trend have explicit messages.
- Status is conveyed with text pills, not color alone.
- Prices and usage values use tabular numerals in CSS.
- The history table is contained in an overflow wrapper rather than breaking the page width.
- Dark-theme overrides exist for many major surfaces, controls, badges, and the history table.
- Plan-card subscribe controls have a visible `:focus-visible` ring.

### High-priority findings

1. **The primary task is visually buried.** The page title promises subscription management, but there is no header action. Users must pass a dense current-plan block and infer that the always-visible comparison grid is how to change plans. The skill's one-primary-action rule supports a single “Change plan” header CTA.
2. **Information architecture is overloaded.** Current plan, storage, patients, trend chart, renewal warning, billing toggle, catalog, cancellation, and history compete in one shell. Progressive disclosure supports moving catalog choice into a modal/slide-over.
3. **Catalog badges are semantically misleading.** Every catalog card says `Active`; this looks like account selection/status. State clarity requires reserving “Current plan” for the user's plan and removing generic ACTIVE badges.
4. **Renewal-lock messaging is repeated excessively.** It appears once globally, then again in every CTA and helper line. This increases scanning noise and does not add recovery guidance. One modal-level notice is clearer.
5. **Multiple touch targets are below the requested 44px comfort target.** Billing buttons (`0.55rem` vertical padding), history selects/buttons (`2.375rem` minimum height = 38px), the 32×32px note icon button, description toggle, and standalone cancel button are the main risks. The skill's web minimum is context-dependent, but it recommends larger mobile targets and 8px separation.
6. **Focus treatment is incomplete.** Subscribe and note buttons define focus rings, but the billing toggle, description toggle (its CSS removes outline and only changes color), standalone cancel button, and several page-specific controls do not have an equally strong 2–4px visible focus indicator. Color-only focus is insufficient.
7. **The tab semantics are incomplete.** The panel billing switch uses `role="tablist"` / `role="tab"` and `aria-selected`, but has no associated `tabpanel` relationship or arrow-key tab behavior. It should either implement the full tabs pattern or, more simply, behave as a pressed button group like the public toggle.
8. **The chart lacks an accessible equivalent/summary.** It is a canvas line chart with hover tooltips, no textual total, no keyboard-accessible points, no axis titles/units, and no screen-reader summary/table. The visible label is useful but insufficient.
9. **Motion preferences are not handled locally.** Card transform, chevron rotation, meter width, and other transitions have no `prefers-reduced-motion` override in this stylesheet.
10. **The table requires horizontal scrolling on small screens.** This is an accepted fallback for wide tables, but seven columns plus an action is high cognitive and touch density. If retained, the scroll container needs a clear mobile affordance; a responsive card/priority-column treatment would be easier to scan.

### Hierarchy, typography, spacing, and theme findings

- The current-plan card shows too many equal-weight stats; name, actual price/period, renewal/access date, and days remaining need stronger hierarchy, while registration date and limits should be subordinate or moved to usage.
- Patient and storage are split across unequal contexts: storage is inside current plan while patients has a separate card and chart. Equal usage cards will improve comparison and predictability.
- Repeated 0.72rem labels/badges are approximately 11.5px, below the skill's 12px body-text floor and far below its preferred 16px mobile body size. Uppercase tracking further reduces readability.
- Several helper/caption sizes are 0.75–0.82rem. These need contrast checks in every theme, particularly muted text on tinted/dark surfaces.
- The stylesheet defines many hardcoded white, slate, green, amber, and red values. Dark overrides cover many but not all combinations. This is fragile for Colored and any other panel themes; semantic panel tokens should drive surfaces, text, borders, states, and focus.
- The root `.plans-view-mode` hardcodes a light `#f8fafc` background, while the shell creates a second white surface. This adds nested-card visual weight and duplicates the panel's own surface hierarchy.
- Hover lifts every plan card even though the whole card is not actionable. That can falsely imply card clickability; hover feedback should stay on actual controls or an explicitly selectable card.
- There is no local high-contrast or forced-colors treatment.
- Page CSS is very large (1,725 lines) for the rendered surface and includes add-on rules with no current markup, increasing theme-regression risk and making dead-state styles hard to audit.

### State findings

- Loading states exist for subscribe/cancel confirmation, but not for Livewire filter refreshes; a slow filter update can appear unresponsive.
- Disabled subscribe buttons use the native `disabled` attribute and visual treatment, which is good; the repeated `title` is mouse-oriented and unavailable on touch, though the repeated helper currently supplies visible text.
- Catalog empty state exists, but when plan purchasing is disabled the entire catalog/action disappears with only limited explanation in the no-plan card; an existing subscriber still sees no explicit reason that changing plan is unavailable.
- The current page calls its subscription “registered plan,” while other UI says current/active; terminology is inconsistent.
- Dates are inconsistent: account/current plan use `M j, Y`, date filters use `M j, Y`, but table rows use `Y-m-d HH:mm` with a nonbreaking space.
- “Validity days” is backend/domain language exposed in the record label, filter option, note modal title, note aria-label, and helper copy.

## 8. Conflicts and ambiguities to resolve before/within Phase 2

These are reported rather than silently resolved.

1. **Prompt versus current public card description:** Phase 2 says the modal cards must show the same public plan description directly. Regular public plan cards show no description at all; the panel alone exposes DB `desc`. We need a product decision: omit regular descriptions for literal parity, or show DB `desc` in both conceptually (without touching public pages, only the panel would actually change).
2. **Prompt CTA parity versus preserving actions:** Phase 2 asks for the same public CTA wording, which is `Discuss this plan` and links to contact. It also requires all existing subscribe actions to keep working. Labeling a checkout action “Discuss this plan” would be misleading. Recommended resolution: preserve `Subscribe`/`Renew` wording for the transactional panel CTA and document this deliberate mismatch.
3. **Prompt chart replacement versus skill chart guidance:** The existing data is a 30-day time series, for which the skill normally recommends a line chart. The prompt explicitly requires replacing it with a bar chart or single stat. The single total (“{n} new in the last 30 days”) is the clearest accessible UI-only choice and avoids shipping an interaction-heavy chart for one supporting metric.
4. **Prompt “scoped `<style>` block” versus current convention:** The current page has no `<style>` block; it loads an external page stylesheet. The CSS is selector-scoped and uses raw media/container queries. Phase 2 must clarify whether “scoped `<style>` block” literally requires moving CSS into Blade or means page-scoped selectors. Moving 1,725 lines inline would be a regression in maintainability/caching.
5. **Public feature logic versus “reuse the same data source”:** Limits/pricing/discounts are shared DB payload. Feature wording/order and Basic/Starter distinctions are translations plus plan-name conditionals in public Blade, not DB/config payload fields. A UI-only panel can reuse translation keys and equivalent display branching, but it cannot obtain the full list from the preview payload alone.
6. **Public static Custom card versus panel source:** The public appends a hardcoded Custom clinic card; the panel excludes zero-price records and performs subscription checkout. Copying Custom into the modal would create a non-subscribable marketing card and violate the instruction not to duplicate hardcoded public content. It should remain absent and be reported as a mismatch.

## 9. Phase 2 preservation checklist

- Keep `confirmSubscribe`, `cancelSubscription`, modal reset methods, success-modal methods, event names, and all three history filter property names unchanged.
- Preserve `selectedMonths` values accepted by `SubscriptionPlanPricing::billingPeriodMonths()` and pass the same `planId`/`durationMonths` arguments.
- Preserve `plansPurchaseEnabled`, authorization, renewal gate, Whish redirect behavior, notifications, and all service/repository/model/route logic.
- Preserve the history component mount, pagination action, `therapist-subscriptions-changed` listener, and record data.
- Treat 620 as effective profile capacity and 500 as plan base; display the existing +120 quota as bonus only if it can be derived read-only in the UI layer without changing the underlying logic/data.
- Keep modal focus trap, Escape/close route, focus restoration, body scroll locking, keyboard order, visible focus, disabled semantics, and async loading feedback.
- Verify phone (including 375px), iPad portrait/landscape, desktop, Colored, and dark themes; use minimum visible meter fill only when raw usage is above zero while keeping the accurate accessible percentage.

## 10. Files inspected (read-only)

In addition to the UI files listed above, the audit traced:

- `app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php`
- `app/Domains/Subscriptions/Services/TherapistSubscriptionAccountService.php`
- `app/Domains/Subscriptions/Services/TherapistSubscriptionHistoryService.php`
- `app/Domains/Subscriptions/Support/SubscriptionPlanPricing.php`
- `app/Domains/Subscriptions/Support/SubscriptionTableRowFormatter.php`
- `app/Domains/Subscriptions/Support/ValidityDayRowFormatter.php`
- `app/Domains/Therapists/Services/TherapistUsageService.php`
- `app/Domains/Therapists/Services/TherapistQuotaLimitService.php`
- `app/Domains/Therapists/Services/TherapistAdminDetailService.php`
- `app/Domains/Therapists/Support/TherapistUsageFormatter.php`
- `database/seeders/SubscriptionPlanSeeder.php`
- `lang/en/public/features.php` and `lang/ar/public/features.php`
- `public/css/filament/Physio/theme-tokens.css`

No Pest run was required in Phase 1 because no application behavior or UI code was changed. The requested two Docker Pest runs remain a Phase 2 completion requirement.

## 11. Phase 2 implementation report

Status: implemented and left unstaged for review.

- Replaced the always-visible catalog with a keyboard-accessible Change plan modal while preserving the existing subscribe confirmation and Livewire action contract.
- Rebuilt the current-plan hierarchy, term progress, Manage/cancel flow, equal patient/storage usage cards, and accessible usage meters. Patient capacity now presents the existing base plus quota bonus without changing its derivation.
- Replaced Chart.js on this page with the existing-data 30-day patient total and removed the page's chart markup/styles.
- Matched public pricing feature wording/order and tier branching through the same translation keys while retaining the truthful transactional Subscribe action. The marketing-only Custom card remains excluded, with a contact note instead.
- Consolidated the renewal lock into one modal notice, removed catalog ACTIVE badges, and marked only the actual plan as Current plan.
- Standardized history dates, renamed Validity days to Bonus days in the display layer, hides filters below 10 records, adds loading feedback, and converts rows to readable cards on phones.
- Replaced the old page CSS with scoped, token-led styles including 44px targets, visible focus, disabled/loading/empty states, reduced-motion and forced-colors support, raw responsive queries, and dark/Colored-theme compatibility.

### UI, performance, and security review

- UI UX Pro Max: hierarchy, progressive disclosure, keyboard/focus behavior, responsive layouts, contrast-oriented tokens, state clarity, touch targets, and reduced motion were applied.
- Performance audit: removed the page's Chart.js work and serialized chart payload; reduced the subscription stylesheet from 1,725 to 1,099 lines; retained the cacheable external stylesheet; added no new front-end dependency.
- Security audit: authorization and existing Livewire actions remain unchanged; dynamic copy uses escaped Blade output; no raw HTML rendering, `x-html`, dynamic script execution, route, model, service, or repository changes were introduced.

### Verification

- Focused subscription suite: **34 passed, 166 assertions**.
- Docker pass 1: Unit **2,288 passed, 4 skipped (7,925 assertions)**; Feature **2,309 passed, 3 skipped, 2 failed (11,198 assertions)**.
- Docker pass 2: Unit **2,288 passed, 4 skipped (7,925 assertions)**; Feature **2,308 passed, 4 skipped, 2 failed (11,191 assertions)**.
- Feature failures were outside this change: `AdminAnalyticsCaptureTest` failed in both passes; pass 1 also failed `SendMonthlyNeglectedCasesReportCommandTest`; pass 2 also failed `BlogDataLayerTest` against unrelated in-progress blog copy.
- Blade view cache compilation, PHP syntax checks, Pint for touched PHP files, and `git diff --check` passed.
- The browser flow test was updated, but execution is unavailable because Playwright is not installed in the app container. No dependency was added.
