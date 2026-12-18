# TheraLink · A phone-first patient portal

18 December 2026 · Research, proposed screens and implementation plan

[Printable study](patient-mobile-study.pdf) · [Screen designs · 20 pages](patient-mobile-screen-designs.pdf) · [Interactive prototype](patient-mobile-prototype.html) · [Original audit · 42 findings](patient-portal-mobile-ux-review.md) · [Illustrated audit](patient-portal-mobile-ux-review.pdf)

**Keep the existing web portal.** Give patients four persistent destinations on phones, **Home, Visits, Care and Profile**, with a labeled notification bell in the header. Lead Home with the person in care, their next confirmed online booking and a direct route to their exercises. Let patients complete booking, recovery and sensitive decisions in a focused sequence with a clear way back.

**Start with patient identity and booking recovery.** Styling a booking card cannot prevent the wrong family member being selected or a refresh wiping out consent context. Ship the safety fixes to the existing screens even if a redesign pilot takes longer. The proposed navigation can then build on dependable data.

This study covers the six patient dashboard routes, account entry and recovery, clinic booking links and private visit management. The phone-first design retains tablet and desktop access. Changes to clinician and administrator workflows are outside this scope. The designs and plan are proposals. The running application is unchanged.

## Try the design in five minutes

Open the [standalone HTML](patient-mobile-prototype.html) in a browser. On a phone, tap **Demo · All screens**. On a computer, use **Jump to a screen**. The menu starts each scenario with fresh sample data. Follow the screen buttons to retain state within a journey. Use the in-preview Back control. Switch languages in the header and change appearance in the menu or Profile.

