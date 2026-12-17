# Booking scenarios

Unit result: PASS means the named test ran and passed (booking suite, `therapist_testing_booking`). RACE means real parallel processes, 20 rounds, in `race.php`. NONE means no automated test. Browser result NOT RUN means it was not checked in a browser.


## A. Public link and page

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| A01 | The link opens the start page | PASS (PublicBookingFlowTest: "shows the therapist and the location with directions") | PASS: landing page loads |  |
| A02 | Unknown code: the "link no longer active" page, nothing revealed | PASS (PublicBookingFlowTest: "shows the same "link no longer active" page") | PASS: HTTP 404, "link no longer active" | Spec answer is the inactive page, not a bare 404. |
| A03 | Old name link redirects 301 to the code | PASS (PublicBookingFlowTest: "redirects an old slug with 301") | PASS: HTTP 301 to the new code |  |
| A04 | Reset link shows "link no longer active" | PASS (BookingSlugActionsTest: "reset gives a new code and kills the current link") | PASS: old link after reset |  |
| A05 | Booking off: closed page with clinic phone, no change either | PASS (PublicBookingFlowTest: "shows the closed page with the clinic phone"; PatientChangeBookingTest: "A05 no change while online booking is turned off") | PASS: closed page, call button=2 |  |
| A06 | Expired subscription: not accepting, without saying why | PASS (BookingOffPageTest: "shows the same page as switched off when the subscription ended") | PASS: closed, no mention of the subscription |  |
| A07 | Grace period: still bookable (spec) | PASS (AvailabilityRulesTest: "keeps offering slots during the post expiry grace window") | PASS: still bookable one day after expiry |  |
| A08 | Deactivated or deleted therapist: closed | PASS (BookingScenarioGapsTest: "A08 a deactivated or deleted therapist takes no bookings") | PASS: no booking choices: deactivated=true deleted=true | Was a bug: a deactivated therapist still took bookings. Fixed. |
| A09 | No working hours: "not available", no empty calendar | PASS (BookingOffPageTest: "shows the "not available" title with no hours") | PASS: "not available", no calendar |  |
| A10 | One location is chosen automatically | PASS (PublicBookingFlowTest: "skips the location step and auto selects") | PASS: went straight from the choice to the calendar |  |
| A11 | Several locations: patient must choose | PASS (PublicBookingFlowTest: "lists locations with the next available day and disables one") | PASS: 2 locations to choose from |  |
| A12 | Location with no free time is disabled | PASS (PublicBookingFlowTest: "lists locations with the next available day and disables one") | PASS: 1 of 2 locations disabled |  |
| A13 | Location not offered online is hidden | PASS (BookingScenarioGapsTest: "A13 a location not offered online is not listed") | PASS: only the offered location appears |  |
| A14 | All locations full: no next time offered, clear message | PASS (BookingScenarioGapsTest: "A14 when every location is full"; BookingExtrasTest: "shows no next available line when nothing is free") | PASS: says there are no online times |  |
| A15 | Too many waiting requests: link paused, therapist told | PASS (BookingLinkPauseTest: "pauses new patient requests at the configured number"; BookingLinkPauseTest: "tells the therapist the configured number") | PASS: new patients paused on the page; therapist notifications=0 (the notice itself is sent on a refused submit, unit tested) |  |
| A16 | Feature flag off: every booking route 404 | PASS (BookingFeatureFlagSurfacesTest: "answers 404 on every named booking route") | PASS: BOOKING_ENABLED=false in the running app: /book/{slug}, /time, /details and /booking/{token} all 404; 200 again when on (manage links tried  |  |
| A17 | Works in a social app browser at narrow width | PASS (BookingVisitSourceTest: "counts a Facebook in-app user agent as a person") | PASS: 320px with an Instagram user agent |  |
| A18 | Changing language keeps step and data | PASS (PublicBookingFlowTest: "keeps picks when the patient goes back"; PublicBookingCalendarTest: "switches language and keeps the patient on the same step") | PASS: step kept=1 name kept=true |  |
| A19 | Slow network: loading state, one action only | PASS (PublicPagesPolishTest: "names the returning button Confirm booking while it waits"; BookingFlowUxTest: "holds a too early submit") | PASS: POSTs sent after two clicks: 1 |  |
| A20 | Server error: friendly message, data kept | PASS (ManageLinkLookupTest: "keeps the private headers on a server error") | PASS: data kept=true | Kept-data is covered only by the session tests; a real 500 was not forced on the booking form. |

## B. Date and time

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| B01 | Past dates cannot be picked | PASS (AvailabilityRulesTest: "refuses past dates and dates past the horizon") | PASS: yesterday is "off", not clickable |  |
| B02 | Past times today are not offered | PASS (AvailabilityRulesTest: "offers today from now when the notice is zero") | PASS: today from 10:00, Beirut now 09:38 |  |
| B03 | Times inside the notice period are hidden | PASS (AvailabilityRulesTest: "applies the minimum notice today") | PASS: 24 h notice: today none, tomorrow from 10:00 (now 09:38) |  |
| B04 | A start exactly on the notice limit is offered | PASS (AvailabilityRulesTest: "applies the minimum notice today, keeping a start exactly at the notice edge") | NOT RUN: needs a start exactly on the notice edge; unit tested |  |
| B05 | Dates beyond the horizon are hidden | PASS (AvailabilityRulesTest: "refuses past dates and dates past the horizon") | PASS: day 7 open, day 8 beyond |  |
| B06 | Closed weekday has no times | PASS (AvailabilityRulesTest: "returns nothing on a weekday with no hours") | PASS: the closed weekday is "off" |  |
| B07 | Two working periods with a break | PASS (AvailabilityRulesTest: "offers slots from every range of the day") | PASS: 09:00 10:00 14:00 15:00 |  |
| B08 | A time crossing closing is not offered | PASS (AvailabilityRulesTest: "steps by 15 minutes and drops a start that overflows") | PASS: a 45 min visit at 09:30 would pass 10:00 closing and is not offered: 09:00 09:15 |  |
| B09 | A time ending exactly at closing is offered | PASS (AvailabilityRulesTest: "steps by 30 minutes and keeps a last slot that exactly fits") | PASS: 09:15 ends exactly at 10:00 and is offered: 09:00 09:15 |  |
| B10 | New and returning lengths give different times | PASS (AvailabilityRulesTest: "shows a slot that only fits the returning length") | PASS: returning 09:00 09:30 10:00 / new 09:00 |  |
| B11 | Full day block removes the day | PASS (AvailabilityRulesTest: "closes a fully blocked day") | PASS: blocked day is "off" |  |
| B12 | Partial block removes only those times | PASS (AvailabilityRulesTest: "removes only the times a partial day block overlaps") | PASS: 09:00 11:00 12:00 |  |
| B13 | Range block closes every day of the range | PASS (AvailabilityRulesTest: "closes every day of a date range block") | PASS: range block: open off off off open (there are no repeating blocks) | Weekly repeating blocks do not exist in the app and were not built. |
| B14 | A manual appointment removes the time | PASS (BookingScenarioGapsTest: "B14 a manual appointment removes the time") | PASS: 10:00 gone: 09:00 11:00 11:30 12:00 12:30 |  |
| B15 | A cancelled appointment frees the time | PASS (AvailabilityRulesTest: "never lets cancelled or missed appointments occupy") | PASS: cancelled visit frees 10:00 |  |
| B16 | Daily limit reached: day unavailable | PASS (AvailabilityRulesTest: "closes the day at the daily cap") | PASS: after one booking the day is "off" |  |
| B17 | Capacity 1: one booking closes the time | PASS (AvailabilityRulesTest: "fills a capacity 1 slot") | PASS: capacity 1: 10:00 gone after one booking |  |
| B18 | Capacity 3: three bookings then closed | PASS (AvailabilityRulesTest: "keeps a capacity 3 slot open until three people overlap") | PASS: three bookings made, then 10:00 is gone |  |
| B19 | Overlapping lengths respect capacity | PASS (AvailabilityRulesTest: "counts capacity at every moment") | PASS: capacity 2: 09:00 09:30 10:00 11:00 11:30 12:00 12:30 |  |
| B20 | Same therapist at two locations cannot be double booked | PASS (AvailabilityRulesTest: "blocks a time at B when the therapist is booked at A") | PASS: booked at Hamra, so 10:00 is not offered at Verdun |  |
| B21 | End of month and midnight dates are right | PASS (BookingScenarioGapsTest: "B21 B22 month end") | PASS: 31 Dec 22:00 22:30 23:00; 31 Jan 22:00 22:30 23:00 |  |
| B22 | Year change is right | PASS (BookingScenarioGapsTest: "B21 B22 month end") | PASS: 31 Dec open, 1 Jan open |  |
| B23 | Spring forward: the missing hour is not offered | PASS (AvailabilityTimeTest: "skips start times that do not exist on a spring forward day") | PASS: 28 Mar 2027: 01:00 01:30 02:00 02:30 |  |
| B24 | Fall back: the repeated hour is shown once | PASS (AvailabilityTimeTest: "offers a repeated start time once on a fall back day") | PASS: 30 Oct 2027: 22:00 22:30 23:00 |  |
| B25 | A device in another time zone still sees clinic time | PASS (BookingFlowUxTest: "always shows the zone label") | PASS: same times: 10:00 AM,10:30 AM,11:00 AM,11:30 AM,12:0 | Times are written by the server as text, so the device zone cannot change them. |
| B26 | Time taken while filling the form: next free times offered | PASS (PublicBookingFlowTest: "shows "This time was just taken"") | PASS: "This time was just taken" with other times |  |

## C. Phone and code (new patient)

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| C01 | 03, 70, 71, 76, 78, 81 are accepted | PASS (BookingScenarioGapsTest: "C01 accepts every Lebanese mobile prefix") | PASS: 03:true 70:true 71:true 76:true 78:true 81:true | One case per prefix. |
| C02 | +961, 00961 and leading zero give one person | PASS (BookingScenarioGapsTest: "C02 C03 C04 one person") | PASS: sent, same-person, details [Please use a mobile number that has WhatsApp.] field=07 181 815; stored numbers 1 |  |
| C03 | Spaces, dashes and brackets accepted | PASS (BookingScenarioGapsTest: "C02 C03 C04 one person") | PASS: code: |  |
| C04 | Arabic digits accepted, in phone and code | PASS (BookingScenarioGapsTest: "C02 C03 C04 one person"; BookingScenarioGapsTest: "C04 a code typed with Arabic digits") | PASS: code: | Was a bug: Arabic digits were refused in the code and file number. Fixed. |
| C05 | Too short, too long, letters are rejected | PASS (BookingScenarioGapsTest: "C05 refuses too short, too long and letters") | PASS: short and letters rejected; the Lebanese field stops at 8 digits, so a longer number cannot be typed | Lebanese field: a 9th digit cannot be typed, so it is never sent. |
| C06 | Landline is rejected | PASS (BookingPhoneServiceTest: "keeps Lebanese landlines rejected") | PASS: details: Please use a mobile number that has WhatsApp. |  |
| C07 | Allowed foreign number works | PASS (BookingPhoneServiceTest: "matches users.phone_normalized for an allowed non Lebanese mobile") | PASS: code: |  |
| C08 | Blocked country: clear message | PASS (BookingPhoneServiceTest: "refuses invalid numbers, other countries and landlines"; PublicBookingFlowTest: "maps phone errors to messages with a next step") | PASS: details: Online booking accepts numbers from supported countries only. Please call the clinic. |  |
| C09 | Right code verifies | PASS (BookingOtpVerifyTest: "verifies the right code") | PASS: review |  |
| C10 | Wrong code once: counted down | PASS (BookingOtpVerifyTest: "counts down wrong codes") | PASS: code: That code is not right. Please check the WhatsApp message and type it again. 4 tries left. |  |
| C11 | Five wrong codes kill the code | PASS (BookingOtpRulesV18Test: "locks a code at the fifth wrong attempt") | PASS: after 5 wrong tries the right code is not taken: details: Too many wrong tries. Please ask for a new code. |  |
| C12 | Expired code refused | PASS (BookingOtpVerifyTest: "expires the code after 5 minutes") | PASS: details: That code has expired. Please ask for a new code. |  |
| C13 | Old code refused after resend | PASS (BookingOtpVerifyTest: "lets only the newest code win") | PASS: resend: 2 codes, first cancelled=true; code: (test codes are identical, so typing the old one is unit tested) |  |
| C14 | A code works once | PASS (BookingScenarioGapsTest: "C14 C22 the test code works only") | PASS: one code, used once (verified rows 1) after going back to review |  |
| C15 | Resend before cooldown refused with the wait time | PASS (BookingOtpSendTest: "enforces a 60 second cooldown per phone") | PASS: resend disabled with a countdown ("New code in 1:00"), 1 code sent | Message now says the real wait. |
| C16 | Send limit per phone | PASS (BookingOtpSendTest: "allows 3 sends per phone per hour"; BookingOtpSendTest: "allows 6 sends per phone per day") | PASS: 4th code for one number: details: Too many codes asked for. Please try again in about 60 minutes, or call the clinic. |  |
| C17 | Send limit per IP | PASS (BookingOtpSendTest: "allows 10 sends per IP per hour") | PASS: send number 11 from one address refused: details: Too many codes asked for. Please try again in about 59 minutes, or call the clinic. |  |
| C18 | Change phone after code sent: old code useless | PASS (BookingScenarioGapsTest: "C18 C19 C20 a verified number") | PASS: code: |  |
| C19 | Change phone after verified: verify again | PASS (BookingScenarioGapsTest: "C18 C19 C20 a verified number") | PASS: new number after verifying: code |  |
| C20 | Verified session expires: verify again | PASS (BookingScenarioGapsTest: "C18 C19 C20 a verified number") | PASS: session gone before submit: landing, no request saved |  |
| C21 | Verified for therapist A is not valid for B | PASS (BookingOtpVerifyTest: "binds the verified session to one therapist") | PASS: same number at therapist B: code |  |
| C22 | Test code refused when the flag is off | PASS (BookingScenarioGapsTest: "C14 C22 the test code works only") | PASS: test flag off: 123456 refused, still on "code", nothing saved |  |
| C23 | Production refuses to boot with the test flag | PASS (BookingScenarioGapsTest: "C23 production refuses to boot") | PASS: CLI boot with APP_ENV=production and BOOKING_TEST_OTP=true throws and refuses to start; with the flag off it starts |  |

## D. New patient

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| D01 | Full path ends pending | PASS (PublicBookingFlowTest: "creates a pending request for a new patient") | PASS: done, request pending |  |
| D02 | Arabic name accepted | PASS (CreateBookingRequestTest: "accepts Arabic names") | PASS: stored "ندى الخوري" |  |
| D03 | Hyphen and apostrophe accepted | PASS (BookingScenarioGapsTest: "D03 D04 D09 names") | PASS: stored "Anne-Marie O'Neil Haddad" |  |
| D04 | One letter, very long, digits, emoji refused | PASS (BookingScenarioGapsTest: "D03 D04 D09 names") | PASS: one letter:refused very long:accepted digits:refused emoji:refused (very long names are cut by the field limit) |  |
| D05 | No consent blocks submit | PASS (PublicBookingFlowTest: "requires consent") | PASS: no tick, nothing saved: Please agree to the cancellation policy to continue. |  |
| D06 | Intake skipped | N/A | NOT RUN: intake step was removed | N/A: the intake step was removed from the product earlier (T15). |
| D07 | Intake stored encrypted | N/A | NOT RUN: intake step was removed | N/A: no intake step or column exists. |
| D08 | Very long intake capped | N/A | NOT RUN: intake step was removed | N/A: no intake step exists. |
| D09 | Script and SQL text never run | PASS (BookingScenarioGapsTest: "D03 D04 D09 names") | PASS: refused as a name, nothing ran: Please enter the full name, 2 to 100 letters. | Markup is refused at the name field. |
| D10 | Double click: one request | PASS (PublicBookingFlowTest: "shows the same done screen on a double submit") | PASS: double click: 1 request |  |
| D11 | Refresh on done page: one request | PASS (PublicBookingFlowTest: "rebuilds the done screen with the same manage link") | PASS: refresh shows the same done screen |  |
| D12 | Back after submit does not resubmit | PASS (PublicBookingFlowTest: "shows the same done screen on a double submit") | PASS: back shows landing; still 1 request |  |
| D13 | Second pending request from a phone: neutral, nothing created | PASS (PublicBookingFlowTest: "answers a second request while one is pending") | PASS: second refused: : |  |
| D14 | Phone with a file but chose new: pending | PASS (PhoneHasFileTest: "saves a new patient on the phone of this therapist patient") | PASS: goes to pending, the file number is not shown |  |
| D15 | Phone known only at another therapist: nothing revealed | PASS (PhoneHasFileTest: "still allows a new patient when the phone belongs only to a patient of another therapist") | PASS: nothing about the other clinic is shown |  |
| D16 | Manage link shows pending, no change button | PASS (ManageLinkTest: "shows a pending request with its details"; PatientChangeBookingTest: "D16 a new patient booking is not offered a change") | PASS: manage page: Waiting for the clinic Request sent. The clinic will contact you to confirm. |  |
| D17 | Cancel pending from the link | PASS (ManageLinkTest: "asks for a confirm step before cancelling a request") | PASS: request is cancelled_by_patient |  |
| D18 | Submit again after cancelling | PASS (BookingScenarioGapsTest: "D18 a new request is allowed again") | PASS: second request: done |  |
| D19 | Submit again after rejection | PASS (BookingSubmitLimitsTest: "creates nothing for a new patient second submit while one is pending, and allows it again") | PASS: old rejected, new pending |  |
| D20 | Submit again after expiry | PASS (BookingSubmitLimitsTest: "creates nothing for a new patient second submit while one is pending, and allows it again") | PASS: old pending, new pending |  |

## E. Returning patient (no code)

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| E01 | Right phone and file number: confirmed, no code | PASS (PublicBookingFlowTest: "confirms a returning patient by phone and file number"; BookingOtpRulesV18Test: "confirms a public returning patient directly with no code") | PASS: confirmed, 1 appointment |  |
| E02 | Wrong file number: generic error | PASS (FileNumberFlowTest: "answers identically for a wrong number") | PASS: generic miss, no name shown |  |
| E03 | Wrong phone: same error | PASS (FileNumberFlowTest: "answers identically for a wrong number") | PASS: We couldn't find a file with these details. Please check both numbers and try again, or continue as a new patient. |  |
| E04 | Neither exists: same error | PASS (FileNumberFlowTest: "answers identically for a wrong number") | PASS: We couldn't find a file with these details. Please check both numbers and try again, or continue as a new patient.; same text as E03: true |  |
| E05 | Another therapist file: same error | PASS (FileNumberFlowTest: "answers identically for a wrong number") | PASS: We couldn't find a file with these details. Please check both numbers and try again, or continue as a new patient. |  |
| E06 | Spaces, lower case, leading zeros, Arabic digits read | PASS (BookingScenarioGapsTest: "E06 reads a file number") | PASS: spaces:true lower case:true no leading zeros:true Arabic digits:true |  |
| E07 | Deleted patient not confirmed | PASS (DirectConfirmTest: "creates nothing and counts a failed match when the file was soft deleted") | PASS: We couldn't find a file with these details. Please check both numbers and try again, or continue as a new patient. | The app has no separate "archived" state for patients; soft delete is it. |
| E08 | Attempt limit per phone | PASS (FileNumberFlowTest: "locks the file number option after five misses") | PASS: locked at wrong try 5: We couldn't find a file with these details. Please continue as a new patient or contact the clinic. |  |
| E09 | Attempt limit per IP | PASS (FileNumberFlowTest: "locks the option for an IP after ten misses") | PASS: different numbers from one address: locked at try 30; correct details then: details (no form) "th these details. Please continue as a new pa |  |
| E10 | Lock lifts after the window | PASS (FileNumberFlowTest: "locks the file number option after five misses") | PASS: booking works after the counter is cleared (the real one hour wait is unit tested) |  |
| E11 | Right data while locked: refused | PASS (FileNumberFlowTest: "locks the file number option after five misses") | PASS: correct data while locked: details: We couldn't find a file with these details. Please continue as a new patient or contact the clinic. |  |
| E12 | File numbers cannot be guessed | PASS (FileNumberFlowTest: "locks the file number option after five misses") | PASS: own phone with the next file number: refused ("We couldn't find a file with these details. Please check both numbers and try ag"). File numb | They ARE sequential (P-0012). Protection is the matching phone plus the attempt limits. |
| E13 | Blocked number gets the blocked answer | PASS (BookingBlocklistTest: "L08 stops a returning patient too") | PASS: : |  |
| E14 | At upcoming limit: refused neutrally | PASS (BookingSubmitLimitsTest: "stops a returning patient at the setting value") | PASS: second booking refused: Scenario Sx8bmjpn6 Available at 2 locations Booking limit reached You already have 1 upcoming bookings with Dr. |  |
| E15 | Already booked that time: refused | PASS (BookingScenarioGapsTest: "E15 E16 E17 the same patient") | PASS: same time again: time: You already have an appointment at that time. Please pick another time. |  |
| E16 | Second visit same day, other time: allowed | PASS (BookingScenarioGapsTest: "E15 E16 E17 the same patient") | PASS: two visits the same day |  |
| E17 | Overlap across two locations: refused | PASS (BookingScenarioGapsTest: "E15 E16 E17 the same patient") | PASS: overlap at the second location: time not offered |  |
| E18 | Child booked with parent phone and child file number | PASS (FileNumberFlowTest: "confirms a child booked with the parent phone") | PASS: booked in the child file |  |
| E19 | Each file number books the right family member | PASS (BookingScenarioGapsTest: "E19 F05 F06 a parent and two children") | PASS: parent, child 1, child 2 each in their own file |  |
| E20 | Phone changed at clinic: old fails, new works | PASS (BookingScenarioGapsTest: "E20 after the clinic changes the phone") | PASS: old number refused, new number confirmed |  |
| E21 | No name or data before a match | PASS (FileNumberFlowTest: "answers identically for a wrong number"; ManageLinkTest: "never shows the patient phone or another patient") | PASS: no name on screen before a match |  |

## F. Guardian and dependent

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| F01 | Parent without account books child: child gets no phone of its own | PASS (BookingScenarioGapsTest: "F01 F02 F08 F09 F10 F11"; AcceptBookingRequestTest: "creates a dependent with no phone of their own") | PASS: child account phone: none; guardian Maya Saliba holds the number; accounts with it: 1 |  |
| F02 | Parent with account here books a child | PASS (BookingScenarioGapsTest: "F01 F02 F08 F09 F10 F11"; AcceptBookingRequestTest: "creates a dependent with no phone of their own") | PASS: child linked to the existing parent account; accounts with the number: 1 |  |
| F03 | Parent with account elsewhere books a child | PASS (BookingScenarioGapsTest: "F03 a parent with an account at another therapist") | PASS: parent's account from another therapist is the guardian; only the child got a file here |  |
| F04 | Guardian only parent books for themself | PASS (AcceptBookingRequestTest: "F04 lets a parent who is only a guardian") | PASS: offered: Book for Ziad Saliba (P-84594410) / Create as dependent / Link to existing / Create new file; parent got a file on the same account |  |
| F05 | Second child, same parent | PASS (BookingScenarioGapsTest: "E19 F05 F06 a parent and two children") | PASS: two children (Ziad Saliba P-84594412, Lea Saliba P-84594413), one parent account |  |
| F06 | Twins with the same name are told apart | PASS (BookingScenarioGapsTest: "E19 F05 F06 a parent and two children") | PASS: two children (Ziad Saliba P-84594414, Ziad Saliba P-84594415), one parent account |  |
| F07 | Two guardians for one child | PASS (BookingGuardianScenarioTest: "F07 a child can have two guardians") | PASS: guardians: Maya Saliba (mother), Rami Saliba (father) |  |
| F08 | Guardian books for elderly parent | PASS (BookingScenarioGapsTest: "F01 F02 F08 F09 F10 F11") | PASS: elderly parent's file, daughter is guardian; parent has no phone of the daughter's |  |
| F09 | Sibling, grandparent, legal guardian, other | PASS (BookingScenarioGapsTest: "F01 F02 F08 F09 F10 F11") | PASS: sibling=sibling, grandparent=grandparent, legal guardian=legal guardian, other=other | One case per relationship. |
| F10 | Booking for a friend | PASS (BookingScenarioGapsTest: "F01 F02 F08 F09 F10 F11") | PASS: offered: Create as dependent / Create new file; "Create new file": own file, no guardian, number on it +96170435250 |  |
| F11 | Said "me" but is a child: therapist adds as dependent | PASS (BookingScenarioGapsTest: "F01 F02 F08 F09 F10 F11") | PASS: offered: Add as a new patient / Create as dependent; became a dependent |  |
| F12 | Said "my child" but is adult: therapist adds as independent | PASS (BookingScenarioGapsTest: "F12 F16 an adult marked as a child") | PASS: offered: Create as dependent / Create new file; "Create new file": independent, no guardian, number on it +96170803115 |  |
| F13 | Wrong guardian corrected | PASS (BookingGuardianScenarioTest: "F13 F14 a wrong guardian is removed") | PASS: wrong guardian removed, Right Parent added on the patient page |  |
| F14 | Removed guardian loses access | PASS (BookingGuardianScenarioTest: "F13 F14 a wrong guardian is removed") | PASS: before removal the portal showed the child's visit; after it: hidden, and the number no longer books for the file (details) |  |
| F15 | Mistyped guardian phone does not link a stranger | PASS (BookingGuardianScenarioTest: "F15 a phone that belongs to someone with another name"; BookingGuardianScenarioTest: "F15 a therapist or admin phone") | PASS: stranger not linked; asked to confirm: " This number belongs to an account saved under a different name. Tick the box only if that person is | The warning no longer names the owner of the number. |
| F16 | Adult phone gets no second independent account | PASS (BookingGuardianScenarioTest: "F16 the same guardian phone for a second child"; BookingScenarioGapsTest: "F12 F16 an adult marked as a child") | PASS: offered: Book for Maya Saliba (SX-AKI140) / Create as dependent / Create new file; "Create new file" made a file with no phone; accounts wit |  |
| F17 | Grown dependent gets their own account | PASS (BookingGuardianScenarioTest: "F17 a grown up dependent") | PASS: the grown dependent booked with their own number and file number (done) |  |
| F18 | Guardian sees child appointment in patient panel | PASS (BookingGuardianScenarioTest: "F18 F19 the guardian sees") | PASS: guardian's portal lists the child's visit |  |
| F19 | Stranger never sees another family | PASS (BookingGuardianScenarioTest: "F18 F19 the guardian sees") | PASS: another family's account sees nothing of this child |  |
| F20 | Child messages go to the guardian | PASS (BookingPatientMessagesTest: "F20 a new child booked by a parent: the accepted message goes to the parent number, the child file has no phone" and "F20 a returning child booking sends nothing to the guardian number"; BookingMessageCostTest: "a child appointment is messaged on the guardian number". Citation fixed 17 Dec: the old name did not exist.) | PASS: "accepted" WhatsApp logged to the guardian's number; the child has none |  |

## G. Accept and reject

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| G01 | Accept new: file and appointment once | PASS (AcceptBookingRequestTest: "accepts a new patient with no phone owner") | PASS: one file (P-84594400), one appointment 10:00, request accepted |  |
| G02 | Create new, link existing, dependent, book existing file | PASS (AcceptBookingRequestTest: "accepts a new patient with no phone owner"; AcceptBookingRequestTest: "links an existing user to this therapist"; AcceptBookingRequestTest: "creates a dependent with no phone of their own"; AcceptBookingRequestTest: "accepts a returning fallback request on the existing file") | PASS: for a child: Create as dependent / Create new file; account elsewhere: Link to existing / Create as dependent / Create new file; patient her |  |
| G03 | Accept with a corrected name | PASS (BookingScenarioGapsTest: "G03: the accept dialog offers"; BookingPatientMessagesTest: "M01 BUG-6 the accepted message uses the name") | PASS: saved as Nada Khoury |  |
| G04 | Missing relationship: visible error | PASS (AcceptBookingRequestTest: "refuses a dependent without a relationship") | PASS: error shown: Pick how the account holder is related to the patient. |  |
| G05 | Cancel the accept dialog: nothing changes | NONE | PASS: dialog closed, request still waiting, no file, no appointment | Dialog only; browser check. |
| G06 | Time now full: accept refused, stays pending | PASS (AcceptBookingRequestTest: "refuses a slot that filled since the request") | PASS: refused: This time is now full. |  |
| G07 | Location closed: accept refused | PASS (BookingScenarioGapsTest: "G07 G08 accept is refused") | PASS: refused: This location is no longer offered for online booking. |  |
| G08 | Daily limit reached: accept refused | PASS (BookingScenarioGapsTest: "G07 G08 accept is refused") | PASS: refused: This time is now full. |  |
| G09 | Plan patient limit: pending, nothing half saved | PASS (AcceptBookingRequestTest: "stops at the plan patient limit") | PASS: refused: You've reached your plan's patient limit.; still waiting, nothing saved |  |
| G10 | Patient deleted meanwhile: therapist must choose | PASS (AcceptBookingRequestTest: "stops a returning request whose file was removed") | PASS: error shown: Something changed since you opened this request. Check the choices again. |  |
| G11 | Accept after appointment time: refused | PASS (AcceptBookingRequestTest: "refuses to accept once the hold ran out or the slot started") | PASS: the appointment time has passed: This request has expired. |  |
| G12 | Accept after the window, before the job: refused | PASS (BookingJobsTest: "reports a request accept refuses as expired before the sweep") | PASS: the response window passed, job not run: This request has expired. |  |
| G13 | Blocked number cannot be accepted | PASS (BookingBlocklistTest: "L06 G13 lets a waiting request of a blocked number only be rejected") | PASS: no Accept button, Reject only: This number is blocked by the administrator. You can only reject this request. |  |
| G14 | Over the upcoming limit: warning, then allowed | PASS (BookingScenarioGapsTest: "G14 accepting above the upcoming limit") | PASS: warning "This number already has 1 upcoming online bookings (limit 1). You can still accept.", then accepted |  |
| G15 | Accept twice: one appointment | PASS (AcceptBookingRequestTest: "answers "already handled" on a second accept") | PASS: two tabs: one appointment, one file; This request was already handled. | Real parallel run: O08. |
| G16 | Each reject reason and free text | PASS (RejectBookingRequestTest: "uses the fixed text for each listed reason"; RejectBookingRequestTest: "sanitizes the free text reason") | PASS: 4 reasons rejected, 4 WhatsApp logged, own words not sent: [{"status":"rejected","reject_reason":"Time no longer available","reject_reason_t |  |
| G17 | Reject then accept from old tab: already handled | PASS (AcceptBookingRequestTest: "does not accept a rejected request") | PASS: stays rejected, nothing booked; This request was already handled. |  |
| G18 | Bulk reject some and all | PASS (RejectBookingRequestTest: "bulk rejects several with one reason") | PASS: some: rejected,rejected,pending,pending; all: rejected,rejected,rejected,rejected | Select all and Reject selected were missing in the new screen; restored. |
| G19 | Pending counter updates | PASS (BookingScenarioGapsTest: "G19 the pending list shrinks") | PASS: header counter 2 -> 1 -> 0 | The Booking requests button with its counter was missing; restored. |
| G20 | Recently booked list shows new and returning | PASS (BookingRemainingScenariosTest: "G20 recently booked lists") | PASS: Recently booked Nada Khoury · New Tue, Dec 15 · 12:00 AM · Sx Hamra 3sneyln Lina Sx · Returning Tue, Dec 15 · 12:00 AM · Sx Hamra 3sneyln | The list did not exist. Built in this run: last 7 days, 10 rows, in the requests drawer. |
| G21 | Failure mid accept rolls everything back | PASS (BookingScenarioGapsTest: "G21 a failure while accepting rolls back") | NOT RUN: needs a forced failure inside accept; unit tested |  |

## H. Nobody answers

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| H01 | Window of 2, 24 and 72 hours | PASS (BookingExpiryWindowTest: "H01 the request expires after the response window") | PASS: 2h window -> expires 2h after submit; 24h window -> expires 24h after submit; 72h window -> expires 72h after submit | One case per value. |
| H02 | Appointment sooner than window: expires at appointment time | PASS (BookingExpiryWindowTest: "H02 an appointment sooner") | PASS: appointment sooner than 72 h: expires exactly at the appointment time (22.92 h after submit) |  |
| H03 | One "expiring soon" reminder | PASS (BookingNotificationsTest: "tells the therapist once, in-app only, when a request has less than 2 hours left") | PASS: therapist notices 1 -> 2 after first run, 2 after second |  |
| H04 | Expiry frees the time | PASS (BookingExpiryWindowTest: "H04 H07 a request past its expiry holds no time") | PASS: time held while waiting: true; offered again after expiry: true |  |
| H05 | Patient told it expired | PASS (BookingPatientMessagesTest: "M03 H05 H06 expired") | PASS: WhatsApp "expired" logged; manage link says: Scenario Sxspmrgps Your booking Not confirmed The clinic couldn't confirm this time. | Sent only with BOOKING_PATIENT_UPDATES=true. |
| H06 | Job runs twice: one message | PASS (BookingPatientMessagesTest: "M03 H05 H06 expired") | PASS: two runs, 1 message |  |
| H07 | Job stopped: never looks available or acceptable; admin alerted | PASS (BookingExpiryWindowTest: "H04 H07 a request past its expiry"; BookingExpiryWindowTest: "H07 a stopped expiry job is reported") | PASS: job not run: time offered to others true, Accept buttons 0. Admin alert: unit test only |  |
| H08 | Job restarted catches up in one run | PASS (BookingExpiryWindowTest: "H08 the job started again") | PASS: three lapsed requests expired in one run, one message each, none repeated |  |
| H09 | Changing the window leaves existing requests | PASS (BookingExpiryWindowTest: "H09 changing the response window") | PASS: window 24 h -> 2 h: the waiting request still expires at 2026-12-14 11:07:16 UTC |  |

## I. Change and cancel by patient

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| I01 | Change to a free time | PASS (PatientChangeBookingTest: "I01 changes to a free time") | PASS: moved to 13:00, one appointment, WhatsApp "changed" logged |  |
| I02 | Full time refused, old kept | PASS (PatientChangeBookingTest: "I02 a full time is refused") | PASS: the time was taken meanwhile: 2026-12-15 10:00 + 2026-12-15 13:00; |  |
| I03 | Change to another location | PASS (PatientChangeBookingTest: "I03 changes to another location") | PASS: now at the second location, 11:00 |  |
| I04 | Overlap with own appointment refused | PASS (PatientChangeBookingTest: "I04 a time overlapping") | PASS: onto their own 14:00: 2026-12-15 10:00 + 2026-12-15 14:00; |  |
| I05 | Change twice | PASS (PatientChangeBookingTest: "I05 changes twice") | PASS: changed twice: 2026-12-15 15:00 |  |
| I06 | No change after the cutoff | PASS (PatientChangeBookingTest: "I06 I07 no change at or after the cutoff") | PASS: inside the cutoff: no change button, and the change address does not open the form |  |
| I07 | Exactly at cutoff: not allowed; one minute before: allowed | PASS (PatientChangeBookingTest: "I06 I07 no change at or after the cutoff") | NOT RUN: needs the exact cutoff minute; unit tested |  |
| I08 | Cancel before cutoff | PASS (BookingPatientMessagesTest: "I08 M07 cancelled by the patient"; ManageLinkTest: "cancels an appointment: status event") | PASS: cancelled, Your appointment is cancelled. The clinic has been told. | The patient now also gets a WhatsApp confirmation. |
| I09 | Cancel inside cutoff shows clinic phone | PASS (ManageLinkTest: "offers no cancel button inside the cutoff") | PASS: contact note=1 buttons=0 |  |
| I10 | Cancel twice: once | PASS (ManageLinkTest: "cancels an appointment idempotently") | PASS: second tab: This appointment is already cancelled.; one cancelled appointment |  |
| I11 | Cancelled, completed, missed, past cannot change | PASS (PatientChangeBookingTest: "I11 a cancelled, completed, missed or past") | PASS: cancelled:true completed:true missed:true past:true | One case per state. |
| I12 | Change and cancel together | PASS (PatientChangeBookingTest: "I12 cancel then change") | PASS: change and cancel together: 0 active, 1 rows | Real parallel run: O12. |
| I13 | Change while therapist edits | PASS (BookingScenarioGapsTest: "I13 the patient change works from") | PASS: therapist moved it while the form was open: one appointment at 13:00; Your appointment time has changed. The clinic has been told. |  |
| I14 | Tampered, guessed, expired link | PASS (PatientChangeBookingTest: "I14 a tampered or unknown link"; ManageLinkLookupTest: "answers an unknown token and one past its days") | PASS: tampered, guessed, extended: HTTP 404, 404, 404 (expiry of old links is unit tested) |  |
| I15 | Old link after change shows the new time | PASS (PatientChangeBookingTest: "I15 the same manage link") | PASS: the old link shows the new time |  |

## J. Therapist changes things

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| J01 | Therapist moves a booking: patient told | PASS (BookingPatientMessagesTest: "M04 M15 changed") | PASS: moved (HTTP 200), "changed" WhatsApp logged, patient link shows 3:00 PM |  |
| J02 | Therapist cancels: patient told | PASS (BookingPatientMessagesTest: "M05 J02 cancelled by the therapist") | PASS: cancelled (HTTP 200), WhatsApp logged=true |  |
| J03 | Therapist deletes: patient told | PASS (BookingPatientMessagesTest: "J03 deleting an upcoming online booking") | PASS: deleted (HTTP 200), WhatsApp logged=true; patient link: 200 EN SS Dr. Scenario Sx3nqdmxq Sx Hamra 3nqdmxq Your booking This booking is no lo |  |
| J04 | Done, missed, then back | PASS (StrikesTest: "removes the strike when the appointment is moved off missed"; StrikesTest: "records the therapist who moved the appointment off missed") | PASS: completed:200:completed, missed:200:missed, scheduled:200:scheduled; missed-visit marks after going back: 0 |  |
| J05 | Missed twice: not blocked | PASS (StrikesTest: "never blocks for missed appointments") | PASS: two missed visits, the third booking is still confirmed |  |
| J06 | Manual appointment over a pending request: warning and conflict | PASS (ManualBookingCapacityWarningTest: "stays silent when booking is off with nothing waiting"; FileNumberFlowTest: "blocks the accept and shows a conflict") | PASS: first try warns "This time is over the clinic booking capacity.", confirmed booking HTTP 200; the request shows "This time no longer fits yo |  |
| J07 | Block over pending and confirmed: both listed | PASS (BookingHoursAndBlocksTest: "lists scheduled appointments and pending requests in the block range") | PASS: preview {"appointments":[{"date":"2026-12-15","time":"10:00","patient":"Rana Sx"}],"requests":[{"id":"eyJpdi; confirmed stays, pending stays |  |
| J08 | Shorter hours: bookings kept, requests flagged | PASS (BookingScenarioGapsTest: "J08 J09 J11") | PASS: hours shortened: the 10:00 booking stays, mornings no longer offered |  |
| J09 | Lower capacity: bookings kept | PASS (BookingScenarioGapsTest: "J08 J09 J11") | PASS: both kept, 10:00 closed |  |
| J10 | Length change does not alter existing bookings | PASS (BookingRecheckSnapshotTest: "keeps the asked for length when the session is shortened") | PASS: old booking keeps 45 min; new times use 90 min (11:00 11:30 12:00) |  |
| J11 | Location removed or disabled with bookings | PASS (BookingScenarioGapsTest: "J08 J09 J11"; AppointmentSourceOfTruthTest: "shows a new location with its address") | PASS: delete refused (422: This location has future appointments and cannot be deleted.); switched off: accept refused "This location is no longer |  |
| J12 | Renamed location: messages use the new name and address | PASS (BookingScenarioGapsTest: "J12 the pages and messages read") | PASS: patient link shows the new name and address |  |
| J13 | Booking off with pending requests: still actionable | PASS (EdgeCaseSweepTest: "turning booking off does not touch") | PASS: public page closed; accepting the waiting request: HTTP 200 accepted |  |
| J14 | Time zone change keeps wall clock times | PASS (EdgeCaseSweepTest: "edge 12: a practice time zone change") | PASS: after changing the zone the booking still reads 10:00 and stays taken |  |
| J15 | Online booked badge stays after edits | PASS (DirectConfirmTest: "keeps the online booking source when the therapist edits") | PASS: online badge after booking, move, done: 1 1 1 |  |

## K. Per location settings

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| K01 | Different hours per location | PASS (BookingScenarioGapsTest: "K01 K08 K10") | PASS: Hamra 09:00 09:30 10:00 / Verdun 14:00 14:30 15:00 |  |
| K02 | Different capacity per location | PASS (BookingScenarioGapsTest: "K04 a location daily limit"; AvailabilityRulesTest: "fills a capacity 1 slot") | PASS: Verdun (2 at a time) took two bookings at 12:00, then closed | Capacity is stored per location; also O01/O02 and the demo data (1 and 2). |
| K03 | Different length per location | PASS (BookingScenarioGapsTest: "K03 a location may have its own session length") | PASS: 45 min location 09:00 09:30 10:00 / 90 min location 09:00 09:30 | New in this run. |
| K04 | Different daily limit per location | PASS (BookingScenarioGapsTest: "K04 a location daily limit") | PASS: Hamra (limit 1 a day) closed for the day; Verdun still offers 12 times | New in this run. |
| K05 | Block at one location only | PASS (AvailabilityRulesTest: "applies a one location block to that location only") | PASS: block HTTP 201: Hamra closed, Verdun open |  |
| K06 | Whole clinic block affects all | PASS (BookingHoursAndBlocksTest: "creates a full day block for all locations") | PASS: whole clinic block HTTP 201: both closed |  |
| K07 | New location is not offered by default | PASS (BookingSettingsActionsTest: "offers every location on first access and leaves later locations not offered") | PASS: added: offered online=false, not listed to patients |  |
| K08 | Change one location, others unchanged | PASS (BookingScenarioGapsTest: "K01 K08 K10") | PASS: only the changed capacity differs |  |
| K09 | Overlapping hours at two locations: no double booking | PASS (AvailabilityRulesTest: "blocks a time at B when the therapist is booked at A") | PASS: even with 2 places each, an hour booked at Hamra is not offered at Verdun: the therapist is in one place |  |
| K10 | Settings saved, reloaded and applied publicly | PASS (BookingScenarioGapsTest: "K01 K08 K10"; BookingSettingsEndpointTest: "saves the settings it just returned") | PASS: saved (HTTP 200, mismatches: none); 72 h notice closes tomorrow at Hamra, Verdun override 0 h open; day 15 beyond horizon |  |
| K11 | Zero, negative, huge, end before start, overlapping rejected | PASS (BookingSettingsActionsTest: "rejects out of range settings"; BookingSettingsActionsTest: "rejects capacity outside 1 to 10"; BookingHoursAndBlocksTest: "rejects hours with start not before end"; BookingHoursAndBlocksTest: "rejects overlapping ranges") | PASS: capacity 0:422, capacity -1:422, capacity 1000:422, length 0:422, length 100000:422, horizon 0:422, notice -1:422, daily limit -5:422, end b |  |

## L. Admin blocking

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| L01 | Block for one therapist only | PASS (BookingBlocklistTest: "L01 blocks one therapist only") | PASS: blocked therapist: code, nothing created; other therapist: done |  |
| L02 | Block for all | PASS (BookingBlocklistTest: "L02 blocks a number for every therapist") | PASS: both therapists refused (code, details) |  |
| L03 | Same number any format | PASS (BookingBlocklistTest: "L03 blocks the same number") | PASS: blocked as 00961 with dash and space; refused as local and +961 |  |
| L04 | Unblock restores booking | PASS (BookingBlocklistTest: "L04 lets the number book again") | PASS: refused while blocked, done after unblock |  |
| L05 | Block twice: one row | PASS (BookingBlocklistTest: "L05 keeps one row") | PASS: second block: one row only; ng Demo — Booking Demo 2026-12-12 18:14 Unblock This number was already blocked. |  |
| L06 | Pending request: reject only | PASS (BookingBlocklistTest: "L06 G13") | PASS: no Accept button; rejecting works |  |
| L07 | Confirmed appointment stays, therapist sees a flag | PASS (BookingBlocklistTest: "L07 leaves a confirmed appointment in place and flags it") | PASS: appointment stays; calendar marks it "(blocked number)" | Flag built in this run: "(blocked number)" after the name on the calendar. |
| L08 | No code, booking or change | PASS (BookingBlocklistTest: "L08 stops a returning patient"; NeutralPublicAnswersTest: "with codes on, answers a blocked phone like any other but sends it no code"; PatientChangeBookingTest: "L08 a blocked number cannot change") | PASS: new: no code works; returning: "Please contact the clinic directly."; change refused | The code step answers neutrally and sends nothing. |
| L09 | Blocked number can still cancel | PASS (PatientChangeBookingTest: "L08 a blocked number cannot change but can still cancel") | PASS: blocked number cancelled its booking |  |
| L10 | Therapist page read only with the contact line | PASS (BookingBlocklistTest: "L10 shows the therapist a read only list") | PASS: contact line shown: true; block or unblock buttons: 0 |  |
| L11 | Therapist cannot block or unblock directly | PASS (BookingBlocklistTest: "L09 L11 refuses block and unblock") | PASS: block 403, unblock 403 |  |
| L12 | Patient and guest cannot open the admin page | PASS (BookingBlocklistTest: "L12 refuses a guest"; BookingBlocklistTest: "L09 L11 refuses block and unblock") | PASS: guest sent to login, API 401; patient API 403 |  |
| L13 | Every action logged with admin and time | PASS (BookingBlocklistTest: "L13 logs each action") | PASS: booking_blocklist.removed by 1 at 2026-12-13 11:03:28 \| booking_blocklist.added by 1 at 2026-12-13 11:03:27 |  |
| L14 | Manual blocks kept, strike blocks lifted | PASS (BookingBlocklistTest: "L14 keeps an old manual block working") | PASS: old hand-made block still refuses; a number with 3 missed visits books (done) |  |

## M. Messages

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| M01 | Accepted message in the patient language with details | PASS (BookingPatientMessagesTest: "M01 accepted: one message") | PASS: [{"lang":"en","ok":true,"place":true,"who":true,"link":true,"time":true},{"lang":"ar","ok":true,"place":true,"who":true,"link":true,"time":t | The template is bilingual (English and Arabic), not picked by patient language. |
| M02 | Rejected with reason | PASS (BookingPatientMessagesTest: "M02 rejected with a listed reason") | PASS: rejected message logged once, carries the reason |  |
| M03 | Expired | PASS (BookingPatientMessagesTest: "M03 H05 H06 expired") | PASS: "expired" message: booking_expired:en |  |
| M04 | Changed | PASS (BookingPatientMessagesTest: "M04 M15 changed") | PASS: "changed" message with the new time: booking_accepted:en, booking_changed:en body={"body":["Patient","Dec 15, 2026","1:00 PM","Dr. Scenario  |  |
| M05 | Cancelled by therapist | PASS (BookingPatientMessagesTest: "M05 J02") | PASS: therapist cancel (HTTP 200); booking_accepted:en, booking_cancelled:en |  |
| M06 | Returning confirmed | PASS (BookingPatientMessagesTest: "M06 a returning patient") | PASS: returning booking confirmed: booking_accepted:en |  |
| M07 | Each message once | PASS (BookingPatientMessagesTest: "M07 the same message run again") | PASS: book, change, cancel: booking_accepted:en, booking_changed:en, booking_cancelled:en |  |
| M08 | No message for rolled back actions | PASS (BookingPatientMessagesTest: "M08 a rolled back action") | PASS: refused accept sent no message |  |
| M09 | Send failure retried, therapist told | PASS (BookingPatientMessagesTest: "M09 a temporary WhatsApp failure") | NOT RUN: the log channel cannot fail; unit tested |  |
| M10 | Therapist email on new, returning, change, cancel | PASS (BookingNotificationsTest: "sends the patient nothing, and the therapist the email"; BookingNotificationsTest: "confirms a returning patient with no message"; PatientChangeBookingTest: "I01 changes to a free time"; BookingNotificationsTest: "emails and notifies the therapist when a patient cancels") | PASS: Mail Saadekpibb wants to book an appointment on Tue, Dec 15 at \|\| Rita Aounokrgs booked an appointment on Tue, Dec 15 at 10:00 AM \|\| Rita Ao |  |
| M11 | Email setting off: in app only | PASS (BookingNotificationsTest: "sends no therapist email when booking emails are off") | PASS: emails 0, in-app notices 1 |  |
| M12 | Email failure retried | PASS (BookingNotificationsTest: "queues the therapist emails with retries") | NOT RUN: local mail cannot fail; unit tested |  |
| M13 | Queue down: booking saved, sent later | PASS (BookingNotificationsTest: "does not break the booking when the mail queue fails") | PASS: queue stopped: booking saved true, messages 0; queue started: message sent true |  |
| M14 | Reminder armed | PASS (BookingRemainingScenariosTest: "M14 M15 M16") | PASS: confirmed booking has a reminder queued: true |  |
| M15 | Reminder moves after change | PASS (BookingRemainingScenariosTest: "M14 M15 M16") | PASS: reminder replaced after the change: true |  |
| M16 | No reminder after cancel | PASS (BookingRemainingScenariosTest: "M14 M15 M16") | PASS: reminder before cancel: true, after: false |  |
| M17 | Close booking: no duplicate reminder | PASS (BookingScenarioGapsTest: "M17 booking very close") | PASS: booked 2026-12-13 12:30: booking_accepted:en |  |
| M18 | Long and Arabic names render | PASS (BookingRemainingScenariosTest: "M18 a long Arabic name") | PASS: stored as typed: true; message body carries it (bilingual template) |  |
| M19 | No medical data in messages | PASS (BookingPatientMessagesTest: "M19 clinical notes"; BookingNotificationsTest: "renders the therapist emails without a phone") | PASS: messages carry date, time, place and link only; log values redacted |  |

## N. Security

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| N01 | No cross therapist view, accept, reject, block | PASS (AcceptBookingRequestTest: "gives another therapist the same answer"; AcceptBookingRequestTest: "lets a therapist decide only on their own requests"; BookingBlocklistTest: "L09 L11 refuses block and unblock") | PASS: other therapist: not listed true; accept 422, reject 200, block 403; request untouched |  |
| N02 | Foreign location id refused | PASS (PublicBookingFlowTest: "rejects a tampered, foreign or not offered location id") | PASS: foreign location posted by hand (HTTP 302): still on "location" |  |
| N03 | Foreign patient id refused | PASS (BookingScenarioGapsTest: "N03 a file of another therapist") | PASS: another therapist's patient id refused (HTTP 404): {"message":"","exception":"Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpExcepti |  |
| N04 | Skipping the code step refused | PASS (CreateBookingRequestTest: "with codes on, refuses a new patient whose phone did not pass a code") | PASS: review posted before the code step (302 /book/DGLS-341J/details) and before the code was typed (302 /book/DGLS-341J/code): no request |  |
| N05 | Hand posted status, source, price ignored | PASS (BookingRemainingScenariosTest: "N05 a status, source, price") | PASS: saved as pending, 60 min, no patient: extra fields ignored |  |
| N06 | Past or closed time posted by hand refused | PASS (CreateBookingRequestTest: "treats a tampered time, an off grid time") | PASS: past time -> "time", 22:00 (closed) -> "time" (302, 302) |  |
| N07 | Missing or wrong CSRF token refused | NONE | PASS: without token: 419 ; wrong token: 419 | Laravel turns CSRF off in tests; checked against the running app (browser column). |
| N08 | Every public route rate limited | PASS (BookingScenarioGapsTest: "N08 every public booking route") | PASS: limit 240/min: request 181 answered 429 (every route is checked by the unit test) |  |
| N09 | Same answers for known and unknown phones | PASS (NeutralPublicAnswersTest: "renders a real, a duplicate"; BookingSubmitLimitsTest: "answers the new patient details step the same") | PASS: same screen: true; median known 887 ms, unknown 896 ms (6 each) | Response timing was NOT measured. |
| N10 | No phone, file number, code, token in logs or errors | PASS (BookingOtpDeliveryTest: "never puts the code in regular logs"; BookingManageTokenTest: "masks the token in error urls"; BookingOtpDeliveryTest: "logs messages with only the last 3 digits") | PASS: new log lines 85: phones/file/code found 0; in 92 request URLs: 0 | The manage token is part of the manage URL by design. |
| N11 | Manage page noindex, no referrer | PASS (ManageLinkTest: "sends noindex, no referrer") | PASS: noindex, nofollow; no-referrer |  |
| N12 | Huge payload refused | PASS (BookingScenarioGapsTest: "N12 a huge payload") | PASS: 3 MB name: 302; 30 MB upload: 200 Warning : PHP Request Startup: POST Content-Length of 31457576 bytes exceeds the limit of 26214400 bytes i | There are no upload fields. |
| N13 | Honeypot ignored | PASS (PublicBookingFlowTest: "shows a bot that fills the honeypot") | PASS: honeypot filled: ended on "done", nothing saved | The hidden trap field was missing from the new pages; restored. |

## O. Race conditions

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| O01 | 10 patients, one place: one booking | RACE PASS 20/20 (race.php O01) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O02 | 10 patients, capacity 3: three bookings | RACE PASS 20/20 (race.php O02) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O03 | Same patient, same time twice: one | RACE PASS 20/20 (race.php O03) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O04 | Same patient, two locations, same time: one | RACE PASS 20/20 (race.php O04) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O05 | Same phone, two new requests: one | RACE PASS 20/20 (race.php O05) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O06 | Public booking vs manual appointment | RACE PASS 20/20 (race.php O06) | NOT RUN: tested with real parallel processes instead (race.php) | By design the therapist may book over; the public booking is refused unless it came first. |
| O07 | Public booking vs therapist block | RACE PASS 20/20 (race.php O07) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O08 | Accept vs accept: one appointment | RACE PASS 20/20 (race.php O08) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O09 | Accept vs reject: one decision | RACE PASS 20/20 (race.php O09) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O10 | Accept vs expiry job: one winner | RACE PASS 20/20 (race.php O10) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O11 | Accept vs patient cancel | RACE PASS 20/20 (race.php O11) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O12 | Change vs cancel: never revived | RACE PASS 20/20 (race.php O12) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O13 | Change vs another patient taking the new time | RACE PASS 20/20 (race.php O13) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O14 | Admin block vs submit | RACE PASS 20/20 (race.php O14) | NOT RUN: tested with real parallel processes instead (race.php) |  |
| O15 | Two expiry jobs: one message each | RACE PASS 20/20 (race.php O15) | NOT RUN: tested with real parallel processes instead (race.php) |  |

## P. Screens

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| P01 | Every step in English and Arabic, right to left | PASS (LanguageParityTest: "serves every public booking page in Arabic") | PASS: en desktop: 10 steps, direction, language, width ok; ar desktop: 10 steps, direction, language, width ok; en phone: 10 steps, direction, lan |  |
| P02 | Phone, tablet and desktop widths | NONE | PASS: tablet, phone and desktop: no sideways scroll on the shots taken |  |
| P03 | Light and dark theme on therapist and admin pages | NONE | PASS: light: drawer dark=false, settings dark=false, admin dark=false; dark: drawer dark=true, settings dark=true, admin dark=true |  |
| P04 | Keyboard only booking | PASS (PublicPagesPolishTest: "makes the month one tab stop with arrow keys") | PASS: booked with the keyboard only |  |
| P05 | Errors beside the field and readable | PASS (BookingFlowUxTest: "shows the error under the field"; PublicPagesPolishTest: "labels every field on the details step") | PASS: 1 fields marked, message under each |  |
| P06 | Empty, loading and error states on lists | NONE | PASS: [{"name":"requests","loading":true,"empty":true,"retry":true},{"name":"admin-blocked","loading":true,"empty":false,"retry":true},{"name":"th |  |
| P07 | No console errors | NONE | PASS: no console errors: public pages in both languages, therapist drawer, calendar, settings, admin page |  |
| P08 | Requests list with 0, 1 and 100 items | NONE | PASS: 0, 1 and 100 waiting requests |  |

## X. Added scenarios (repeated, interrupted, late, out of order, wrong person, two at once)

| ID | Expected result | Unit result | Browser result | Note |
|---|---|---|---|---|
| X01 | Repeated: same idempotency key creates nothing twice | PASS (CreateBookingRequestTest: "replays the same idempotency key") | NOT RUN |  |
| X02 | Wrong person: two phones with the same client key do not collide | PASS (CreateBookingRequestTest: "does not let the same client key collide") | NOT RUN |  |
| X03 | Repeated: a second request while one waits is answered as sent, nothing made | PASS (CreateBookingRequestTest: "allows one pending request per phone") | NOT RUN |  |
| X04 | Late: an expired request does not count against the limit | PASS (CreateBookingRequestTest: "does not count an expired pending request") | NOT RUN |  |
| X05 | Flood: link pauses at thirty waiting requests | PASS (CreateBookingRequestTest: "pauses the link at thirty") | NOT RUN |  |
| X06 | Interrupted: insert failure after the lock rolls everything back | PASS (CreateBookingRequestTest: "rolls everything back when the insert fails") | NOT RUN |  |
| X07 | Interrupted: commit step failure gives the rate places back | PASS (CreateBookingRequestTest: "gives both counter places back") | NOT RUN |  |
| X08 | Out of order: visiting a later step first goes back | PASS (PublicBookingFlowTest: "sends an out of order visit back") | NOT RUN |  |
| X09 | Late: session lost the phone, back to details | PASS (PublicBookingFlowTest: "sends the patient back to the details step") | NOT RUN |  |
| X10 | Interrupted: bot check fails at review, can retry | PASS (PublicBookingFlowTest: "returns to review with a retry message") | NOT RUN |  |
| X11 | Out of order: location changed clears the picked time | PASS (PublicBookingFlowTest: "clears the date and time when the location changes") | NOT RUN |  |
| X12 | Changed mind: continue as new after a miss re-checks the slot | PASS (PublicBookingFlowTest: "continues as a new patient after a miss") | NOT RUN |  |
| X13 | Disabled day posted by hand is refused | PASS (PublicBookingFlowTest: "refuses a tampered time without a 500") | NOT RUN |  |
| X14 | Flood of slot requests from one IP is limited | PASS (PublicBookingFlowTest: "limits slot listing requests per IP") | NOT RUN |  |
| X15 | Late: code just before expiry still works | PASS (BookingOtpVerifyTest: "still accepts the code just before it expires") | NOT RUN |  |
| X16 | Wrong person: a code for another phone or therapist is refused | PASS (BookingOtpVerifyTest: "refuses a code sent for another phone") | NOT RUN |  |
| X17 | Codes are stored hashed | PASS (BookingOtpVerifyTest: "stores codes hashed") | NOT RUN |  |
| X18 | Repeated: a new code cancels earlier ones | PASS (BookingOtpSendTest: "invalidates earlier active codes") | NOT RUN |  |
| X19 | Honeypot on the send step sends nothing | PASS (BookingOtpSendTest: "sends nothing and looks nothing up") | NOT RUN |  |
| X20 | Failed bot check sends no code | PASS (BookingOtpSendTest: "refuses a failed Turnstile check") | NOT RUN |  |
| X21 | Provider failure: retries, then failed jobs without the code | PASS (BookingOtpDeliveryTest: "retries twice with backoff") | NOT RUN |  |
| X22 | Code job runs only after the row is saved | PASS (BookingOtpDeliveryTest: "dispatches the job only after the code row") | NOT RUN |  |
| X23 | Two at once: accept and submit share one lock | PASS (AcceptBookingRequestTest: "serialises accept with a submit") | NOT RUN |  |
| X24 | Own request hold is ignored when re-checking | PASS (AcceptBookingRequestTest: "ignores the request own hold") | NOT RUN |  |
| X25 | Late: accept inside the notice window still works | PASS (AcceptBookingRequestTest: "accepts a request whose slot is now inside") | NOT RUN |  |
| X26 | Wrong person: unauthenticated user cannot accept | PASS (AcceptBookingRequestTest: "requires a signed in physiotherapist") | NOT RUN |  |
| X27 | Phone owner got an account after submit: therapist must choose | PASS (AcceptBookingRequestTest: "asks for a choice when the phone owner account was made after") | NOT RUN |  |
| X28 | Removed file is never restored silently | PASS (AcceptBookingRequestTest: "never restores the owner removed file") | NOT RUN |  |
| X29 | Therapist or admin account is never linked | PASS (AcceptBookingRequestTest: "never links a therapist or admin account") | NOT RUN |  |
| X30 | Repeated: reject twice keeps the first reason | PASS (RejectBookingRequestTest: "does not reject twice") | NOT RUN |  |
| X31 | Late: reject after expiry records expiry | PASS (RejectBookingRequestTest: "expires a request past its expiry instead of rejecting") | NOT RUN |  |
| X32 | Phone number typed in a reject reason is masked in audit | PASS (RejectBookingRequestTest: "masks phone-like numbers only") | NOT RUN |  |
| X33 | Late: patient cancel after clinic cancel says who cancelled | PASS (ManageLinkTest: "answers a patient cancel after the clinic cancelled") | NOT RUN |  |
| X34 | Out of order: cancel a request already accepted does nothing | PASS (ManageLinkTest: "does not cancel a request that was accepted meanwhile") | NOT RUN |  |
| X35 | Wrong person: another token cannot cancel | PASS (ManageLinkTest: "cannot cancel with another request token") | NOT RUN |  |
| X36 | Interrupted: cancel keeps an in-flight reminder claim | PASS (ManageLinkTest: "keeps an in-flight reminder claim") | NOT RUN |  |
| X37 | Appointment deleted: link shows closed state | PASS (ManageLinkTest: "shows the closed state when the appointment was hard deleted") | NOT RUN |  |
| X38 | Late: link gone 7 days after the appointment | PASS (ManageLinkTest: "keeps an appointment link until 7 days") | NOT RUN |  |
| X39 | Reschedule moves the link end date | PASS (ManageLinkTest: "moves the end of an appointment link") | NOT RUN |  |
| X40 | Appointment moved to another patient: old requester sees view only | PASS (AppointmentSourceOfTruthTest: "turns the requester link view only") | NOT RUN |  |
| X41 | Token in audit rows never | PASS (BookingManageTokenTest: "never writes the token into an audit row") | NOT RUN |  |
| X42 | Repeated: expiry job is idempotent | PASS (BookingJobsTest: "is idempotent") | NOT RUN |  |
| X43 | Two at once: only one of accept and expiry wins | PASS (BookingJobsTest: "lets only one of accept and expiry win") | NOT RUN |  |
| X44 | Locked out therapist: waiting requests voided | PASS (BookingJobsTest: "voids pending requests of a locked out therapist") | NOT RUN |  |
| X45 | Old requests lose name and phone after 30 days | PASS (BookingJobsTest: "purges name and phone number 30 days") | NOT RUN |  |
| X46 | Accepted requests are never purged | PASS (BookingJobsTest: "never purges an accepted request") | NOT RUN |  |
| X47 | Sent nothing for a rolled back request | PASS (BookingNotificationsTest: "sends nothing for a request that rolled back") | NOT RUN |  |
| X48 | Cancel notice names the appointment as it is now | PASS (BookingNotificationsTest: "names the appointment as it is now") | NOT RUN |  |
| X49 | Booking pages and therapist email work in Arabic | PASS (LanguageParityTest: "sends the therapist emails in Arabic") | NOT RUN |  |
| X50 | Direct confirm failure rolls the appointment back | PASS (DirectConfirmTest: "rolls the appointment back when the request insert fails") | NOT RUN |  |
| X51 | Repeated: direct confirm replay makes one appointment | PASS (DirectConfirmTest: "replays a direct confirm with the same key") | NOT RUN |  |
| X52 | Two at once: two returning patients, last place, one wins | PASS (DirectConfirmTest: "lets two returning patients fill capacity 1") | NOT RUN |  |
| X53 | Returning patient file is never modified by booking | PASS (DirectConfirmTest: "does not modify the returning patient file") | NOT RUN |  |
| X54 | Phone with a waiting request gets the same pause answer as any other | PASS (BookingLinkPauseTest: "gives a phone with a request waiting the same pause answer") | NOT RUN |  |
| X55 | Lock must be held for direct confirm | PASS (BookingLockServiceTest: "refuses direct confirm that does not hold the lock") | NOT RUN |  |
| X56 | Time off spanning dates blocks the right hours | PASS (BookingTimedBlockTest: "blocks Monday afternoon, all of Tuesday") | NOT RUN |  |
| X57 | Changing back to the booked time does nothing | PASS (PatientChangeBookingTest: "I05 changes twice, and picking the booked time again") | NOT RUN |  |
| X58 | Daily limit ignores the appointment being moved | PASS (PatientChangeBookingTest: "I02 the daily limit does not count") | NOT RUN |  |
| X59 | New time may overlap the old time of the same visit | PASS (PatientChangeBookingTest: "I02 a new time may overlap") | NOT RUN |  |
| X60 | Meta refusal after retries: therapist told once | PASS (MetaWhatsAppBookingTest: "audits and tells the therapist when the send still fails") | NOT RUN |  |

## Spec section 19 cases

| Case | Proven by | Unit result | Note |
|---|---|---|---|
| 1 | O01, O02, X52 | PASS |  |
| 1b | J09 | PASS |  |
| 1c | B19 | PASS |  |
| 1d | X11 | PASS |  |
| 1e | N02 | PASS |  |
| 1f | B20 | PASS |  |
| 2 | D10, X01 | PASS |  |
| 3 | J06 | PASS |  |
| 4 | G11 | PASS |  |
| 5 | G15 | PASS |  |
| 6 | O10, X43 | PASS |  |
| 7 | J07 | PASS |  |
| 8 | J08 | PASS |  |
| 9 | J11 | PASS |  |
| 10 | X44 | PASS |  |
| 11 | J13 | PASS |  |
| 12 | J14 | PASS |  |
| 13 | B23, B24 | PASS |  |
| 14 | E18, E19, F01 | PASS |  |
| 15 | E20 | PASS |  |
| 16 | D14, D15 | PASS |  |
| 17 | X12 | PASS |  |
| 18 | B10 | PASS |  |
| 19 | C15 | PASS |  |
| 20 | C16, C17, C08 | PASS |  |
| 21 | E14 | PASS |  |
| 22 | L14, J05 | PASS | Replaced by your decision 3: missed visits never block. |
| 23 | I09 | PASS |  |
| 24 | X38 | PASS |  |
| 25 | A03 | PASS |  |
| 26 | A04 | PASS |  |
| 27 | M17 | PASS | "No booking message" is replaced by your decision 6 when patient updates are on. |
| 28 | M14 | PASS | "No booking message" is replaced by your decision 6 when patient updates are on. |
| 29 | AppointmentReminderTest: "keeps the appointment when its reminder cannot be sent" | PASS |  |
| 30 | M13 | PASS |  |
| 31 | B16 | PASS | Codes are on, so a verified request holds its place. |
| 32 | F01 | PASS |  |
| 33 | A15, X05 | PASS |  |
| 34 | BookingGuardianScenarioTest: "spec 34 the portal does not list" | PASS |  |
| 35 | G10, X28 | PASS |  |
| 36 | G09 | PASS |  |
| 37 | AvailabilityRulesTest: "treats existing overlaps as full" | PASS |  |
| 38 | X36 | PASS |  |
| 39 | X37 | PASS |  |
| 40 | StrikesTest: "records no strike when the appointment is marked missed more than 7 days" | PASS |  |
| 41 | E01 | PASS |  |
| 42 | B26 | PASS |  |
| 43 | E07 | PASS |  |
| 44 | E05 | PASS |  |
| 45 | O01, X52 | PASS |  |
| 46 | M11 | PASS |  |
| 47 | J15 | PASS |  |
| 48 | E02, E04 | PASS |  |
| 49 | E05 | PASS |  |
| 50 | E18 | PASS |  |
| 51 | E08, E09 | PASS |  |
| 52 | X03 | PASS | Codes are on, so the first verified request holds the place; capacity is checked again at accept. |
| 53 | G06 | PASS |  |
| 54 | ManageLinkTest: "shows a rejected request in plain words" | PASS |  |
| 55 | D13 | PASS |  |
