# Online booking flow review (Phase 1, read only)

Branch `booking-appointment`, reviewed 26 October 2026 against `docs/najdi/specs/online-booking-spec.md` v1.6.3. No code was changed. Where code and spec disagree, this report says so and does not pick a side.

## Summary

| Severity | Count |
|---|---|
| Critical | 0 |
| High | 1 |
| Medium | 15 |
| Low | 31 |
| Total | 47 |

The flow is in good shape where it matters most. All 9 settings in Part D changed the public page exactly as expected. The capacity lock is taken in SQL and the slot is checked again under it. Idempotency holds. The booking Pest suite passes 979 of 980 tests.

The one High item is a failing architecture test: an import is missing from the category E allowlist, so CI is red.

The Medium items fall into five groups:

1. The time zone label is hidden on purpose for visitors in Beirut, and the Arabic page shows the zone in English.
2. Several pieces of panel copy say the patient is told something, while spec 5.4.2 and 10.8 say nothing is sent.
3. Three calendar and accept details differ from the spec: the "Online" badge text, the capacity warning when booking is off, and edge 35.
4. Five public page details: Back loses the picked time, horizon days look like closed days, "Next available" uses two formats, button contrast is 4.33:1, and an English landing page downloads a 299 KB Arabic font.
5. One privacy point: the new patient details step tells anyone who types a phone number whether that number already has a waiting request.

### How the review was run

1. **Public pages, live.** Walked on the local site for test therapist 4 (`physio@example.com`, link `9CPN-3T5U`, locations Downtown and Tesy). Playwright ran 12 combinations: EN and AR, at 390, 820 and 1440 px, as a new patient and as a returning patient. Screenshots are in `docs/najdi/audits/booking-flow-review/` (102 files).
2. **Screens after the details step.** Review, done, taken, no match, manage, closed and inactive were rendered from the test database dump (`MobileScreensDumpTest`) and screenshotted the same way. These are in the `dumps/` subfolder.
3. **Two steps were not run live, on purpose.**
    1. Turnstile uses the real site key locally, so the details step cannot be passed headless.
    2. A direct confirm on therapist 4 would arm a real WhatsApp reminder. Reminders are on for that therapist, and Twilio is configured with a live account, while `MESSAGE_CHANNEL` is not `log`.

    Both outcomes are covered by passing tests on the isolated database: `DirectConfirmTest`, `CreateBookingRequestTest`, `BookingRequestsSheetTest` and `AcceptBookingRequestTest`. See Part D.
4. **Part D.** Settings were changed with direct SQL on therapist 4's booking rows only, checked on the public page, and put back after each check. A before and after dump of all 16 rows shows them identical. No patient row was read for content or touched. The walks added about 30 visits to therapist 4's link visit counter for 26 October.
5. **Panel.** Screenshotted with a session minted for therapist 4. Therapist 4 has no pending requests, so the sheet was checked through code and tests.
6. **Code review skill.** The two axes (standards and spec) ran as two parallel reviewers, as the skill prescribes. I confirmed their key claims in the code before using them.
7. **Verification before completion.**
    1. `php artisan test tests/Feature/Domains/Booking` on `therapist_testing_booking`: 979 passed, 2 skipped, 1 failed (X2).
    2. `tests/Unit/Architecture/CrossDomainImportTest.php`: 1 failed (X1).

### Skill notes

1. `shadcn`: not applicable. The project has no `components.json`. These pages are Blade with Tailwind and Filament.
2. `hallmark`: run in audit mode with `sloplint` on the booking CSS and six rendered pages. Result: 29 FAIL, 25 REFLEX, 23 WARN.
    1. 21 of the FAILs are colour literals in the language switcher CSS, which was copied from the public site.
    2. The "no :focus-visible" FAILs on the HTML files are a linter artifact: the CSS is external, and the stylesheet does define focus rings.
    3. Real findings are listed in Part C, tagged `hallmark`.
    4. Structural sameness check: every step after the landing page has the same shape (therapist card, progress, one title, a stack of cards, one primary action). For a stepped app flow that is right. The one problem is that the landing page and the location page use the same whole card choice component, so the two decisions look identical (C7).
3. `web-design-guidelines`: the latest rules were fetched from vercel-labs/web-interface-guidelines. Findings are tagged `wig`.
4. `emil-design-eng`: findings are in Part C, plus a Before/After table in that skill's review format.
5. `docs/[03] Skills/security-audit.md` and `performance-audit.md` are unattended fix-and-commit loops. Only their prompt lists were used as checklists. Nothing was committed.

## Part A: Physio panel, Settings > Booking tab

What works:

1. Every 5.1 setting validates to spec in `UpdateBookingSettingsAction.php:77-95`, with plain messages.
2. A save writes `booking_settings.updated` with the old and new values (line 64).
3. Session lengths offer presets plus a Custom stepper from 15 to 180 in steps of 5.
4. Enabling with no hours is refused. Overlapping hour ranges are refused both in the tab and in the Action.
5. Past blocks are refused.
6. A block over pending requests opens a modal that lists them. A block over appointments only warns.
7. Reset makes the old link dead. Old name based links redirect with a 301.
8. Copy, WhatsApp share and QR are present.
9. Class names carry the `bkset__` prefix, CSS uses raw `@media` and `@container`, and there are no Tailwind responsive utilities.

