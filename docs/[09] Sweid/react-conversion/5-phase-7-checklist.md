# Phase 7 checklist

The first browser pass. Tick a box only after you have done that step in the browser. Pest, `tsc`, and the Vite build are already the Phase 2 bar and are not repeated here.

**Order.** Patient first (the panel is small and already live). Then Physio, then Admin, then the pages outside the panels. CSS cleanup is the last section and starts only after every box above it is ticked.

**Where to open the page.**

| Area | URL while testing |
|---|---|
| Patient | `/patient-dashboard/...` (live React, basename empty) |
| Physio | `/next/physio-dashboard/...` until that panel is cut over, then `/physio-dashboard/...` |
| Admin | `/next/admin-dashboard/...` until that panel is cut over, then `/admin-dashboard/...` |
| Login | `/next/login` until every auth screen is in React, then `/login` with the rest of auth |
| Public booking, manage, links, exercise share, errors, marketing, blog | today's URLs. They are still Blade |

**The pass, on every page below.** Desktop and a phone width. Hard refresh on the deep link (the URL still opens the same screen). Guest is sent to login. A signed-in user of the wrong role does not stay on the page. After you leave for another page in the same panel, the previous page's CSS is gone (no leftover rules, no flash of the wrong layout). For Patient and Physio, repeat the screen in Colored, White, and Dark. Admin has one theme.

**Shared components and theme.** This pass checks the pages as they are now (copied markup plus the shell). Moving page layout onto the shared React components and merging per-page CSS is the last section, not part of ticking a page.

---

## Patient

Live at `/patient-dashboard`. Themes: Colored, White, Dark.

### P0 Shell

Walked 2026-11-01 on `/patient-dashboard` as `patient1@example.com`. Theme left on Colored. Sidebar left expanded.

- [x] Sidebar opens, collapses, and stays collapsed after refresh (cookie `patient_sidebar_state` and `patient_sidebar_state_desktop_open`). Collapsed width 3rem.
- [x] Nav: Home, Notifications, Profile, and the account menu. The unread badge is in the nav and on the mobile item, and it stays hidden when the count is 0.
- [x] Account menu: Profile & appearance, Sign out
- [x] Header crumb on Home is "Home" (the page title, same as Filament). A crumb whose label is "Patient" is rewritten to "Your treatment". The page heading is "Your treatment". The mobile brand is "TheraLink / Your treatment portal".
- [x] No page search in the header
- [x] Bottom mobile nav (`nav.pt-mobile-nav`, fixed to the bottom): Treatment, Notifications, Profile
- [x] Toast appears and dismisses ("No changes to save.", visible about 6 seconds, then gone)
- [x] First paint: the CSS gate is in the host HTML and is hidden once the shell is up. The page was styled, not left behind the loader.
- [x] Colored, White, and Dark each change the shell. Dark survived a reload (`html` and the shell `data-theme`). Restored to Colored afterward.
- [x] Desktop and a 390px phone width

### P1 Profile — `/patient-dashboard/profile`

Walked 2026-11-01 as `patient1@example.com` (one identity, no guardian link). Left on Colored, reminders on, names Sarah / Demo, middle name empty. The password was not changed.

