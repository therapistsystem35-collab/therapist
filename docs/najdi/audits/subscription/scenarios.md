# Subscription scenarios

Run 13 Dec 2026, local only, fake Whish. Unit = automated test that asserts the case. Browser = checked in Chromium against a separate QA database.
Result = FAIL if either failed; PASS only if everything that applies was run and passed; otherwise NOT RUN. N/A = no screen to check.

**124 scenarios. Result: 89 pass, 5 fail, 30 not run, 0 blocked.**
Unit: 118 pass, 2 fail, 4 not run, 0 n/a. Browser: 31 pass, 3 fail, 31 not run, 59 n/a.


## A. Dates (unit: end 20 Dec 2026 18:00 unless said; clock 2026-12-13)

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| A01 | Renew 1 month on 13 Dec | 19 Jan 2027 | 2027-01-19 | 1 (browser) | PASS | PASS | PASS | Browser: end 20 Dec 12:00. Window opens to the minute, see X36 |
| A02 | Renew 12 months on 13 Dec | 15 Dec 2027 | 2027-12-15 | none (calculator) | PASS | NOT RUN | NOT RUN |  |
| A03 | Renew on 12 Dec | Not open | unchanged | 0 | PASS | PASS | PASS | Browser: 8 days left, button disabled |
| A04 | Renew on the end date | 19 Jan 2027 | 2027-01-19 | none (calculator) | PASS | NOT RUN | NOT RUN |  |
| A05 | Grace day 1, 2, 3 | Adds to 20 Dec | 2027-01-19 | 1 (browser, day 1) | PASS | NOT RUN | NOT RUN | Browser paid on day 1 only (12 Dec end, new end 11 Jan); days 2 and 3 not paid |
| A06 | First day after grace | Starts that day | 2027-01-23 09:00 | none (calculator) | PASS | NOT RUN | NOT RUN |  |
| A07 | 60 days after expiry | Starts that day | 2027-03-20 | none (calculator) | PASS | NOT RUN | NOT RUN | Browser paid 10 days after expiry, started today; 60 days not run |
| A08 | 1 minute before/after 7-day, end, grace | Exact boundaries, Beirut time | per case | 0 | PASS | N/A | PASS | App timezone is Asia/Beirut |
| A09 | Month end, year end, Feb, leap, DST | 30 days per month | per case | 0 | PASS | N/A | PASS |  |
| A10 | Two renewals in turn | Days add, none lost | 2027-02-18 | 2 | PASS | NOT RUN | NOT RUN |  |
| A11 | Window after renewing | Closed | 2027-01-19 | 1 | PASS | NOT RUN | NOT RUN |  |
| A12 | Started in grace (end 11 Dec), confirmed 15 Dec | Starts on confirmation day, because the account was read only by then | 2027-01-14 | 1 | PASS | N/A | PASS |  |

## B. States

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| B01 | New therapist, 30 days | Full access, renew not open | unchanged | 0 | PASS | PASS | PASS | Seeded equivalent, not created through the admin screen |
| B02 | Trial, first and last day | Full access, may choose a plan | unchanged | 0 | PASS | PASS | PASS | No banner, no popup, Change plan |
| B03 | Buy during trial | Starts today | 2027-01-12 | 1 | PASS | NOT RUN | NOT RUN | Browser showed the lost-days warning only |
| B04 | Active, more than 7 days | Renew locked | unchanged | 0 | PASS | PASS | PASS | Button disabled with opening date |
| B05 | 7 days left | Renew open | unchanged | 0 | PASS | PASS | PASS |  |
| B06 | 1 day left | No automatic days | unchanged | 0 | PASS | PASS | PASS |  |
| B07 | Grace day 1, 2, 3 | Full access, popup, renew | unchanged | 0 | PASS | PASS | PASS | Popup said 'within 0 days' on day 3: fixed, now 'Renew today' |
| B08 | Read only | Banner, writes refused, write buttons disabled | unchanged | 0 | PASS | FAIL | FAIL | Banner and server refusal work; buttons stay enabled (G03) |
| B09 | Cancelled, time left | Works until end date, renew open | unchanged | 0 | PASS | PASS | PASS |  |
| B10 | Cancelled, then grace, then read only | Same as any expiry | unchanged | 0 | PASS | NOT RUN | NOT RUN | Browser checked popup, banner and refused write; buttons not checked (see G03) |
| B11 | Renew after cancel | Adds to paid end date | 2027-03-03 | 1 | PASS | NOT RUN | NOT RUN |  |
| B12 | Never paid, admin days only, no plan record | Plan page shows plan and end date | unchanged | 0 | PASS | FAIL | FAIL | Page says 'No active plan' and shows no end date. Admin-created therapists do have a plan record |
| B13 | Plan switched off | Cannot renew it | unchanged | 0 | PASS | PASS | PASS | No Renew button; the page does not say why |
| B14 | Deactivated therapist | No login, no checkout | unchanged | 0 | PASS | PASS | PASS | 'Your account is suspended' |