| # | Severity | Where | What is wrong | Why it matters | Proposed fix | Skill/rule |
|---|---|---|---|---|---|---|
| A1 | Medium | `resources/views/filament/physio/livewire/physio-settings-booking-tab.blade.php:666,676` | The block modal button reads "Reject all with message", and its hint says "The patients are told 'Time no longer available'". | Spec 5.4.2 and 10.8 say nothing is sent to the patient. The therapist is promised a message that never goes out. | Rename the button to "Reject all". Change the hint to say the patients are not messaged and will see the status on their booking link. | code-review (spec), spec 5.4.2 |
| A2 | Medium | `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php:433-461` | "Reject all" saves the block, then rejects the requests in a second Action, with no shared transaction. | If the reject step fails, the block is saved but the requests stay pending, and the success toast still claims a block was added. | Move this into one Action, such as `CreateBlockAndRejectRequestsAction`, inside one transaction. | code-review (standards), theralink.mdc:25 |
| A3 | Low | `public/css/filament/Physio/Pages/booking-settings.css`, `booking-requests.css` | Panel CSS is an external page stylesheet, not scoped `<style>` blocks. | Spec 20.6 asks for scoped `<style>`. `theralink.mdc:116` allows page files. The two sources conflict. | Decide which rule wins and update the other. No code change needed if page files are accepted. | spec 20.6, panel conventions |
| A4 | Low | `booking-settings.css:7-8` | `--bk-primary` falls back to `#1a6b9e`, which is not the brand blue `#2080be`. | If `--physio-primary` is ever missing, the tab drifts off brand. | Fall back to `var(--tl-panel-brand-blue)`, or to `#2080be`. | ui-ux-pro-max, design-system |
| A5 | Low | `booking-settings.css:535-538` | The "Live" status dot pulses forever (2.4 s loop). | It is a decorative loop on a screen the therapist works in. Reduced motion is handled. | Show a still dot. Pulse once after a save at most. | emil-design-eng (frequency), hallmark floor 10 |
| A6 | Low | Booking tab status card (screenshot `panel/desk-settings-booking.png`) | Middle dot joined meta strings: "25 visits · 6 bookings and requests this month" and "PNG · SVG". | Reads as generated. Screen readers announce "dot". | Write a sentence ("25 visits and 6 bookings this month"). Put the two buttons side by side with a gap. | hallmark floor 10 |

## Part B: Physio panel, Appointments and calendar

Confirmed in code and tests:

1. The sheet sorts by slot start and shows time left.
2. Conflicts are computed live with `isSlotAvailable(isRecheck)`, and Accept is disabled on a conflict.
3. Reject reasons are present. "Other" is capped at 200 characters and sanitized.
4. Bulk reject skips rows that were already handled.
5. The "Same time" note, the owner hint wording and the decision 33 privacy rule are in place.
6. WhatsApp and Call links are present, in the request's locale.
7. Placeholders are faded and not editable, with a legend entry ("Booking request waiting").
8. `AppointmentRepository::update()` strips `source`, so the badge survives a reschedule.
9. "Save anyway" covers both manual save paths.

The badge count could not be seen live because therapist 4 has no pending requests. It is covered by `BookingRequestsSheetTest`, which passes.

| # | Severity | Where | What is wrong | Why it matters | Proposed fix | Skill/rule |
|---|---|---|---|---|---|---|
| B1 | Medium | `public/css/filament/Physio/Pages/appointments-fullcalendar.css:724-725` | Week and day events show the badge as "Online". Month view shows only a dot. The modal and legend say "Online booked". | Spec 10.11 and 20.5 ask for an "Online booked" badge on the event. | Use "Online booked" in the badge. If space is tight in narrow columns, keep the full text in the event's accessible name and title. | code-review (spec), spec 10.11 |
| B2 | Medium | `app/Domains/Booking/Services/BookingCapacityProbeService.php:48` | The capacity probe returns nothing while booking is switched off, so the manual modal gives no "Save anyway" warning. | Edge 11 keeps pending requests actionable while booking is off. A manual appointment can then fill their slot without a warning (spec 10.13). `ManualBookingCapacityWarningTest` asserts this silence on purpose. | Probe capacity whatever the switch says, as the accept re-check does. Update the test. | code-review (spec), spec 10.13 |
| B3 | Medium | `app/Domains/Booking/Services/BookingPatientResolver.php:53-72`, `booking-requests-sheet.blade.php:136-143` | When the matched file was soft deleted, "Link to existing" restores that same file. The dialog has no plain "Create new" choice. | Edge 35 says "Accept blocked for that patient id, therapist can reject or create new". Spec 11.1 step 4.2.1 says Link "creates or restores". The spec contradicts itself, and the code follows 11.1. `AcceptBookingRequestTest.php:230-236` asserts the restore. | Decide in the spec first. If edge 35 wins, add "Create new file" and do not restore the deleted file. | code-review (spec), diagnosing-bugs |
| B4 | Low | `app/Domains/Booking/Actions/RejectBookingRequestAction.php:89,106` | The docblock says "The text the patient will be told". The validation message says "Write a short reason for the patient." | The patient never sees the reason (spec 10.8, decision 7), so the therapist is misled. | Change the message to "Write a short reason for your records." | code-review (spec), spec 20 |
| B5 | Low | `RejectBookingRequestAction.php:70` | The audit row stores only `reason: other`, not the sanitized free text. | Spec 10.8 says the reason is kept "for the therapist's records and audit". | Add the sanitized text to the audit payload. It is already capped and cleaned. | code-review (spec), spec 21 |
| B6 | Low | `app/Domains/Booking/Services/BookingRequestSheetService.php:229` | The WhatsApp prefill uses only the first name. | Spec 10.7 says `{name}`. This is a small mismatch that may well be the better choice. | Keep it and update the spec, or use the full name. | code-review (spec) |
| B7 | Low | `app/Filament/Physio/Pages/Appointments.php` (`pendingPlaceholderEvents`) | Placeholders disappear while any status, location or patient filter is on. Clicking a placeholder opens the sheet. | Neither is in spec 10.10. A filtered view can hide the fact that a request waits for that time. | Keep the placeholders under a location filter (match on location). Record both behaviours in the spec. | code-review (spec, scope) |

