# Therapist subscription flow: audit

Date: 2026-12-13. Branch `work/from-play` (HEAD `ca158b6a7` plus uncommitted booking work), compared with `origin/main` (`7ed32dccd`).

**How this was checked:** by reading code only. Nothing was run, clicked, tested or queried in a database. "Confirmed" below means confirmed in the code.

Short paths used below (all under `app/Domains/Subscriptions/` unless a full path is given): `Services/…`, `Whish/…`, `Gateways/…`.

---

## 0. The short answer

1. **There is no Renew button in any state.**
2. **On `main`, a therapist cannot buy the same plan again, ever.** Their own plan's button is always disabled ("Your current plan"), even when expired or locked out. The backend would allow it.
3. **On React, they can, but by accident.** The "current plan" check never matches, so their own plan shows "Switch to Basic". Fixing that check without adding a Renew button would break renewal completely.
4. **While a paid plan or a free trial is running, buying is locked.** This includes the last days, when the system tells them "please renew to keep access".
5. **If Whish is not configured, self-service checkout gives the plan away for free.**

---

## 1. The timeline that drives everything

One date, `therapist_profiles.subscription_ends_at`, decides access. For a paid plan ending on day **D**:

| When | What happens |
|---|---|
| D-7 to D-2 | In-app notice every day at 08:00 |
| D-1, 06:00 | **Auto extra 3 days**: end date becomes D+3 (once per plan, paid plans only) |
| D+2, 08:00 | "Expiring tomorrow" notice |
| D+3, 08:00 | Plan row marked Expired, "expired" notice, although access has not ended yet |
| D+3 to D+6 | **3-day grace**: full access, one popup |
| after D+6 | **Locked out**: only Subscription, Settings, Logout |

So a paying therapist gets **6 days** past D (two separate "3 days"). A free trial, a cancelled plan or admin-added days get only 3.

Schedule: `routes/console.php:68-85`. Grace: `Services/SubscriptionExpiryService.php:160`. Grace and lockout rules: `Support/TherapistSubscriptionGuard.php:18-86`.

---

## 2. Every step

### 2.1 New therapist
- **Sees:** an account that already has a plan. No self-registration was found; the admin creates therapists.
- **Clicks:** activation or login link.
- **Backend:** `app/Domains/Therapists/Actions/CreateTherapistWithSubscriptionAction.php:106` sets the end date, `:158` creates the row, `:173` records a "demo" payment marked **Paid**.
- **Admin sees:** the therapist with plan and end date, and a Paid row in Billing.

### 2.2 Free trial (14 days, assigned by admin)
- **Sees:** the trial as the current plan. In Change plan, "Renewal locked" and every button disabled.
- **Clicks:** only **Cancel subscription** (in Manage), which cuts access to 7 days and then unlocks buying.
- **Backend:** the trial is a normal Active plan row, so `Services/SubscriptionRenewalGate.php:34` locks it. No auto extra days (`SubscriptionExpiryService.php:541`). Self-buying a trial is refused (`Services/TherapistSelfSubscriptionService.php:188`).
- **Admin sees:** status Active.

### 2.3 First payment
- **Sees:** Change plan → pick period → "Switch to X" → Confirm → Whish payment page, or an instant thank-you in demo mode.
- **Clicks:** 3 on the page. The confirm box says "Demo checkout completes instantly, no card" **even when real Whish is on** (`resources/js/spa/pages/physio/Subscription.tsx:434`).
- **Backend:** `app/Http/Controllers/Api/Physio/PhysioSubscriptionController.php:107` → `TherapistSelfSubscriptionService.php:46`. Whish if configured (`:82`), else free demo (`:110`). Fulfilment: `Whish/Services/WhishSubscriptionFulfillmentService.php:42`.
- **Admin sees:** Billing row, audit entry, and the attempt on the Whish Pay page.

### 2.4 Active
- **Sees:** plan banner, days left, usage.
- **Clicks:** Change plan (everything disabled), Manage → Cancel subscription (the only menu item).
- **Backend:** `Services/TherapistSubscriptionAccountService.php:22`.
- **Admin sees:** Active; "expiring" when 7 days or fewer.