## C. Change plan (end 20 Dec 12:00)

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| C01 | Upgrade | Lost days shown, starts today | 2027-01-12 | 1 | PASS | NOT RUN | NOT RUN | Browser showed the warning, did not pay |
| C02 | Downgrade within limits | Starts today | 2027-01-12 | 1 | PASS | NOT RUN | NOT RUN |  |
| C03 | Downgrade below patient count | Refused before payment | unchanged | 0 | PASS | NOT RUN | NOT RUN |  |
| C04 | Downgrade below storage used | Refused before payment | unchanged | 0 | PASS | NOT RUN | NOT RUN |  |
| C05 | Limit exceeded after checkout | Both told, refund task | unchanged | intent=error | PASS | N/A | PASS |  |
| C06 | Price changes after link | Link amount (25) charged | 2027-01-19 | 1 x 25.00 | PASS | N/A | PASS |  |
| C07 | Discount ends after link | Link amount (20) charged | 2027-01-19 | 1 x 20.00 | PASS | N/A | PASS |  |
| C08 | Plan switched off after link | No days, admin task | unchanged | intent not successful | PASS | N/A | PASS |  |
| C09 | Trial, hidden or zero-price plan by hand | Refused | unchanged | 0 | PASS | NOT RUN | NOT RUN |  |

## D. Payment (fake Whish)

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| D01 | Success | Extended once, confirmation | 2027-01-19 | 1 | PASS | PASS | PASS | DB rows checked |
| D02 | Failure | No change, clear message | unchanged | 0 (intent failed) | PASS | PASS | PASS | DB rows checked |
| D03 | Pending, then success | Re-check activates | 2027-01-15 | 1 | PASS | NOT RUN | NOT RUN |  |
| D04 | Pending forever / expired | Nothing granted, new link allowed | unchanged | 0 | PASS | NOT RUN | NOT RUN |  |
| D05 | Tab closed after paying | Re-check activates | 2027-01-15 | 1 | PASS | PASS | PASS | Callback lost in browser, re-check run twice, one payment |
| D06 | Success redirect, no payment | Nothing granted | unchanged | 0 (intent pending) | PASS | PASS | PASS | DB rows checked |
| D07 | Callback before, after, twice, never | Applied once | 2027-01-19 | 1 | PASS | N/A | PASS |  |
| D08 | Unknown or another's reference | Ignored / pays the starter only | per case | 0 or 1 | PASS | N/A | PASS |  |
| D09 | Wrong amount or currency | Not activated, flagged | unchanged | intent=error | PASS | N/A | PASS | Only works if Whish returns the amount, see holes |
| D10 | Whish down, slow, timeout, malformed | Pending, clear message | unchanged | 0 | PASS | N/A | PASS |  |
| D11 | Activation throws | Retried, nothing half saved | extended once | 1 | PASS | N/A | PASS |  |
| D12 | Old link paid after newer | Not applied, both told | 2027-01-15 | 1 | PASS | N/A | PASS |  |
| D13 | Production without Whish | Contact us, nothing granted | unchanged | 0 | PASS | N/A | PASS |  |
| D14 | Demo checkout in production | Refused | unchanged | 0 | PASS | N/A | PASS |  |
| D15 | Purchases off | Renew refused, cancel works, existing link still counts | 2027-01-19 | 1 | PASS | NOT RUN | NOT RUN |  |
| D16 | Re-check twice / after a day stopped | Applied once | 2027-01-19 | 1 | PASS | N/A | PASS |  |

## E. Races (real parallel processes, 20 rounds each; unit column = race harness)

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| E01 | Double click Renew | One link | unchanged | 0 | PASS | PASS | PASS | 6 parallel requests: one link |
| E02 | Two tabs, same plan | One link | unchanged | 0 | PASS | PASS | PASS |  |
| E03 | Two tabs, different plans | One link | unchanged | 0 | PASS | PASS | PASS | 'You have a payment in progress' |
| E04 | Callback + re-check | +30 days once | +30 days | 1 | PASS | N/A | PASS |  |
| E05 | Two callbacks | +30 days once | +30 days | 1 | PASS | N/A | PASS |  |
| E06 | Payment + admin adds 10 days | +40 days | +40 days | 1 | PASS | N/A | PASS |  |
| E07 | Payment + admin assigns plan | One active plan row | 30-63 days out | 1 | PASS | N/A | PASS | Which plan wins depends on order |
| E08 | Payment + cancel | +30 days | +30 days | 1 | PASS | N/A | PASS |  |
| E09 | Payment + expiry job | +30 days, plan active | +30 days | 1 | PASS | N/A | PASS |  |

