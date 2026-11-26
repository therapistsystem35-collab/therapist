# Online booking: design recon (public phone flow and Physio Booking settings)

Branch `work/from-play`, commit `be0549c9a` (plus uncommitted work already in the tree). Recon date 2026-11-26.
Phase 1 only. Nothing in this file is built yet, except the Closed hours bug fix in section 1.

Screenshots: `docs/najdi/audits/booking-design/` (gitignored, 304 files). Names are `{lang}-{width}-{page}.png` (full page) and `...-fold.png` (first screen). Settings shots are `settings-{lang}-{width}-{state}.png`. Probe data is in `probes.json` and `logo-probe.json`.

How the shots were made: every public page is an HTML dump from the Pest test database (`MobileScreensDumpTest`, `PEST_DB_DATABASE=therapist_testing_booking`), served at its real path by Playwright with all writes blocked. The Settings tab runs on API fixtures dumped from the same test database. The dev database was only read with `SELECT`. A logged in visit would write `users.last_seen`, and a visit to the public page would write `booking_link_visits`, so neither was used.

Scripts are in `/home/user/playwright-verify/`: `booking-design-shots.mjs`, `booking-logo-probe.mjs` and `booking-settings-shots.mjs`.

---

## 1. Bug: working hours show as Closed (fixed)

### Root cause

Two bugs, both in `app/Http/Resources/Physio/Settings/BookingSettingsResource.php`. Both were already committed; this session's uncommitted diff did not cause them.

1. **Ids never matched.** `EncryptedId::encode()` is `Crypt::encryptString` (`app/Core/Support/EncryptedId.php:12-15`), and every call uses a fresh random IV. The resource encoded each location id twice: once for the `hours` keys (line 39) and once for `locations[].id` (line 56). So `draft.hours[location.id]` in `resources/js/spa/pages/physio/settings/booking/WhereWhenCard.tsx:105` never found anything, and every day rendered Closed. The same bug was in `BookingBlocksResource.php:51`: `blocks[].location_id` never matched a location, so `TimeOffCard.tsx:103` showed "a location" instead of the name.
2. **Weekdays shifted by one.** `JsonResource` runs `removeMissingValues`, which calls `array_values` on any array with numeric keys. A Monday to Friday week (keys 1 to 5) left the API as a list keyed 0 to 4, so Monday read as Sunday. Locations whose week started on Sunday (key 0) looked right, which hid the problem.

The DB was correct all along. Therapist 4 has Downtown on weekdays 1 to 5 and Tesy on 0 to 4, all 09:00 to 17:00. The public slot code (`AvailabilityService.php:348`) reads the same rows directly, which is why the public page offered slots.

**What Save could do before the fix.** Opening a day created a second key for the same location. The controller then applied both keys in turn (`replaceForLocation`), and the second wiped the other days. With bug 2, a straight round trip saved every day shifted by one.

### Fix

- **One encoding per location.** `BookingSettingsResource` encodes each location id once per response through a memo closure. The same string is used for `locations[].id`, the `hours` keys and `blocks[].location_id`. `BookingBlocksResource::rows()` takes an optional location encoder.
- **Weeks stay keyed by weekday.** Each week is cast to an object, so `{"1": [...]}` keeps its weekday keys.
- **Saving is atomic.** `PhysioBookingSettingsController::update` writes locations, hours and settings inside one `DB::transaction`. Before, a 422 from `UpdateBookingSettingsAction` (booking on, no hours) came after the hours were already wiped. That left the link on with no hours. The only side effects inside the block are audit rows, and they roll back too.
- **Guard.** If booking is on and every offered location has every day closed, Save opens a confirm dialog:
  - en: "Every day is closed" / "This turns off online booking at all locations. Continue?" / "Turn off and save"
  - ar: "كل الأيام مغلقة" / "هذا يوقف الحجز عبر الإنترنت في كل المواقع. هل تريد المتابعة؟" / "أوقف الحجز واحفظ"

  Confirming saves with `enabled: false`, so the copy is true and the backend does not answer 422. The check is `allOfferedClosed(draft)` in `booking/logic.ts`.

### Tests

| Where | Test | Result |
|---|---|---|
| `tests/Feature/Domains/Booking/BookingSettingsEndpointTest.php` | hours come back keyed by the listed location id, per weekday, with a decode check | pass |
| same | a time off block's `location_id` equals its location's id | pass |
| same | GET then PUT unchanged leaves `booking_working_hours` identical | pass |
| same | PUT with booking on and every day closed answers 422 on `enabled` and changes no rows | pass |
| `resources/js/spa/pages/physio/settings/BookingTab.test.tsx` | Monday with hours renders open with its times, Tuesday renders Closed | pass |
| same | the all-closed confirm blocks the PUT; Turn off and save sends `enabled: false` | pass |