### 2.5 Warnings, 7 days and 1 day
- **Sees:** bell notifications only. No popup, no banner.
- **Clicks:** nothing specific; still locked from buying.
- **Backend:** `SubscriptionExpiryService.php:65`. The "7 days" notice repeats **daily** from 7 to 2 days.
- **Admin sees:** one "Therapist Should Renew Plan" notification per therapist per day.

### 2.6 Automatic extra days
- **Sees:** "We added 3 grace days, please renew to keep access". The end date moves by 3.
- **Clicks:** nothing works. **Renewal is locked**: the end date is in the future again and the plan row is still Active.
- **Backend:** `SubscriptionExpiryService.php:160`, lock at `SubscriptionRenewalGate.php:34`.
- **Admin sees:** a notification and a row in day extensions.

### 2.7 Expiry
- **Sees:** "Your subscription expired on … **Contact your administrator**", sent the morning of the last day while access still works. Buying unlocks from then.
- **Backend:** `SubscriptionExpiryService.php:113`, `:423`, `:493`.
- **Admin sees:** status "Expired", possibly some hours early.

The "expired" notice then **repeats every day forever**, to the therapist and to the admin (`:89` has no lower date limit).

### 2.8 3-day grace
- **Sees:** popup "Plan expired … resubscribe within N days", once. Banner badge "Expired".
- **Clicks:** popup buttons read **Cancel** and a red **Confirm** (Confirm opens Subscription). Then Change plan works.
- **Backend:** `Services/TherapistSubscriptionPopupService.php:43`, `resources/js/spa/shells/physio/GlobalPopups.tsx:79-86`.
- **Admin sees:** "Expired". No "in grace" mark on the therapist page.

### 2.9 Lockout
- **Sees:** login lands on Subscription (`app/Core/Auth/Responses/LoginResponse.php:50`). Other pages redirect there, API calls get 403, menu items are hidden.
- **Clicks:** Change plan → Switch → Confirm; Settings; Logout.
- **Backend:** `app/Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php:52`, `RejectExpiredTherapistSubscription.php:19`. Also stops booking and appointment reminders.
- **Admin sees:** "Expired". Nothing says "locked out". No message is sent at the moment of lockout.

### 2.10 Renewal
See section 3. Buying always starts **from now** (`WhishSubscriptionFulfillmentService.php:90`, `TherapistSelfSubscriptionService.php:130`).

### 2.11 Upgrade and 2.12 Downgrade
- **Sees:** disabled buttons while a paid plan runs. Only route: "Cancel subscription to change plan".
- **Clicks:** 6 (Change plan, cancel link, confirm cancel, Change plan, Switch, Confirm). All remaining paid days are lost, with no credit.
- **Backend:** no upgrade or proration code exists. Downgrade below current patients or storage is refused (`Support/SubscriptionPlanUsageGuard.php`).
- **Admin sees:** the old row Cancelled, a new row Active.

### 2.13 Cancel
- **Sees:** a warning box; then a "Cancelled" badge and access for 7 more days (plus the 3-day grace after).
- **Clicks:** Manage → Cancel subscription → Confirm cancellation.
- **Backend:** `Services/TherapistSubscriptionCancellationService.php:33`. It **sets the end date to now + 7**, which also wipes admin-added and gift days.
- **Admin sees:** Cancelled, and a 7-day extension row.

### 2.14 Resubscribe
- **Sees:** same page. Change plan works at once after cancelling.
- **Clicks:** 3. Remaining cancel days are not added.
- **Backend:** same as first payment.

### 2.15 AI add-on
- **Sees:** nothing.
- **Backend:** buy, cancel and mark-paid actions exist in `Addons/` but **nothing calls them**, here or on `main`. The daily job has nothing to process.
- **Admin sees:** only the add-on price and on/off switch. No way to give it to a therapist was found.
- **Hidden bug if it is ever switched on:** after one "renewal marked paid", it renews free every month (`Addons/Services/AddonExpiryProcessingService.php:63-75`).