## F. Admin

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| F01 | Gift 1 and 3 months | Days right, revenue unchanged | 2027-01-19 / 2027-03-20 | 0 paid | PASS | NOT RUN | NOT RUN |  |
| F02 | Add days: active, grace, read only | Full access at once | moved by gift | 0 paid | PASS | NOT RUN | NOT RUN |  |
| F03 | Assign plan with days left | Warning; keep or drop | both | free | PASS | NOT RUN | NOT RUN | Browser saw warning and checkbox, did not submit |
| F04 | Counts and filters per state | Match database | N/A | N/A | PASS | PASS | PASS |  |
| F05 | Revenue before and after gifts | Real payments only | N/A | free rows excluded | PASS | NOT RUN | NOT RUN |  |
| F06 | Refund task | Visible with reference | unchanged | intent=error | PASS | NOT RUN | NOT RUN |  |
| F07 | History | Every change shown | N/A | N/A | PASS | PASS | PASS |  |

## G. Read only

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| G01 | Every therapist write route | Listed from the router | N/A | N/A | PASS | N/A | PASS | List in report.md appendix |
| G02 | Call each directly | 403, nothing changed | unchanged | 0 | PASS | PASS | PASS | Browser: one write, 403 |
| G03 | Every add/edit/delete/upload control | Disabled | N/A | N/A | NOT RUN | FAIL | FAIL | NOT BUILT. 'Add patient', 'Add Appointment', 'New exercise', 'Upload photo', 'Save changes' are enabled |
| G04 | Form opened before read only | Save refused, clear message | unchanged | 0 | PASS | PASS | PASS |  |
| G05 | View, search, print, download | Work | unchanged | N/A | PASS | NOT RUN | NOT RUN | Export request accepted (200) and receipt download checked; exported file and printing not |
| G06 | Public booking and manage link | Booking closed; patients can still cancel on the manage link | unchanged | N/A | NOT RUN | NOT RUN | NOT RUN | Booking closed is covered by the booking suite; manage link only read in code (no lockout check) |
| G07 | Reminders, jobs, AI | Do nothing | unchanged | N/A | PASS | N/A | PASS | AI actions are write routes, refused by G02 |
| G08 | Patient panel and guardians | Stated | unchanged | N/A | NOT RUN | NOT RUN | NOT RUN | Code reading only: patient panel is not gated |
| G09 | Payment or gift | Full access, no new login | from today | 1 | PASS | PASS | PASS |  |

## H. Security

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| H01 | Change price, months, plan, therapist id | Server values used | server | 25.00 | PASS | PASS | PASS |  |
| H02 | Another therapist's receipt | Refused | unchanged | N/A | PASS | PASS | PASS | 404 |
| H03 | Patient or guest | 401 / 403 | unchanged | 0 | PASS | NOT RUN | NOT RUN |  |
| H04 | Forged callback | Nothing granted | unchanged | 0 | PASS | N/A | PASS |  |
| H05 | Secrets or links in logs and errors | None | unchanged | 0 | PASS | N/A | PASS | Callback URLs carry the payment reference; Whish is still asked before any grant |
| H06 | Hammer checkout | 429 | unchanged | 0 | PASS | N/A | PASS | 10 a minute |

## I. Messages and screens

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| I01 | Each message once, right time, EN and AR | Once | N/A | N/A | PASS | NOT RUN | NOT RUN | Email text fixtures are placeholders |
| I02 | No daily repeat | Once per end date | N/A | N/A | PASS | N/A | PASS | 7-day warning repeated daily: fixed |
| I03 | Email or queue failure | Payment kept, retried | extended | 1 | PASS | N/A | PASS |  |
| I04 | Receipt EN and AR | All fields | N/A | 1 | PASS | PASS | PASS | Both PDFs opened and checked |
| I05 | Every state: desktop, phone, RTL, no console errors | Clean | N/A | N/A | NOT RUN | NOT RUN | NOT RUN | Partial: phone for 5 states, Arabic for 1; some states desktop only |
| I06 | Popup and button texts | Say what they do | N/A | N/A | PASS | NOT RUN | NOT RUN | Partial: grace popup, renew and change dialogs read |

## X. Extra scenarios

