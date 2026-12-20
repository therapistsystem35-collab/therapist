# Flow 8: subscription renewal — Phase 1 map

Checked 16 Dec 2026 against the current working tree at `19e2af57f`. This is a code review only: no tests, browser, database or external payment service were run. The working tree contains extensive unrelated booking changes; none were edited for this phase.

## Current therapist experience

| State | What the page offers today | Server behavior |
|---|---|---|
| Trial | Plan card, Change plan, Manage; no Renew while plan is active | Trial is excluded from the 7-day renewal lock; self-service rejects trial plans. The trial can be cancelled. |
| Active, more than 7 days left | Plan, Change plan, Manage/cancel | Renewal gate blocks purchase and provides the opening date/time. |
| Exactly 7 days or fewer | Dedicated Renew on the plan card and Renew on the current-plan choice; Change plan also opens the catalogue | Gate opens at end date minus 7 days; same-plan renewal extends from the existing end. |
| Grace (up to 3 days after end) | Expired/grace notice and Renew; Manage/cancel only while cancellable | Full panel access until end plus 3 days; renewal adds to the old end. |
| Read only | Expired/read-only notice, Renew, Change plan, Manage as applicable | Server allows safe GETs and an explicit write allowlist; other therapist writes are blocked by middleware. |
| Cancelled, still within paid-through date | Cancelled status and Renew | Renewal is open; same plan renewal is based on the prior end while within the grace boundary. |
| No plan row, admin days only | Admin-granted days notice; no false “No active plan” current-plan card; catalogue/Renew entry | Renewal gate is open; purchase can establish a plan. |
| Checkout | Confirmation summary shows plan, months, amount and calculated end date; then Whish | Server recalculates terms and amount. Whish status reconciliation confirms before fulfillment. |

“Manage” is the account management area and currently contains cancellation when eligible, not renewal. Renewal is a separate action on the plan card and in the plan catalogue. Expiry notices link to Subscription; verify exact button presence across popup/banner variants in Phase 3 browser work.

## Rules against current code

| Decided rule | Status | Current evidence / gap |
|---|---|---|
| Month = 30 days | Done | `app/Domains/Subscriptions/Support/SubscriptionDurationCalculator.php`; plan presenter emits 1/12-month calculated end dates. |
| 3 total grace days, full access | Done | `Support/TherapistSubscriptionGuard.php:16,32-54,78-86`; no extra auto-grace was found in current expiry service. |
| Read only after grace; view/download only, with renewal/subscription/password/language/logout working | Partial | Server guard allowlist at `Support/TherapistSubscriptionGuard.php:99-119`; middleware is the authority. It includes additional read/remember/export paths beyond the requested exceptions. UI uses shared read-only controls, but exhaustive route/UI coverage still needs Phase 3. |
| Renewal opens exactly 7 days before end and stays open through grace/read-only/cancelled/trial | Partial | `Services/SubscriptionRenewalGate.php:22,40-60` uses `subDays(7)` and active paid row. Trial is open; grace/read-only/cancelled are open when no future renewal lock. Server timezone semantics and exact equality boundary need controlled-clock tests. |
| Same plan before end or in grace extends old end; read-only starts today | Partial | `Presenters/TherapistPlanChoicesPresenter.php:34-46` and Whish fulfillment lines 154-158 calculate renewal versus from-now based on plan identity and grace. Directly confirm boundary behavior at end+grace and plan history selection. |
| Different plan starts today and lost days shown first | Partial | Presenter computes different-plan end from now. Confirmation notes in `Subscription.tsx` need browser/content verification, including Arabic. |
| Add days only after Whish confirms, once per payment; no backwards end date absent admin plan change | Partial | `WhishCheckoutService.php:424-439` reconciles success; fulfillment locks intent/profile, deduplicates and writes payment/end date together (`WhishSubscriptionFulfillmentService.php:117-225`). Admin assignment is explicitly checked since checkout creation (`:143-152`). Full race and failure proof remains undone. |
| Admin gifts free, not revenue | Partial | Latest audit/report says admin grants are classified free; current implementation and money report need rerun against final money check. |
| No refund feature | Done by prior owner decision | Existing subscription audit progress records refunds dropped. Do not add refund functionality. |

## Known problems checked by name

