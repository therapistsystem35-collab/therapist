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
- Phase 3 moves Add patient next to the page title; the toolbar orders wide search, Case, Portal, Practice, then Recently opened. On phones, search remains visible and the three filters collapse into a counted bottom sheet. Count cards stay in one row.
- Total, Open and Closed are now compact buttons backed by the whole-caseload stats. They set/clear the existing Case query, expose `aria-pressed`, and stay synchronized with the Case select. Active values are listed as removable chips with one Clear filters action. Empty results name the active filters and offer Clear filters.
- Recently opened is now a toolbar popover of the same session-scoped patient links; it remains available when filters are active.
- Phase 3 tests cover the count-card filter behavior, control synchronization, mobile filter count, recently opened navigation, and filtered empty state. Browser measurements and visual review are pending Phase 7.
- Existing test file: `resources/js/spa/pages/physio/Patients.test.tsx`. It covers list filtering, query params, pagination, recent patients, add-patient flow and actions. No count-card filter test exists because cards do not exist yet.
- **Before screenshots:** captured with the local seeded physio account at 390, 768, 1024 and 1440, 900px high, for the dashboard, patients page and patient file in English and Arabic. Header open/closed shots are at 390 and 1440 in both languages. See [`before/`](before/).
- **First patient entry top from viewport:** 278px at 390 (mobile list row), 326px at 1024 and 248px at 1440 (table rows). See [`before/measurements.json`](before/measurements.json). These captures include one recently opened patient; opening Sarah's file to capture the profile added her to the session's recent list. Current height comes from the shell header, page top padding, filter toolbar, recent-patient/count row, and table header.

## 3. Online booking card on a patient file — Phase 2 result

- Removed `pages/physio/patients/BookingStrikesCard.tsx`, its dedicated test, and its render from `PatientProfilePage.tsx`. Removing the card leaves no space between the patient information and guardians sections.
- The missed count remains in the approved identity header position as a labelled warning badge. It reads `GET /physio/patients/{patient}/booking-strikes` through `useBookingStrikes`; it hides when count is zero or the endpoint reports `available: false`.
- Removed `useResetPatientStrikes`, the card-only reset mutation, and its English and Arabic `physio.booking_strikes` translations. The old card reset endpoint, `POST /physio/patients/{patient}/booking-strikes/reset`, is now unused by the React app. No endpoint or database code changed.
- `PatientProfilePage.test.tsx` now covers the visible count, zero and unavailable states, and absence of the old card. Reset on a pending online booking request remains in `AppointmentsPage.tsx`, through the separate `POST /physio/booking-requests/{request}/reset-strikes` endpoint.
- The same reset action exists on a pending online booking request in `pages/physio/AppointmentsPage.tsx` (only when that request has strikes), using `POST /physio/booking-requests/{request}/reset-strikes`. Its test is in `AppointmentsPage.test.tsx`.
- Number blocking exists in the Admin `BlockedNumbers` screen, `pages/admin/BlockedNumbers.tsx`; this is the only place that creates/removes blocked numbers. A physiotherapist can see the blocked list in booking settings but cannot block/unblock there. In the request sheet, an already blocked request can only be rejected.
- Missed appointments are not themselves a block action. Booking strikes are online booking no-shows tied to the therapist and booking phone; they are separate from manually missed appointments.
- Other missed-status visibility: the appointment chain for the patient shows appointment statuses (`pages/physio/patients/AppointmentsChainPage.tsx`), and the appointment screen shows status counts and booking-request strikes (`pages/physio/AppointmentsPage.tsx`). The profile badge preserves the patient-specific online booking strike count.
- The badge uses a new `missed_online_bookings` key under `physio.patients_patient_profile_page` in the English and Arabic patient translations. The seven card-only `physio.booking_strikes` keys are removed.

## 4. Locale, theme, and layout details

- Physio locale currently comes from the shared locale state and is persisted with the existing locale API/cookie; a switch reloads the current route. Physio supports English and Arabic. Theme is saved through the panel theme endpoint and represented as `data-theme`.
- Admin is English-only in the requested scope and currently has Colored/White/Dark theme choices in the admin theme API; it has no header yet. Its future header placement needs to be part of the approved design.
- Existing design tokens live in `resources/js/spa/styles/tokens.css` plus portal tokens. Current shell CSS classes use logical start/end utilities. The design option HTML uses simple responsive CSS only as a static mockup; it does not modify the application.

## 5. Requested evidence not yet available

- MotionCare dashboard comparison skipped per user request.

## Other issues observed (outside these flows)

- Admin and physio dashboard implementations currently use different shell/header patterns; Phase 6 explicitly asks to align their style while preserving distinct data and sections.
- The patient list count summary disappears while filters are active even though filtered `total` is available; the approved count-card design must make clear that the cards are whole-caseload counts and that selecting one applies the Case filter.
- The language control currently uses a globe and the target language's abbreviated script. Moving it into the profile menu can make both the current and available choice explicit.