## Part C: Public booking page (`/book/{slug}`)

Checked at 390, 820 and 1440 px, in EN and AR, on both paths:

1. There is no sideways scroll on any screen, and RTL mirrors correctly, including the back arrow and the calendar.
2. `noindex`, `Referrer-Policy: no-referrer` and `Cache-Control: no-store` are sent on every page.
3. The step count is right on every screen (see item 11 below).

| # | Severity | Where | What is wrong | Why it matters | Proposed fix | Skill/rule |
|---|---|---|---|---|---|---|
| C1 | Medium | `resources/js/booking-public.js:300-312`; `partials/times.blade.php:97`; `partials/summary.blade.php:20` | The zone label ("Times are in Beirut time.", "(Beirut time)") is hidden by script when the visitor's browser is already on Asia/Beirut. It shows only for visitors abroad. | Spec 6.3.2 and 20.4: "Displayed times include the zone label" and "Times always show duration and zone label". Almost every patient is in Beirut, so almost nobody sees it. | Remove `hideLocalZone`, or get a spec change if hiding it is the intended product choice. | code-review (spec), wig (locale) |
| C2 | Medium | `app/Http/Controllers/PublicSite/BookingPublicController.php:1022-1027`; `app/Domains/Booking/Services/AvailabilityService.php:486-491` | The zone label is built in PHP as English ("Beirut time"). On the Arabic page this reads "الأوقات بتوقيت Beirut time." (screenshot `ar-390-new-3-time.png`). | It mixes languages in the line that tells the patient when to arrive. Spec 7.3.1 asks for full Arabic. | Translate the zone name with a `booking.zones.*` key, or use `IntlTimeZone::getDisplayName` in the page locale. | wig (i18n), spec 7.3 |
| C3 | Medium | `partials/times.blade.php:123` | Back from the details step returns to the right day, but no time chip is selected. The session still holds the time (`BookingFlowState::time()`), but the radio is never marked `checked`, so Continue stays hidden. | Spec 7.2: "Back navigation keeps entered data". The patient has to pick the time again. Walk evidence: `checkedChip: null` on every `5-back-to-time` capture. | Add `@checked($slot->startTime === $selectedTime)` and pass the session time to the view. | spec 7.2, diagnosing-bugs |
| C4 | Medium | `partials/calendar.blade.php:77`; `BookingPublicController.php:335-365` | Days past the horizon (26 to 30 November with a 30 day horizon) use the same `tlb-day--off` style as closed weekends. The screen reader says "no times" for both. | A patient cannot tell "closed" from "not open for booking yet", and may think the clinic is closed at the end of the month. | Add a `beyond` state: lighter, a dotted underline, a sr-only "not open for booking yet", and a legend entry. | wig, ui-ux-pro-max |
| C5 | Medium | `views/booking/location.blade.php:32` vs `BookingPublicController.php:1005-1020`; `BookingPublicPageService.php:77` | The landing page says "Next available: tomorrow at 10:30 AM, Downtown". The location cards say "Next available: Tuesday 27 October" with no time. The landing line also always uses the new patient length. | Two formats for one fact. A returning patient may see a time that does not apply to their shorter session. | Use one helper and one format ("Tomorrow, 10:30 AM") on both. Compute the card time for the chosen type. On the landing page, use the shorter of the two lengths or say "from". | ui-ux-pro-max, spec 5.7.4 |
| C6 | Medium | `resources/css/booking-public.css:436,826,859` | White text on `#207FBF` measures 4.33:1. This covers the primary button label (0.95 rem bold, not "large" text), the selected day and the selected time chip. | Below WCAG AA 4.5:1 for normal text. These are the most important labels in the flow. | Use `--tl-blue-dark` as the filled background, or raise the label to 1.2 rem bold. | hallmark gate 40, wig |
| C7 | Low | `booking-public.css:1043-1046` (hover), `688-692` (active); landing `data-chosen` classes | On hover devices the card border turns the same blue as the "chosen" state. After clicking a landing card, the pointer rests on the first location card, so that card looks selected on arrival. The landing and location cards are the same component. | The state is ambiguous (screenshot item 4). It does not happen on touch. | Hover gets a lighter border or tint only. Selected keeps the blue border plus a tick. Give the two steps visibly different card styles. | emil-design-eng, hallmark structural |
| C8 | Low | `partials/calendar.blade.php:86`; `booking-public.css:785-795` | The "Days with free times" legend swatch is a 14 px rounded square with a border, so it looks like an unchecked checkbox. | It reads as a filter control. | Draw a small filled day tile with a number in it, or drop the swatch and say "Blue days have free times". | wig, ui-ux-pro-max |
| C9 | Low | `partials/calendar.blade.php:55-84`; `booking-public.css:824-829` | Calendar rows have no vertical gap: the tiles for 2 and 9 November nearly touch. The selected day draws a white ring plus a navy ring. | It looks cramped, and the double ring reads as an error or focus state. | Use `border-separate` with about 4 px row spacing. Selected becomes a solid fill only. Keep the outer ring for `:focus-visible`. | emil-design-eng, hallmark |
| C10 | Low | `partials/progress.blade.php:148` + `partials/calendar.blade.php:32` | "Pick a day and time" (h1) is followed straight away by "Choose a date" (h2). | The two headings say the same thing. | Drop the "Choose a date" heading and label the calendar section with `aria-label`. | ui-ux-pro-max, hallmark |
| C11 | Low | `views/booking/location.blade.php:16-38` | The card button's accessible name is only the location name. Address and next date are outside the button. Each card has a separate "Get directions" link, so a screen reader hears two identical "Get directions" links. | Keyboard and screen reader users get less than sighted users, and cannot tell the links apart. Tap behaviour is fine (see item 3 below). | Add `aria-describedby` on the button pointing at the address and next date. Give each link `aria-label="Get directions to {name}"`. | wig (a11y) |
| C12 | Low | `views/booking/details.blade.php:12-22` | After a no match, only "Continue as a new patient" is a button. "Try again" is left to the form below. | Spec 7.2 step 4 item 4 and decision 23 name both actions. | Add a "Try again" button that clears and focuses the file number field. | code-review (spec) |
| C13 | Low | Details and review screens (`en-390-returning-4-details.png`, `dumps/en-390-review.png`) | Continue and Send request are disabled until Turnstile and consent pass. | WIG: keep submit enabled until the request starts, then show inline errors. A disabled button gives no reason. | Keep the buttons enabled and show "Please confirm..." next to the field that blocks. | wig (forms) |
| C14 | Low | `partials/times.blade.php:97`; header "Downtown · Change location"; footer `layout.blade.php:105` | Middle dot joined meta strings. | Same as A6. | Use separate lines or plain sentences. | hallmark floor 10 |
| C15 | Low | `partials/summary.blade.php:12` inside `.tlb-card` (40rem and up) | The summary card sits inside the content card on tablet and desktop. | A card inside a card. | From 40rem up, drop the summary's own border and background, or drop the outer card on the review and done screens. | hallmark floor 11 |
| C16 | Low | `booking-public.css:220-232,354` | The language switch label uses uppercase tracked text (0.06em at 12 px), copied from the public site. | It reads as a template label. It also needs fixing on the public site, which shares the code. | Use sentence case, no tracking, and the body face a step smaller, on both sites together. | hallmark floor 9 |
| C17 | Low | `booking-public.css:671,688-692` | `.tlb-choice:active` scales to 0.99, but `transform` is missing from the card's transition, so the press snaps. Buttons ease 180 ms with the weak built-in `ease`. | The press feels abrupt next to the eased colour change. | See the Emil table below. | emil-design-eng |