### 2.16 Admin adds days, gifts, or assigns a plan
- **Therapist sees:** a new end date; for a gift, a popup and a notification.
- **Admin clicks:** therapist page → Assign plan, Add days, Send gift.
- **Backend:** `app/Http/Controllers/Api/Admin/AdminTherapistSubscriptionController.php`; `Services/TherapistSubscriptionAssignmentService.php:42` (plan) and `:197` (days).
  - **Add days / gift:** added on top of the end date. If the plan row is still Active, buying stays locked until the new date.
  - **Assign plan:** starts from now and **throws away remaining days**. The dialog does not say so.
  - Every assignment records a **Paid** demo payment, so revenue totals include money never received.

---

## 3. The renew problem

**Cause:** a missing button plus a too-strict lock rule. The backend action exists: buying the same plan again is accepted whenever the lock is open.

The React accident: both sides of the "is this my plan?" check are encrypted separately (`Presenters/TherapistPlanChoicesPresenter.php:28` and `app/Http/Resources/Physio/Subscription/PhysioSubscriptionResource.php:71`). Each encryption gives a different string, so `Subscription.tsx:365` is always false. The React test uses fixed fake IDs, so it cannot catch this.

| State | Renew button | Can renew same plan on React? | On `main`? | Clicks on React |
|---|---|---|---|---|
| Active | No | No, locked | No | 6, via cancel; loses days |
| Expiring soon (7 to 2 days) | No | No, locked | No | 6, via cancel |
| Auto extra days | No | **No, locked**, despite "please renew" | No | 6, via cancel |
| 3-day grace | No | Yes, as "Switch to X" | No | 3 |
| Locked out | No | Yes, as "Switch to X" | **No** | 3 |
| Cancelled, days left | No | Yes, as "Switch to X" | No | 3 |
| Expired | No | Yes, as "Switch to X" | **No** | 3 |
| Free trial running | No | Cannot buy any plan | No | 6, via cancel |

"Manage" never helps: it only offers Cancel.

On `main`, an expired therapist can only switch to a **different** plan. If they are on the largest plan and have too many patients to move down, only the admin can get them back in.

---

## 4. React compared with the old page on `main`

The renewal, payment and lock code is the same on both (only small formatting and query differences).

**Lost or changed in React:**

| Item | `main` | React |
|---|---|---|
| Current plan button | Disabled, "Your current plan" | "Switch to X" (bug) |
| Message after returning from Whish (success or failure) | Shown | **Never shown**: the page load uses up the one-time message before the API asks for it (`SpaController.php:77` keeps it for the admin page only) |
| Expiry popup buttons | "Dismiss" / "Go to Subscription" | "Cancel" / red "Confirm" |
| Gift popup buttons | One button | Cancel + Confirm |

**Gained:** Arabic. **Same:** Change plan, Manage → Cancel, lock notice, the "demo checkout" wording.

---

## 5. Payments

**Both exist.** Whish Pay is a real gateway. The demo gateway is a fake that marks everything Paid.

- Self-service uses Whish only if it is enabled **and** all credentials are set (`Whish/WhishPayClient.php:15`). Otherwise the plan is free. It fails open.
- Purchases are **on by default** (`plans_purchase_enabled`).
- The local `.env` has `WHISH_ENABLED=true`. **Production was not checked.**

**Can someone get days without paying?**

| Way | Result |
|---|---|
| Whish off or a credential missing | Any paid plan, free |
| Cancel on the last day | 7 days instead of the 0 or 1 left |
| Cancel a free trial on its last day | About 7 extra days, once |
| Cancel during the auto extra days | 7 days instead of at most 4 |
| Auto extra days + grace | 6 days past the paid date (by design) |

**When things go wrong:**