Runs: `BookingSettingsEndpointTest` plus `BookingSettingsActionsTest` gave 40 passed (131 assertions). `BookingTab.test.tsx` gave 27 passed. The Settings shot `settings-en-1280-default.png` (fixtures) shows Downtown open Monday to Friday and Tesy open Sunday to Thursday.

### Open point on data

Tesy's ten rows were all written at the same moment (2026-11-20 22:03) as Sunday to Thursday. That is what a Monday to Friday week looks like after bug 2. It may also be the intended schedule. I did not change any data.

### Other resources

Checked `app/Http/Resources` for other numeric-keyed maps. Nothing else is clearly affected. One possible risk: `Admin/Analytics/AnalyticsSectionResource.php:40-48` passes analytics arrays through unchanged, and any hour or weekday bucket keyed by number would be renumbered. Not checked further.

---

## 2. Public flow findings

Steps for a new patient: start, location (only with 2+ places), day and time, details, review. OTP adds a code step. The progress text is "Step N of 4", not 5.

| # | Screen | Finding | Evidence |
|---|---|---|---|
| P1 | All | **Logos.** The page is an empty `#root` until a 930 KB main bundle runs, so both logos only start loading at first paint (about 3.0 s on throttled 4G with 4x CPU). They land 300 to 450 ms later. The header logo is `/Images/white-logo-dashbaord.png`, 3034 px wide, 57 KB, shown at 107x28. The booking document has no preload for it (the physio document has one). The footer logo is `loading="lazy"` with no width or height (`BookingLayout.tsx:31`), and it still carries `transform: scale(2.1)` from `.tl-nav__logo-img`. On the next step both come from the HTTP cache (`max-age=604800`), which is why they show there. | `logo-probe.json`, `BookingLayout.tsx:26-38`, `SpaController.php:204-225` |
| P2 | Start | **Header.** The gradient band holds only the logo and the EN/AR switch, and the therapist card sits under it in `<main>`. A CSS comment says the card "straddles the band" (`booking-public.css:347`), but it does not. | `en-375-landing-fold.png` |
| P3 | All steps | **Progress.** Back and the step text already meet 44 px (`.tlb-tap`). The bar is 4 px high, and the step text does not say which step it is. | `BookingHeading.tsx:10-33` |
| P4 | Details, code | **Summary.** Day, time and length are not shown after the time step. Review has the full `SummaryList`. The details and code payloads do not carry the chosen slot. | `en-375-details-new-fold.png`, `ReviewScreen.php:46-58` |
| P5 | Time | **Continue.** The bar is already sticky on phones with the safe area inset (`booking-public.css:454-463`), but CSS hides it until a slot is checked (`:has(...)`, 1146-1160). Before a pick, nothing tells the patient what to do. | `en-375-time-fold.png` vs `en-375-time-selected-fold.png` |
| P6 | Time | **Calendar.** Open days, closed days and days past the horizon all show a plain dark number. Only today (ring) and the selected day (filled) stand out. The legend's black dot matches nothing in the grid. On a phone the calendar fills the first screen and the times start below it. The lone "30" on the last row is fine. Past the horizon, the next arrow is a disabled span with no reason given. | `en-375-time-selected-fold.png`, `BookingCalendar.tsx:81-182` |
| P7 | Time | **Slots.** Morning (before 12:00), afternoon (before 17:00) and evening grouping is done server side (`SlotData.php:31-32`), with 3 columns at 375 and 48 px chips. The selected chip is solid primary. This works. | `en-375-time-selected.png` |
| P8 | Details | **Country picker.** The booking flow uses its own native `<select>` with 242 countries and Lebanon pinned first. It does not use `PhoneCountryInput`. The allowlist exists (`config/booking.php:71-77`, `BOOKING_ALLOWED_COUNTRIES`) and is `*` by design while OTP is off (spec 7.2 step 4), so this is not a spec gap. There is no search beyond the native select's type-ahead. The select shows an empty gap before "+961". | `en-375-details-new-fold.png`, `BookingPublicPageService.php:192-243` |
| P9 | Details, code | **Inputs.** Phone is `type=tel`, `inputmode=numeric`, `autocomplete=tel-national`, 16 px. The brief asks for `inputmode="tel"`. The OTP is one field with `inputmode=numeric`, `autocomplete=one-time-code` and `maxlength=6`. It strips non-digits, so pasting the whole code works. Digits are 22 px, and it does not submit when the sixth digit is typed. `.tlb-otp__box` CSS is unused. | `probes.json` |
| P10 | All, ar | **Numerals.** They are mixed. Translated placeholders use Arabic-Indic digits ("الخطوة ٢ من ٤", "متوفر في ٢ مواقع", "© ٢٠٢٦", "مدة الجلسة: ٦٠ دقيقة") because `main.tsx:45` sets `numerals="latn"` only for the physio panel. Calendar numbers, slot times and dates come from PHP in Western digits. Chevrons flip correctly (`rtl:rotate-180`). The RTL footer is fine. Latin therapist names sit cleanly inside Arabic lines. | `ar-375-time-fold.png`, `probes.json` |
| P11 | States | **Next steps on error and empty states.** Closed, paused and notice pages offer Call and WhatsApp. Taken offers the nearest slots. "Link not active" (`StatusScreen.tsx:89`) offers nothing. A network failure does a silent full reload (`useBookingPayload.ts:65`), with no offline message. The router uses an empty `BlankFallback`, so the first paint is blank white. Time loading has a matching skeleton (`BusySection`). | `en-375-inactive-fold.png` |
| P12 | All | **Health.** No horizontal overflow at any size. No target under 44 px. CLS is at most 0.0023 (desktop, from the footer). No page errors. | `probes.json` |