### Motion and feel (emil-design-eng review format)

| Before | After | Why |
| --- | --- | --- |
| `.tlb-choice { transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease }` with `:active { transform: scale(.99) }` | Add `transform 120ms cubic-bezier(.23,1,.32,1)` to the transition list | The press snaps while the colours ease. The press should be quick and eased. |
| `.tlb-btn { transition: transform .18s ease, ... }`, hover `translateY(-1px)` | `transition: transform 140ms cubic-bezier(.23,1,.32,1), background-color 140ms ease` | The built-in `ease` is weak, and button feedback belongs in 100 to 160 ms. |
| `.tlb-choice:hover { border-color: var(--tl-blue) }` (same as selected) | Hover: `border-color: color-mix(in srgb, var(--tl-blue) 45%, transparent)` | Hover should be more than rest but less than selected (items 4 and C7). |
| `.tlb-day[aria-current='true'] { box-shadow: 0 0 0 2px #fff, 0 0 0 4px navy }` | A solid fill only. Keep rings for `:focus-visible` | A double ring reads as focus, not selection. |
| Progress `<progress>` jumps between steps (full page loads) | Keep as is | A step change happens once per screen and needs no animation. A jump is honest. |
| Times skeleton pulses at 1.2 s, then content swaps in with no transition | Fade the new times in with `opacity` 150 ms ease-out (none under reduced motion) | Stops the jarring swap after the skeleton. |
| Day cells and time chips: colour change only on press | Add `transform: scale(.97)` on `:active` with a 100 ms ease-out | Chips are the main tap target. Press feedback confirms the tap was heard. |
| `.bkset__pagestatus-dot` pulse, infinite | A still dot | It is a loop on a screen used every day. |

