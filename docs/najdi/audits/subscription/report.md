# Subscription flow: final report

13 December 2026. Local only, fake Whish, separate test databases. Nothing committed or pushed.

> **Refunds (owner decision, 13 Dec):** TheraLink has no refund feature. Refunds are sent from the owner's Whish account. After a manual refund **the days stay on the account and the payment still counts as revenue**. Use the "needs refund or manual check" admin tasks to see which payments to return.

## 1. Safe to release

**No.**

1. **Read only is only half built.** The server refuses every write, but the buttons stay enabled (G03, B08). Rule 3 and your release condition need them disabled.
2. **Whish has never been tested for real.** Every payment here went to a fake. The amount check only works if Whish's status answer contains the amount, and its real answer appears not to.
3. **Some scenarios in D, F and G were not run** (D03, D04, D15 in the browser; G05, G06, G08; most of F in the browser).
4. **An old payment can silently replace a plan the admin assigned** (X04).

## 2. Results

124 scenarios in [scenarios.md](scenarios.md): **89 pass, 5 fail, 30 not run, 0 blocked.**

| Failed | What is wrong |
|---|---|
| G03, B08 | Add, edit, delete and upload buttons stay enabled when read only |
| B12 | A therapist with days but no plan record sees "No active plan" and no end date |
| X04 | Payment confirmed after an admin assigned another plan overwrites the admin's plan |
| X36 | On the morning of the 7th day before the end, renewal is refused while the message says it opens that day |

Most "not run" rows have a passing unit test but were not clicked through in the browser.

Automated suites:

| Suite | Result |
|---|---|
| PHP (Browser suite excluded) | 6328 passed, 7 failed, 40 skipped |
| Frontend (Vitest) | 2532 passed, 7 failed, 1 skipped. All 7 are in `AppointmentsPage.test.tsx` (other work in this folder) |
| Type check | 1 error, unused variable in `calendarDefaults.tsx` (other work) |
| Build | Passed |

The 7 PHP failures are architecture guards on calendar styling and one package, none from subscription files.

## 3. The seven money checks

Command: `php artisan theralink:check-subscription-money` (read only, safe on any database). The scenario test files also run it after every case.

On the QA database after all browser and race runs:

| # | Rule | Result |
|---|---|---|
| 1 | No days without a confirmed payment or admin action | Holds |
| 2 | No confirmed payment without days or a refund task | Holds |
| 3 | One reference never adds days twice | Holds |
| 4 | Charged amount equals the server price | Holds |
| 5 | End date never moves backwards | Holds |
| 6 | Every change has a history row | **1 violation, caused by the test** (I edited one end date with SQL for G04; the check caught it) |
| 7 | Revenue equals confirmed payments | Holds |

Rules 1, 5 and 6 only cover changes made after the history table exists. Races E01 to E09 passed 20 of 20 each on the final code. For rules 1 to 9, breaking the rule on purpose made a test fail each time (run before the last fixes).

## 4. What changed

**Rules**
- Read only after grace, enforced on the server, with the banner: `Core/Auth/Middleware/*`, `Support/TherapistSubscriptionGuard.php`, `Core/Spa/SpaShellBuilder.php`, `ReadOnlyBanner.tsx`
- Renewing in grace adds to the old end date: `SubscriptionDurationCalculator.php`
- End date history: `Domains/Subscriptions/History/`, migration `2026_12_13_000004`
- Money check: `SubscriptionMoneyCheck.php`, `CheckSubscriptionMoneyCommand.php`
- Row locks on every writer of the end date; amount check; refund task to admins

**Build items**
- Confirmation in app and by email with PDF receipt: `PaymentReceiptService.php`, `SubscriptionReceiptMail.php` / `.tsx`, `PaymentReceipt.tsx`, `WhishPaymentNotifier.php`
- New end date shown before payment; Renew on the plan page: `Subscription.tsx`
- Admin plan states, counts, filter, history, "keep remaining days": `SubscriptionPlanState.php`, `Therapists.tsx`, `SubscriptionPanel.tsx`
- Admin grants recorded as free; add-on hidden (`config/subscriptions.php`); checkout limited to 10 a minute (`routes/api.php`)
- English and Arabic messages: `lang/*/subscription.php`, `resources/lang-parts/*`