| ID | Setup | Expected | Actual end date | Payment rows | Unit | Browser | Result | Note |
|---|---|---|---|---|---|---|---|---|
| X01 | Paid on a link replaced by a newer unpaid one | Not lost | extended | 1 | PASS | N/A | PASS |  |
| X02 | Confirmed 8 days later, seen paid before | Activates | extended | 1 | PASS | N/A | PASS |  |
| X03 | Admin gives 10 days while payment open | Both added | 2027-01-25 | 1 | PASS | N/A | PASS |  |
| X04 | Admin assigns another plan, then old payment confirms | Admin's choice not silently replaced | extended | 1 | FAIL | N/A | FAIL | Known hole: the paid plan replaces the admin's |
| X05 | Deactivated after paying | Days still given | 2027-01-15 | 1 | PASS | N/A | PASS |  |
| X06 | Failure callback after success | Paid record untouched | 2027-01-15 | 1 | PASS | N/A | PASS | Was a bug (record rewritten): fixed |
| X07 | Failed payment, then retry | Second works | 2027-01-15 | 1 | PASS | N/A | PASS |  |
| X08 | Cancel twice | No change | unchanged | 0 | PASS | N/A | PASS |  |
| X09 | Same purchase again within the hour | Same link | unchanged | 0 | PASS | PASS | PASS |  |
| X10 | Different purchase while one is open | Refused, link offered | unchanged | 0 | PASS | PASS | PASS |  |
| X11 | Link older than an hour | New link, old marked superseded | unchanged | 0 | PASS | N/A | PASS |  |
| X12 | Open link already paid, buys again | Confirms it, no second link | extended | 1 | PASS | N/A | PASS |  |
| X13 | Second checkout while first is preparing | Refused | unchanged | 0 | PASS | N/A | PASS |  |
| X14 | Second payment for the same period | Not applied, flagged | extended once | 1 | PASS | N/A | PASS |  |
| X15 | New purchase after one fulfilled | Applies | extended | 2 | PASS | N/A | PASS |  |
| X16 | Activation keeps failing | Therapist told once | unchanged | intent kept | PASS | N/A | PASS |  |
| X17 | Scheduled re-check, superseded links | Included | extended | 1 | PASS | N/A | PASS |  |
| X18 | Re-check finds nothing for days | Log does not grow | unchanged | 0 | PASS | N/A | PASS |  |
| X19 | Whish return message, reload | Shown once | unchanged | N/A | PASS | N/A | PASS |  |
| X20 | Re-check schedule | Every 10 min, no overlap | N/A | N/A | PASS | N/A | PASS |  |
| X21 | Admin assigns plan in production without Whish | Still works | moved | free | PASS | N/A | PASS |  |
| X22 | Expired notice, inbox cleared | Not sent again | unchanged | N/A | PASS | N/A | PASS |  |
| X23 | Grace popup after dismiss | Not shown again | unchanged | N/A | PASS | PASS | PASS |  |
| X24 | End date edited outside payment/admin | Money check reports it | edited | N/A | PASS | N/A | PASS |  |
| X25 | End date edited with no history row | Money check reports it | edited | N/A | PASS | PASS | PASS | Seen live after the G04 raw SQL edit |
| X26 | Stale copy processes the same payment | Applied once | extended once | 1 | PASS | N/A | PASS |  |
| X27 | Re-check many times after success | One history row | extended once | 1 | PASS | N/A | PASS |  |
| X28 | Paid money cannot be applied | Every admin gets the task | unchanged | intent=error | PASS | N/A | PASS |  |
| X29 | Temporary activation failure | Retried, nothing half saved | extended once | 1 | PASS | N/A | PASS |  |
| X30 | Any scheduled job | None extends a plan | unchanged | 0 | PASS | N/A | PASS |  |
| X31 | Renewed after an earlier cancel | Shown active in admin | extended | 1 | PASS | N/A | PASS |  |
| X32 | Admin assigns plan on an ended one, keep days | Nothing carried over | from today | free | PASS | N/A | PASS |  |
| X33 | Email cannot be queued | Sent on the next run | extended | 1 | PASS | N/A | PASS |  |
| X34 | Receipt for an unpaid row or guest | Refused | unchanged | N/A | PASS | N/A | PASS |  |
| X35 | Last day of grace popup | Never 'within 0 days' | unchanged | 0 | PASS | PASS | PASS | Was a bug: fixed |
| X36 | Morning of the 7th day before, end later in the day | Message and button agree | unchanged | 0 | FAIL | NOT RUN | FAIL | Refused while the message says 'Renewal opens on <today>'. Boundary is to the minute by design; only the wording is wrong |