- [x] The pass. Desktop and a 390px width (mobile nav fixed to the bottom: Treatment, Notifications, Profile). Hard refresh of `/patient-dashboard/profile` stayed on Profile, identity open, Colored, `data-theme="colored"`. Guest GET returns 302 to `/login`. A signed-in therapist is sent to `/physio-dashboard` (same route, app request; Turnstile blocks a second browser login). Colored, white (Light), and dark were applied on this screen.
- [x] One identity: no identity switcher
- [ ] Guardian with a ward: switcher refills the form and clears errors. No active guardian link in this database, so this was not walked
- [ ] Guardian banner, phone optional, password section hidden, danger zone only on an active link. Not walked (no guardian session)
- [x] Identity accordion starts open. Closed shows "Tap to expand" and the body is inert
- [x] Save identity. Field errors stay on the field. Busy label while saving. Validation failure does not close anything. Empty first name kept the accordion open, showed "The first name field is required." in `p.pt-field-error`, and marked the input `pt-input--error`. The button read "Saving…". Sarah was restored and not saved. The request body is the whole form; the action receives only the fields that changed
- [x] Name blur capitalizes words (`anne marie` → `Anne Marie`, then cleared). Phone country input opens the list and search (`fran` left France +33); Escape left the dial on +961. Nationality search (`japa` left Japanese); Escape left Lebanese
- [x] Password accordion starts closed. Each eye toggles that field (showing all three, then hiding the first, left the other two visible). A mismatch shows "The password confirmation field must match password." on the confirm field, the button reads "Updating…", and the section stays open. The fields were cleared. The password was not changed
- [x] WhatsApp reminders switch. Off toasts "Appointment reminders are off." On toasts "Appointment reminders are on." Left on
- [x] Theme toggle (header account menu and Appearance): System, Light, Dark, Colored apply immediately, and the two controls stay in sync. Light stores and applies white. Dark applies dark. System follows the device (this display prefers dark, so System applied dark). A failed save reverts and toasts "Theme save failed". Restored to Colored; the reload kept it
- [ ] "End my access" confirm: Cancel, ×, Esc, overlay close. Confirm shows "Transferring…". Incomplete `+961` phone keeps the button disabled with the hint. Not walked. There is no active guardian link, so the danger zone is not rendered. The transfer modal stays mounted and hidden (`display: none`, not open)
- [x] CSS leak → open Home. Home loads `reports.css`. `profile.css` is gone

### P2 Notifications — `/patient-dashboard/notifications`

Walked 2026-11-01 as `patient1@example.com`. The inbox has five read activity rows (session completed, exercise plan, case closed, reports access, new therapist). Nothing was deleted. One row was marked unread for the badge and "Mark all as read" check, then restored to read. Left on Colored.

- [x] The pass. Desktop and a 390px width (mobile nav fixed to the bottom, five rows still listed). Hard refresh stayed on Notifications. Guest GET returns 302 to `/login`. A signed-in therapist is sent to `/physio-dashboard` (same route, app request; Turnstile blocks a second browser login). Colored, white (Light), and dark were applied on this screen. Restored to Colored
- [x] Tabs: All 5, Unread, System, Activity 5. Unread and System have no count badge because the count is 0, and both show the empty state. Activity lists the five rows
- [x] Search under 2 characters shows "Type at least 2 characters to search" while the rows stay listed. `ze` filters to the empty state and the request is `page=1` (only one page exists). × clears the search and the five rows return
- [x] Filter menu opens, closes on an outside click and on Esc. Period pills: Today, This Week, This Month, All Time, Custom. Custom shows From and To, and "Clear range" returns to All Time. The dot shows while a tab or period is not the default
- [x] Empty result shows "No notifications yet" (Unread, System, and an empty period). This account is not an empty inbox; that is the zero-row state. Today, This Week, This Month, and an empty Custom range show "No notifications in this period."
- [x] Select one row ("1 selected"), select all ("All 5 selected"), "Mark read" clears the selection, Cancel clears it. Delete confirm says "permanently delete all 5" and closes with Cancel, ×, Esc, and the overlay. While the request is held, Close, Cancel, and Delete are disabled and the button reads "Deleting…". "Mark all as read" (one unread) says "all 1 unread" and, while held, reads "Marking…" with Close and Cancel disabled. Neither request was sent
- [x] Row click opens the detail ("Session completed", message, ×). Close with ×, Esc, and the overlay
- [ ] A row that is an export downloads instead of opening the detail. This inbox has no export row
- [x] Unread and selected row styles. The unread row was "Unread notification: Session completed". A selected row gets `selected`
- [ ] Export-ready and export-failed row styles. No rows of those types
- [x] A `notification-inbox-updated` event refetches the list and the unread count. The shell badge showed 1 while one row was unread, and the reload after restoring it showed no unread badge
- [x] CSS leak → open Profile. Profile loads `profile.css`. `notifications.css` is gone

### P3 Home — `/patient-dashboard`