**Bugs found while testing, fixed with a test**
- A failure callback after a successful payment rewrote the paid record.
- Last day of grace said "resubscribe within 0 days".
- The 7-day warning was sent every day to therapist and admin. It is now sent once per end date.

**Things done that you should know about**
- I ran the code formatter over a file list that included other people's uncommitted work: up to 77 PHP files got style-only changes (for example import order). I did not revert them.
- `.env` now has `WHISH_ENABLED=false` (it was true, pointing at the live Whish address).
- The containers were restarted and later recreated during the session (not by me). The app and scheduler now have `WHISH_ENABLED=false`. Before that they held `true` with the live address; the dev database had 0 payment intents, so nothing was sent.
- The dev database now has the new history table; I did not run that migration.
- I ran `npm install` to match the lock file and rebuilt the assets. `package.json` and the lock file are unchanged.
- QA screenshots, receipts and scripts remain in `storage/app/qa-subscription/` (ignored by git). Delete them when you no longer need them.
- Test databases `therapist_testing_subscription*` can be dropped.

## 5. Ways money or days can still be lost or given free

**Money taken, no days (needs a manual refund; admin is told unless stated)**
- A replaced payment link stays payable at Whish. A second payment for the same period is taken and not applied.
- If Whish is unreachable for over an hour, a new link is allowed, so a therapist can pay twice.
- A link never seen as paid is not re-checked after 7 days. If its callback is also lost, **nobody is told**.
- A payment that fails activation on a business rule (plan switched off, limits exceeded) is not retried.
- Refunds and chargebacks are not handled: days stay after Whish returns the money.

**Days lost or changed**
- A payment confirmed after grace starts on the confirmation day.
- Buying a different plan loses the remaining days (shown before confirming).
- An older payment for another plan replaces a plan the admin assigned afterwards (X04).

**Possibly free or wrong**
- If Whish does not return the amount, a short payment is not detected.
- Read only stops the server, so no free use. But AI, reminders and booking depend on the same end date: an admin gift turns them all on.

**Reporting**
- Old "demo" rows no longer count as revenue, so past totals will look lower.
- Admin counts are cached for 60 seconds.
- The current plan card shows the stored price even when the plan was free.

## 6. Before production

**Check**
1. `APP_ENV=production`, `WHISH_ENABLED=true`, `WHISH_CHANNEL`, `WHISH_SECRET`, `WHISH_BASE_URL`, `WHISH_WEBSITE_URL`, and `WHISH_PUBLIC_BASE_URL` if callbacks need a different public address.
2. Back up the database, then run the migration.
3. Rebuild the renderer (new email and PDF templates).
4. Queue worker and scheduler are running (`theralink:reconcile-whish-payments` every 10 minutes).
5. Plan purchases are switched on in admin settings.
6. Run `php artisan theralink:check-subscription-money`.

**One real payment**
1. Create a test therapist whose plan ends in 3 days, on a plan priced at 1.00 USD.
2. Note the end date. Click Renew, check the new date shown, and pay with a real Whish number.
3. Check: end date is exactly 30 days later; one payment row for 1.00; one history row; in-app notice, email and PDF receipt arrived.
4. Open the payment in Admin, Whish Pay. **Look at Whish's raw status answer and see whether it includes the amount and currency.** If not, the amount check is doing nothing.
5. Wait 10 minutes and confirm nothing was added twice.
6. Run the money check again.
7. Refund the 1.00 from Whish, and remember the days will stay.

## Appendix: therapist write routes (G01)

All are refused when read only except those marked "allowed".

135 routes.

