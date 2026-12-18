# Patient portal mobile UX review

18 December 2026 · TheraLink · [Illustrated report](patient-portal-mobile-ux-review.pdf)

**Fix booking recovery, family identity and lost profile edits first. Each can leave a patient unsure who an action affects or whether it succeeded.**

Keep the simple bottom navigation, generous 48 px treatment actions, 16 px profile fields and mirrored Arabic layout. The main problems appear inside individual tasks and when data changes.

## Priority order

Start with 01, 25 and 26. Treat the selected person and unsaved draft as separate from refreshed API tokens. Then resolve 04–08 and 13–14 before testing the complete booking and family journeys. Correct the case status in 19 alongside that work.

P1 covers task failure, wrong-person risk, lost work or unreadable critical information. P2 covers substantial friction or accessibility issues. P3 covers clarity and polish. Finding numbers match the PDF.

|Priority|Count|Findings|
|---|---:|---|
|P1|18|01, 02, 03, 04, 05, 06, 07, 08, 13, 14, 16, 19, 25, 26, 31, 34, 37, 40|
|P2|21|09, 10, 11, 12, 15, 17, 20, 22, 23, 27, 28, 29, 30, 32, 33, 35, 36, 38, 39, 41, 42|
|P3|3|18, 21, 24|

## Method and limits

**Scope**  All six /patient-dashboard routes plus selected login, recovery, activation, public booking and management screens.

**Browser**  72 Chromium touch renders with synthetic data. English widths were 320, 360, 375, 390, 430, 768, 844 landscape and 1440 px. Arabic widths were 320, 360 and 390. English dark ran at 390.

**Evidence**  Browser indicates a rendered observation, Replay a simulated scenario, Scan an axe-core finding checked against the UI or code and Review a source-based judgment. Physical devices, assistive technologies, delivery, PDF exports and live transactions remain unverified.

**Refresh tests**  The Laravel encrypter returned different strings for the same input. Replays varied IDs accordingly. Base fixtures used stable IDs. PHP 8.3.6 fell below the required 8.4.1, so the UI used mocked endpoints.

**Review criteria**  UI UX Pro Max informed the review. The 44–48 CSS px tap area is a usability goal. Scans covered six routes at 390 px in default and dark themes. This review does not certify compliance.

**Verification**  The production frontend build and 73 tests across nine relevant Vitest files passed. Add browser regression tests for layout and refresh behavior.

## Refresh and recovery · Booking can disappear

### 01 · P1 · The form vanishes when refreshed IDs change

**Replay**  Pick a time and return a slot-taken warning. The app refreshes the available choices. With a fresh encrypted ID for the same therapist, the saved selection no longer matches. Both the form and warning disappeared. The shell and old bookings remained.

- [ ] Give each option a stable opaque UI key and submit the latest server token. Keep the outcome outside the conditional form. After a refresh, retain valid choices and show how to select a replacement.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:92-104,185,298`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L92) · [`resources/js/spa/lib/api/patient/booking.ts:130-169`](../resources/js/spa/lib/api/patient/booking.ts#L130) · [`app/Http/Resources/Patient/Booking/BookingOptionsResource.php:37-48`](../app/Http/Resources/Patient/Booking/BookingOptionsResource.php#L37)

### 02 · P1 · A slow response says there are no appointments

**Replay**  Delay the days response by 3.5 seconds. While waiting, patients are told no times exist in the coming weeks and to contact the clinic. The day picker then appears.

- [ ] Show “Checking available days…” during the first request. Only show the no-days message after a successful empty response. Announce the result once.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:102-106,244-252`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L102)

### 03 · P1 · An empty day leaves patients at a dead end

**Replay**  Return zero slots for a selected day. The form ends at the day picker and jumps to existing bookings. Loading and a genuinely empty result look the same.