Walked 2026-11-01 as `patient1@example.com`. One approved care-team card: Physio Demo, 3 cases. Booking is off. Left on Colored.

- [x] The pass. Desktop and a 390px width (the card stays, mobile nav fixed to the bottom). Hard refresh stayed on Home. Guest GET returns 302 to `/login`. A signed-in therapist is sent to `/physio-dashboard`. Colored, white (Light), and dark were applied on this screen. Restored to Colored
- [x] Stats: 1 Therapist, 1 With active care, 3 Files
- [ ] No relationships: "No reports yet" and "Waiting for therapist". This account has a care team, so that empty state was not shown
- [x] Approved card with cases: Physio Demo, Active, Access approved, "3 cases on record"
- [ ] Approved card with "No records yet". This card has cases
- [x] "View treatment" opens the therapist page
- [ ] "View past record". The card is active, so that link is not shown
- [ ] Book an appointment opens P6. Booking is off, so the link is not rendered
- [x] Contact therapist expands. Call is `tel:+96171000000`. Email is `mailto:physio@example.com`
- [ ] Pending: countdown, Approve, Decline. Expired and unavailable buttons do nothing. The only card is approved
- [ ] Care-team notice "Got it" removes that notice. Guardian banner "Viewing: {name}'s account". Neither is on this account
- [ ] The clicked button is disabled while the request runs. Approve, Decline, and Got it are not on this page
- [x] CSS leak → open Profile. Profile loads `profile.css`. `reports.css` is gone

### P4 Therapist detail — `/patient-dashboard/therapist/{id}`

Walked 2026-11-01 from the Physio Demo card. File `DEMO-P001`. Left on Colored.

- [x] The pass. Desktop and a 390px width. Hard refresh of the therapist URL stayed on Physio Demo. Guest GET returns 302 to `/login`. A signed-in therapist is sent to `/physio-dashboard`. White and dark were applied on this screen. Restored to Colored
- [x] Back link ("← Back to your treatment") and the Home breadcrumb return to Home
- [x] File number `DEMO-P001`, Access approved, Active. Active treatment 2: ACL Injury (no sessions), Lower Back Rehabilitation (6 sessions). Past treatment 1: Right Shoulder Recovery (4 sessions, closed)
- [ ] A group with no cases is omitted. Both groups have cases, so that was not on screen
- [x] Contact therapist expands. Call `+961 71 000 000`. Email `physio@example.com`
- [x] "View sessions & progress" opens the case page (ACL Injury)
- [ ] No cases: "No cases yet". This therapist has cases
- [x] Another patient's id shows no record. The relationship API returns 403. A bad id shows no record (title "Therapist", no file, no cases). The API returns 404. There is no pending or declined relationship to open
- [x] CSS leak → open Home. Home loads `reports.css`. `therapist-detail.css` is gone

### P5 Case detail — `/patient-dashboard/case/{id}`

Walked 2026-11-01 as `patient1@example.com`. ACL Injury is active with no sessions. Lower Back Rehabilitation is active with 6 sessions. Right Shoulder Recovery is closed with 4 sessions. No export was queued. Left on Colored.

