# Flows 2–4 recon

**Scope:** source inspection only. No application code changed. The working tree already contained unrelated, uncommitted booking changes when this work began; those files were left untouched.

## 1. Header and dashboards

### Physio header

- `resources/js/spa/shells/PhysioShell.tsx` composes the physio chrome. It adds the daily briefing button, locale toggle, theme selector, brief usage meter, and read-only notice.
- `resources/js/spa/shells/shared/AppShell.tsx` renders the header, centered page search, breadcrumb, sidebar, account menu, and page body. Search appears when `showSearch` is true; the physio shell enables it. The breadcrumb remains in the header.
- `resources/js/spa/shells/shared/AccountMenu.tsx` owns the avatar/profile menu and sign-out action. At present the physio menu only gets sign-out; locale and theme controls render outside it.
- Theme choices are `Colored`, `White`, and `Dark` (`resources/js/spa/lib/theme/useTheme.ts`, `shells/shared/ThemeSelector.tsx`). `useSavePhysioPanelTheme` saves via the shared shell API; the control updates the current theme immediately and rolls back on save failure.
- The locale toggle is in `shells/physio/LocaleToggle.tsx`. It shows the *destination* locale, saves via `useSaveLocale`, then reloads the same URL. It uses a globe icon and abbreviated labels on narrow screens. The current source explains the “wrong” icon: it is a generic globe and does not identify the destination language; use the language's own script in the menu.
- Existing pinning tests: `resources/js/spa/shells/PhysioShell.test.tsx` covers the current positions and theme options; `components/common/DropdownMenu.test.tsx` covers generic radio menu behavior.

### Admin header and dashboard

- `resources/js/spa/shells/AdminShell.tsx` deliberately uses `header="none"`. The admin currently has no top bar or profile menu; theme is selected on the settings page. Shared layout and sidebar are still `AppShell`.
- `resources/js/spa/pages/admin/Dashboard.tsx` is the admin home. Data comes from `useAdminDashboard()` (`GET /admin/dashboard`) and live presence. The page renders key metrics, attention, quick actions, recent activity, and an online-accounts drawer. The drawer loads names with `POST /admin/dashboard/online-accounts` only when opened and presence IDs are available.
- Data shape and endpoints are documented in `resources/js/spa/lib/api/admin/dashboard.ts`; test coverage is in `pages/admin/Dashboard.test.tsx`.

### Physio dashboard

- `resources/js/spa/pages/physio/DashboardPage.tsx` renders the welcome banner, three metrics, today's schedule, pending follow-ups and recent patients. `usePhysioDashboard()` reads `GET /physio/dashboard` (`lib/api/physio/dashboard.ts`). The screen has a retryable whole-page error; metric, schedule, follow-up and recent-patient sections have loading and empty states in the page component. It already gives the next appointment a phone-only callout.
- Existing metrics are today's appointments, upcoming sessions for the rest of the week, and open cases. Schedule uses up to five appointment rows. Follow-ups include the patient/case and last-session age. Recent patients link to patient files.
- Existing tests: `pages/physio/DashboardPage.test.tsx` covers page metadata, loading/error, hero, metrics, links, date/locale, and RTL text; `DashboardPage.test.tsx` is the only physio dashboard test file found.

## 2. Patients list

- Page: `resources/js/spa/pages/physio/Patients.tsx`. List/query hooks: `resources/js/spa/lib/api/physio/patients.ts`. The page serializes search and filters in the URL; every change resets cursor pagination. Search is debounced by `FilterBar`/`FilterSearch` (300ms). `Case` maps to `case=open|closed`; `Portal` to `account=active|not_activated`; `Practice` to `practice=clinic|private|both`.
- The server list endpoint is `GET /physio/patients`; filter handling is in `PhysioPatientsController`, and one shared filtered query powers rows and `total`. `meta.per_page` is 20 and cursor metadata drives pagination.
- The separate `stats` payload is returned by `PhysioPatientListService::summaryForTherapist`: `caseload`, `open_cases`, and `closed_cases` are whole-caseload patient counts (the repository counts patient rows with/without an open case). They do **not** change with list filters. `total` on the response does change with every active search/filter. The current UI hides the summary while filters are active.
- `GET /physio/recent-patients` supplies session-scoped recently opened names and file numbers, newest first. It is shown only when there are no active filters.
- Add patient opens the existing lookup/create dialog. Search uses `POST /physio/patients/search`; adding a new or existing user uses `POST /physio/patients` or `/physio/patients/link`. Existing names, required fields, confirmation, success navigation, and errors are handled in the dialog.
- Current filter actions are search, Case, Portal, Practice, Clear and Add patient. Case/Portal/Practice are in the toolbar; mobile collapse sends them to `FilterBar`'s bottom drawer. Recently opened sits on a separate line. The caseload counts occupy a separate right-aligned line when no recent patients exist, or share the recent-patients line. There are no compact clickable count cards yet.
- Empty state currently says that no patients match the current filters and advises clearing search/filters; it does not enumerate which filters are active.
- Existing test file: `resources/js/spa/pages/physio/Patients.test.tsx`. It covers list filtering, query params, pagination, recent patients, add-patient flow and actions. No count-card filter test exists because cards do not exist yet.
- **Vertical measurements and screenshots:** BLOCKED. The local route redirects to sign-in (HTTP 302); no authenticated session or browser executable was available. Therefore exact height from viewport top to first table row at 390, 1024 and 1440 and all requested before screenshots were not measured or represented as PASS. The current sources contributing height are the shell top bar (including breadcrumb/search/actions), shell page top padding, the filter toolbar, the separate recent-patient/count row, and the table header.