## Part D: Settings must match what the public page shows

Every check is on therapist 4, Downtown unless stated otherwise, read from the phone width page. Each value was put back after its check. Screenshots are named `partD-*.png`.

| # | Setting change | Expected | Public page showed | Result |
|---|---|---|---|---|
| 1 | Tuesday hours 09:00 to 17:00 changed to 13:00 to 15:00 | Tuesday 27 Oct offers 13:00, 13:30, 14:00 only | 13:00, 13:30, 14:00. The landing line moved to "tomorrow at 10:30 AM, Tesy" | Pass |
| 2 | Partial block 28 Oct, 10:00 to 12:00 | Nothing overlapping 10:00 to 12:00 | 09:00, then 12:00 onward. 09:30 was also removed, correctly, because it would run into 10:00 | Pass |
| 3 | Capacity 1 changed to 2 (an online appointment runs 09:30 to 10:15 on 27 Oct) | 09:00, 09:30 and 10:00 appear | They appeared, and the landing line moved to 9:00 AM | Pass |
| 4 | New 45 changed to 60, returning 45 changed to 30 | New: 60 min, last start 16:00. Returning: 30 min, last start 16:30. Step 30 for both | Exactly that | Pass |
| 5 | Slot step unset changed to 15 | Starts every 15 minutes | 09:00, 09:15 and so on to 16:15 | Pass |
| 6 | Minimum notice 1 h changed to 24 h (checked at 19:25 on 26 Oct) | 27 Oct closed | 27 Oct greyed. Landing and cards say Wednesday 28 October | Pass |
| 7 | Horizon 30 changed to 7 | Last open day 2 Nov | 2 Nov was the last open day | Pass (see D1) |
| 8 | Daily cap none changed to 1 (online appointments on 27 and 30 Oct) | 27 and 30 Oct closed at both locations | Only 28 and 29 Oct open, at Tesy too | Pass |
| 9 | Tesy set to not offered | Location step skipped, "Step 1 of 3", landing line without a location name | Exactly that | Pass |

End to end submits:

1. **Direct confirmed returning booking appearing on the calendar with the badge:** not run on the dev database, because it would schedule a real WhatsApp reminder (see "How the review was run"). It is covered by `DirectConfirmTest` and by the placeholder, badge and reschedule tests in `BookingRequestsSheetTest`, which all pass.
2. **New patient request appearing in the pending sheet:** blocked live by the real Turnstile key. It is covered by `CreateBookingRequestTest` and `BookingRequestsSheetTest`, which pass.
3. To run both by hand: set `MESSAGE_CHANNEL=log`, `MAIL_MAILER=log` and the Turnstile test keys in `.env`, as `online-booking-local-qa.md` section 2 says.

| # | Severity | Where | What is wrong | Why it matters | Proposed fix | Skill/rule |
|---|---|---|---|---|---|---|
| D1 | Low | `app/Domains/Booking/Services/AvailabilityService.php:178` | The horizon is counted from today inclusive. A 30 day horizon offers today plus 30 more days (31 dates). | The spec says "30 days" without saying whether today counts, so the therapist may expect 25 November to be the last day, not 25 November plus today. | State in spec 5.1 whether today counts. If not, change to `addDays(horizon_days - 1)`. | spec 5.1 |

## Security

Checked and passing:

1. Order on the details step and on submit: honeypot first, then Turnstile, then libphonenumber, before any lookup.
2. The file match lock is checked before matching. Only failures count toward it.
3. The no match answer is identical for every reason.
4. Rate limiters exist for slots, submit (created and attempts) and the route.
5. `noindex` and `no-referrer` are set on every booking page, including manage. The manage page has no third party scripts.
6. Every public step resolves the location through `findOwnedLocation` plus `offered`. A tampered id gets the same answer as a missing one.
7. The advisory lock is `pg_advisory_xact_lock(hashtext('booking_therapist:' || id))`, built in SQL. Submit takes it first, then re-checks under it.
8. The idempotency key is hashed with therapist and phone, looked up under the lock and stored as a unique column (`CreateBookingRequestAction.php:268-269,449`).
9. No raw update touches encrypted columns.