- [x] The pass. Desktop (session table at 1280px) and a 390px width (session cards, mobile nav fixed to the bottom). Hard refresh of the shoulder URL stayed on Right Shoulder Recovery. Guest GET returns 302 to `/login`. A signed-in therapist is sent to `/physio-dashboard`. Colored, white (Light), and dark were applied on the shoulder screen. Restored to Colored
- [x] Back link ("← Back to treatment cases") and the Physio Demo breadcrumb open the therapist page. The Home breadcrumb opens Home
- [x] Active on ACL Injury and Lower Back Rehabilitation. Closed on Right Shoulder Recovery. ACL: 0 sessions, latest "No sessions yet", empty state "No sessions yet". Lower back: 6 sessions, latest Aug 3, 2026. Shoulder: 4 sessions, latest Mar 11, 2026
- [ ] More than 100 sessions: "Newest 100 of {total}". The largest case here has 6 sessions, and the hint stays "Newest first"
- [x] Pain chart on the shoulder (4 sessions with pain data) and the lower back (6). Hover on the shoulder chart showed Feb 25, Pain before 3, Pain after 1, and "Progression: Shoulder ROM progressing well."
- [x] ACL Injury has no pain data, and the pain section is not rendered
- [ ] Stats only, with no chart. Every case that has pain data has at least four points, so the chart is shown
- [ ] "Download case report" queues the PDF and toasts, and a second export is refused. The button is on the closed shoulder case and absent on both active cases. The request was not sent
- [x] Session table at a wide width, and the four session cards at 390px. Shoulder rows: Cat-Cow Stretch, Bird Dog, 40 min, Not paid
- [x] View report opens a new tab, "Session report · Mar 11, 2026"
- [ ] Download PDF queues the session export. The button is on each session. The request was not sent
- [x] Exercises modal for Mar 11, 2026 lists Cat-Cow Stretch and Bird Dog. A second click while that request is held does not start another request. Close works with ×, Esc, the overlay, and Close. Scroll is locked (`overflow: hidden`) while it is open and unlocks when it closes
- [ ] Empty "No exercises yet". Every session on these cases has two exercises
- [ ] Video link, image attachment, and file attachment. These exercises have none
- [x] Another patient's case (Left Knee Rehabilitation) shows no record: title "Case", no heading, no sessions. The case API returns 403. A bad id shows the same empty screen. The API returns 404
- [x] CSS leak → open Home. Home loads `reports.css`. `case-detail.css` is gone

### P6 Book appointment — `/patient-dashboard/book-appointment`

Walked 2026-11-01 as `patient1@example.com`. `booking.enabled` is false. Nothing was booked or cancelled. Left on Colored.

The shell walk below happened while the cutover still rendered this URL. The flag-off 404 is restored: a signed-in patient now gets "Page Not Found". Home still renders, with no book link.

- [x] The pass. Desktop and a 390px width (the back link stayed, mobile nav fixed to the bottom). Hard refresh stayed on Book appointment while the shell was still served. Guest GET returns 302 to `/login`. A signed-in therapist is sent to `/physio-dashboard`. White (Light) and dark were applied on that screen. Restored to Colored
- [ ] No bookable clinic: the empty card and its lead. Booking is off, so this URL is a 404 and the empty card is not reachable
- [ ] One therapist shows "With {name}". Several: the select resets patient, location, day, time, and the outcome. Booking is off, so the form is not reachable
- [ ] One location shows "At {name}". Changing location clears day, time, and the outcome. Booking is off, so the form is not reachable
- [ ] File number line, `dir=ltr`. Booking is off, so the form is not reachable
- [ ] No days in the next 90: the contact-the-clinic line. Booking is off, so the form is not reachable
- [ ] Choosing a day loads slots. Choosing a slot marks it, shows consent and confirm, and clears the previous outcome. Booking is off, so the form is not reachable
- [ ] Confirm without consent: the policy error. Confirm with consent: success, time and consent clear, the new row appears under bookings. Booking is off, so the form is not reachable
- [ ] Cancel request and cancel appointment ask in the browser confirm, then toast. A visit that starts soon hides cancel and shows "Starts soon". Booking is off, so there is no bookings list
- [x] Booking flag off: 404. A signed-in patient gets the 404 page ("Page Not Found"). The options API returns 404. Guest GET still returns 302 to `/login`
- [x] CSS leak → open Home. Home loads `reports.css`. `book-appointment.css` is gone

### Patient server routes (stay Blade)

These are not React pages. Confirm they still open from the React page.

- [ ] Case PDF view. "View report" on a session opens the session PDF, not this route. Right Shoulder Recovery has no `report_generated_at`, so the case file was not opened
- [x] Session PDF view. "View report" on the Mar 11 shoulder session opened a new tab, "Session report · Mar 11, 2026"
- [ ] Case export and session export queue, then the download link in the notification
- [ ] Export while one is already running returns the same refusal as before

---

## Physio

Walk on `/next/physio-dashboard` until this panel is cut over. Themes: Colored, White, Dark. Each row includes the pass.