| Problem | Phase 1 finding | Evidence |
|---|---|---|
| Add/edit still active in read only, including menu/drag/drop/calendar/autosave | Server write block is centralized and UI has shared read-only affordances, but this review did not enumerate every control. Treat as partial until route and browser sweep. | `TherapistSubscriptionGuard.php:99-119`; current route groups in `routes/api.php`; older `subscription/report.md` appendix is a useful checklist, not current proof. |
| Old payment applies after admin plan change | Current fulfillment rejects intents if an admin assigned a plan after checkout creation. | `WhishSubscriptionFulfillmentService.php:143-152`. Needs regression test/race rerun. |
| Days with no plan show “No active plan” | Current account builder explicitly marks admin-granted days and suppresses fabricated current-plan card. | `TherapistSubscriptionAccountService.php:41-46,59-65`; verify strings/screens in tests/browser. |
| Renewal message/button disagree on opening time | Current gate supplies an opening timestamp; account API sends date/time; UI formats both and disables renew while locked. | `SubscriptionRenewalGate.php:40-78`; `TherapistSubscriptionAccountService.php:57-58`; `Subscription.tsx:147-156,385-390`. |
| Paid link callback lost | Callback reports 200 even if handling throws. Reconciliation exists and scheduled command is recorded in previous audit, but delivery/configuration and max-age handling must be verified; until then this can strand paid value. | `WhishCallbackController.php:19-32`; `WhishCheckoutService.php` reconciliation path; prior `subscription/report.md`. |
| Confirmed payment could not activate | Fulfillment records/rejects failures and notifies an admin task in several paths; there are still business-rule rejection paths (e.g. plan/usage changed) requiring manual recovery. No guarantee of automatic activation/retry is claimed. | `WhishSubscriptionFulfillmentService.php:80-91,143-152,228-239`; prior report identifies rejected activation as a remaining money risk. |
| Paying twice | Intent lock, fulfillment dedupe and second-payment rejection are present; must rerun race tests. | `WhishSubscriptionFulfillmentService.php:117-140`; prior audit progress claims proof but current checkout code changed since that run. |
| Amount/currency not verified | Status success checks mismatch and only marks verified when both fields are returned. If Whish omits either, code proceeds with `amount_verified=false`; this is a material unresolved verification gap. | `WhishCheckoutService.php:424-439`. |

## Backend and UI entry points

- Page/API: `routes/api.php:309-313`; `PhysioSubscriptionController` exposes overview, history, receipt, subscribe and cancel.
- Page: `resources/js/spa/pages/physio/Subscription.tsx:144-156,202-205` shows Renew separately from Change plan; locked renew is disabled. Plan catalogue labels the current plan Renew (`:425-428`).
- Checkout: `Services/TherapistSelfSubscriptionService.php`, `Whish/Services/WhishCheckoutService.php`, `Whish/Services/WhishSubscriptionFulfillmentService.php`.
- Access: `Support/TherapistSubscriptionGuard.php`; auth middleware uses read-only/lockout decisions. Subscription/password and logout remain reachable.
- Whish callback: `app/Http/Controllers/Whish/WhishCallbackController.php`; callback catches exceptions and still responds 200. This is deliberate provider acknowledgement but needs monitoring/reconciliation evidence.

## Therapist write-route coverage

The guard is path-based: safe HTTP methods pass; therapist-panel writes pass only if they match the explicit allowlist in `TherapistSubscriptionGuard.php:103`. The list includes subscription checkout/cancel, password, popup dismissals, patient search, exercise filter/preview, calendar view, UI period preference, export downloads, and logout. Other `api/physio/*` and `physio-dashboard/*` writes are denied by this guard. Existing `docs/najdi/audits/subscription/report.md` has a 135-route appendix, but it predates the current working tree; it is not certified as a complete current route inventory. Rebuild and verify that inventory before Phase 3 PASS.

## Fix order recommendation

1. Close the payment integrity gap: require server-verifiable amount and currency (or a documented provider guarantee), and make paid-but-unapplied intents durable/retriable with an admin action and alert.
2. Re-run and strengthen intent idempotency and admin-assignment race tests; include two simultaneous callbacks and a newer checkout.
3. Verify a single three-day grace on all access and UI paths; no expiry automation may extend the end date for free.
4. Complete the generated route inventory and read-only UI audit, including drag/drop, calendar, menus, autosave, upload and delete.
5. Check every therapist notice variant has a clear Renew path and matches the server opening timestamp; test English/Arabic and exact checkout summary.
6. Run all state/boundary/payment/race/security and money invariants from Phase 3 only after the above fixes.

## Phase 1 disposition

Mapping is complete for the inspected code. This is not a release assessment: no tests or browser runs were performed, and unresolved amount/currency verification plus callback/recovery exposure remain. Do not infer PASS from the previous subscription report; its own remaining-risk section is relevant and current code was checked only at the locations cited above.