| # | Severity | Where | What is wrong | Why it matters | Proposed fix | Skill/rule |
|---|---|---|---|---|---|---|
| S1 | Medium | `app/Domains/Booking/Actions/SubmitBookingDetailsAction.php:98-100`; `BookingPublicController.php:513-515` | On the new patient path with OTP off (the default), the details step answers "You already have a request waiting" or "Booking limit reached" for any typed phone, before anything proves the visitor owns that phone. | Anyone can learn whether a given number has a pending request or upcoming online appointments with this therapist. Spec 15.4.1 says no phone enumeration. Edge 55 asks for that message, so the spec contradicts itself. | Move both answers to after submit, and show the normal "Request sent" screen for a duplicate (the therapist already has one request from that phone). Or decide in the spec that this disclosure is accepted. | security-audit 5, spec 15.4.1 |
| S2 | Low | `config/booking.php` (`allowed_country_codes`, default `'*'`) | Every country is allowed by default. | Spec 7.2 step 4 says the default is "LB plus a configurable list". With OTP off the risk is spam, not cost. | Set `BOOKING_ALLOWED_COUNTRIES=LB,...` in production, or change the spec. | spec 7.2.4.2 |
| S3 | Low | Details page (country select flags from `flagcdn.com`) | Each visit to the details step requests a third party image, which shares the visitor's IP with flagcdn. | It is a small privacy leak on a health booking page. `no-referrer` stops URL leakage. | Self host the flag sprites, or use emoji flags in the native select. | security-audit 33, performance-audit 33 |

## Performance

There is no per slot N+1: the engine loads a date range in a fixed set of queries and decides each slot in memory. The cost comes from repeating that load per location and per call.

| # | Severity | Where | What is wrong | Why it matters | Proposed fix | Skill/rule |
|---|---|---|---|---|---|---|
| P1 | Medium | `resources/css/booking-public.css:32-39` (Plex Arabic `@font-face`), language switcher option "العربية" | The English landing page downloads the 299 KB Arabic variable font, because the switcher contains Arabic text. Cold load is 413 KB, and the font is 73% of it. | Most visits come from in-app browsers on phones. This is the single biggest cost of the first screen. | Subset the Arabic font, or render the "العربية" label in the system font with a font-family override on that one span. | performance-audit 30, 97 |
| P2 | Medium | `app/Domains/Booking/Services/BookingPublicPageService.php:42-97`; `AvailabilityService.php:140-273` | The landing page runs 61 queries with 2 locations, and about 20 more per extra location. Location runs 39, the time page 43. The same lookups repeat: `users` 7 times, `therapist_profiles` 6 times, `booking_location_settings` 6 times. | The number grows with locations. It is 217 ms locally. | Memoize the settings, the owned locations, the location settings and the practice zone per request. Compute `nextDate` and its first slot in one load per location. | performance-audit 70, 75 |
| P3 | Low | `BookingPublicController.php:216-230,266` | The `/times` fragment rebuilds the whole horizon (42 queries) to return one day. | It is the call made on every day tap. | Give the fragment a path that checks one day and loads one day. | performance-audit 48, 62 |
| P4 | Low | `BookingPublicPageService.php:159-201` | The details page HTML is 61 KB because the country select lists every country (allowed is `'*'`). | It is a heavy document on 3G. | It shrinks by itself once S2 is set. Otherwise put the common countries first and lazy load the rest. | performance-audit 48 |
| P5 | Low | Local nginx | HTML and CSS are served without gzip or brotli locally. | Check production. If production is the same, every page is 3 to 4 times larger on the wire. | Confirm `gzip on` or brotli in the production nginx config. | performance-audit 47 |
| P6 | Low | `app/Domains/Booking/Services/ReturningPatientMatcher.php:31` | `upper(file_no) in (...)` cannot use an index on `file_no`. | It is bounded by `therapist_id`, so it is cheap today. | Optional: a functional index on `upper(file_no)` later. | performance-audit 69 |

## Cross cutting code findings (code-review, standards axis)

| # | Severity | Where | What is wrong | Why it matters | Proposed fix | Skill/rule |
|---|---|---|---|---|---|---|
| X1 | High | `app/Domains/Booking/Services/BookingPhoneLimits.php:7`; `tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php` | `IAppointmentClock` is imported from Appointments but is not on the category E allowlist. `CrossDomainImportTest` fails (verified). | CI is red. Spec 2 rule 8 requires every cross domain import on the list in the same diff. | Add the line to the allowlist. | code-review, spec 2.8, theralink.mdc:49 |
| X2 | Medium | `tests/Feature/Domains/Booking/BookingSettingsTabTest.php:302` | The test expects no "Discard" text on a clean form. The page now renders "Discard" (from the recent unsaved changes commits). | The booking suite is red (1 of 980). | Decide whether the hidden Discard text is right, then update the test or the view. | verification-before-completion |
| X3 | Low | `app/Domains/Booking/Support/ResolvesBookingTherapist.php:19` (used by 9 Actions) | Actions read `Auth::user()` themselves. | `theralink.mdc:45,51` says no Auth in Actions, and authorize before the call. | Pass the therapist id in the DTO and authorize in the Livewire component or a policy. | code-review (standards) |
| X4 | Low | `app/Domains/Booking/Actions/CreateBookingRequestAction.php:88,122` (564 lines) | Two entry points, `execute` and `executeForPortal`. | `theralink.mdc:44-45`: one `execute` per Action. It is hard to review. | Split out a portal Action that shares a service. | code-review (standards) |
| X5 | Low | `BookingPublicController.php:951-992,1097-1115` | The flow state machine (`resumeStep`, `needsCode`) and phone parsing live in the controller. | It breaks thin controllers, and spec rule 9 wants one phone form inside the domain. | Move them to a `BookingFlowNavigator` service and to `BookingPhoneService`. | code-review (standards) |
| X6 | Low | `app/Filament/Physio/Livewire/BookingRequestsSheet.php:253,289`; `PatientBookingStrikes.php:66` | Eloquent queries run inside Livewire components. | `theralink.mdc:57,59`. | Route them through the repository or service. | code-review (standards) |
| X7 | Low | `PhysioSettingsBookingTab.php:723-760,839-856` vs `SaveWorkingHoursAction.php:102-157` | The hour range rules are written twice. | The two copies can drift, and the tab could then accept what the Action refuses. | One shared `WorkingHoursRules` class used by both. | code-review (smell: duplicated code) |