### F0 Shell and global modals

- [ ] The pass, including the three themes on the shell
- [ ] Sidebar, page search, breadcrumbs, account menu, collapse cookie
- [ ] Daily briefing modal
- [ ] Referral gift modal
- [ ] Subscription expiry notice
- [ ] Unread notification badge
- [ ] CSS leak across two Physio pages

### F1 Notifications — `notifications`

- [ ] The pass
- [ ] Same inbox as Patient (search, tabs, period, selection, detail modal, mark read, delete) with the Physio differences from the notifications spec
- [ ] Inbox event refreshes the list and the badge
- [ ] CSS leak

### F2 Subscription — `subscription`

- [ ] The pass
- [ ] Current plan, history table, empty history
- [ ] CSS leak

### F3 Settings — `settings`

- [ ] The pass
- [ ] Every tab: profile, security, booking, locations, reminders, categories, exercise library
- [ ] Save confirm modal, password confirm modal, unsaved-changes guard
- [ ] Validation errors stay on the tab. Busy state on save
- [ ] CSS leak

### F4 Exercises — `exercises`

- [ ] The pass
- [ ] List, filters, empty and filtered-empty
- [ ] Create and edit modal. Upload within 20 MB
- [ ] CSS leak

### F5 Exercise details — `exercises/details`

- [ ] The pass
- [ ] Detail body, attachments, back to the list
- [ ] CSS leak

### F6 Templates list — `templates`

- [ ] The pass
- [ ] List, empty, open a template, create entry
- [ ] CSS leak

### F7 Patients list — `patients`

- [ ] The pass
- [ ] Table filters, pagination, empty and filtered-empty
- [ ] Patient modal: create, edit, validation, close without saving
- [ ] CSS leak

### F8 Patient profile — `patients/profile`

- [ ] The pass
- [ ] Identity fields, phone, nationality, save, field errors
- [ ] CSS leak

### F9 Medical history — `patients/medical-history`

- [ ] The pass
- [ ] Surgical, medications, general, rehab sections each open, save, and show empty
- [ ] CSS leak

### F10 Subjective info — `patients/subjective-info`

- [ ] The pass
- [ ] Each subjective section opens, saves, and shows empty
- [ ] CSS leak

### F11 Patient cases — `patients/cases`

- [ ] The pass
- [ ] Case list, empty, open a case
- [ ] CSS leak

### F12 Case documents — `patients/case-documents`

- [ ] The pass
- [ ] Document list, upload (20 MB), global documents modal
- [ ] CSS leak

### F13 Appointments chain — `patients/appointments`

- [ ] The pass
- [ ] Chain for one patient, empty, open a visit
- [ ] CSS leak

### F14 Appointments — `appointments`

- [ ] The pass
- [ ] Calendar (month, week, day as the page has them), filters
- [ ] Booking modal
- [ ] Booking requests sheet
- [ ] CSS leak

### F15 Income statement — `income-statement`

- [ ] The pass
- [ ] Period pills and custom range with Apply
- [ ] Transactions table, empty, export
- [ ] CSS leak

### F16 Analysis — `analysis`

- [ ] The pass
- [ ] Charts render from the API series. Period controls. Export
- [ ] CSS leak

### F17 Dashboard — `/`

- [ ] The pass
- [ ] Stats, charts, empty ranges
- [ ] CSS leak

### F18 Case detail — `patients/case`

- [ ] The pass
- [ ] Pain map
- [ ] Each field modal
- [ ] AI brief sheet and the usage meter
- [ ] Session list and empty case
- [ ] CSS leak

### F19 Session detail — `patients/session`

- [ ] The pass
- [ ] Treatment, exercises log, templates, payment
- [ ] Save, validation, empty log
- [ ] CSS leak

### F20 Template editor — `templates/create`

- [ ] The pass
- [ ] SurveyJS creator loads, saves, and reopens the same template
- [ ] CSS leak

### Physio server routes (stay Blade)

- [ ] PDF and print views opened from the panel
- [ ] Excel or other exports
- [ ] A second therapist cannot open this therapist's patient, case, or session by URL