## 3. Settings, Booking tab findings

| # | Area | Finding | Evidence |
|---|---|---|---|
| S1 | Status card | **Status.** After the fix the status is true. It comes from `BookingPageStatusService` (LIVE, SWITCHED_OFF, NO_LOCATION, NO_HOURS, SUBSCRIPTION_ENDED). "No hours" and "no location" have no link to the place to fix them. A paused link (pending request cap) is not a status of its own. | `settings-en-375-default.png` |
| S2 | Link row | **Layout.** The link box, a full-width Copy, then WhatsApp and "..." are three loose rows on a phone. The QR row is two text links. The link wraps with `overflow-wrap:anywhere` instead of truncating. Copy, WhatsApp and QR stay active while the form has unsaved changes. | same |
| S3 | Stats | **One sentence.** "This month: 38 visits to your link, 3 bookings and requests from it. Visits by source: direct 38." is built server side (`BookingPageStatusData.php:53-71`). The numbers exist in `BookingLinkStatsService::thisMonth` but are not sent separately. | same |
| S4 | Where and when | **Editing.** Each location is a full 7-day editor, always expanded, with no summary line. "Offered online" and the day toggles use the same switch look. Quick fill has "copy to all days" and "weekdays 9 to 5". There is no copy from another location. | `settings-en-1280-default.png` |
| S5 | Session length | **Chips.** 6 pills (15 to 90) plus Custom per row, wrapping cleanly at 375. The custom stepper works. | `settings-en-375-default.png` |
| S6 | Time off | **Empty state.** "No upcoming time off." The Add button sits in the card header, away from the empty line. | same |
| S7 | More options | **Headings.** Grouped as window, sessions and emails, with InfoTips. Group headings are uppercase tracked h4s (`BookingSubsection`), unlike the kit `Subsection` used elsewhere. | `settings-en-375-more.png` |
| S8 | Save | **Save bar.** One floating sticky bar, shown only when dirty, with Discard and Save. A leave guard exists. This works. | `settings-en-375-dirty.png` |
| S9 | Consistency | **Cards.** `BookingCard` copies `SettingsCard` but adds a shadow, uses a tighter heading leading and has no description slot. Controls use `BookingSwitch` and `native-select` instead of the kit `Switch` and `Select`. Profile and Practice use `SettingsCard` and `Subsection`. | `settings-en-1280-profile.png` |

---

## 4. Design plan

Effort: S under half a day, M about a day, L more.

### Public flow