## The 12 screenshot items

1. **Same address on both locations: Not an issue in code.** The view prints each location's own `address` (`location.blade.php:27-29`). The database holds "123 Hamra Street, Beirut" on both rows (`therapist_locations` 1 and 18). The directions links differ: Tesy has its own `maps_url`. This is a data issue. Fix the address of "Tesy" in Practice settings.
2. **"Next available" not consistent: Confirmed.** The landing page says "tomorrow at 10:30 AM, Downtown" and the cards say "Tuesday 27 October", in two code paths with two formats. See C5.
3. **Link inside a clickable card: Confirmed for screen readers only.**
    1. In the DOM the link is not nested. The button covers the card through a stretched `::after`, and the link sits above it (`z-10`).
    2. A tap on "Get directions" at 390 px opened Google Maps in a new tab and did not submit the form (checked with Playwright).
    3. Keyboard order is the location button, then its link, per card.
    4. The problem: the button's name is only "Downtown", and both links are named "Get directions". See C11.
4. **Blue border on the first card: Confirmed. It is hover.** It appears only on hover devices (1440 px), because the pointer rests where the landing click happened. Its computed border stayed `rgb(32,127,191)` while the second card stayed grey. At 390 and 820 px with touch, no card is blue. Hover uses the same blue as the chosen state, so it reads as selected. See C7.
5. **Legend swatch looks like a checkbox: Confirmed.** It is a 14 px bordered rounded square. See C8.
6. **Horizon days look like closed days: Confirmed.** 26 to 30 November share `tlb-day--off` with weekends, and the screen reader says "no times" for both. See C4.
7. **No time zone label: Confirmed, for a different reason than it looks.** The label is in the markup but is hidden by script for visitors already on Beirut time (headless Chromium here runs on Asia/Beirut). In Arabic the label says "Beirut time" in English. Review and done hide it the same way. See C1 and C2.
8. **45 min with 30 min steps: Not an issue in code. It is a spec conflict.**
    1. Therapist 4's new patient length is itself 45 (both lengths are 45). With new set to 60, the new path showed 60 min and the returning path 30 min (Part D check 4).
    2. The step follows the setting (check 5).
    3. With the step unset, the code uses "Automatic": every 30 minutes, every 15 under 30 minute sessions. That matches spec 5.1 and 6.2 (v1.5).
    4. "Default equals the session length" comes from spec 16.1 (`slot_step_min` "nullable means equal to session length"), which is stale.
9. **Calendar rows touch, double ring: Confirmed.** See C9.
10. **"Pick a day and time" then "Choose a date": Confirmed.** See C10.
11. **"Step 1 of 4" count: Not an issue.**
    1. With two locations: Location 1 of 4, Date and time 2 of 4, Details 3 of 4, Review 4 of 4.
    2. With one location the location step is skipped: Date and time 1 of 3 (check 9).
    3. OTP is off, so there is no code step.
    4. There is no separate identity or intake step since v1.6.1. "Your details" or "Find your file" is the identity step, and intake was removed.
    5. The done screen has no counter, by design.
12. **Back keeps data, location change clears date and time: Partly confirmed.**
    1. A location change clears the date and time (`BookingFlowState.php:287-294`).
    2. Back from details keeps the type, location, day, phone and name.
    3. Back does not show the picked time as selected, so the patient must tap it again. See C3.

## Spec versus code mismatches