```text
POST   api/physio/booking-requests/reject
POST   api/physio/booking-requests/{bookingRequest}/accept
POST   api/physio/booking-requests/{bookingRequest}/reset-strikes
POST   api/physio/booking-requests/{bookingRequest}/told
POST   api/physio/calendar/appointments
DELETE api/physio/calendar/appointments/{appointment}
POST   api/physio/calendar/appointments/{appointment}/move
POST   api/physio/calendar/appointments/{appointment}/status
POST   api/physio/calendar/view   (allowed)
POST   api/physio/daily-briefing
POST   api/physio/exercises
POST   api/physio/exercises/active
POST   api/physio/exercises/active/filter   (allowed)
POST   api/physio/exercises/active/preview   (allowed)
PUT    api/physio/exercises/{exercise}
DELETE api/physio/exercises/{exercise}
POST   api/physio/exercises/{exercise}/active
POST   api/physio/exercises/{exercise}/documents
DELETE api/physio/exercises/{exercise}/documents/{document}
POST   api/physio/exercises/{exercise}/pin
PUT    api/physio/income-statement/currency
POST   api/physio/income-statement/transactions
PUT    api/physio/income-statement/transactions/{transaction}
DELETE api/physio/income-statement/transactions/{transaction}
POST   api/physio/notifications/{notification}/export-download   (allowed)
PUT    api/physio/panel-theme
POST   api/physio/patients
POST   api/physio/patients/link
POST   api/physio/patients/pins
POST   api/physio/patients/search   (allowed)
POST   api/physio/patients/{patient}/activation
POST   api/physio/patients/{patient}/appointments
DELETE api/physio/patients/{patient}/appointments/{appointment}
POST   api/physio/patients/{patient}/booking-strikes/reset
POST   api/physio/patients/{patient}/cases
PUT    api/physio/patients/{patient}/cases/{case}
DELETE api/physio/patients/{patient}/cases/{case}
PUT    api/physio/patients/{patient}/cases/{case}/activities
POST   api/physio/patients/{patient}/cases/{case}/brief
DELETE api/physio/patients/{patient}/cases/{case}/brief/history/{brief}
POST   api/physio/patients/{patient}/cases/{case}/close
PUT    api/physio/patients/{patient}/cases/{case}/discharge
POST   api/physio/patients/{patient}/cases/{case}/documents
DELETE api/physio/patients/{patient}/cases/{case}/documents/{document}
PUT    api/physio/patients/{patient}/cases/{case}/info
PUT    api/physio/patients/{patient}/cases/{case}/notes
PUT    api/physio/patients/{patient}/cases/{case}/pain-map
PUT    api/physio/patients/{patient}/cases/{case}/referral
POST   api/physio/patients/{patient}/cases/{case}/reopen
POST   api/physio/patients/{patient}/cases/{case}/sessions
PUT    api/physio/patients/{patient}/cases/{case}/sessions/{session}
DELETE api/physio/patients/{patient}/cases/{case}/sessions/{session}
POST   api/physio/patients/{patient}/cases/{case}/sessions/{session}/exercises
PUT    api/physio/patients/{patient}/cases/{case}/sessions/{session}/exercises/{exercise}
DELETE api/physio/patients/{patient}/cases/{case}/sessions/{session}/exercises/{exercise}
PUT    api/physio/patients/{patient}/cases/{case}/sessions/{session}/notes
POST   api/physio/patients/{patient}/cases/{case}/sessions/{session}/payment
POST   api/physio/patients/{patient}/cases/{case}/sessions/{session}/templates
PUT    api/physio/patients/{patient}/cases/{case}/sessions/{session}/templates/{entry}
DELETE api/physio/patients/{patient}/cases/{case}/sessions/{session}/templates/{entry}
PUT    api/physio/patients/{patient}/cases/{case}/sessions/{session}/treatment
POST   api/physio/patients/{patient}/cases/{case}/templates
PUT    api/physio/patients/{patient}/cases/{case}/templates/{entry}
DELETE api/physio/patients/{patient}/cases/{case}/templates/{entry}
POST   api/physio/patients/{patient}/documents
DELETE api/physio/patients/{patient}/documents/{kind}/{document}
POST   api/physio/patients/{patient}/guardians
DELETE api/physio/patients/{patient}/guardians/{guardian}
POST   api/physio/patients/{patient}/medical-history/allergy
PUT    api/physio/patients/{patient}/medical-history/allergy/{entry}
DELETE api/physio/patients/{patient}/medical-history/allergy/{entry}
POST   api/physio/patients/{patient}/medical-history/chronic
PUT    api/physio/patients/{patient}/medical-history/chronic/{entry}
DELETE api/physio/patients/{patient}/medical-history/chronic/{entry}
POST   api/physio/patients/{patient}/medical-history/documents
PUT    api/physio/patients/{patient}/medical-history/documents/{document}
DELETE api/physio/patients/{patient}/medical-history/documents/{document}
POST   api/physio/patients/{patient}/medical-history/medications
PUT    api/physio/patients/{patient}/medical-history/medications/{entry}
DELETE api/physio/patients/{patient}/medical-history/medications/{entry}
POST   api/physio/patients/{patient}/medical-history/rehab
PUT    api/physio/patients/{patient}/medical-history/rehab/{entry}
DELETE api/physio/patients/{patient}/medical-history/rehab/{entry}
POST   api/physio/patients/{patient}/medical-history/surgical
PUT    api/physio/patients/{patient}/medical-history/surgical/{entry}
DELETE api/physio/patients/{patient}/medical-history/surgical/{entry}
POST   api/physio/patients/{patient}/pin
PUT    api/physio/patients/{patient}/reminders
POST   api/physio/patients/{patient}/reports-access/resend
PUT    api/physio/patients/{patient}/sleep-pattern
PUT    api/physio/patients/{patient}/subjective/clinical
PUT    api/physio/patients/{patient}/subjective/overview
POST   api/physio/patients/{patient}/unlink
POST   api/physio/popups/expiry-notice/dismiss   (allowed)
POST   api/physio/popups/referral-gift/dismiss   (allowed)
PUT    api/physio/settings/booking
POST   api/physio/settings/booking/blocks
POST   api/physio/settings/booking/blocks/preview
POST   api/physio/settings/booking/blocks/reject-all
DELETE api/physio/settings/booking/blocks/{block}
POST   api/physio/settings/booking/link/reset
POST   api/physio/settings/categories
PUT    api/physio/settings/categories/{category}
DELETE api/physio/settings/categories/{category}
PUT    api/physio/settings/currency
POST   api/physio/settings/devices/{device}/revoke
PUT    api/physio/settings/library
POST   api/physio/settings/locations
POST   api/physio/settings/locations/pin
PUT    api/physio/settings/locations/{location}
DELETE api/physio/settings/locations/{location}
POST   api/physio/settings/locations/{location}/default
PUT    api/physio/settings/password   (allowed)
POST   api/physio/settings/photo
DELETE api/physio/settings/photo
PUT    api/physio/settings/profile
PUT    api/physio/settings/reminders
PUT    api/physio/settings/timezone
POST   api/physio/subscription   (allowed)
POST   api/physio/subscription/cancel   (allowed)
POST   api/physio/templates/editor
POST   api/physio/templates/editor/preview
POST   api/physio/templates/{template}/action
POST   api/physio/ui-prefs/period   (allowed)
POST   physio-dashboard/exports/analytics/pdf   (allowed)
POST   physio-dashboard/exports/analytics/xlsx   (allowed)
POST   physio-dashboard/exports/appointments/day   (allowed)
POST   physio-dashboard/exports/appointments/month   (allowed)
POST   physio-dashboard/exports/appointments/week   (allowed)
POST   physio-dashboard/exports/case-report   (allowed)
POST   physio-dashboard/exports/exercise-program   (allowed)
POST   physio-dashboard/exports/income-statement   (allowed)
POST   physio-dashboard/exports/patient-record   (allowed)
POST   physio-dashboard/exports/unbooked-patients   (allowed)
POST   physio-dashboard/logout   (allowed)
```