## 3. Online booking card on a patient file

- Component: `resources/js/spa/pages/physio/patients/BookingStrikesCard.tsx`, included directly after `PatientInfoCard` in `PatientProfilePage.tsx`.
- Its data reads `GET /physio/patients/{patient}/booking-strikes`, via `useBookingStrikes` in `lib/api/physio/patientProfile.ts`. It renders only when booking strikes are available; this is false when online booking is off or there is no patient phone. It has a compact retryable error state.
- Its one action is **Reset**. `useResetPatientStrikes` posts to `/physio/patients/{patient}/booking-strikes/reset`, invalidates profile queries, and reports success/failure. `BookingStrikesCard.test.tsx` pins the count, reset, unavailable and error cases. `PatientProfilePage.test.tsx` also covers its placement/presence.
- The same reset action exists on a pending online booking request in `pages/physio/AppointmentsPage.tsx` (only when that request has strikes), using `POST /physio/booking-requests/{request}/reset-strikes`. Its test is in `AppointmentsPage.test.tsx`.
- Number blocking exists in the Admin `BlockedNumbers` screen, `pages/admin/BlockedNumbers.tsx`; this is the only place that creates/removes blocked numbers. A physiotherapist can see the blocked list in booking settings but cannot block/unblock there. In the request sheet, an already blocked request can only be rejected.
- Missed appointments are not themselves a block action. Booking strikes are online booking no-shows tied to the therapist and booking phone; they are separate from manually missed appointments.
- Other missed-status visibility: the appointment chain for the patient shows appointment statuses (`pages/physio/patients/AppointmentsChainPage.tsx`), and the appointment screen shows status counts and booking-request strikes (`pages/physio/AppointmentsPage.tsx`). These are not a substitute for the patient-specific online booking strike count. The profile badge must continue to read the existing booking-strike endpoint; zero should be hidden per the brief.
- Related translation group is `physio.booking_strikes` in `resources/lang-parts/en/physio/patients.php` and `resources/lang-parts/ar/physio/patients.php` (both are composed into `lang/*/physio.php`). All seven keys in this group are only used by the card and its reset mutation.
- `useBookingStrikes` and `useResetPatientStrikes` are only used by this card. Removing those hooks leaves `GET /physio/patients/{patient}/booking-strikes` and `POST /physio/patients/{patient}/booking-strikes/reset` unused by the React app. These are existing endpoints; no endpoint/database change is required. The pending booking request reset uses a separate endpoint and remains in use.

## 4. Locale, theme, and layout details

- Physio locale currently comes from the shared locale state and is persisted with the existing locale API/cookie; a switch reloads the current route. Physio supports English and Arabic. Theme is saved through the panel theme endpoint and represented as `data-theme`.
- Admin is English-only in the requested scope and currently has Colored/White/Dark theme choices in the admin theme API; it has no header yet. Its future header placement needs to be part of the approved design.
- Existing design tokens live in `resources/js/spa/styles/tokens.css` plus portal tokens. Current shell CSS classes use logical start/end utilities. The design option HTML uses simple responsive CSS only as a static mockup; it does not modify the application.

## 5. Requested evidence not yet available

- Current application screenshots: BLOCKED for `/physio-dashboard`, `/physio-dashboard/patients`, and a patient profile at 390, 768, 1024 and 1440 in English and Arabic. Protected local routes return a sign-in redirect; no session was available.
- Exact patients top-area height at 390, 1024 and 1440: BLOCKED for the same reason.
- MotionCare dashboard reference: BLOCKED because `https://motioncare.app/` could not be opened by the browser tool. No dashboard screenshots were available in the brief. Please attach screenshots if that visual comparison is required.

## Other issues observed (outside these flows)

- Admin and physio dashboard implementations currently use different shell/header patterns; Phase 6 explicitly asks to align their style while preserving distinct data and sections.
- The patient list count summary disappears while filters are active even though filtered `total` is available; the approved count-card design must make clear that the cards are whole-caseload counts and that selecting one applies the Case filter.
- The language control currently uses a globe and the target language's abbreviated script. Moving it into the profile menu can make both the current and available choice explicit.