---

## Admin

Walk on `/next/admin-dashboard` until this panel is cut over. One theme. Each row includes the pass. A therapist or a patient does not stay on these URLs.

### A0 Shell

- [ ] The pass
- [ ] Sidebar groups, collapse cookie, breadcrumbs, account menu, log out
- [ ] Notification badge
- [ ] CSS leak across two Admin pages

### A1 Dashboard — `/`

- [ ] The pass
- [ ] Stats and charts for a full range and an empty range
- [ ] CSS leak

### A2 Notifications — `notifications`

- [ ] The pass
- [ ] Shared inbox (search, tabs, period, selection, detail, mark read, delete)
- [ ] Broadcast modal
- [ ] CSS leak

### A3 Admins — `admins`

- [ ] The pass
- [ ] List, create, edit, validation, empty
- [ ] CSS leak

### A4 Therapists — `therapists`

- [ ] The pass
- [ ] Filters, pagination, empty and filtered-empty
- [ ] Create modal
- [ ] CSS leak

### A5 Therapist details — `therapist-details`

- [ ] The pass
- [ ] Tabs: profile, subscription, activity, quota
- [ ] Save and validation on each tab that edits
- [ ] CSS leak

### A6 Patients — `patients`

- [ ] The pass
- [ ] Filters, pagination, empty and filtered-empty
- [ ] Patient modal
- [ ] CSS leak

### A7 Patient detail — `patient-detail`

- [ ] The pass
- [ ] Detail body and back to the list
- [ ] CSS leak

### A8 Exercises — `exercises`

- [ ] The pass
- [ ] List, filters, empty, create and edit
- [ ] CSS leak

### A9 Exercise details — `exercise-details`

- [ ] The pass
- [ ] Detail and back
- [ ] CSS leak

### A10 Exercise library import — `exercise-library-import`

- [ ] The pass
- [ ] Upload, progress, a rejected file, a successful import
- [ ] CSS leak

### A11 Templates — `templates`

- [ ] The pass
- [ ] List and empty
- [ ] CSS leak

### A12 Subscription plans — `subscription-plans` and `subscription-plans/view-mode`

- [ ] The pass
- [ ] List and view mode
- [ ] CSS leak

### A13 Plan details — `plan-details`

- [ ] The pass
- [ ] Detail, edit, validation
- [ ] CSS leak

### A14 Billing — `billing`

- [ ] The pass
- [ ] Summary and the payments table, filters, empty
- [ ] CSS leak

### A15 Whish Pay — `whish-pay`

- [ ] The pass
- [ ] The live payment state the page shows
- [ ] CSS leak

### A16 Company expenses — `company-expenses`

- [ ] The pass
- [ ] List, create, edit, empty
- [ ] CSS leak

### A17 Analytics — `analytics`

- [ ] The pass
- [ ] Period pills, custom range with Apply, charts, export
- [ ] CSS leak

### A18 AI usage — `ai-usage`

- [ ] The pass
- [ ] Usage figures and an empty range
- [ ] CSS leak

### A19 AI brief limits — `ai-brief-limits`

- [ ] The pass
- [ ] Limits form, save, validation
- [ ] CSS leak

### A20 Leads — `leads`

- [ ] The pass
- [ ] List, filters, empty
- [ ] CSS leak

### A21 Contact submissions — `contact-submissions`

- [ ] The pass
- [ ] List, open one, empty
- [ ] CSS leak

### A22 Storage — `storage`

- [ ] The pass
- [ ] Usage figures
- [ ] CSS leak

### A23 System activity — `system-activity`

- [ ] The pass
- [ ] List, filters, empty
- [ ] CSS leak

### A24 System errors — `system-errors`

- [ ] The pass
- [ ] List, open one, empty
- [ ] CSS leak

### A25 System settings — `settings`

- [ ] The pass
- [ ] Each setting section, save, validation
- [ ] CSS leak

### A26 Seeds — `seeds`

- [ ] The pass
- [ ] The seed actions and their confirm
- [ ] CSS leak