| Screen | Problem | Proposed change | Components touched | Effort |
|---|---|---|---|---|
| All | Logos load late and can show empty (P1) | Inline the white wordmark as SVG in the header, so there is no request. Give the footer logo width and height, remove `lazy` and reset the 2.1 scale. Preload Manrope (and IBM Plex Sans Arabic in ar) in the booking document. | `BookingLayout.tsx`, `SpaController::booking`, `booking-public.css` | S |
| All | Blank white first paint (P11) | Render a static shell (band, logo, card outline) in the booking document so the first paint matches the final layout. | `SpaController::booking` view, `BookingLayout.tsx` | M |
| Start | Empty band pushes content down (P2) | Keep the band at 64 px and let the therapist card overlap its lower edge, as the CSS comment intended, so the card reads as part of the header. | `BookingLayout.tsx`, `booking-public.css` | S |
| All steps | Progress does not name the step (P3) | Make the bar 6 px. Step text becomes "Step 2 of 4: Day and time". | `BookingHeading.tsx`, lang | S |
| Details, code | Chosen slot not visible (P4) | New `BookingSummaryBar`: one compact row ("Wed 4 Nov, 10:00 AM, 60 min, Hamra Clinic") with a Change link back to the time step, under the header card on details and code. Review keeps its full summary. The details and code payloads gain the slot fields (presentation only, no rule change). | new `shells/booking/BookingSummaryBar.tsx`, `DetailsScreen.php`, `CodeScreen.php`, screens | M |
| Time | Continue hidden until a pick (P5) | Always show the sticky bar on phones. Before a pick: disabled button and the hint "Pick a time to continue". After a pick: the chosen slot shows above an enabled Continue. Add `scroll-padding-bottom` so a focused chip is never under the bar. | `BookingActionBar.tsx`, `TimeScreen.tsx`, `booking-public.css` | S |
| Time | Day states look alike (P6) | Open days get a light brand tint (green 50 fill, green 800 bold number, with the tint itself as the cue). Closed and past days are muted with no fill and `aria-disabled`. The legend swatches match the cells. Picking a day scrolls to its times on phones. When the horizon ends, a line under the month says "You can book up to 30 days ahead". | `BookingCalendar.tsx`, `booking-public.css`, lang | M |
| Time | Slots (P7) | Keep. Give the selected chip a check icon so the state does not depend on color alone. | `TimeScreen.tsx` | S |
| Details | 242-country select, no search, flag gap (P8) | Searchable picker with Lebanon pinned, reusing `FlagSearchableSelect` and loaded only when opened, so the first load stays light. The list still comes from the allowlist. Fix the gap before the dial code. | `DetailsScreen.tsx` | M |
| Details, code | Input modes (P9) | Phone gets `inputmode="tel"`. OTP stays one field (best for SMS autofill, paste and screen readers). Digits go to 28 px, the form submits when the sixth digit arrives, and the line "Code sent to +961 71 ••• 456" carries a Change number link. Remove the unused `.tlb-otp__box` CSS. | `DetailsScreen.tsx`, `CodeScreen.tsx`, `booking-public.css` | S |
| All, ar | Mixed numerals (P10) | Western digits in the whole booking flow: `numerals="latn"` for the booking panel in `main.tsx`, which matches the times and calendar from PHP. The manage page uses the same panel. | `main.tsx` | S |
| States | No next step on some states (P11) | "Link not active": "Ask the clinic for a new link" plus Call when the clinic is known, otherwise a link to TheraLink. Network failure: an inline "No connection" card with Retry instead of a silent reload. | `StatusScreen.tsx`, `useBookingPayload.ts`, lang | M |

### Settings, Booking tab

| Screen | Problem | Proposed change | Components touched | Effort |
|---|---|---|---|---|
| Status card | Status lacks a fix path (S1) | Keep the server status. NO_HOURS and NO_LOCATION get a "Set your hours" or "Add a location" link that scrolls to the right card. A paused link gets its own amber state. | `StatusCard.tsx`, `BookingPageStatusData.php` (presentation) | S |
| Link | Loose stack (S2) | One link card. The link is truncated in the middle (host, then "…", then the last 6 characters), and Copy copies the full link. Copy is the primary button. WhatsApp, QR and Open page form a secondary button group, with Reset link in the "..." menu. While unsaved, Copy, WhatsApp and QR are disabled with "Save your changes first". | `StatusCard.tsx`, `BookingStatus.tsx` | M |
| QR | Two text links (S2) | A 96 px QR preview (the existing SVG endpoint as an `<img>`) with Download PNG and Download SVG buttons. | `StatusCard.tsx` | S |
| Stats | One long sentence (S3) | Three `StatTile`s: Visits 38, Bookings 3, Conversion 8%. Under them, one line of sources ("Direct 38"). `page_status` gains a structured `month` object. `month_line` stays for now. | new `components/common/StatTile.tsx` (or extend `StatCard`), `BookingPageStatusData.php` | M |
| Where and when | Long cards, toggles alike (S4) | Each location collapses to a summary row ("Mon to Fri, 9:00 to 17:00" or "Not offered online") with Edit. "Offered online" stays a switch in the location header. Days become day pills (on or off) above the time ranges, so the two controls look different. Quick fill gains "Copy hours from <location>". | `WhereWhenCard.tsx`, `logic.ts` (summary text), lang | L |
| Session length | (S5) | Keep. | none | none |
| Time off | Empty state (S6) | "No time off planned. Add days off or a few hours so patients cannot book them." with Add time off beside it. | `TimeOffCard.tsx`, lang | S |
| More options | All-caps group headings (S7) | Use the kit `Subsection` heading style, with one helper line per group. | `MoreOptionsCard.tsx`, `BookingTimeOff.tsx` | S |
| Save | (S8) | Keep the single sticky bar. Make the unsaved state disable the link actions (above). | `BookingTab.tsx` | S |
| Consistency | Card style differs (S9) | `BookingCard` matches `SettingsCard`: same leading, no extra shadow, a description slot. Swap `BookingSwitch` for the kit `Switch` where the behaviour is the same. | `BookingCard.tsx`, `BookingControls.tsx` | S |