- [ ] Distinguish loading, error and no times left. Offer “Choose another day” or the next available day. The change-time dialog already has an empty message to reuse.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:269-290`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L269) · [`resources/js/spa/components/patient/ChangeBookingModal.tsx:87-105`](../resources/js/spa/components/patient/ChangeBookingModal.tsx#L87)

## Appointment management · A booking needs its own card

### 04 · P1 · Action buttons squeeze out the patient and clinic

**Browser**  At 320 px the confirmed row left about 28 px for its text. “For Karim Haddad” became “For Ka…”. At 390 px the clinic was still hidden and AM wrapped onto a separate line.

- [ ] Stack the complete date, time, patient, therapist and clinic above the actions. Use one full-width row of actions where space permits. Keep patient and appointment details visible at 320 px.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:316-350`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L316) · [`resources/js/spa/components/common/List.tsx:55-63`](../resources/js/spa/components/common/List.tsx#L55)

### 05 · P1 · The reason a booking failed is cut off

**Browser**  The English “Not confirmed” message is a single badge. Its action text disappears at the edge of the list from 320 through 430 px. The 390 px test gave the list 324 px for 390 px of content. The document itself passed a horizontal scroll check.

- [ ] Use a short status badge and a separate wrapping sentence with the next action. Test Arabic at 320 px and every terminal status. Remove duplicate text when the time is absent.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:318-328`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L318) · [`resources/js/spa/components/common/List.tsx:14`](../resources/js/spa/components/common/List.tsx#L14) · [`lang/en/booking_portal.php:39-49`](../lang/en/booking_portal.php#L39)

### 06 · P1 · Cancellation asks patients to choose between two “Cancel” buttons

**Browser**  The dialog says “Cancel” and “Cancel appointment”. It omits the person, time and clinic. A caregiver has to remember the partly hidden row behind the dialog.

- [ ] Show “Cancel Karim’s appointment?” with the time, therapist and location. Use “Keep appointment” and “Cancel appointment”. Apply the same distinction to pending requests. Give both buttons at least 44 px of height.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:369-386`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L369) · [`lang/en/booking_portal.php:50-56`](../lang/en/booking_portal.php#L50)

## Booking choices and consent · Choosing the right appointment

### 07 · P1 · Consent survives a change of patient or therapist

**Replay**  Select a slot, agree, then change the patient. The box stays checked. Switch therapist and pick another slot. Consent is still checked. Changing the patient alone also leaves the previous result and submission key in state.

- [ ] Reset consent, previous outcome and submission key whenever the person, clinic or policy changes. Confirm the submitted details still match what the patient reviewed.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:109-138,205,223-234,291`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L109)

### 08 · P1 · The appointment can be for someone the patient never chose

**Review**  The form preselects the first therapist, patient and location. With a single eligible file the patient’s name is omitted. The submit area shows no review of who, where and when. Even a single file could belong to a dependent.

- [ ] When multiple people qualify, require a choice. Always show the person’s name. Place a compact summary above confirmation and repeat the name in the success dialog.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:92-98,203-219,289-296`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L92) · [`resources/js/spa/components/common/SavedBookingDialog.tsx:36-44`](../resources/js/spa/components/common/SavedBookingDialog.tsx#L36)

### 09 · P2 · The cancellation agreement has no policy details

**Browser**  The portal requests agreement with no cutoff or link. It also lets the patient submit unchecked. The server can then return an English-only consent error. The public review screen already explains the cutoff.

- [ ] Show the clinic’s actual cutoff beside the checkbox. On an unchecked submission, focus it, explain the requirement in the selected language and avoid a network request.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:289-298`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L289) · [`app/Domains/Booking/Actions/CreateBookingRequestAction.php:615-616`](../app/Domains/Booking/Actions/CreateBookingRequestAction.php#L615) · [`resources/js/spa/components/booking/screens/ReviewScreen.tsx:39-49`](../resources/js/spa/components/booking/screens/ReviewScreen.tsx#L39)

## Controls and feedback · Changing a time on a phone

### 10 · P2 · Save appears available before a time is chosen

**Replay**  Open Change time. Tap “Save the new time” without a day. The enabled button returns silently. Even after selecting a day, available slots load with no busy indicator.

- [ ] Disable Save until a valid new time is selected and explain what is missing. Show a loading state. Present the original and proposed appointments together with the person’s name.

[`resources/js/spa/components/patient/ChangeBookingModal.tsx:24-39,46-105`](../resources/js/spa/components/patient/ChangeBookingModal.tsx#L24)

### 11 · P2 · Time choices are too dense for reliable one-handed use

**Browser**  At 390 px, a time measured 79 × 32 px with a 4 px gap. The day select was 36 px high with 14 px text. The opening form also repeats “Book an appointment” twice before the first choice.

- [ ] Use a wrapping two- or three-column grid with 44–48 px rows, 8 px gaps and visible selected state. Give selects 16 px text. Keep one page title and label the form by its next step.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:155-160,185-188,250-287`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L155) · [`resources/js/spa/components/common/SegmentedControl.tsx:52-88`](../resources/js/spa/components/common/SegmentedControl.tsx#L52)

### 12 · P2 · The form can change while a booking is being sent

**Review**  Only the confirmation button reflects the pending request. The patient, location, date and consent remain editable. The earlier request can complete and clear a newly selected time or show its result against different choices.

- [ ] Lock the submitted controls while posting, keep a visible summary and show “Sending…”. Apply the result only to the submitted selection and give a recoverable retry on failure.

[`resources/js/spa/pages/patient/BookAppointmentPage.tsx:120-141,189-227,251-295`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L120)

## Guardian accounts · Whose treatment is this?

### 13 · P1 · A single name labels a mixed family dashboard

**Replay**  Home shows a banner naming Karim using the first dependent. Its underlying list contains the viewer and linked dependents. Two files at the same therapist produced indistinguishable patient identities. The detail pages also lack a patient label.

- [ ] Filter the entire journey by the selected person or label every card with its owner. Keep that name on cases, sessions, permission decisions and exports. Test a parent and two children at the same practice.

[`app/Http/Resources/Patient/Home/PatientHomeResource.php:43-63,79-93`](../app/Http/Resources/Patient/Home/PatientHomeResource.php#L43) · [`resources/js/spa/pages/patient/HomePage.tsx:89-95,153-161`](../resources/js/spa/pages/patient/HomePage.tsx#L89) · [`resources/js/spa/components/patient/therapist/TherapistDetailView.tsx:69-88`](../resources/js/spa/components/patient/therapist/TherapistDetailView.tsx#L69)

### 14 · P1 · Decline removes access without explaining the decision

**Review**  The pending card says “Approve” and “Decline” without explaining what changes. A tap immediately sends the decision. Declined relationships are filtered out, leaving no recovery route on this page.

- [ ] Name the patient, therapist and reports affected. Explain who will see what. Confirm decline with a clear way to keep access, then give instructions for requesting access again.

[`resources/js/spa/components/patient/components/HomeTherapistCard.tsx:81-89,128-138`](../resources/js/spa/components/patient/components/HomeTherapistCard.tsx#L81) · [`resources/js/spa/pages/patient/HomePage.tsx:156-161`](../resources/js/spa/pages/patient/HomePage.tsx#L156) · [`app/Http/Resources/Patient/Home/PatientHomeResource.php:59-61`](../app/Http/Resources/Patient/Home/PatientHomeResource.php#L59)

### 15 · P2 · The therapist count can disagree with the care team

**Review**  The count includes all visible patient files, including declined rows. Cards exclude declined rows. A family with two files at the same therapist can see “2 Therapists”. If all are declined, the empty state suggests a therapist has yet to share reports.

- [ ] Count unique therapists in the selected scope. Distinguish a declined relationship, pending approval and a first visit. Replace disabled “Expired” or “Awaiting access” buttons with status text and a recovery action.

[`app/Http/Resources/Patient/Home/PatientHomeResource.php:54-63`](../app/Http/Resources/Patient/Home/PatientHomeResource.php#L54) · [`resources/js/spa/pages/patient/HomePage.tsx:165-181`](../resources/js/spa/pages/patient/HomePage.tsx#L165) · [`resources/js/spa/components/patient/components/HomeTherapistCard.tsx:133-139`](../resources/js/spa/components/patient/components/HomeTherapistCard.tsx#L133)

## Home and navigation · Make the next task easy to find

### 16 · P1 · Existing bookings can lose their only entry point

**Review**  The portal links to bookings through “Book an appointment” on Home. The link requires a currently bookable therapist. Existing bookings are queried separately. If the last clinic stops taking new bookings, a patient with history can lose the navigation path.

- [ ] While the feature is enabled, provide an Appointments destination with upcoming visits and request status first. Gate only the new booking action. Keep existing rows available if the options request fails.

[`app/Http/Controllers/Api/Patient/PatientHomeController.php:75-83`](../app/Http/Controllers/Api/Patient/PatientHomeController.php#L75) · [`app/Core/Spa/SpaShellBuilder.php:328-337`](../app/Core/Spa/SpaShellBuilder.php#L328) · [`resources/js/spa/pages/patient/BookAppointmentPage.tsx:163-174,304-315`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L163)

### 17 · P2 · Exercises take three actions and a long scroll

**Browser**  From Home, open treatment, choose a case and find Exercises below the chart. At 390 × 844 the first Exercises button began at y = 936. At 320 × 568 it began at y = 956. Patients repeating a daily task must rediscover it.

- [ ] Put “Latest exercises” on the active case and a shortcut on Home when access permits. Include the patient, session date and therapist. Keep the full chart and older sessions available below it.

[`resources/js/spa/pages/patient/HomePage.tsx:124-164`](../resources/js/spa/pages/patient/HomePage.tsx#L124) · [`resources/js/spa/pages/patient/CaseDetailPage.tsx:169-207`](../resources/js/spa/pages/patient/CaseDetailPage.tsx#L169) · [`resources/js/spa/components/patient/components/CaseSessionCards.tsx:27-60`](../resources/js/spa/components/patient/components/CaseSessionCards.tsx#L27)

### 18 · P3 · Home emphasizes counts with no destination

**Browser**  Therapists, “With active care” and Files occupy a prominent block. None opens anything. The navigation calls this page Treatment, the breadcrumb calls it Home and the main heading says Your treatment.

- [ ] Lead with the next appointment, latest exercise and outstanding decisions. Reduce the counts or link them to usable filtered records. Use one name for the same destination across the portal.

[`resources/js/spa/pages/patient/HomePage.tsx:126-147,187-195`](../resources/js/spa/pages/patient/HomePage.tsx#L126) · [`resources/js/spa/shells/patient/PatientMobileNav.tsx:13-29`](../resources/js/spa/shells/patient/PatientMobileNav.tsx#L13) · [`resources/js/spa/shells/patient/nav.ts:13-22`](../resources/js/spa/shells/patient/nav.ts#L13)

## Cases and reports · Keep treatment status accurate

### 19 · P1 · On-hold cases appear closed and offer an unavailable report

**Replay**  An on-hold case appears in Past treatment with “Closed —”. Opening it offers a case report. The domain defines on hold as open, and the export endpoint requires a closed case. The existing therapist test explicitly preserves the wrong label.

- [ ] Handle all three statuses. Keep on-hold cases in current care with a visible “On hold” badge. Only closed cases should show an end date or case report. Update the test expectation.

[`resources/js/spa/components/patient/therapist/TherapistDetailView.tsx:121`](../resources/js/spa/components/patient/therapist/TherapistDetailView.tsx#L121) · [`resources/js/spa/components/patient/therapist/TherapistCaseCard.tsx:12-28`](../resources/js/spa/components/patient/therapist/TherapistCaseCard.tsx#L12) · [`resources/js/spa/pages/patient/CaseDetailPage.tsx:58-67,189-198`](../resources/js/spa/pages/patient/CaseDetailPage.tsx#L58) · [`app/Domains/Injuries/Enums/CaseStatus.php:7-29`](../app/Domains/Injuries/Enums/CaseStatus.php#L7) · [`app/Http/Controllers/Api/Patient/PatientExportsController.php:24-30`](../app/Http/Controllers/Api/Patient/PatientExportsController.php#L24)

### 20 · P2 · “Download PDF” starts a background job

**Review**  View report opens an inline PDF. Download PDF starts a queue and the file arrives in Notifications. After the toast disappears there is no persistent progress or link beside the session. A repeat tap can return “already in progress”.

- [ ] Use “Prepare PDF”, then show “Preparing” and “Open in Notifications” for that session. Preserve the state through navigation and explain failures. Keep View report for immediate reading.

[`resources/js/spa/components/patient/components/CaseSessionHistory.tsx:70-102`](../resources/js/spa/components/patient/components/CaseSessionHistory.tsx#L70) · [`resources/js/spa/lib/api/patient/cases.ts:107-127`](../resources/js/spa/lib/api/patient/cases.ts#L107) · [`app/Http/Controllers/Exports/PatientReportViewController.php:18-40`](../app/Http/Controllers/Exports/PatientReportViewController.php#L18)

### 21 · P3 · Contact therapist can open an empty section

**Replay**  With phone and email both absent, the contact disclosure still appears and opens to empty space on the therapist page. The Home card uses the same condition for its children only.

- [ ] Render contact controls only when a valid method exists. If contact is needed for a booking problem, provide a working clinic contact or an explicit unavailable message.

[`resources/js/spa/components/patient/therapist/TherapistDetailView.tsx:89-104`](../resources/js/spa/components/patient/therapist/TherapistDetailView.tsx#L89) · [`resources/js/spa/components/patient/components/HomeTherapistCard.tsx:58-78`](../resources/js/spa/components/patient/components/HomeTherapistCard.tsx#L58)

## Session history · Reading progress and exercises

### 22 · P2 · A failed exercise lookup looks like a connection problem

**Replay**  With a 2.1-second delay, the tapped button showed no loading state. Other taps were ignored. A simulated 404 produced a generic connection toast and a rejected promise. The dialog’s retry state never opened on that first failure.

- [ ] Open the dialog immediately with a loading state, or mark that session busy. Catch the request failure, distinguish unavailable content from offline status and offer retry in context.

[`resources/js/spa/pages/patient/CaseDetailPage.tsx:84-101,204-215`](../resources/js/spa/pages/patient/CaseDetailPage.tsx#L84) · [`resources/js/spa/pages/patient/components/CaseExercisesModal.tsx:154-176`](../resources/js/spa/pages/patient/components/CaseExercisesModal.tsx#L154) · [`resources/js/spa/lib/api/patient/cases.ts:85-104`](../resources/js/spa/lib/api/patient/cases.ts#L85)

### 23 · P2 · Pain values depend on interpreting the chart

**Browser**  The two series use the same shape in different colors. The chart’s accessible name describes its subject but provides no data. Session cards have an unlabeled colored dot. A patient cannot read exact before and after values as text.

- [ ] Add a sentence like “Latest session · 4 before, 3 after” and an expandable data table. Use distinct line styles or markers. Explain or remove the dot. Keep missing values explicit.

[`resources/js/spa/components/patient/components/CasePainChartCard.tsx:34-47`](../resources/js/spa/components/patient/components/CasePainChartCard.tsx#L34) · [`resources/js/spa/components/patient/components/CaseSessionCards.tsx:32-40`](../resources/js/spa/components/patient/components/CaseSessionCards.tsx#L32) · [`resources/js/spa/components/patient/casePainChart.ts`](../resources/js/spa/components/patient/casePainChart.ts)

### 24 · P3 · Session actions have a confusing reading order

**Review**  Exercises is the first visual button on mobile. The markup puts it after the report and download controls. Accessible button names repeat across sessions without a date or session number.

- [ ] Use the same DOM and visual order. Label each action with the session number or connect the group to its session heading. Verify the sequence with keyboard and screen reader navigation.

[`resources/js/spa/components/patient/components/CaseSessionHistory.tsx:70-102`](../resources/js/spa/components/patient/components/CaseSessionHistory.tsx#L70) · [`resources/js/spa/components/patient/caseClasses.ts:119-122`](../resources/js/spa/components/patient/caseClasses.ts#L119)

## Identity and draft state · Protect profile edits

### 25 · P1 · The active patient can have no selected indicator

**Replay**  With separately encoded IDs, both identity buttons reported aria-pressed=false while the first patient’s data was editable. The server encodes the selected person and the list entries separately. Text comparison cannot reliably identify the match.

- [ ] Send a server-computed selected flag or use one stable UI key per person. Require exactly one selected card and include the person’s name in the editable section and save confirmation.

[`resources/js/spa/components/patient/profile/IdentitySelector.tsx:22-27`](../resources/js/spa/components/patient/profile/IdentitySelector.tsx#L22) · [`app/Http/Resources/Patient/Profile/PatientProfileResource.php:67-80`](../app/Http/Resources/Patient/Profile/PatientProfileResource.php#L67)

### 26 · P1 · Changing reminders can discard an unsaved edit

**Replay**  Edit the first name without saving, then toggle reminders. The profile refetch returned a fresh token for the same patient. The form treated that token as a different selection and restored “Rana”, losing the change without warning.

- [ ] Track the stable identity and dirty fields independently. Update only untouched fields during a refresh. Test reminder saves, password changes and background refreshes with an active draft.

[`resources/js/spa/components/patient/profile/useProfileData.ts:29-40,63-68`](../resources/js/spa/components/patient/profile/useProfileData.ts#L29) · [`resources/js/spa/lib/api/patient/profile.ts:102-139`](../resources/js/spa/lib/api/patient/profile.ts#L102) · [`app/Core/Support/EncryptedId.php:10-14`](../app/Core/Support/EncryptedId.php#L10)

### 27 · P2 · Switching profile or language gives no draft warning

**Review**  The person buttons directly change selection. The language button reloads the document. Neither asks what to do with pending edits. On a long phone form, a patient can lose several screens of typing.

- [ ] Offer Save, Discard and Stay before leaving a dirty form. Preserve drafts in memory per person where appropriate. Keep passwords out of draft persistence.

[`resources/js/spa/components/patient/profile/ProfileScreen.tsx:30-53`](../resources/js/spa/components/patient/profile/ProfileScreen.tsx#L30) · [`resources/js/spa/components/patient/profile/useProfileData.ts:29-44`](../resources/js/spa/components/patient/profile/useProfileData.ts#L29) · [`resources/js/spa/shells/patient/PatientLocaleToggle.tsx:20-28`](../resources/js/spa/shells/patient/PatientLocaleToggle.tsx#L20)

## Profile fields and validation · Make forms recoverable

### 28 · P2 · Required fields become obvious only after submission

**Replay**  First and last name, birth date, gender and the patient’s own phone are required. The labels do not explain this. A 422 response left the first invalid name field 667 px above the viewport while focus was on the document body.

- [ ] Mark required fields consistently and expose the state programmatically. On failure, expand the relevant section, show a persistent linked summary, then focus the first error clear of the fixed bars.

[`resources/js/spa/components/patient/profile/IdentityCard.tsx:76-125`](../resources/js/spa/components/patient/profile/IdentityCard.tsx#L76) · [`resources/js/spa/components/patient/profile/useProfileData.ts:46-61`](../resources/js/spa/components/patient/profile/useProfileData.ts#L46) · [`app/Domains/Patients/Requests/UpdatePhysioPatientProfileRules.php:75-102`](../app/Domains/Patients/Requests/UpdatePhysioPatientProfileRules.php#L75)

### 29 · P2 · The nationality picker goes outside its card

**Browser**  At 320 px, the 288 px popup started at x = −9 in English and ended at x = 329 in Arabic. The card clips it. A failed search has no empty message. Escape moved focus to the body and reopening preserved the failed query.

- [ ] Size the menu to its actual container or use a phone sheet. Provide “No matches”, reset search, return focus and associate the label with the trigger. Test both the nationality and country pickers with an open keyboard.

[`resources/js/spa/components/patient/profile/profilePickerClasses.ts:52-58`](../resources/js/spa/components/patient/profile/profilePickerClasses.ts#L52) · [`resources/js/spa/components/patient/profile/FlagSelect.tsx:53-80,95-132,151-165`](../resources/js/spa/components/patient/profile/FlagSelect.tsx#L53) · [`resources/js/spa/components/patient/profile/ProfileCard.tsx:50-54`](../resources/js/spa/components/patient/profile/ProfileCard.tsx#L50)

### 30 · P2 · The least readable text helps identify the patient

**Scan**  The profile selector question and address hint were 11 px with 2.56 to 1 contrast on white. A selected role label measured 3.99 to 1 in the stable fixture. In dark mode, initials measured 1.19 to 1 and support links 3.92 to 1.

- [ ] Use a stronger secondary text color, aim for at least 4.5 to 1 for ordinary text, and increase instructions to 14–16 px. Give initials and their background paired colors for every theme.

[`resources/js/spa/components/patient/profile/profileGuardianClasses.ts:15-37`](../resources/js/spa/components/patient/profile/profileGuardianClasses.ts#L15) · [`resources/js/spa/components/patient/profile/BookingCodeCard.tsx:8-39`](../resources/js/spa/components/patient/profile/BookingCodeCard.tsx#L8) · [`resources/js/spa/styles/patient-tokens.css`](../resources/js/spa/styles/patient-tokens.css)

## Inbox · Read and act on notifications

### 31 · P1 · Unread previews nearly disappear in dark mode

**Scan**  The unread security preview measured 1.48 to 1. The active Notifications label measured 2.85 to 1 and Mark all as read measured 3.28 to 1. The dark override on the preview is limited to the physio panel.

- [ ] Use patient theme colors for unread text and selected navigation. Verify each active, unread and selected state against its own background. Retest actionable text at 4.5 to 1 or higher.

[`resources/js/spa/components/common/NotificationRow.tsx:77-90`](../resources/js/spa/components/common/NotificationRow.tsx#L77) · [`resources/js/spa/pages/shared/NotificationsPage.tsx:56-61,405-410`](../resources/js/spa/pages/shared/NotificationsPage.tsx#L56) · [`resources/js/spa/shells/patient/classes.ts:18,140-144`](../resources/js/spa/shells/patient/classes.ts#L18)

### 32 · P2 · Opening and selecting share one interactive row

**Scan**  A 20 × 20 px checkbox sits inside a row with role=button. The surrounding 44 px wrapper stops propagation without toggling. Axe flagged nested controls and target spacing. Every checkbox has the same name. The row handles Enter only.

- [ ] Make the checkbox and open button siblings. Give the label a full 44 px target and include the subject. Enable Space and Enter through a native button. Test that a selection never opens the notification.

[`resources/js/spa/components/common/NotificationRow.tsx:41-78`](../resources/js/spa/components/common/NotificationRow.tsx#L41) · [`resources/js/spa/pages/shared/NotificationsPage.tsx:569-574,598-612`](../resources/js/spa/pages/shared/NotificationsPage.tsx#L569)

### 33 · P2 · The phone inbox hides identifying context

**Browser**  The sender disappears on small screens. At 390 px the security subject had 166 px of space. At 320 px it read “New sign-in …”. The preview was clipped too. Two 32 px bulk-action buttons occupy space even before selection.

- [ ] Allow two lines for important subjects. Move the timestamp to a secondary line with the sender. Reveal selected-item actions only after selection and keep bulk actions easy to reach in the menu.

[`resources/js/spa/components/common/NotificationRow.tsx:68-93`](../resources/js/spa/components/common/NotificationRow.tsx#L68) · [`resources/js/spa/pages/shared/NotificationsPage.tsx:398-412,434-445`](../resources/js/spa/pages/shared/NotificationsPage.tsx#L398)

## Responsive layout and navigation · Adapt to how patients read

### 34 · P1 · Increasing text size pushes actions off screen

**Replay**  At a 360 px viewport with root font size set to 200%, the therapist view grew to 481 px and booking to 423 px. “View sessions & progress” extended beyond the right edge. This stress test models a larger text preference.

- [ ] Remove minimum content widths and nowrap on long actions. Let buttons grow in height. Simplify the mobile tagline as text grows. Check every destination at increased font sizes and browser zoom.

[`resources/js/spa/components/patient/therapist/classes.ts:30-31`](../resources/js/spa/components/patient/therapist/classes.ts#L30) · [`resources/js/spa/pages/patient/BookAppointmentPage.tsx:38-43`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L38) · [`resources/js/spa/shells/patient/classes.ts:140-144`](../resources/js/spa/shells/patient/classes.ts#L140)

### 35 · P2 · A landscape phone gets a desktop sidebar

**Browser**  At 844 × 390 the open sidebar used 240 px of width. Bottom navigation disappeared and the account details in the sidebar were truncated. The navigation layout depends on width, even for a short touch display.

- [ ] For short landscape screens, default to a compact rail or drawer with one accessible menu trigger. Recheck 768 px tablet and 844 px phone landscape with long names and Arabic.

[`resources/js/spa/shells/patient/classes.ts:25-45,140-144`](../resources/js/spa/shells/patient/classes.ts#L25) · [`resources/js/spa/shells/patient/usePatientSidebar.ts:15-26,46-70`](../resources/js/spa/shells/patient/usePatientSidebar.ts#L15)

### 36 · P2 · Screen readers lack a reliable jump to page content

**Scan**  Axe found no main landmark on all six routes. Five had duplicate banner landmarks. Home uses a paragraph for the care team heading and skips to level three for names.

- [ ] Put a single main element around the outlet, add a skip link and handle focus on route changes. Use level two headings for sections and reserve the banner for the application header.

[`resources/js/spa/shells/patient/PatientLayout.tsx:81-103`](../resources/js/spa/shells/patient/PatientLayout.tsx#L81) · [`resources/js/spa/components/patient/PatientPageHeader.tsx:26-48`](../resources/js/spa/components/patient/PatientPageHeader.tsx#L26) · [`resources/js/spa/pages/patient/HomePage.tsx:146-154`](../resources/js/spa/pages/patient/HomePage.tsx#L146)

## Shared account screens · Signing in and activating

### 37 · P1 · Arabic activation opens in English

**Browser**  The Arabic route displays English instructions, password labels and submit action in a right-to-left layout. The expired and already-used messages also contain English strings. Arabic password recovery is translated, making the transition especially abrupt.

- [ ] Translate the activation and error states, including hardcoded context. Check valid, expired and used links in Arabic. Keep the password inputs themselves suitable for mixed text.

[`lang/ar/account.php:9-28`](../lang/ar/account.php#L9) · [`resources/js/spa/pages/auth/AuthPages.tsx:294-332`](../resources/js/spa/pages/auth/AuthPages.tsx#L294)

### 38 · P2 · The sign-in screen looks like a staff tool

**Browser**  The dominant text reads “Therapist Management System”. Patients are mentioned in smaller copy. The phone example is clipped at 320 px, and “Contact your administrator” gives little guidance to a patient.

- [ ] Use “Sign in to TheraLink” as the shared heading. Put the allowed phone format in a persistent hint. Name the clinic as the support contact where that matches the activation process.

[`lang/en/account.php:48-69`](../lang/en/account.php#L48) · [`resources/js/spa/pages/auth/LoginPage.tsx`](../resources/js/spa/pages/auth/LoginPage.tsx)

### 39 · P2 · Activation uses smaller controls than login

**Browser**  The activation fields and button were about 36 px high. The patient must enter a new password twice without visible requirements. An expired link only tells them to ask the therapist for another.

- [ ] Align controls with the 44–48 px phone pattern, show actual password rules before typing and offer an actionable recovery path for expired invitations. Preserve password manager support.

[`resources/js/spa/pages/auth/AuthPages.tsx:294-332`](../resources/js/spa/pages/auth/AuthPages.tsx#L294) · [`resources/js/spa/components/common/Field.tsx`](../resources/js/spa/components/common/Field.tsx)

## Public booking and shared confirmation · Moving between portal and public links

### 40 · P1 · Two people can have identical booking choices

**Replay**  On the public returning-patient step, two reachable files with the same first name produced identical “Maya” buttons. A tap submits immediately. The matcher can also return a blank first name.

- [ ] Keep the minimum-disclosure design. Provide an approved distinguishing hint when names collide, a fallback for blank names and a clear way to go back or contact the clinic if uncertain.

[`app/Domains/Booking/Presentation/Screens/PatientScreen.php:35-51`](../app/Domains/Booking/Presentation/Screens/PatientScreen.php#L35) · [`app/Domains/Booking/Services/ReturningPatientMatcher.php:235-243`](../app/Domains/Booking/Services/ReturningPatientMatcher.php#L235) · [`resources/js/spa/components/booking/screens/PatientScreen.tsx:28-55`](../resources/js/spa/components/booking/screens/PatientScreen.tsx#L28)

### 41 · P2 · Finding the booking code interrupts the task

**Browser**  The public form directs patients to Profile with no shortcut. In the two-person 390 px profile, Copy was at y = 1785 after identity and password sections. The copy control measured 32 × 32 px and offers little feedback on failure.

- [ ] Provide a direct, authenticated route to the code with a safe return to booking. Put a shortcut near the top of Profile, clarify whose account owns it and provide manual copy instructions on failure.

[`resources/js/spa/components/booking/screens/DetailsScreen.tsx:478-505`](../resources/js/spa/components/booking/screens/DetailsScreen.tsx#L478) · [`resources/js/spa/components/patient/profile/ProfileScreen.tsx:39-67`](../resources/js/spa/components/patient/profile/ProfileScreen.tsx#L39) · [`resources/js/spa/components/common/BookingCodeValue.tsx:15-32`](../resources/js/spa/components/common/BookingCodeValue.tsx#L15)

### 42 · P2 · Saving the private booking link can fail silently

**Review**  The shared confirmation dialog catches clipboard failure without any visible status. A long link wraps across lines. Copy and Done measured about 36 px high, and the WhatsApp action was a small text link.

- [ ] Use a selectable read-only field and announce both success and failure. Offer full-height copy and save actions. Add a short explanation of what the private link allows and who should keep it.

[`resources/js/spa/components/common/SavedBookingDialog.tsx:16-46`](../resources/js/spa/components/common/SavedBookingDialog.tsx#L16) · [`resources/js/spa/pages/patient/BookAppointmentPage.tsx:354-365`](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L354)

## Acceptance checks

- [ ] **Booking continuity**  Return a fresh encrypted token for the same record after success, a conflict, cancellation and rescheduling. Keep the outcome visible. Check slow days, empty slots, a failed options call and a clinic that stopped accepting new requests.

- [ ] **Family records**  Use a guardian, two children, one therapist and duplicate first names. Verify one selected person, clearly owned reports, the intended patient at confirmation and fresh consent on every change of person or clinic.

- [ ] **Phone layout**  At 320, 360, 375, 390 and 430 px, read each full status, time, person and clinic without horizontal scrolling. Test long names, 200% text, an open keyboard, landscape, safe areas and both writing directions.

- [ ] **Profile recovery**  Leave an edit unsaved, change reminders and return from a background tab. Submit several invalid fields. Confirm the draft survives, errors are easy to reach and language or patient changes ask before discarding.

- [ ] **Care and downloads**  Exercise every case status, slow exercise lookup, unavailable file, pending export and ready notification. Check accessible pain values, retriable failures and a visible path back to the correct session.

- [ ] **Accessibility**  Use keyboard, VoiceOver on iPhone and TalkBack on Android. Check main landmarks, focus after navigation, target separation, readable dark previews and independent select and open controls in the inbox.