### A27 Blog posts — `blog-posts`, create, edit

- [ ] The pass
- [ ] List, create, edit, validation, empty
- [ ] CSS leak

### A28 Blog categories — `blog-categories`, create, edit

- [ ] The pass
- [ ] List, create, edit, validation, empty
- [ ] CSS leak

---

## Outside the panels

Auth switches as one set: leave `/login` on Blade until every auth screen below is ticked on its React URL, then switch them together and remove the Blade auth views.

### X1 Auth

- [ ] Login (`/next/login` until the switch): eye toggle, field errors clear while typing, Turnstile gate, submitting loader, wrong password, temporary lock countdown, blocked account, maintenance, suspended, too many devices, already signed in, back button after submit
- [ ] Two-factor challenge
- [ ] Forgot password
- [ ] Reset OTP
- [ ] Reset password
- [ ] Confirm password
- [ ] Verify email
- [ ] Activate
- [ ] Activate expired
- [ ] Activate consumed
- [ ] After the switch: `/login` and each of the URLs above serve React, and a patient, therapist, and admin each land on their own home

### X2 Public booking

English and Arabic, including RTL, on each step.

- [ ] Landing
- [ ] Type
- [ ] Location
- [ ] Time
- [ ] Details
- [ ] Code
- [ ] Review
- [ ] Done
- [ ] Closed
- [ ] Taken
- [ ] Inactive
- [ ] Notice
- [ ] Turnstile on the steps that have it

### X3 Booking manage

- [ ] Show
- [ ] Cancel confirm
- [ ] Gone
- [ ] Limited

### X4 Appointment links

- [ ] Map
- [ ] Contact
- [ ] Expired or unknown code

### X5 Exercise share — `/e/{token}`

- [ ] Valid token
- [ ] Expired or unknown token

### X6 Error pages

- [ ] 401
- [ ] 402
- [ ] 403
- [ ] 404
- [ ] 419
- [ ] 429
- [ ] 500
- [ ] 503

### X7 Marketing

Choice A: these stay Blade. Walk the live `/{en|ar}/…` URLs. View source still contains the title, description, and JSON-LD. English and Arabic, including RTL.

- [ ] Home
- [ ] About
- [ ] Contact
- [ ] Policies
- [ ] `sitemap.xml` and `llms.txt` still resolve

### X8 Blog

Choice A, same as X7. Walk the live blog URLs, including a search results page (`noindex`) and a signed admin preview.

- [ ] Index
- [ ] Category
- [ ] Article
- [ ] Preview
- [ ] Pagination

### Stays server output

- [ ] Mail templates still render
- [ ] PDF exports still render
- [ ] Excel exports still render
- [ ] Print views still render

---

## After every page above is ticked

Cut over one panel at a time. Patient is already on `/patient-dashboard`.

- [ ] Physio: basename empty, `/physio-dashboard` serves React, then repeat the Physio pass on the live URLs
- [ ] Admin: basename empty, `/admin-dashboard` serves React, then repeat the Admin pass on the live URLs
- [ ] Auth set switched together (see X1)
- [ ] Staging smoke: login as each role, hard refresh on a deep link, an export, a realtime notification, an upload at the 20 MB limit, and 2FA
- [ ] Delete `app/Filament`, `app/Livewire`, the panel Blade views, and the Filament and Livewire packages
- [ ] Remove the Filament-only guard tests. Keep the Pest API tests
- [ ] Dockerfile, nginx SPA fallback, and the build budget updated

### CSS cleanup (last)

One page at a time. Check that page side by side after each edit, in the themes that page has, desktop and mobile.

- [x] Patient pages share the shell theme and the shared components. Home, profile, therapist, case, booking, and notifications no longer load their own CSS link. Those rules are in the patient panel stylesheet. Checked 2026-11-01: card and chart radius still 12px, inbox rows still grid, no `Patient/Pages/*.css` link
- [ ] Physio pages, same
- [ ] Admin pages, same
- [ ] Unused `fi-*` rules removed
- [ ] A tour of Patient → Physio → Admin → a public page shows no CSS left behind from the previous page