New shared components: `BookingSummaryBar` (public flow) and `StatTile` (settings, usable on other stat rows). `BookingActionBar` is extended instead of adding a new `StickyActionBar`, because it already does sticky and the safe area inset.

### Sketch: time step on a phone (375)

```
+-------------------------------------+
| TheraLink                    EN v   |  band, 64 px
|  +-------------------------------+  |
|  | (AR) Dr. Abbigail Runte       |  |  card overlaps band edge
|  |      Hamra Clinic   Change    |  |
+--+-------------------------------+--+
| < Back          Step 2 of 4: Day and time
| [=======][=======][       ][       ]|
|                                     |
| Pick a day and time                 |
|   <      November 2026      >       |
|  Mo  Tu  We  Th  Fr  Sa  Su         |
|  [2]  3  (4)  5   6   7   8         |  (n) open = tinted, n = muted
|   9 (10)(11)(12)(13) 14  15         |
|  ...                                |
|  (tint) Free times   [ ] Today      |
|  You can book up to 30 days ahead   |
|                                     |
| Wednesday 4 November                |
| Morning                             |
| [ 9:00 AM ][ 9:30 AM ][10:00 AM v]  |
| Afternoon                           |
| [ 1:00 PM ][ 1:30 PM ][ 2:00 PM ]   |
|                                     |
+=====================================+  sticky, safe area padding
| Wed 4 Nov, 10:00 AM, 60 min         |
| [            Continue             ] |
+=====================================+
  before a pick: "Pick a time to continue", button disabled
```

### Sketch: details step with summary

```
| < Back          Step 3 of 4: Your details
| [=======][=======][=======][       ]|
| +---------------------------------+ |
| | Wed 4 Nov, 10:00 AM             | |  BookingSummaryBar
| | 60 min, Hamra Clinic     Change | |
| +---------------------------------+ |
| Your details                        |
```

### Sketch: link card (settings, phone)

```
+-------------------------------------+
| Your booking page          * Live   |
|                                     |
| localhost:8080/book/dr-…q5fngsb     |  middle truncation, full on copy
| [          Copy link              ] |  primary
| [ WhatsApp ][   QR   ][ Open ][...] |  secondary group, ... = reset link
|                                     |
| +------+ +--------+ +------------+  |
| |  38  | |   3    | |    8%      |  |  StatTile x3
| |Visits| |Bookings| | Conversion |  |
| +------+ +--------+ +------------+  |
| This month. Direct 38               |
+-------------------------------------+
 unsaved: Copy, WhatsApp, QR disabled, "Save your changes first"
```

---

## 5. Decisions for Najdi

1. **Tesy hours.** Sunday to Thursday, all written at once on 2026-11-20 22:03. Either intended, or a Monday to Friday week saved through the weekday shift bug. If shifted, fix it from the Settings tab now that it shows the truth.
2. **The all-closed confirm turns booking off** before saving, so the copy matches and the backend never ends up half saved. I chose this; say if you would rather block the save instead.
3. **Country picker.** A searchable picker loaded on demand (recommended), or keep the native select and only fix the gap. The country list stays `*` until OTP goes on; setting `BOOKING_ALLOWED_COUNTRIES` belongs to the link and rules prompt.
4. **Small presentation-only backend changes in Phase 2:**
   - the chosen slot added to the details and code payloads;
   - structured month stats added to `page_status`.

   No rule, limit, link or OTP change.

## 6. Other changes made in Phase 1

- `.gitignore`: `/docs/najdi/audits/booking-design/`.
- `tests/Feature/Domains/Booking/MobileScreensDumpTest.php`: adds a `landing-paused` dump, so the file count goes from 18 to 19.
- Vite build in `myproject-renderer-1` needs `NODE_OPTIONS=--max-old-space-size=6144`, and vitest there needs `NODE_ENV=test`.