1. **Zone label.** Spec 6.3.2 and 20.4 say it always shows. Code hides it for visitors in the practice zone (C1).
2. **Slot step default.** Spec 16.1 says "null means equal to session length". Spec 5.1 and 6.2 say "Automatic, 30 or 15". The code follows 5.1. The spec contradicts itself (item 8).
3. **Allowed countries.** Spec 7.2 says the default is LB plus a list. The code default is every country (S2).
4. **Panel CSS.** Spec 20.6 says scoped `<style>` blocks. The code uses page stylesheets, which `theralink.mdc:116` allows (A3).
5. **Block modal.** Spec 5.4.2 says "Reject all", nothing sent. The code says "Reject all with message" and that patients are told (A1).
6. **Reject reason.** Spec 10.8 says it is for records and audit and not sent. The code copy says "for the patient", and the audit row lacks the free text (B4, B5).
7. **Badge text.** Spec 10.11 and 20.5 say "Online booked". Week and day events show "Online" (B1).
8. **Capacity warning.** Spec 10.13 says the confirm step appears whenever capacity would be exceeded. The code skips it while booking is switched off (B2).
9. **Edge 35 vs 11.1 step 4.2.1.** "Reject or create new" against "Link creates or restores". The code restores (B3).
10. **Manage link lifetime.** Spec 13.3 says it is valid until the appointment end. Edge 24 wants a "has passed" page. The code shows that page with no end date, so the spec is ambiguous.
11. **No match actions.** Spec 7.2 and decision 23 say "Try again" and "Continue as a new patient". The code has only the second as a button (C12).
12. **Enumeration.** Spec 15.4.1 (no enumeration) conflicts with edge 55 and 15.3 (pending and upcoming messages on an unproven phone) (S1).
13. **Enabling check.** Spec 5.4.1 says "no working hours on any offered location". The code requires hours on every offered location, which matches 5.1 ("Each offered location needs its own working hours").
14. **WhatsApp prefill.** Spec 10.7 says `{name}`. The code uses the first name (B6).
15. **Stale spec text.** Edge 33 and decision 29 still say "3 submits per IP per day". Section 15.2 and the config say 10 created per IP per day, plus 30 attempts per hour.
16. **Interfaces.** Spec 2 rule 8 asks for interfaces on every service. `theralink.mdc:47` allows `I*` interfaces only for polymorphic drivers. The two standards conflict.
17. **Not in the spec.** Placeholders hidden under filters, a placeholder click opening the sheet, and a manage page state for a therapist cancelled appointment (B7, spec reviewer).
18. **Brief vs spec.** The brief says "slug change gives a 301". Since v1.4 there is no Change link: only old name based links get a 301 to the code, and Reset gives a dead link. Both behave to spec.

## Proposed Phase 2 scope (small commits)

Each commit is small enough to review alone. Tests are run once at the end, scoped to the booking folder.

1. **Unblock CI.**
    1. Add `IAppointmentClock` for `BookingPhoneLimits` to the category E allowlist (X1).
    2. Settle the "Discard" text, and fix the view or `BookingSettingsTabTest:302` (X2).
2. **Spec decisions first.** One docs commit settling the conflicts:
    1. Zone label always shown or not.
    2. The 16.1 slot step text.
    3. Edge 35 against 11.1.
    4. Enumeration against edge 55.
    5. Horizon counting.
    6. Manage link lifetime.
    7. CSS rule source.
    8. The interfaces rule.
    9. The stale "3 per day" text.
3. **Copy says what really happens.** "Reject all", "nothing is sent", "a short reason for your records", and the free text added to the audit row (A1, B4, B5).
4. **Time zone label.** Always visible per decision 2, translated zone name in Arabic, also on review and done (C1, C2).
5. **Back keeps the time.** Mark the stored time checked when the times list renders (C3).
6. **Calendar clarity.**
    1. A "not open yet" state for days past the horizon, with an sr-only text and a legend entry (C4).
    2. A legend swatch drawn as a day tile (C8).
    3. Row spacing and a single fill for the selected day (C9).
    4. Drop the duplicate "Choose a date" heading (C10).
7. **One "Next available" format.** A shared helper for the landing page and the cards, computed for the chosen type (C5).
8. **Contrast and states.**
    1. Filled blue becomes `--tl-blue-dark` for button labels, the selected day and the selected chip (C6).
    2. Hover gets lighter than selected (C7).
    3. The press transitions from the Emil table (C17).
9. **Location card accessibility.** `aria-describedby` for the address and date, and a "Get directions to {name}" label (C11). Add the "Try again" button (C12).
10. **Forms.** Keep Continue and Send request enabled and show inline reasons (C13).
11. **Hallmark polish.** Remove middle dot meta strings (A6, C14), the nested summary card (C15), and the static status dot (A5). Fix the language switcher case together with the public site (C16).
12. **Calendar badge.** "Online booked" on week and day events (B1).
13. **Capacity warning while booking is off.** Probe regardless of the switch and update `ManualBookingCapacityWarningTest` (B2).
14. **Edge 35 behaviour,** per decision 2 (B3).
15. **Atomic block and reject.** One Action, one transaction (A2).
16. **Enumeration fix,** per decision 2 (S1).
17. **Font weight.** Subset Plex Arabic, or a system font for the switcher label (P1).
18. **Fewer queries.** Per request memoization in `BookingPublicPageService` and the engine's loader, and a one day path for `/times` (P2, P3).
19. **Production config check.** `BOOKING_ALLOWED_COUNTRIES` and nginx compression (S2, P4, P5). Self hosted flags (S3).
20. **Optional refactors, later.** Auth out of Actions (X3), split `CreateBookingRequestAction` (X4), a flow navigator service (X5), repositories for the Livewire queries (X6), shared working hour rules (X7), the brand fallback colour (A4), the horizon off by one if decided (D1), and the functional index (P6).