| Case | What happens |
|---|---|
| Payment fails | No plan change. The therapist sees no message on React. |
| Paid, but the callback is lost or the status check fails | Stays pending. **No scheduled re-check.** The callback answers "OK" even on failure (`app/Http/Controllers/Whish/WhishCallbackController.php:32`). Only an admin "refresh" fixes it. |
| Paid, but patients now exceed the plan, or the plan was switched off | Money taken, no plan, marked Error (`WhishCheckoutService.php:265`). Therapist is not told. |
| Double click | Blocked for 15 seconds (`app/Core/Support/PaymentMutationDedupGuard.php:19`). |
| Two tabs, or retry after 15 seconds | Two payable links. If both are paid, the second **replaces** the first: paid twice, one period. |
| Old unpaid link paid later | Replaces whatever plan they have now, from that moment. |
| Same callback twice | Safe: the row is locked and fulfilled once. |

---

## 6. Dates and limits

| Case | Days counted |
|---|---|
| Buy early (only possible after cancel, or on admin/gift days) | Remaining days **lost**, including a gifted month |
| Buy during the 3-day grace | New period from today; unused grace dropped. Fine. |
| Buy after lockout | From today; locked days not charged. Fine. |
| Admin adds days | Added to the end date, or to today if already lapsed. Correct. |
| Admin assigns a plan | From today; remaining days lost |
| 12 months | 360 days, not 365 (`Support/SubscriptionDurationCalculator.php:11`) |

**Limits after downgrade:** correct on self-service and admin plan assignment. A plan below current patients or storage is refused, admin-added extras are counted, and profile limits are updated. Adding patients is checked against the limit. Gap: the check can also fail **after** a Whish payment (section 5).

Plan features (for example WhatsApp automation) follow the latest plan row, even if expired or cancelled; only lockout stops them. A therapist who only ever had admin days has no automation.

---

## 7. Messages

| Step | In-app (bell) | Popup | WhatsApp |
|---|---|---|---|
| 7 to 2 days | English only, daily | none | none |
| Auto extra days | English only | none | none |
| 1 day | English only | none | Only plans with automation, within 24 h of the (extended) end; bilingual by template |
| Expired | English only, daily forever | none | none |
| 3-day grace | (the daily expired notice) | **English and Arabic** | none |
| Lockout | none | none (page redirect; message in English) | none |
| Renewal, cancel, admin days, plan assigned | none | thank-you box / toast (English and Arabic) | none |
| Gift | English only | **English and Arabic** | none |

- Page text is translated. **Server messages are English only**: lock reason, plan-too-small errors, cancel errors, and all notification texts.
- "Expiry reminders" off in admin settings also stops the step that marks plans Expired. WhatsApp also needs WhatsApp reminders on.
- The WhatsApp template wording lives in WhatsApp Manager and was **not checked**. A code comment calls it a past-tense "expired" notice, yet it is sent the day **before**. Please read the approved text.
- The WhatsApp button opens `/physio-dashboard/subscription`, where buying may still be locked.

---

## 8. Security

| Question | Answer |
|---|---|
| Change the price? | **No.** The server computes it from the plan; the browser sends only plan and months. |
| Change the duration? | **No.** Only 1 or 12, and only if the plan offers it. |
| Pick a hidden plan? | Inactive, zero-price and trial plans are refused. Any other active plan can be bought; there is no "private plan" idea. |
| See others' payments? | **No.** History and cancel use the signed-in user's own ID. There is no therapist payment-detail page. |
| Fake a Whish success? | **No.** The server asks Whish for the status before activating. The success redirect only shows a message. |
| Reach admin actions? | Gated by admin authorisation checks. |

No security hole found in this flow. The money risks are in sections 5 and 6.

---

## Flow diagram

```
Admin creates therapist
        |
        +--> FREE TRIAL (14d) ----[buying locked; cancel -> 7d]----+
        |                                                          |
        v                                                          |
  PAY (Whish, or free demo)                                        |
        |                                                          |
        v                                                          |
     ACTIVE [buying locked] --cancel--> CANCELLED (7d) [open] --+  |
        |                                                       |  |
   D-7..D-2 daily notice                                        |  |
        |                                                       |  |
   D-1 auto +3 days [STILL LOCKED]                              |  |
        |                                                       |  |
   D+3 "expired" notice [open]                                  |  |
        v                                                       v  v
     GRACE (3d) [open] <----------------------------------------+--+
        |
        v
    LOCKED OUT [open] --buy--> ACTIVE (from today)

Admin, any time: add days / gift (adds on top) or assign plan (restarts from today)
```

