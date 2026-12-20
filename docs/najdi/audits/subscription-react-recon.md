# Physio Subscription page: React conversion recon

Date: 2026-11-20. Branch: `work/from-play`. This is a read-only recon; no code was changed.
`main` was read with `git show` and `git archive` only.

Short answer: a React Subscription page already exists on `work/from-play`, and it already matches `main` almost feature for feature. The work left is parity polish (i18n, RTL, the illustration's responsive and RTL behaviour, a few state and label gaps), not a new page. One premise of the brief does not hold: **the plan card illustration does not exist on `main`**. See section 4.

Citation keys for `main` files (paths inside the branch):

| Key | Path on `main` |
|---|---|
| SP | `app/Filament/Physio/Pages/Subscription.php` |
| PAGE | `resources/views/filament/physio/pages/subscription.blade.php` |
| BAN | `resources/views/filament/physio/pages/partials/current-subscription-banner.blade.php` |
| OV | `resources/views/filament/physio/pages/partials/subscription-overview.blade.php` |
| CARD | `resources/views/filament/physio/pages/partials/subscription-plan-card.blade.php` |
| CHG | `.../partials/change-plan-modal.blade.php` |
| SUBC | `.../partials/subscribe-confirmation-modal.blade.php` |
| TY | `.../partials/subscribe-thank-you-modal.blade.php` |
| CAN | `.../partials/cancel-subscription-modal.blade.php` |
| HT / HTV | `app/Filament/Physio/Livewire/SubscriptionHistoryTable.php` / `resources/views/filament/physio/livewire/subscription-history-table.blade.php` |
| CSS | `public/css/filament/Physio/Pages/subscription.css` (1,218 lines) |
| ACC | `app/Domains/Subscriptions/Services/TherapistSubscriptionAccountService.php` |
| GATE | `app/Domains/Subscriptions/Services/SubscriptionRenewalGate.php` |

React side: `resources/js/spa/pages/physio/Subscription.tsx` (TSX), `resources/js/spa/components/common/PlanBanner.tsx` (BANNER), `resources/js/spa/lib/api/physio/subscription.ts` (API).

The earlier audit `docs/najdi/audits/subscription-page-ui-audit.md` is partly stale. Its sections 1 to 7 describe an older page with an inline catalogue, a Chart.js chart and an add-on CSS block. Only its section 11 matches `main` today.

---

## 1. The Subscription page on `main`

Page class: `App\Filament\Physio\Pages\Subscription` (SP). It suppresses Filament's own heading (SP:116-124). The view is PAGE plus the partials above. Styling is CSS only. Behaviour is Alpine in PAGE and Livewire methods in SP and HT. No separate JS file is used for this page.

### Header (PAGE:100-110)
- H1 "Subscription", subtitle "Manage your plan, usage, and billing history."
- "Change plan" button opens the Change plan modal on the client (Alpine `planModalOpen`). It renders only when `plansPurchaseEnabled`. Otherwise the text "Plan changes are unavailable right now." shows in its place.
- A Whish flash banner sits above the header (PAGE:17-24, session `whish_flash`): role `alert` for errors, `status` otherwise.

### Tabs (PAGE:113-139)
- Two `role="tab"` buttons, "Plan" and "Subscription history". Alpine switches them, and the default is `plan`.
- **The tab is not stored in the URL** (no query, hash or `#[Url]`). Both panels sit in the DOM and `x-show` toggles them. The history Livewire component renders on every load.

### Plan card (BAN)
| Element | Source / rule |
|---|---|
| Plan name (h2) | `current_plan.plan_name`. Falls back to "Current plan". Manual extension rows read "Manual extension (N days)" |
| Badge (one only) | "Current plan" (success) / "Cancelled" (danger) / "Expired" (neutral) (BAN:12-13, 21; CSS:215-232) |
| Price | `display_price_label` + " / month". " / month" is always appended (BAN:23) |
| Billing line | 12 months: `supporting_price_label` ("billed annually · $360"). Any other duration > 0: "billed monthly". No duration: nothing (BAN:24-28) |
| Access until | `subscription_ends_at_label` (`M j, Y`) or "—" (BAN:46-47) |
| Time left | Only when active and days are known. "Ends today" / "1 day left" / "N days left" (BAN:49-51) |
| Period progress bar | Same condition. `role=progressbar`, value = elapsed share of the term (BAN:54-58) |
| Grace note | Only during cancellation grace: "Your plan was cancelled. Access continues through the date above." (warning colour) |
| Illustration | **None.** No `<img>`, SVG art, `url()`, `background-image` or mask in BAN or CSS. The only icon is the Manage chevron |

No-plan state (BAN:64-75): H2 "No active plan". The copy reads "Choose a plan to unlock full account access." when purchase is enabled, otherwise "Plan changes are unavailable right now. Please check back soon."

### "Manage" dropdown (BAN:31-41)
- Renders only when `can_cancel_subscription`. It closes on outside click and on Escape.
- **Its only item is "Cancel subscription"**, which opens the cancel modal. There are no other items.

### Change plan flow (CHG, CARD, SUBC, TY)
1. Change plan modal: title "Change plan", subtitle "Choose a billing period, then select a plan."
   - If renewal is locked, a "Renewal locked" box shows the server message and a "Cancel subscription to change plan" button that opens the cancel modal.
   - Billing toggle "Monthly" / "Yearly" (`aria-pressed`, default Monthly). Yearly shows "Save N%" when the best saving is above 0.
   - Plan cards in an auto-fit grid. An empty catalogue shows "No plans available".
   - Footer: "Running a clinic? Contact us for a custom setup."
2. Plan card (CARD) contents:
   - Name.
   - Badge: "Current plan" for the current plan id, otherwise "Recommended" when the plan name is "Basic".
   - Prices: struck-through original, amount, "/ month", billing line ("<total> billed yearly" or "Billed monthly"), and a discount pill.
   - "Not offered" plus a dimmed card when the selected period is unavailable.
   - CTA: "Your current plan" (disabled) or "Switch to {name}" (disabled while locked).
   - Feature list from translation keys.
3. Subscribe confirmation (SUBC): plan summary rows and notice bullets. With an active subscription the bullets say the current plan is cancelled immediately and remaining days do not carry over. They also say access runs until today + months×30, calculated in the browser. The demo-checkout sentence is always shown. Buttons are "Cancel" and "Confirm & subscribe" ("Processing…"), which call `confirmSubscribe(planId, months)` (SP:301-414).
4. Result: with Whish configured, a redirect to Whish. Otherwise the demo path opens the thank-you modal (TY): Plan, Billing period, Total paid, Access until, the demo hint and "Continue".

### Cancel flow (CAN)
- Title "Cancel subscription", subtitle "Please review before confirming."
- Three warnings. The first is "lose remaining days". The second is "access continues until <grace date> (7 days from today)", where "7 days from today" is hardcoded. The third is "cannot be undone".
- Buttons are "Keep subscription" and "Confirm cancellation" ("Cancelling…"). Confirm calls `cancelSubscription()`.

### Usage section (OV:20-79)
- H2 "Usage", subtitle "Your current plan capacity at a glance."
- **Patients card**:
  - Label "Patients" and value `patients.summary_label` ("35 / 620").
  - Unlimited: "No patient limit on your account." and no meter.
  - With a percent: a meter, then "{base} plan + {extra} extra" when extra > 0, otherwise "{percent}% of your patient limit".
  - Without a percent: "{used} patients on your account."
  - Always: "**N** new patient(s) in the last 30 days".
- **Storage card**:
  - Label "Storage" and value `storage.summary_label` ("220.2 KB / 5.0 GB").
  - Unlimited: "No storage limit on your account."
  - With a percent: a meter and "{percent}% of your storage limit".
  - Without a percent: "{used} used."
- Add-on purchase or cancel UI: **not present on `main`.** Extra patients show only as the caption above.

### Subscription history tab (HT, HTV)
- Heading "Subscription history", subtitle "Past subscriptions and bonus days recorded on your account."
- Filters show only when there are 10 or more records in total:
  - Show: All / Subscriptions only / Bonus days only.
  - Order: Newest / Oldest.
  - Date: All dates, or one of the distinct creation dates.
  - "Clear filters" button.
  - There is no status filter and no search.
- A "Updating history…" indicator shows while it loads. Rows dim to 0.55 opacity.
- Empty states: "No subscription history yet" when there are no records at all, and "No records match" when filters exclude everything.
- Columns: Plan, Duration, Total price, Discount, Status, Date (date with time beneath), Actions (sr-only header).
- Statuses: Active (success), Cancelled (danger), Expired (grey), and Granted (info) for bonus-day rows.
- The only action is on bonus rows with notes: a note button opens the "Bonus days note" modal.
- Ordering is newest first. Subscription and bonus rows are merged in PHP. Pagination is 10 per page, numbered.
- **No download, receipt or invoice action.**

---

## 2. States on `main`

| State | Exists? | What changes |
|---|---|---|
| Free trial | **Not a state on this page** | No `is_free_trial` branch. A trial row renders like any plan row. Trials are excluded from the Change plan catalogue |
| Active monthly | Yes | "Current plan" badge, "$X / month", "billed monthly", days left, term bar, Manage visible, renewal **locked** (CTAs disabled, lock box in modal) |
| Active annual | Yes | Same as monthly. Price is the monthly equivalent rounded to whole dollars. Line reads "billed annually · $total". Term is 360 days |
| Grace period (post-expiry 3-day lock grace) | Not shown | The page does not read `TherapistSubscriptionGuard`. It is only on the lockout allow-list |
| Expiring soon | **No separate state** | Only the days text changes ("Ends today", "1 day left"). No colour change or banner |
| Expired | Yes | "Expired" badge (neutral), no days line, no bar, no Manage, CTAs enabled |
| Cancelled, still in access | Yes | "Cancelled" badge (danger), grace note, access date = cancel time + 7 days, days line and bar still shown, Manage hidden, renewal unlocked. A "Bonus days · 7 days" row appears in history |
| Cancelled, grace lapsed | Yes | Shows "Expired", not "Cancelled" |
| Pending plan change | **Does not exist** | Subscribing is immediate: active rows are cancelled and a new row starts today |
| Purchase disabled | Yes | Header text replaces the button. Change plan, confirm and thank-you modals are not rendered. No-plan copy changes. Cancel still works |
| Renewal locked | Yes | See active monthly. The server re-checks the lock on submit |
| Extra-patient add-on present | Yes (caption only) | "{base} plan + {extra} extra" replaces "{percent}% of your patient limit" |
| Usage near limit / at limit | **Does not exist** | No thresholds and no colour variants. Every meter uses `--subscription-accent` (CSS:312-319) |
| Unlimited patients / storage | Yes | "No … limit on your account." with no meter |
| No plan at all | Yes | "No active plan" card |

---

## 3. React page today on `work/from-play`

- Route: `resources/js/spa/router.tsx:144` (`/physio-dashboard/subscription`, lazy `SubscriptionPage`). Server shell route: `routes/panels.php:88`. Nav entry: `app/Core/Spa/SpaShellBuilder.php:319`.
- Files:
  - `Subscription.tsx` (449 lines)
  - `Subscription.test.tsx` (13 tests)
  - `PlanBanner.tsx`, which only this page uses and which has no tests
  - API client `lib/api/physio/subscription.ts`
- Translations: `resources/lang-parts/{en,ar}/physio/subscription.php`, loaded by `lang/{en,ar}/physio.php`.
- Components used: PageHeader, Tabs, PlanBanner, Badge, DescriptionList, Meter, DropdownMenu/DropdownMenuItem, Card, Grid, EmptyState, ErrorState, PageSkeleton, FilterBar/FilterSelect, DataTable, FormModal, ConfirmModal, SegmentedControl, PricingCard, Alert, InlineLink.

What it renders:
- Header: title, subtitle, breadcrumb (TSX:72). "Change plan" or the unavailable text (TSX:144-147). Whish flash alert (TSX:151-153).
- Tabs "Plan" / "Subscription history" (TSX:155-160). Local state only, so **the tab is not in the URL**. History is fetched only while its tab is open.
- Plan card: PlanBanner (TSX:164-190) with name, billing line, badge, price + "/ month", Access until, Time left ("N days"), a "Subscription term used" meter, the grace alert, and Manage with a single "Cancel subscription" item.
- No-plan EmptyState with a "Choose a plan" action (TSX:191-198).
- Usage (TSX:200-236): Patients and Storage Cards in a 2-column Grid, with the same captions and rules as `main`. The new-patients total is summed on the client from `trends.patients.values`, as `main` does.
- History (TSX:240-276):
  - FilterBar when there are 10 or more records. History error and empty states.
  - **DataTable** with Plan, Duration, Total price, Discount (hidden below lg), Status, Date, Actions.
  - Page-mode pagination.
- Modals: Change plan, Confirm subscription, Cancel, Thank you and Bonus-days note. Their content matches `main`.
- States handled: loading (PageSkeleton "detail"), page error with retry, no plan, purchase off, renewal locked, grace, expired, ends today, annual, unavailable period, Whish flash, thank-you, Whish redirect, history empty / no match / paged.

Known defects in the current React page:
1. **Arabic is not translated.** `resources/lang-parts/ar/physio/subscription.php` has the same keys as the English file and contains 0 Arabic characters.
2. Hardcoded English in TSX:
   - Period labels "1 month" / "N months" (45).
   - "Billed monthly" / "billed yearly" (55).
   - Badge text "Cancelled" / "Current plan" / "Expired" (102).
   - "Ends today" / "day(s)" (174).
   - "patient(s)" (218), "Recommended" (311), "Not offered" (317), "Up to N" (443).
   - The `en-US` date format (68).
   - The `'No expiry date'` string comparison (62).
3. Time left reads "N days", whereas `main` reads "N days left".
4. Badge tone during grace: React shows warning, `main` shows danger.
5. History status colours: React maps Granted and Expired both to neutral. `main` shows Granted as info.
6. `subscription.ts` types leave out several returned fields (for example `current_plan.status_label`, `patient_capacity.label`, `usage.*.max_label`). This does no harm today.
7. The history test fixture uses the date value `'2026-11'`, but the API returns `Y-m-d`.

---

## 4. The illustration

| Item | Finding |
|---|---|
| File | `public/Images/subscription-plan-banner.jpg` |
| Format / size | JPEG (JFIF), 1280×720, 132,957 bytes |
| Branch | **`work/from-play` only.** It is not in `main`'s tree (`git show main:public/Images/subscription-plan-banner.jpg` fails). Added in commit `d0e2bbf19` (2026-11-11) |
| Used by | `PlanBanner.tsx:6` (`BANNER_SRC`), and only from `Subscription.tsx:165` |
| On `main` | **The plan card has no image.** No reference to it in any physio subscription view or CSS |

So the screenshots in the brief show the **current React page**, not `main`. Rule 6 is still met: the asset already sits in `public/Images` and is served as is. Nothing needs copying.

How PlanBanner places it today (BANNER:39-50):
- Card shell: `relative isolate overflow-hidden rounded-xl border bg-card shadow-card`.
- Image: `absolute inset-0 -z-20 h-full w-full object-cover object-right opacity-95 dark:opacity-45`, `alt=""`, `decoding="async"`.
  - It has no `aria-hidden`, which is acceptable because the alt is empty.
  - It has no width or height. Its space is reserved anyway because it is absolute and the card height comes from the text, so loading causes no layout jump.
- Fade: `bg-gradient-to-r from-card from-40% via-card/90 to-transparent`. Dark mode: `from-45% … to-card/40`.
- Text column: `min-h-40 p-5 md:max-w-md lg:max-w-lg`.
- **Small screens:** nothing changes. Below md the text spans the full width and sits over the right side of the art, where the fade is weakest. This is a readability risk at 390px, not yet measured.
- **RTL is broken:** `object-right` and `bg-gradient-to-r` are physical properties. Under `dir="rtl"` the text moves to the right, over the transparent end of the fade and on top of the art. The artwork itself is not flipped, which is correct.

---

## 5. Side by side: `main` vs React

| Feature on `main` | React has it? | Gap |
|---|---|---|
| H1, subtitle, Change plan / unavailable text | Yes | none |
| Whish flash | Yes | none |
| Tabs Plan / History | Yes | not in URL (brief asks `?tab=`; `main` doesn't do this either) |
| Plan name, badge, price, billing line | Yes | badge text hardcoded EN; grace badge tone warning vs danger |
| Access until, Time left | Yes | label "N days" vs `main` "N days left"; hardcoded EN |
| Period progress bar | Yes | none (same formula) |
| Grace note | Yes | none |
| Manage dropdown → Cancel subscription | Yes | none (only one item on `main` too) |
| No active plan state | Yes | none |
| Illustration | React only | not on `main`; needs RTL + mobile fix |
| Usage: patients card (summary, meter, plan+extra / %, new patients) | Yes | "patient(s)" hardcoded EN |
| Usage: storage card | Yes | none |
| Near/at-limit colours | n/a | not on `main` either |
| Change plan modal: lock box, Monthly/Yearly + Save %, plan cards, contact footer | Yes | "Recommended", "Not offered", period labels hardcoded EN |
| Confirm subscription modal | Yes | "Up to N", en-US date hardcoded |
| Thank-you modal | Yes | none |
| Whish redirect | Yes | none |
| Cancel modal | Yes | none |
| History filters (≥10), Clear | Yes | none |
| History table columns + statuses | Yes (DataTable) | brief asks `RecordTable`; Granted badge tone neutral vs info |
| History empty / no-match | Yes | none |
| History pagination 10/page | Yes | none |
| Bonus-days note modal | Yes | none |
| Receipt / download | n/a | not on `main`, no endpoint |
| Arabic | Keys exist | **all AR strings are English** |
| RTL mirroring | Partial | PlanBanner physical left/right |

---

## 6. API support per feature

All endpoints are in `routes/api.php:270-289` and use `PhysioSubscriptionController`. Each action requires an active physio therapist.

| Endpoint | Input | Response (relevant fields) |
|---|---|---|
| `GET /api/physio/subscription` | none | `plans_purchase_enabled`, `subscribe_locked(_message)`, `account{has_active_subscription, subscription_ends_at(_label), days_remaining, can_cancel_subscription, is_cancelled_grace_period, cancellation_grace_ends_at_label, current_plan_id, current_plan{plan_name, duration_months, duration_label, display_price_label, supporting_price_label, total_price_label, status_label, registered_at_label, max_patients, max_storage_label}}`, `usage.patients{used,max,is_unlimited,used_label,max_label,summary_label,percent}`, `usage.storage{used_bytes,max_mb,…,percent}`, `trends.patients.values[30]`, `patient_capacity{base,extra,effective,label}`, `periods`, `plans[]`, `maximum_yearly_saving`, `contact_url`, `whish_flash` |
| `GET /api/physio/subscription/history` | `page`, `order=newest\|oldest`, `date` (Y-m-d\|all), `record_type=all\|subscriptions\|validity_days` | `rows[]{id, record_type, plan_name{text,title}, duration, total_price, discount{text,title}, status_label, status_variant, has_notes, notes_full, date_label, time_label}`, `total`, `history_total`, `dates[]`, `meta{total,per_page=10,current_page,last_page}` |
| `POST /api/physio/subscription` | `plan_id` (encrypted), `duration_months ∈ {1,12}` | `{redirect}` (Whish) or `{thank_you{planName, periodLabel, totalLabel, endsAtLabel}}` (demo) |
| `POST /api/physio/subscription/cancel` | none | `{ends_at_label}` |

| Feature | Support |
|---|---|
| Header, Change plan, purchase-enabled switch | supported |
| Tabs | supported client side only (`?tab=` is URL state; no API needed) |
| Plan card fields, badge, access until, days left, grace | supported |
| Period progress bar | supported client side only (derived from `duration_months` + `days_remaining`, same as `main`) |
| Manage → Cancel subscription | supported (`POST …/cancel`) |
| Change plan, confirm, thank-you, Whish redirect | supported (`POST …/subscription`) |
| Renewal lock message | supported (from the overview). Note: on POST, the policy returns **403** before the controller's 422 lock message can fire. The UI disables the CTA, so this rarely shows |
| Patients card incl. plan + extra | supported (`patient_capacity.base/extra`) |
| New patients in last 30 days | supported client side only (sum of `trends.patients.values`, same as `main`) |
| Storage card | supported (labels and percent come pre-formatted from the server) |
| Near-limit / at-limit colours | supported client side only (`percent` is available), **but `main` has no such colours** |
| History table, filters, pagination, bonus note | supported |
| Status filter / search on history | not supported without backend change (repository supports it, endpoint doesn't accept it) — also not on `main` |
| Receipt / invoice download | not supported without backend change (and not on `main`) |
| Extra-patient add-on purchase / cancel | not supported without backend change (and not on `main`) |
| Pending plan change | not supported without backend change (and not a concept on `main`) |
| Free-trial specific UI | not supported without backend change (no flag in `current_plan`), and not on `main` |
| Expiring-soon state | supported client side only (`days_remaining`), but not on `main` |

---

## 7. Calculations to match

- **Time left** (ACC:158-165):
  - `(int) now()->startOfDay()->diffInDays($endsAt->copy()->startOfDay(), false)`, returned as `days_remaining`, null once past.
  - Display: 0 → "Ends today", 1 → "1 day left", n → `number_format(n)` + " days left".
  - React uses the server value, and only the label differs (§5).
- **Period progress bar** (BAN:6-9):
  ```php
  $termDays = max(1, $durationMonths * 30);
  $termUsedPercent = max(0, min(100, round((($termDays - min($termDays, (int) $daysRemaining)) / $termDays) * 100, 1)));
  ```
  - It measures elapsed share of a 30-day-month term, not the real start date. React TSX:95 uses the same formula.
- **Patients total**:
  - `summary_label` is "{used} / {max}", where `max` is the profile's `max_patients`, which already includes extras.
  - The caption uses `patient_capacity.base` (plan `max_patients`) and `patient_capacity.extra` (sum of QuotaLimit rows of type Patients).
  - `main` never renders base + extra as one number.
  - Meter width: `used > 0 ? max(2, percent) : percent`.
- **Percent** (`TherapistUsageFormatter::calculatePercent`): `min(100.0, round(used / max * 100, 1))`, or null when unlimited.
- **Storage**:
  - `used_label` and `summary_label` come from `ByteFormatter::compact` (B, KB, MB, GB, TB).
  - Percent = `used_bytes / (max_mb × 1024²)`, using the same rounding as above.
  - It is all server formatted; React prints the strings.
- **New patients (30 days)**: `array_sum(trends.patients.values)` with a 30-day window (SP:190-199).
- **Annual monthly price**: `round(total / 12, 0)`, done on the server.
- **New access end in the confirm modal**: today + months × 30 days, using the browser clock, on both `main` and React.

---

## 8. Tests covering the page today

- **SPA:** `resources/js/spa/pages/physio/Subscription.test.tsx`, 13 tests.
  - Plan: current plan with usage, no plan with purchase off, subscribe with thank-you, Whish redirect, renewal lock, cancel via Manage, loading, error.
  - History: lazy load and empty, bonus note, filters with no match, clear filters, keep rows while paging.
  - Not covered: `whish_flash`, PlanBanner, the history error state, "Not offered".
- **Pest:**
  - `tests/Feature/Api/PhysioSubscriptionTest.php` (auth, JSON shape, validation)
  - `tests/Feature/Api/PhysioSubscriptionAndExercisesTest.php` (checkout ignores client amount, SPA shell)
  - `tests/Feature/Security/CspAndAssetUrlFixesTest.php:211-222`
  - `tests/Feature/Auth/LoginIntendedRedirectTest.php`
  - `tests/Feature/Subscriptions/AutoGraceLifecycleTest.php` (page reachable when locked)
  - `tests/Feature/Whish/WhishCheckoutFlowTest.php`
  - Unit tests under `tests/Unit/Domains/Subscriptions/` (self-subscribe, cancellation, account service, renewal gate, Whish client) and `TherapistUsageFormatterTest`.

---

## 9. Risks and open questions

1. **The illustration is not on `main`.** The brief asks for both "same design as main" and "keep the illustration". These only conflict on the plan card. Proposal: keep PlanBanner and the image as they are and match everything else to `main`.
2. **The Arabic strings live in `resources/lang-parts/ar/physio/subscription.php`, not in `lang/ar/physio.php`.** That PHP file only does `require`. Rule 2 allows only `lang/{en,ar}/physio.php`. To translate, I need either permission to edit the lang-parts file, or to inline the Arabic in `lang/ar/physio.php` (which would break the lang-parts pattern). Moving the hardcoded English from TSX into keys means editing `resources/lang-parts/en/physio/subscription.php` too.
3. **`RecordTable` vs `DataTable`.** The history uses `DataTable` today, which already has a mobile mode. Switching to `RecordTable` is a rewrite of that section. Should I switch, or keep `DataTable` and check that it becomes cards below 1024?
4. **`?tab=` in the URL.** `main` doesn't do this. The brief asks for it, and it needs no backend change. I'll add it unless you say no.
5. **Below-1024 illustration layout.** `main` has no rule to follow. Proposal: from lg, text on the start side and the image on the end side with the fade, mirrored in RTL with logical classes. Below lg, the image sits behind the text at lower opacity with a stronger fade. To be judged at 390 and 768.
6. **Labels that differ from `main`.** I'll change "N days" to "N days left" and the grace badge from warning to danger, and set Granted to info.
7. **Nothing to add for states `main` doesn't have** (free trial, pending change, expiring soon, near/at-limit colours, receipts, add-ons). I'll leave them all out unless you approve any.
8. The POST lock check returns 403 instead of the 422 message (backend, frozen). I'm reporting it only.
9. The `main`-side screenshots for comparison need the Filament app running from a `main` checkout. Memory says the container mounts only the current checkout and I must not switch branches, so the `main` side-by-side may not be possible locally. Can you provide those screenshots, or accept React-only shots plus this recon?
10. Shared test databases: before the Pest runs, I'll check that no other session's suite is running.