| Start | Try | What to look for |
|---|---|---|
| [Home](patient-mobile-prototype.html#home) | Tap the name, choose Karim, open Visits, then Profile → Booking code | The visit belongs to Karim. The account code still belongs to Rana. |
| [Book a visit](patient-mobile-prototype.html#book) | Choose an eligible file, then Thursday. Try Tuesday at 10:30 AM, agree and confirm. Choose another time. | The empty day and lost slot have different messages. The clinic and person survive. Consent resets. |
| [Visit details](patient-mobile-prototype.html#visit) | Change the time, review, save, then open cancellation and keep the visit | The original time remains visible during the change. The safe exit names its effect. |
| [Exercises](patient-mobile-prototype.html#exercise) | Open both exercises, return to the list, view the report and prepare a PDF | The result returns through a notification associated with the person and session. |
| [Personal details](patient-mobile-prototype.html#edit) | Change the sample address, go back, stay and save | A draft survives the decision to continue editing. |
| [Sign in](patient-mobile-prototype.html#login) | Try recovery. Switch to Arabic during activation. Open the [expired invitation](patient-mobile-prototype.html#expired). | Each state explains how to continue. |
| [Public clinic link](patient-mobile-prototype.html#clinic) | Compare the new and returning paths. Try [matching first names](patient-mobile-prototype.html#ambiguous) separately. | The first path submits a request. The second requires a match. Ambiguous choices stop for help. |

The 44 menu entries include states as well as pages. The same prototype supports English, Arabic, light and dark. Examples use Beirut time and fictitious patients. Most fields are read-only. A copy action can place a sample value on the clipboard. There is no connection to a clinic, real authentication, message delivery, medical record, media player or PDF service. Date choices, verification, challenge screens, permissions, the 12-hour cutoff and job completion are illustrative. The menu, its reset behavior and the preview toolbar are design tools.

## Research and design decisions

### What the current portal shows

The [baseline audit](patient-portal-mobile-ux-review.md) records **18 P1, 21 P2 and 3 P3 findings**, with source references and evidence type. It used UI UX Pro Max, code review, 72 Chromium touch renders, accessibility scans and synthetic replies. PHP 8.3.6 was below this checkout’s required 8.4.1, so the browser exercised mocked endpoints. The results describe behaviors observed in the implementation. They do not establish how often patients encounter them.

| Baseline observation | Design response | Pilot check |
|---|---|---|
| Home can name one dependent over several people’s files. A refresh can leave both profile choices unselected. | Keep one selected person and identify the account owner separately. Repeat the person at decisions. | Each participant can name who will be affected before confirming. |
| At 390 px, visit actions truncate the patient, clinic and failure advice. A lost slot can remove the whole form. | One stacked summary and one Manage action. Keep the outcome above the remaining choices. | Recover from a lost time without starting over or reselecting the person. |
| At 390 × 844 the first Exercises button began 936 px down the case page, after navigation through the therapist. | Offer one tap from Home to the latest authorized exercise list. Also keep it near the top of the case. | The patient can open a specific exercise in two taps from Home when eligible. |
| At 360 px with double root text, therapist content grew to 481 px and booking to 423 px. | Let labels wrap, shift controls onto new lines, collapse time grids and simplify persistent bars. | No sideways page scrolling or unreachable actions. |
| In dark mode the unread security preview measured 1.48 to 1 contrast. Arabic activation displayed English instructions. | Use tested foreground and background pairs. Localize the whole account journey, including failure and recovery. | Read the notification and finish activation in each language and theme. |

### What external research changes

- **Make records and bookings easy to rediscover.** In a Lebanese tertiary-center survey of 428 MyChart users, 98% reported accessing records, 67% scheduling appointments and 76% using the app monthly or less. The sample was highly educated. These findings support visible, labeled routes and a usable first return after a gap. They cannot establish TheraLink’s usage mix. [El Yaman and colleagues, BMC Medical Informatics and Decision Making, 2023](https://link.springer.com/article/10.1186/s12911-023-02252-x).
- **Design for assisted use.** Interviews with 36 older patients and 16 caregivers in the US explored technology familiarity, access and concerns about portals. Use plain labels, explicit ownership and human help during recovery. Recruit locally to test whether this works for Arabic-speaking families. [Latulipe and colleagues, CHI](https://pmc.ncbi.nlm.nih.gov/articles/PMC4827765/).
- **Make acting for another person obvious.** The NHS App names the person being represented and provides a way back. Adapt that pattern as a visible profile selector and a named decision summary. It also gives upcoming appointments a dedicated entry. Keep TheraLink’s existing ability to reschedule while holding the original booking. [NHS family and carer access](https://www.nhs.uk/nhs-app/help/profile/family-and-carer-access/) and [NHS appointments](https://www.nhs.uk/nhs-app/help/appointments/managing-gp-appointments/).
- **Use a small number of stable destinations.** Apple recommends predictable labeled tabs. Android describes three to five primary destinations and adapting the navigation to available space. Four gives Visits and Care independent routes. A bell for account notifications frees a primary position. Test whether patients still find a ready report from a cold start. [Apple tab bars](https://developer.apple.com/design/human-interface-guidelines/tab-bars?changes=_5) and [Android layouts and navigation](https://developer.android.com/design/ui/mobile/guides/layout-and-content/layout-and-nav-patterns).
- **Make errors easy to repair.** Preserve entered information, put an error next to its field and link the error summary to that control. Support password managers and pasting a complete verification code. [NHS accessible design](https://service-manual.nhs.uk/accessibility/design) and [W3C accessible authentication](https://www.w3.org/WAI/WCAG22/Understanding/accessible-authentication-minimum.html).

These are design hypotheses. No TheraLink patients were interviewed, and no live usage analytics were supplied. Prioritizing phones follows the project brief. Validate the English labels **Visits** and **Care** against **Appointments** and **Treatment**, and test the corresponding Arabic labels with local readers.

## Screen architecture

| Destination | First phone view | Integration |
|---|---|---|
| **Home · الرئيسية** | Person, confirmed online booking, latest authorized exercises, pending decisions and relevant shortcuts. If nothing is scheduled, show the next useful action. | Keep the dashboard index. Load person-scoped summaries independently. |
| **Visits · المواعيد** | Book a visit when allowed, upcoming online visits, pending requests, history and full explanations for unsuccessful requests. | Reuse `/patient-dashboard/book-appointment`. Keep existing booking links valid. Show account-only requests separately. |
| **Care · العلاج** | Latest exercises, care team, pending permissions, active and paused cases, then closed history. | Add `/patient-dashboard/care` in Laravel and React. Retain therapist and case URLs with their existing encrypted parameters. Keep Care active on both. |
| **Profile · الملف** | Person selector, personal details, reminders, then account owner, code, language, appearance, eligible password settings and sign out. | Keep `/patient-dashboard/profile`. Separate the person’s changes from viewer credentials. |
| **Notifications · الإشعارات** | Unread status, subject, sender or relevant person, time, action and a visible route back. | Preserve `/patient-dashboard/notifications`. The bell announces unread count. Restore the previous destination after closing. |
| **Focused tasks** | Localized header, Back, one clear heading, step progress where appropriate and one primary action. | Keep existing auth, `/book/:slug/:step?` and `/booking/:token` routes. Preserve configured verification and legal links. |

Update [shell items](../app/Core/Spa/SpaShellBuilder.php#L328), [mobile destinations](../resources/js/spa/shells/patient/PatientMobileNav.tsx), [SPA routes](../resources/js/spa/router.tsx#L194) and [Laravel panel routes](../routes/panels.php#L124) together. Share one localized name per destination across heading, breadcrumb and navigation. Do not expose the booking route when the global feature is disabled. While enabled, a clinic that stops accepting new bookings should only remove its creation action. Patients must retain access to existing rows even on an options error.

In production, preserve each destination’s scroll position and filters per person. System Back should return to the last useful screen without resubmitting. Close an open sheet before navigating. Restore focus to the initiating control. A deep link must revalidate access and offer a safe return if its patient differs from the current one. Clear the previous person’s content during that transition.

## Interaction and layout specification

Use the existing TheraLink mark, Manrope for Latin and IBM Plex Sans Arabic for Arabic. Start with a quiet blue-gray background, a white surface, deep navy text and a single blue primary action. Reserve the teal accent for positive states and the main Home summary. Pair each color with text and an icon. Use patient theme variables in shared components so a notification stays readable across themes.

| Element | Phone specification | Adaptation |
|---|---|---|
| Page and type | 16–18 px side spacing, 12 px on very small screens. Body and form entries 1 rem, supporting text 0.875 rem, headings 1.5–1.875 rem. Use content-driven heights. | Allow Arabic line height of about 1.6. At large text, stack status above date, actions below metadata and choices in one column. Keep complete names, reasons and time units. |
| Touch | Aim for 44–48 CSS px on every action, about 48–52 px for primary controls and at least 8 px between neighboring time choices. | A whole label should operate its input. Keep adjacent links and checkboxes independent. No hover-only, swipe-only or color-only actions. |
| Header, bottom bar and sheets | Keep the bar outside the content scroller. Reserve safe-area insets. Full-screen tasks replace the bar with Back and a concluding action. | Use dynamic viewport height. Pad the scroller for fixed elements. Move a sticky action into normal flow when a keyboard or large type leaves little reading space. Never cover a focused field. |
| Navigation | At ordinary phone widths use four short labels with icons. Give each a selected state and accessible name. | At exceptional text sizes allow two rows. In short touch landscape use a narrow, scrollable rail or compact bar. Never open a full desktop sidebar solely because the phone rotated. |
| Larger displays | Keep forms and decisions single-column within a readable width. | On tablets place summary and detail beside each other where space allows. On desktop retain the existing shell, same routes, filters, terminology and permissions. |
| Feedback | Keep content on refresh. On first load show a named loading state. Display success, failure and empty states inline. | Use a polite status region for progress. Announce meaningful errors once. Respect reduced motion. A toast alone cannot carry a decision or recovery instruction. |

**Aim for WCAG 2.2 AA.** The 44–48 px target is a design choice. The AA minimum target criterion uses 24 CSS px with exceptions. Check ordinary text at 4.5 to 1 and large text and necessary visual controls at 3 to 1. Test 320 CSS px reflow and 200% text independently. Use one main landmark, a skip link, ordered headings, visible keyboard focus and a proper focus return for every sheet. See [WCAG 2.2](https://www.w3.org/TR/wcag/), [W3C reflow](https://www.w3.org/WAI/WCAG22/Understanding/reflow) and [W3C guidance on obscured focus](https://www.w3.org/WAI/WCAG22/Techniques/failures/F110).

**For Arabic, set the document language and direction before rendering.** Use logical spacing and mirror directional arrows and progress. Keep phone numbers, codes, file references, dates and time strings isolated from surrounding text. Test Arabic digits, Latin clinic names, long two-part names and both numeral conventions. Confirm local wording with Arabic-speaking patients. [W3C bidirectional text examples](https://www.w3.org/International/articles/inline-bidi-markup/bidi_examples.en.html).

### Decisions and recovery states

**Localize account entry.** Cover login, activation, forgotten password, reset code, new password, any two-factor or password challenge and email verification together. Show password rules before entry, allow visibility toggles and keep autocomplete and paste. A used activation link goes to sign-in, an expired one explains how to get a fresh invitation. Recoverable errors should preserve ordinary inputs. Keep the same security checks, resend limits and neutral account responses. These screens are shared, so regression-test sign-in for other roles. Start with [auth pages](../resources/js/spa/pages/auth/AuthPages.tsx), [recovery views](../resources/js/spa/components/auth/RecoveryViews.tsx) and [Arabic strings](../lang/ar/account.php).

**Use separate identity checks and a shared booking summary.** Use the [booking specification v1.10, sections 7, 8 and 13](najdi/specs/online-booking-spec.md). The sample screens use one bookable therapist in the portal, two public clinic locations and a five-step public example. Production progress must count only the steps the server requires, including any optional location, verification or person step.

| Entry | What happens before review | Outcome and recovery |
|---|---|---|
| Signed in | Choose the therapist first when there are several. Name even a single eligible patient and show the file number. Require a deliberate choice among multiple files. Choose site and time. Use the viewer’s phone behind the scenes. | Skip phone, booking code and one-time code entry. Confirm only after the server accepts. Keep the next step into Visits and preserve protected link actions if returned. |
| Public, returning | Choose time, then phone and account booking code. Preserve bot checks. With one reachable file skip the chooser. With several, show first names only after a match. Use the server’s masked review display. | If labels are blank or ambiguous, stop the affected choices and offer verified clinic help. Never introduce birthdays or file numbers as a workaround. For a failed match keep neutral guidance, respect limits and allow the configured new-patient fallback. |
| Public, new | Choose time, identify who the request is for and collect the allowed contact details. Keep bot checks and the optional six-digit verification step. | Say “Request sent” and “Awaiting clinic”. Explain how to save the private link. The clinic still has to accept the request. |
| Existing visit or private link | Display the current status, local time zone and allowed controls. Review old and new time together. The signed-in change keeps the location. A private link may offer a permitted site change. | Preserve the original reservation until a successful move. Use specific Keep and Cancel verbs for a visit or request. An expired or unavailable link should lead to clinic help without exposing other bookings. |

In all paths, a new choice of patient, provider, site, date, time or policy invalidates consent and the previous submission. Clear only dependent answers. Distinguish waiting, transport failure, no available days, an empty day, a taken slot, a passed cutoff and an exhausted change limit. Display the clinic’s actual cutoff before consent. When the server cannot confirm an outcome, check existing requests before offering an identical retry. Disable repeated submission and hold the submitted summary steady.

**Place the latest assigned exercise list before charts.** Show dates, therapist and the intended person. An empty assignment, a permission change and a transient loading failure need distinct text and next steps. Keep session values in text with chart alternatives. Follow [CaseStatus](../app/Domains/Injuries/Enums/CaseStatus.php) for active, on hold and closed. Only offer a final case report when closed and permitted. Keep a pending access decision visible, including its deadline if provided. Before decline, explain which reports will disappear, give a way back and explain whom to ask later.

**Keep profile drafts in memory for the intended person.** A reminder save or background refresh should update untouched fields only. Guard patient changes, Back and locale reloads with Save, Stay and Discard. Use a native unload warning only where supported. Avoid persisting passwords, codes or clinical drafts. Mark required fields before typing, expand the first invalid section and restore focus on server validation. A nationality picker must fit the viewport, allow search, explain no matches and restore focus on close.

Keep the booking code under the authenticated account owner’s Profile even while a dependent is selected. Give the public form instructions and an authenticated shortcut with a safe return. Never include the code in a URL, notification or analytics. Copy must give feedback, with a selectable fallback. Keep password changes subject to the server’s eligibility flag. For guardian handover, show the destination and effect, check current eligibility, require an explicit confirmation and clear the former context after success. A failed handover should leave the current access in place.

**Label account notices separately in the inbox.** Put the sender, date and permitted patient context in the reading order. Opening and selecting are distinct native controls. Move bulk actions into a deliberate selection mode. Reauthorize any report before opening. If it belongs to another accessible person, explain and confirm the switch. On access loss, show a generic explanation and a safe exit. Keep the owner’s other messages available.

## Engineering dependencies

1. **Stable identity and fresh authorization.** [Profile](../app/Http/Resources/Patient/Profile/PatientProfileResource.php#L54) groups people by user. [Home](../app/Http/Resources/Patient/Home/PatientHomeResource.php#L43) uses therapist relationships. [Booking](../app/Http/Resources/Patient/Booking/BookingOptionsResource.php#L37) offers eligible files. [EncryptedId](../app/Core/Support/EncryptedId.php) can encode one record differently on each response. Return viewer-scoped stable opaque identifiers for a person, file and selectable option, plus server-selected state and the latest encrypted action token. Keep raw database IDs private. Never use a display key as proof of access. Test repeated encodings of the same person, two files at one practice and a revoked relationship.
2. **Isolate data and drafts.** Partition patient queries by authenticated viewer, selected person and resource. Cancel stale requests. Prevent late responses or previous-data placeholders from painting another person’s details. On sign out or loss of access, remove obsolete cached data and drafts and prevent reopening through history. Update [profile state](../resources/js/spa/components/patient/profile/useProfileData.ts#L29) and [booking state](../resources/js/spa/pages/patient/BookAppointmentPage.tsx#L92) before relying on a shared selector.
3. **Trustworthy Home summaries.** [BookingPortalService](../app/Domains/Booking/Services/BookingPortalService.php#L92) returns up to 30 recent online requests by default. Some phone-linked requests have no assigned patient. Add an authorized next-confirmed-online-booking lookup ordered by actual start time for the selected person. Use structured date, zone and status fields. Keep unmatched requests at account level. Until that lookup exists, offer “View online bookings”. A comprehensive appointment calendar would need a separate data source.
4. **Reliable changes.** Use [booking API hooks](../resources/js/spa/lib/api/patient/booking.ts) to keep options, availability and existing visits independent. Keep the idempotency key for an identical retry. Renew it on changed intent. Check any returned clear-time and clear-consent flags. After success refresh the affected list and Home summary. Keep the visible response outside any form that may unmount. Use server capability flags, cutoff copy and authorized contact data.
5. **Exercises and files.** Home needs an authorized latest-session shortcut with patient, therapist, date and assignment availability. Fall back to Care when unavailable. Keep [inline report views](../routes/panels.php#L115) separate from queued downloads. Without a job-status contract show “Requested” and a route to Notifications. Use “Ready” only with a confirmed result. Include retry, unavailable and expired variants. The preview timer solely demonstrates the transition.
6. **Release independence.** Add compatible response fields first. Roll out the new phone shell behind a reversible feature flag with existing URLs intact. Keep public booking and shared auth deployable independently. Preserve server permissions and fixes for wrong-person actions if the visual rollout is reverted.

## Prioritized implementation plan

The order below reflects dependencies and risk. Each row covers findings in the [original audit](patient-portal-mobile-ux-review.md). P1 covers failed tasks, wrong-person risk, lost work or unreadable critical information. P2 covers substantial friction and accessibility. P3 covers clarity and polish. Size is relative. **S** is a localized component or copy change, **M** spans a flow and **L** requires coordination between server and client. These are planning estimates. No team capacity or delivery dates are assumed.

### First release · Protect identity and work

Begin with the contract and regression fixtures for 01 and 25. Address the independent dark mode, activation, and case-state defects in parallel. Keep the existing shell usable during this work.

| Priority | Audit IDs | Work and lead | Acceptance test | Size |
|---|---|---|---|---|
| P1 | 01, 25 | Stable selection · API and frontend | Encode the same IDs differently on refresh. Exactly one person stays selected. Booking choices and the outcome remain visible. | L |
| P1 | 13, 14 | Family scope and report access · API and design | A guardian with two children at one clinic sees only the intended files. Decline names both parties and has a safe exit. | L |
| P1 | 26 | Profile draft protection · Frontend | Type a name, toggle reminders, refocus the tab and complete a refresh. The edit survives for that person only. | M |
| P1 | 07, 08, 40 | Explicit patient and fresh consent · Booking team | One eligible file is named. Several require a choice. Changing person or therapist resets consent. Ambiguous public names cannot submit. | L |
| P1 | 19 | Correct case availability · Care team | A paused case remains open with no final case report. Update the test that currently expects Closed. | S |
| P1 | 31, 37 | Dark previews and Arabic activation · Frontend and localization | Measure unread and selected text on real backgrounds. Exercise valid, expired and used Arabic invitations without English fallback. | M |

### Second release · Complete and recover a booking

Use the stable identifiers from the first release. Deliver the new presentation of existing visits before promoting booking from Home. Include the related P2 controls in the same work to avoid building the flow twice.

| Priority | Audit IDs | Work and lead | Acceptance test | Size |
|---|---|---|---|---|
| P1 | 02, 03 | Availability states · Booking frontend | Delay days by 3.5 seconds. No false empty result appears. A successful empty day offers alternatives. A failed lookup has Retry. | M |
| P1 | 04, 05, 06 | Visit cards and cancellation · Design and frontend | At 320 px read the person, clinic, full failure reason and next action. Keep makes no request. Cancel sends exactly one. | M |
| P1 | 16 | Independent booking access · API and shell | Existing visits survive no bookable clinics, a failed options call and a direct reload. Respect the global feature switch. | M |
| P2 | 09, 10, 11, 12 | Review, times and pending submission · Booking team | Show the true policy. No save without a changed time. Use large separated choices. Freeze the submitted summary. Double taps and retries do not duplicate a booking. | L |
| P2 | 41, 42 | Code and private link · Profile and booking teams | Return safely from Profile. Deny clipboard access. Both copy controls explain how to select the value. None of it enters analytics. | M |

### Third release · Introduce the phone layout and account screens

Build the responsive components alongside the first two releases. Verify all 18 P1 findings before enabling the new navigation for patients.

| Priority | Audit IDs | Work and lead | Acceptance test | Size |
|---|---|---|---|---|
| P1 | 34 | Reflow · Design system | No clipped action, time, status or horizontal page scroll at 320 px or 200% text in both directions. | M |
| P2 | 35, 36 | Adaptive navigation and focus · Shell team | A short landscape viewport avoids the full sidebar. All routes have one main region, a skip link and predictable Back and focus behavior. | M |
| P2 | 27, 28, 29, 30 | Personal details · Profile frontend | Switch language or person with a draft, submit multiple invalid fields, search an absent nationality and press Escape. Retain edits, expose errors, restore focus and read identity hints in both themes. | L |
| P2 | 38, 39 | Entry and recovery · Auth and localization | Patient-friendly sign-in, persistent format hints and equivalent activation controls work with paste, saved credentials, code resend and expired links. | M |
| P2 | 32, 33 | Notifications · Shared frontend | Selection never opens a message. Space and Enter work. Sender and relevant subject remain readable. Verify the shared component in other panels too. | M |

### Fourth release · Bring daily care to Home

Enable the time-ordered booking and latest authorized exercise summaries only after access and data contracts are in place. Keep working links to Visits and Care available as fallbacks.

| Priority | Audit IDs | Work and lead | Acceptance test | Size |
|---|---|---|---|---|
| P2 | 15, 17 | Care summaries · API and frontend | Count distinct eligible providers per person. Explain pending and declined states. Reach the latest exercise list in one tap when available. | L |
| P2 | 20, 22 | Report and exercise recovery · Care and notifications | Slow loads announce progress. Missing and failed exercises offer different recovery. A repeated export request preserves the original result path. | M |
| P2 | 23 | Progress data · Care frontend | Read each before and after value without color, a pointer or chart interpretation. | S |
| P3 | 18, 21, 24 | Home and session polish · Care frontend | Remove inert counts, omit empty contact sections and match visual action order to keyboard and screen reader order with session-specific names. | S |

### Fifth release · Pilot and expand

**Chromium rendered each of the 44 directory entries** across six combinations, 264 renders in total. The test covered 390 × 844 English, 360 × 780 Arabic, 320 × 568 English dark, 430 × 932 Arabic dark, 844 × 390 English landscape and 320 × 568 Arabic. The layout run hid the design toolbar and detected no horizontal overflow of the document or main scroller. A second pass with the toolbar present checked 320 px in English and Arabic at 100% and 200% root text. An automated scan of the phone area on nine sample screens per language at standard text reported no axe violations. These checks do not establish conformance.

The scripted 375 px prototype journeys covered switching profiles, code ownership, unsaved edits, keeping and cancelling a visit, changing a time, empty and conflicted slots, renewed consent, the two public paths, recovery, exercise navigation, simulated report readiness, language and theme changes, guardian transfer, expired invitations and ambiguous names. The screen book includes every menu entry. The mockups simplify some forms and only show representative states. Browser history, a real on-screen keyboard, authentication challenges, production authorization, delivery, real exports and live scheduling were not tested in the preview.

**Before a patient pilot**

- Run Laravel integration tests on a supported PHP runtime with synthetic files, multiple providers, identical first names, a lost guardian relationship and more than 30 recent requests. Include feature-off, stale-token, timeout after acceptance, concurrent change, cutoff, eligibility and duplicate-submit cases.
- Run browser tests at 320, 360, 375, 390 and 430 px, in short landscape, on tablet and at desktop width. Test Arabic and English, the supported themes, large text and long names. Exercise Safari on iPhone, Chrome on Android and public links opened inside WhatsApp and Instagram. Include a slow connection, a backgrounded tab and a lost network during submit.
- Test VoiceOver, TalkBack and a hardware keyboard on real devices. Include on-screen keyboard overlap, viewport insets, focus after route changes, OTP paste, touch exploration, a declined clipboard permission, logout, expired sessions and Back after access changes. Check that viewing an authorized PDF returns to the same session.
- Use a small moderated pilot, initially **12 participants**, six per preferred language. Include patients who return infrequently, guardians, older adults, people with low digital confidence and people who use assistive technology. These groups may overlap. Use test accounts, fake files and consented observation. Compare current and proposed flows with equivalent tasks in alternating order.

| Task given without interface clues | Proposed pilot threshold |
|---|---|
| Identify the person, next visit, clinic and status. Compare a pending request with a confirmed booking. | All 12 identify the person and distinguish the two outcomes correctly. |
| Find an assigned exercise, open a report and get back to the same session. | At least 5 of 6 in each language finish unassisted. Compare taps and time with the current flow. |
| Book for the correct person, recover from a taken time, move the booking and back out of cancellation. | No unintended change or wrong-person action. At least 5 of 6 per language recover unassisted. |
| Recover an account, protect an edit, locate the booking code and keep a private link. | No lost draft or misplaced code. At least 5 of 6 per language complete each task independently. |

The thresholds are proposed decision rules for a formative pilot. They cannot estimate population success. Capture the first wrong turn and the participant’s explanation, fix recurring problems and repeat failed tasks with new participants.

**Establish a baseline before launch.** Compare anonymous counts of booking starts, reviews, confirmed outcomes, pending outcomes, recoveries after conflicts, profile save errors and exercise opens. Compare by language and broad viewport group where sample sizes allow. Avoid names, patient identifiers, exact times, phone numbers, links, codes, report content and session replay. Track assisted completion in the pilot separately from production events.

Use an internal test group, then a small opt-in clinic cohort, then expand after reviewing task completion, failures and support contacts. Stop immediately for any wrong-person action, exposure after access loss, duplicate booking, lost draft or unintended cancellation. Disable the affected action if needed, preserve confirmed appointments, revert the affected presentation and retain the backend protections. Re-test the failing journey before resuming.

### Optional installation after the pilot

If repeat users want a home-screen icon, assess an installable progressive web app separately. Start with a manifest, icons and a safe generic start route. Installation behavior varies by browser. Keep access through ordinary links. Cache only approved public assets. Keep patient records, URLs with tokens, reports and authenticated responses out of offline caches. Do not queue appointment changes offline. [web.dev installation guidance](https://web.dev/learn/pwa/installation/).