---

## Problems by severity

**Critical**
1. No way to renew the same plan on `main`; on React it works only because of a bug. (§3)
2. Buying is locked in the last days, when the therapist is told to renew. (§2.6)
3. Checkout is free if Whish is not fully configured. (§5)
4. Two payments can be taken for one period. (§5)
5. A paid customer can stay without a plan, with no automatic retry and no message. (§5)

**High**

6. Trial users cannot buy without cancelling the trial. (§2.2)
7. Upgrading means cancelling and losing paid days. (§2.11)
8. Buying drops admin-added and gifted days. (§6)
9. Payment result message is missing on React. (§4)
10. Confirm and thank-you boxes say "demo, no card" during real payments. (§2.3)
11. "Expired" notices repeat forever; the first one arrives early and says "contact your administrator". (§2.7)
12. Cancel gives free days near the end. (§5)

**Medium**

13. Admin assignments count as paid revenue. (§2.16)
14. Admin "Assign plan" silently discards remaining days. (§2.16)
15. Notifications and server errors are English only. (§7)
16. Admin therapist page shows no "grace" or "locked out". (§2.8, §2.9)
17. AI add-on cannot be sold or granted. (§2.15)
18. Expiry popup buttons read "Cancel" / "Confirm". (§4)
19. Cancel still works when purchases are switched off, so a therapist can cancel and be unable to buy again.

---

## Improvements worth doing

In this order:
1. A **Renew** button on the banner, and on the current plan card, in every state where buying is open. Fix the current-plan check in the same change (compare a stable value, such as a flag sent by the server).
2. Open buying in the last 7 days and during the trial.
3. Refuse demo checkout in production.
4. A scheduled job that re-checks pending Whish payments, and a message to the therapist when activation fails.
5. Keep one open payment link per therapist; recheck the lock at fulfilment.
6. Fix the Whish return message and the popup button labels.
7. Stop the daily "expired" repeat; reword it to "Renew now".
8. One banner across the panel for expiring, grace and extra days.
9. Arabic notification texts.

---

## Decisions for you

| # | Decision | My recommendation |
|---|---|---|
| 1 | When may a therapist renew? | Any time in the last 7 days, during extra days, grace and trial |
| 2 | Early renewal: keep remaining days? | **Yes**, add the new period to the end date (paid, gifted and admin days alike) |
| 3 | Mid-term upgrade | Allow it, crediting unused days as extra days. Keep downgrade at renewal only |
| 4 | Demo gateway in production | Block it. Without Whish, show "contact us" |
| 5 | Keep both auto extra days and grace (6 days)? | Keep only the 3-day grace after expiry; it is simpler to explain |
| 6 | Cancel behaviour | Stop renewal and **keep access to the paid end date**. Removes both the lost days and the free 7 days |
| 7 | Admin assign plan: restart or add? | Keep restart, but show the days that will be lost and offer to carry them over |
| 8 | 12 months = 360 or 365 days? | 365 |
| 9 | Demo records in revenue | Record admin grants as "manual, no charge" and leave them out of revenue |
| 10 | AI add-on | Hide it until it can be bought |

Decision 6 depends on a fact to check: there is no automatic charging in this code, so "cancel" currently has nothing to stop except access.

---

## Not verified

- Nothing was run or clicked. The button behaviour, the lost Whish message and the popup labels should each get a 2-minute browser check.
- Production settings: whether Whish is enabled there, whether purchases are on, and whether the scheduler and queue run.
- Real Whish behaviour: link expiry, callback retries, refunds (no refund handling was seen).
- The WhatsApp template text and whether Meta has approved it.
- Real data: how many therapists are stuck, double charged or on demo payments today.
- Which branch production runs.
- Another agent was editing booking files during the audit; line numbers in shared files may shift.
