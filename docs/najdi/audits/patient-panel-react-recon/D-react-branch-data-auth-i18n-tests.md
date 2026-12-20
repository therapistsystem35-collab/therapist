# Appendix D: raw recon notes

Read-only notes collected on 2026-11-20/21. Paths starting with `main:` were read from a `git archive main` copy (never checked out); other paths are this branch (`work/from-play`). Kept verbatim as evidence for [the recon](../patient-panel-react-recon.md).

```text
Read-only recon of /home/user/myproject (branch work/from-play). No files edited, no scratchpad read. Citations are file:line.

## 1. React patient panel

**Shell**: resources/js/spa/shells/PatientShell.tsx
- L13 `ShellFrame panel="patient" brand="TheraLink · Patient Portal"` (hard-coded English).
- L20 `relabelPatient`: 'Patient' is shown as 'Your treatment' (hard-coded).
- L40-45 account menu: ThemeSelector (panel="patient") plus "Profile & appearance" link to shell.urls.settings.
- Shared chrome: shells/shared/ShellFrame.tsx (RequirePanel, useShell, realtime, `<Toaster/>` at L80), shells/shared/AppShell.tsx.

**Router**: resources/js/spa/router.tsx L165-183. `/patient-dashboard` → PatientShell, with children:
- index → pages/patient/HomePage `HomePage` (L173)
- `profile` → pages/patient/ProfilePage (L174)
- `notifications` → pages/shared/NotificationsPage (L175)
- `therapist/:encryptedPatientId` → pages/patient/TherapistDetailPage (L176)
- `case/:encryptedInjuryId` → pages/patient/CaseDetailPage (L177)
- `book-appointment` → pages/patient/BookAppointmentPage (L178)
- `*` → NotFoundPage. errorElement is RouteErrorPage.

**Pages** (all use `t` from '@/lib/i18n/t', usePageMeta from lib/shell/pageMeta):
- **HomePage.tsx** (L29-134, TherapistCard L136-236). Data: `usePatientHome()` GET /api/patient/home (lib/api/patient/home.ts L62-67). Fields: guardian.firstName, notices[{patientId,title,message}], canBook, stats{therapists,active,files}, relationships[{encryptedId,status,therapist{name,type,phone,phoneDisplay,email},isActive,caseCount,countdown,expired}]. Actions: approve/decline (home.ts L78-104), dismiss-notice (L107-114). "Book an appointment" button at L88 navigates to /patient-dashboard/book-appointment when canBook. Renders a Card per relationship (status badges L151-160). Hard-coded: L203 `${caseCount} cases on record` (only count===1 uses t).
- **TherapistDetailPage.tsx** (L27-140). Data: GET /api/patient/relationships/{patient} (home.ts L69-75). Fields: pageTitle, therapist{name,type,phone,phoneDisplay,email}, fileNo, isActive, cases[{encryptedId,title,status(active|on_hold|closed),injuryDate,endDate,sessionCount,latestSessionDate}]. Groups active/closed (L41-44). Case button → /patient-dashboard/case/{encryptedId} (L115). Hard-coded: L22-24 `sessionLabel()` returns 'No sessions' / 'session(s)'.
- **CaseDetailPage.tsx** (L195-499; pain chart L36-240; SessionActions L481-499). Data: lib/api/patient/cases.ts. GET /api/patient/cases/{injury} (L68-74); exercises GET /api/patient/cases/{injury}/sessions/{session}/exercises (L77-83); document URL POST .../documents/{document}/url (L96-102); PDF export POST /api/patient/exports/case/{injury} and /session/{session} (L108-124). Fields: case{title,pageTitle,status,subtitle}, therapist{name,encryptedPatientId}, totalSessions, shownSessions, capped, latestSession, sessions[{encryptedId,ordinal,date,durationMinutes,exercises[],paid,painDot,viewPath}], pain{hasChart,points[{label,ordinal,before,after,progression}],totalSessions,sessionsWithPainData}. Exercises modal fields: date, notes, feedback, treatment, exercises[{name,sets,reps,durationSeconds,weight,equipment,notes,videoUrl,documents[{id,name,isImage}]}]. Chart is Chart.js via ChartJs (L355). "View report" = window.open(session.viewPath) (L494), i.e. /patient-dashboard/view/session/{id}. Case report button only when status=closed (L337). Hard-coded: L181 'Progression: '; L345 `${plural(...,'Session')} recorded`; L347 'with pain data'; L375 ' · Latest'; L288/L390 `${min} min`.
- **ProfilePage.tsx** (L77-385). Data: lib/api/patient/profile.ts. GET /api/patient/profile?patientId (L62-68); PUT /api/patient/profile/{patient} (L74-95); password PUT /api/me/password (L98-108); reminders PUT /api/patient/profile/{patient}/reminders (L110-124); transfer POST /api/patient/profile/{patient}/transfer-access (L127-135). Theme via ThemeSelector inline (L337). Fields: identities, selectedPatientId, selectedUserId, form{firstName,lastName,middleName,dateOfBirth,gender,phone,email,nationality,bloodType,address}, isGuardian, guardedName, showPassword, guardianLink, remindersEnabled, actorPhone, phoneCountries, nationalities, bloodTypes. Uses DatePicker, PhoneCountryInput, NationalitySelect, ConfirmModal (L362). Hard-coded fallback L343 'this profile'.
- **BookAppointmentPage.tsx** (L38-335). Data: lib/api/patient/booking.ts. GET /booking/options (L79-84, returns copy + therapists[{id,name,patients[{id,fileNo,label}],locations}]), GET /booking/days (L86-93), GET /booking/slots (L95-102), GET /booking/mine (L104-109), POST /booking (L117-124, body therapistId/locationId/patientId/date/time/consent/idempotencyKey), cancel POST /booking/requests/{id}/cancel or /cancel-appointment (L130-140). Labels come from the server `copy` (booking_portal lang). Reached only from HomePage; not in the nav.
- **PatientTrail** is NOT a page. resources/js/spa/pages/patient/PatientTrail.test.tsx only tests breadcrumbs and back links of TherapistDetailPage and CaseDetailPage.

**Styles**: resources/js/spa/styles/patient.css
- L1-2 imports app.css and dark-theme.css. L11-14 `[data-portal="patient"] { --primary: var(--brand-patient) }`. L17-20 `[data-portal="patient"][data-theme="dark"] { --primary: var(--dark-primary-patient) }`.
- **No `--pt-*` tokens exist anywhere under resources/** (grep). The only patient-specific vars are the raw palette: resources/js/spa/styles/palette.css L11 `--brand-patient: #0369a1` (sky-700) and L38 `--dark-primary-patient: #0a7cbc`. tokens.css L22 `--primary-ink` defaults to `var(--primary)`.

**Root font and family**:
- No `html { font-size }` anywhere in the SPA CSS, so root is the browser default 16px. Type scale is rem-based (tokens.css L423-438, e.g. --text-page-title 1.25rem).
- Family: tokens.css L414 `--font-sans: "Manrope", "IBM Plex Sans Arabic", "Segoe UI", system-ui, sans-serif`. @font-face in app.css L1-44: Manrope variable woff2 (200-800), IBM Plex Sans Arabic 400/500/600/700.
- Body colors: app.css L67-70.
- There is no Blade layout. resources/views contains no .blade.php files (Glob empty).

## 2. Routes

**Web, /patient-dashboard** (routes/panels.php L108-135). Middleware: PanelRedirectToLogin:patient (L26) plus EnsureUserIsPatient (L108).
- GET /patient-dashboard/view/case/{injuryId} → Exports\PatientReportViewController::caseReport, name patient.report.case.view (L112). Group has throttle:pdf-exports (L111).
- GET /patient-dashboard/view/session/{sessionId} → PatientReportViewController::sessionReport (L113).
- GET /patient-dashboard/exports/case/{injuryId} → Exports\PatientExportController::caseReport, redirect-back with flash (L115).
- GET /patient-dashboard/exports/session/{sessionId} → PatientExportController::sessionReport (L116).
- GET /patient-dashboard/exports/{exportRequest}/download → Exports\PatientExportDownloadController (L117).
- POST /patient-dashboard/logout → Fortify AuthenticatedSessionController::destroy, patient.auth.logout (L120).
- SPA pages (SpaController, defaults panel=patient): `/` (L122, patient.home), `/profile` (L123), `/notifications` (L124), `/book-appointment` (L125-128, extra middleware EnsureBookingEnabled), `/therapist/{encryptedPatientId}` (L129), `/case/{encryptedInjuryId}` (L130).
- Catch-all GET `/{path}` (L132-134), excluding the exports and view prefixes.
- routes/site.php has no patient routes. routes/web.php has only the shared activation routes (L53-61: GET/POST /activate/{token} → Http\Controllers\Auth\ActivateAccountController show/store, names activate.show/store). web.php L87-95 has the dev-only /_components route, physio panel.

**API** (routes/api.php). Whole group sits under `auth:sanctum` + `throttle:api` (L121). Patient group L448-480: `prefix patient`, name api.patient., middleware EnsureUserIsPatient (L450).
- GET /api/patient/notifications/unread-count → NotificationUnreadCountController (L452).
- GET /api/patient/shell → Api\Shared\ShellController (L115 via $shellRoutes L114-119). POST /api/patient/notifications/{notification}/export-download → Api\Shared\ExportDownloadUrlController (L116-118).
- GET /api/patient/home → PatientHomeController::show (L456).
- GET /api/patient/relationships/{patient} → PatientTherapistController::show (L457).
- POST /api/patient/relationships/{patient}/approve|decline|dismiss-notice → PatientHomeController::approve/decline/dismissNotice (L458-460).
- GET /api/patient/profile → PatientProfileController::show (L461). PUT /api/patient/profile/{patient}/reminders → ::reminders (L462). POST /api/patient/profile/{patient}/transfer-access → ::transfer (L463). PUT /api/patient/profile/{patient} → ::update (L464).
- PUT /api/patient/theme → PatientThemeController (L465).
- GET /api/patient/cases/{injury} → PatientCaseController::show (L466). GET /api/patient/cases/{injury}/sessions/{session}/exercises → ::exercises (L467). POST /api/patient/cases/{injury}/documents/{document}/url → ::documentUrl (L468).
- POST /api/patient/exports/case/{injury} → PatientExportsController::caseReport (L469). POST /api/patient/exports/session/{session} → ::sessionReport (L470).
- Booking, inside EnsureBookingEnabled (L471-479): GET /booking/options, /days, /slots, /mine; POST /booking; POST /booking/requests/{bookingRequest}/cancel and /cancel-appointment → PatientBookingController.
- Also outside the patient group: GET /api/me, PUT /api/me/password (routes/api.php L122-123).

**SPA mount**: resources/js/documents/document.html is the template (built to bootstrap/ssr/documents/, see resources/js/documents/plugin.js). SpaController::__invoke (app/Http/Controllers/Spa/SpaController.php L36-61) builds SpaDocument::make(SpaHost::App, …) with dir 'ltr' (L50), title 'TheraLink · Patient Portal' for patient (L53), viteEntries styles/patient.css + main.tsx (L55). SpaDocument (app/Core/Spa/SpaDocument.php L45-72, L101-113) writes lang/dir/data-portal/data-theme attributes and head tags, and the `#app-bootstrap` JSON. PortalTheme::for('patient') reads patients.panel_theme with allowed values colored|white|dark|system|light (app/Core/Spa/PortalTheme.php L17, L23). SpaController::PANELS includes patient (L32).

**PDF routes**:
- Inline view: /patient-dashboard/view/case/{id} (case must be closed, else 403) and /view/session/{id}. The SPA only uses the session view (CaseDetailPage L494). Case view is not used by the SPA.
- Queued export: GET /patient-dashboard/exports/case|session/{id} (no-JS fallback, flashes English strings). SPA uses POST /api/patient/exports/* instead (202 JSON). Result arrives as an `export_ready` notification, and the SPA auto-downloads it (lib/realtime/useRealtime.ts L155).
- Download: GET /patient-dashboard/exports/{exportRequest}/download → PatientExportDownloadController (L19-32), policy PatientExportRequestPolicy::download (owner or requester). Redirects to an R2 temporary URL (5 min).

## 3. Backend

**Controllers** (app/Http/Controllers/Api/Patient/): PatientHomeController, PatientTherapistController, PatientCaseController, PatientExportsController, PatientProfileController, PatientBookingController, PatientThemeController, Support/PatientRecords.php.
- Common guard, PatientRecords (Support/PatientRecords.php L26-32): `viewer()` aborts 403 unless the user is a patient. It delegates to PatientRecordAccessGuard (app/Domains/PatientPortal/Services/PatientRecordAccessGuard.php):
  - `authorize()` (L77-84): `userOwnsPatient` (repository) → 403, then `reports_access_status === Approved` → 403.
  - case(): unknown → 404. `closedOnly` (case PDF) → 403 when not closed (L47, via CaseMutationGuard::isClosed).
  - session(): via the case's relationship.
  - Unknown ids → 404.
- PatientHomeController (L22-103): show() calls promoteOncePerSession, which writes on a GET (L87-97) → PatientPortalService::promoteNotApplicableReportsAccessForPortalViewer. approve/decline use Gate `updateReportsAccess` = PatientPolicy::view (owner or active guardian, app/Domains/Patients/Policies/PatientPolicy.php L97-100) and call PatientPortalService::approveReportsAccess/declineReportsAccess. dismissNotice uses listVisiblePatientsForViewer + dismissCareTeamNotice. canBook = config booking.enabled && BookingPortalService::hasBookableTherapist.
- PatientPortalService (app/Domains/PatientPortal/Services/PatientPortalService.php): approveReportsAccess L231-257 (no-op unless Pending; queues case-report emails for closed reports). declineReportsAccess L259-276 (no-op unless Pending).
- PatientTherapistController L16-24: relationship() via guard, then PatientPortalService::findPatientForTherapistDetail + PatientTherapistDetailResource.
- PatientCaseController (L25-90): show uses findInjuryForPortalCaseDetail, findPatientForPortalDetail, TransactionService::sessionPaymentPaidFlagsByDates, PainProgressionService::buildChartPayload. exercises checks the session belongs to the case, else 404. documentUrl uses ExerciseDocumentService::temporaryUrlForPatient (InvalidArgumentException → 403 or 404).
- PatientExportsController (L19-64): caseReport uses records->case(closedOnly: true). sessionReport uses records->session. Both call RequestPatientExportAction (409 on PatientExportAlreadyInProgressException). Success returns 202 `{queued, title:'Preparing your PDF', message:'You will get a notification…'}` (L58-62, hard-coded English).
- PatientProfileController (L38-209): show with optional patientId. update: Gate 'update' → PatientPolicy::update (view). Uses UpdateSharedPatientIdentityAction, PatientIdentityService::requiresGuardianPhoneTransferConfirmation, PortalIdentityChanges. Phone changes can return `needs_phone_transfer`. reminders → SetPatientAppointmentRemindersAction. transfer → TransferGuardianPortalAccessAction (only if canEndGuardianAccess).
- PatientThemeController (L18-30): PatientPortalService::savePanelTheme (own patients row).
- PatientBookingController (L37-135): options → BookingPortalService::bookableTherapists. days/slots → IAvailabilityService, gated by BookingPortalService::offers and BookingRateLimits. store → CreateBookingRequestAction::executeForPortal (returns BookingPortalCopy::outcome). mine → requestsFor. cancelRequest/cancelAppointment → CancelBookingRequestByPatientAction / CancelAppointmentByPatientAction.

**Resources** (app/Http/Resources/Patient/):
- Home/PatientHomeResource.php (L38-65: guardian, notices, canBook, stats, relationships; L81 fallback 'Your therapist'). Home/PatientTherapistDetailResource.php.
- Cases/PatientCaseDetailResource.php (L53-97). Hard-coded English shown directly in the UI: L55 'Untitled case', L56 'Case', L59-61 subtitles 'Active since'/'On hold · opened'/'Closed', L65 'Therapist', L71 'No sessions yet'. L93 viewPath. Cases/PatientSessionExercisesResource.php.
- Profile/PatientProfileResource.php.
- Booking/BookingOptionsResource, BookingDaysResource, BookingSlotsResource, BookingRowsResource.

**Export jobs/actions**: RequestPatientExportAction (app/Domains/Exports/Actions/RequestPatientExportAction.php L20-59) creates PatientExportRequest, dispatches GeneratePatientExportJob after commit, and audits `patient.export_requested` (L47-56). GeneratePatientExportJob audits `patient.export_failed` (L121) and sends a download link `route('patient.exports.download')` (L74). ExportDownloadUrlEngine (app/Domains/Exports/Support/ExportDownloadUrlEngine.php L43-58) audits `ExportTenantStrategy::patient()->auditAction('downloaded')` = `patient.export_downloaded` (ExportTenantStrategy.php L70-84).

**Audit action names**:
- Read/report view: `patient.case_report_viewed` (app/Domains/PatientPortal/Services/PatientReportViewService.php L26) and `patient.session_report_viewed` (L40). Tests: tests/Feature/Exports/PatientReportViewTest.php L50, L137.
- **`patient.case_report_downloaded` and `patient.session_report_downloaded` have NO writer in app/.** They exist only in app/Core/Audit/Support/AuditActionCatalog.php L74 and L108, and in the presenter at app/Domains/Analytics/Admin/Support/AdminDashboardActivityPresenter.php L147-148. The actual PDF download writes `patient.export_downloaded` (above), which is absent from AuditActionCatalog and ActivityLabels. `patient.export_requested` and `patient.export_failed` are also absent from the catalog.
- Approve/decline: `patient.reports_access_approved` (PatientPortalService.php L247), `patient.reports_access_declined` (L275), `patient.reports_access_resent` (L467). Auto variants: `patient.reports_access_auto_approved` (app/Domains/Patients/Services/PatientService.php L251 and app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php L269), `patient.reports_access_auto_declined` (app/Domains/PatientPortal/Actions/AutoDeclineStalePendingReportsAccessAction.php L41).
- Case email: `patient.case_report_emailed` (app/Domains/PatientPortal/Actions/SendPatientCaseReportEmailAction.php L97), `patient.case_report_email_skipped` (L119, and QueuePatientCaseReportEmailAction L100), `patient.case_report_email_failed`.
- Activation/login: `patient.portal_activation_sent`/`resent` (AccountActivationService.php L320), `patient.account_claimed` and `patient.portal_activated` (app/Core/Auth/Responses/LoginResponse.php L254, L262), `patient.guardian_access_ended_on_claim`.

## 4. Auth flow

- **Login**: Fortify loginView → SpaController::login (app/Providers/FortifyServiceProvider.php L102; SpaController.php L126-149). Already-signed-in users are redirected via LoginResponse::redirectPathForUser. POST /login is handled by LoginResponse::toResponse (app/Core/Auth/Responses/LoginResponse.php L63-172). It runs the lockout and maintenance checks, then claimPortalAccountOnFirstLogin, then promoteNotApplicableReportsAccessForPortalViewer (L147-154).
- **Role redirect**: LoginResponse::redirectPathForUser L38-61 → `/patient-dashboard` for role Patient and isPatient() (L56-57). The intended URL is honoured only if it is under /patient-dashboard (L197-226).
- **First login**: claimPortalAccountOnFirstLogin (L232-279). Stamps account_claimed_at once (whereNull guard), audits patient.account_claimed and patient.portal_activated, notifies therapists (PatientPortalActivated), revokes guardian access (RevokeGuardianAccessAction), and promotes not-applicable reports access.
- **Activation link**: AccountActivationService (app/Domains/PatientPortal/Services/AccountActivationService.php).
  - Send: sendPatientActivation L291-328. Skipped if already activated or WhatsApp reminders are off. Rate limit 1 send per target per hour (L48, assertActivationSendAllowed). Dispatches PatientPortalAccountCreated → SendActivationMessageListener (app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php). Guardian-only patients get the guardian as target (resolveActivationTargetUser L60-90).
  - Token: issueActivationLinkData L130-145. 64 random chars, sha256 stored, 48h expiry (EXPIRY_HOURS L52), URL `/activate/{token}`.
  - GET /activate/{token}: ActivateAccountController::show (app/Http/Controllers/Auth/ActivateAccountController.php L25-28) → SpaController::activate (SpaController.php L176-191) → inspectToken (valid/expired/consumed; invalid 404).
  - POST /activate/{token}: store (ActivateAccountController L30-81). Turnstile (VerifyTurnstileTokenAction) → ActivateAccountAction (app/Domains/PatientPortal/Actions/ActivateAccountAction.php, password rules) → activateAccountWithPassword (AccountActivationService L330-386, DB transaction, lockForUpdate, sets password, consumed_at). Redirects to /login with flash 'Your account is set up — log in to continue' (ActivateAccountController L79-80, hard-coded English). It does not auto-login.
- **EnsureUserIsPatient**: app/Core/Auth/Middleware/EnsureUserIsPatient.php L20-53. Non-patient → 403 'Access denied. Patient access only.' (L32). Inactive → logout, then 401 JSON or redirect /login (L35-49). Used at routes/panels.php L108 (web panel) and routes/api.php L450 (API group).
- **PanelRedirectToLogin** (app/Core/Auth/Middleware/PanelRedirectToLogin.php L26-87): guests go to /login and the GET intent is saved. Users who can't access the panel are redirected to their own home, else 403. Used at routes/panels.php L26.

## 5. i18n and shell

- **Locale decision**: there is NO per-user locale. No users.locale column (grep of migrations finds only booking_requests.locale and blog_posts.locale). For panels, SpaController L49 sets `lang = app()->getLocale()`, which is APP_LOCALE (config/app.php L93, default 'en'). No middleware calls setLocale for panel requests. Only booking (app/Http/Middleware/BookingPublicPage.php L30-44), public `{locale}` routes (SetPublicLocale) and blog preview call setLocale. The `tl_locale` cookie (app/Support/Localization/PublicLocale.php L11, L32-43) is read only by ResolvePublicLocale (which skips panel paths, L62-72) and BookingPublicPage. The patient panel never reads it.
- **SPA locale**: resources/js/spa/main.tsx L37 `normalizeLocale(config.locale ?? document.documentElement.lang)`. spaConfig has no locale for panels (spaConfig.ts L30-73).
- **Build**: package.json L7 `build` runs `i18n:build` (L9 `php artisan i18n:export`) first. app/Console/Commands/I18nExportCommand.php L13, L19 default output resources/js/generated/i18n. app/Support/Localization/TranslationJsonExporter.php writes {locale}/{group}.json from lang/{locale}/*.php and asserts that groups match across locales (L83-111). Source of truth is lang/*.php. Generated JSON is git-ignored.
- **Loader**: resources/js/spa/lib/i18n/messages.ts L11-13 (kit eager; lazy site|marketing|blog|errors|portal|admin|physio|patient|account|dev). L16-23 documentGroups → portal, account, plus the panel name (patient).
- **t / useT**: global `t()` at resources/js/spa/lib/i18n/t.ts L15-17 (used by all patient pages). Hook `useT()` and `useLocale()` at resources/js/spa/lib/i18n/I18nProvider.tsx L73-81. Provider L29-71 with dir = `dir ?? directionOf(locale)`.
- **Patient lang group**: lang/en/patient.php and lang/ar/patient.php only. No lang-parts folder for patient (resources/lang-parts has only physio/ parts, wired by lang/{en,ar}/physio.php). Both have 202 simple keys. **The ar file is mostly English**: its header L7 says "Arabic mirrors the English until the portals are translated". About 185 of 202 Arabic values are English copies.
- **Hard-coded English in patient pages and shell** (sample):
  - PatientShell.tsx L13 brand; L20 'Patient'→'Your treatment'.
  - HomePage.tsx L203 `${caseCount} cases on record`.
  - TherapistDetailPage.tsx L22-24 'No sessions' / 'session(s)'.
  - CaseDetailPage.tsx L181 'Progression: '; L345/L347 'Session(s) recorded', 'with pain data'; L375 ' · Latest'; L288/L390 ' min'.
  - ProfilePage.tsx L343 'this profile' fallback.
  - Server copy shown directly: PatientCaseDetailResource (see section 3), PatientHomeResource L81, PatientExportsController L60-61, PatientExportController L67/L72 (flash), ActivateAccountController L80, EnsureUserIsPatient L32/L45/L49, LoginResponse L124/L138/L141/L169, AccountActivationService L34/L36/L171/L344/L353/L362.
- **Language switch**: none exists in the physio or patient shells in this checkout (grep of resources/js/spa for language/locale switch finds only booking/BookingLayout.tsx L114-141 with `?lang=`, and auth AuthLocale.tsx). The patient and physio panels cannot change language.
- **RTL**: SpaController L50 hard-codes `dir="ltr"` on `<html>` for every panel. Nothing updates it for panels (only auth/useAuthDocument.ts L21-34 does). The React I18nProvider gets dir from directionOf(locale) (main.tsx L45, I18nProvider L61). So component-level dir flips but the html element stays ltr.
- **Toast**: resources/js/spa/lib/toast/toast.ts (`toast({title, body, status})`). Rendered by components/common/Toaster.tsx, mounted in shells/shared/ShellFrame.tsx L80. Mutations use lib/api/mutation.ts useApiMutation.
- **Modals**: components/common/modal/FormModal.tsx (CaseDetailPage L404) and components/common/modal/ConfirmModal.tsx (ProfilePage L362, BookAppointmentPage L315).

## 6. Tests

**Feature API** (tests/Feature/Api/):
- PatientHomeTest.php: guest 401 / therapist 403; care team hides declined; approve and refuse other patient; decline; stale pending → expired; dismiss notice owner-only.
- PatientTherapistDetailTest.php: auth guard; therapist + cases for approved relationship; on-hold stays on hold; refuses unapproved and other's case.
- PatientCaseDetailTest.php: auth guard; case + sessions + exercises; on-hold shows no case report; refuses other's case and missing document; temp URL for exercise document; queues closed case report and session report, blocks active case (L211).
- PatientBookingTest.php: auth guard; 404 when booking is off; "no clinic taking bookings"; 422 field names and no days at a non-bookable location; days/slots/confirm/cancel appointment; cancel pending request.
- PatientProfileTest.php: auth guard; form hides raw ids; rejects other patient's row; partial update; no-changes; L155 "returns the livewire field name when gender is invalid" (asserts 422 on `gender`; the name is stale, no Livewire); password; reminders; theme; ward identity with phone transfer hold; viewer cannot transfer own access.
- PatientPanelCutoverTest.php (3 tests): guest → /login; therapist → /physio-dashboard; /patient-dashboard/profile returns SPA host doc with id="root", data-portal="patient", title 'TheraLink · Patient Portal', spa basename ''; book-appointment 404 when booking off and SPA when on; /view/case PDF inline with application/pdf. **Asserts on the SPA host HTML string, not Blade/Livewire.** It asserts "the patient panel serves React" and uses withoutVite.
- PatientPanelCutover asserts SPA document markup (no Blade).

**Feature exports** (tests/Feature/Exports/):
- PatientReportViewTest.php: inline PDF with Content-Disposition inline; writes patient.case_report_viewed / session_report_viewed; 403 for other patient, pending, active case; guest → login.
- PatientSessionReportDownloadTest.php: queues session export; rejects outside relationships and pending/declined; asserts `patient.export_requested` audit (L138); PDF renders exercises and pain values; null pain not zero-filled; zero exercises OK.
- PatientPdfExportThrottleTest.php: throttle:pdf-exports on every patient view/download route; 429 after budget.
- DirectExportTest.php L202-250: guest/non-patient redirects; queues case-report export (L216); registers export routes (L247).

**PatientPortal (tests/Feature/Domains/PatientPortal/)**:
- PatientPortalSecurityPassTest.php: guardian isolation (dismiss, approve, decline, dashboard HTML); reports-access no-ops; L218-229 source-scans app/Http/Controllers/Api/Patient/*.php for GuardianService; token not logged or audited during WhatsApp dispatch; rate limit per patient user. **Test titles at L288/L304/L320/L336 say "via direct Livewire call" but call services directly.** No Livewire usage.
- PatientActivationLinkTest.php: WhatsApp link not password; no usable password at creation; set-password form for valid token (asserts data-portal="auth" at L70, SPA marker); sets password and redirects to login with flash; expired/consumed/race submits; blocks login before activation; claimed_at on first login; guardian-only activation.
- PatientActivationConfirmTest.php: WhatsApp send rules for physio-created vs admin-created patients; resend audit; 1/hour rate limit; activation section visibility per patient state (no Blade assertions).
- PatientActivationRateLimitTest.php: 1/hour per target; 30/hour per sender; configured limits; guardian target bucket.
- ActivationScaffoldingTest.php: Twilio call shape; sandbox sender rejected; own vs guardian phone; token + WhatsApp on first send; rate limit; claimed_at and portal_activated audit.
- GuardianPortalAccessTransferTest.php: transfer revokes guardian sessions; claim idempotent; child claim revokes guardian session; single masked transfer audit; Redis sessions destroyed.
- CaseClosedReportEmailTest.php: emails approved patient after first close; skip missing email with audit; no resend after reopen/reclose; defer until approval; CaseClosedWithReport dispatched.
- PhaseDReportsAccessAndNotificationTest.php: auto-decline after 7 days + audit; approve/decline window; expired hides actions; second-therapist notification; surfaced on next dashboard visit; first relationship auto-approved.
- Unit: tests/Unit/Domains/PatientPortal/Repositories/PatientPortalCaseHydrateTest.php.

**Other tests touching the patient panel**:
- Login/redirect: tests/Feature/Api/LoginSpaTest.php L68 (JSON redirect to /patient-dashboard) and L172-176 (login SPA markers); Auth/AccountClaimedAtTest, PhoneLoginTest, LoginIntendedRedirectTest, LoginLockoutTest, PasswordResetTest, AdminDeactivate/ResetSessionRevocation tests (all assertRedirect to /patient-dashboard).
- tests/Feature/Api/SpaShellTest.php L92-97: patient nav URLs, active_paths, settings → /patient-dashboard/profile. L51 test name says "shell-open.blade.php" but asserts JSON.
- tests/Feature/Api/SpaBedrockTest.php L64-69 asserts data-portal="patient" (SPA doc marker).
- tests/Feature/Ui/PageStylesInHeadTest.php L74-82: patient notifications/profile HTML has id="root", data-portal, no body stylesheets.
- tests/Feature/Ui/SpaDocumentTest.php L140.
- tests/Feature/Security/PreventSensitiveResponseCachingTest.php L63 and L107 (robots meta on SPA doc).
- tests/Feature/Notifications/NotificationsPageTest.php L64-83; SidebarUnreadNotificationBadgeTest.php L161.
- tests/Feature/Domains/Booking/BookingFeatureFlagSurfacesTest.php L48-52 (book-appointment 200 vs 404).
- tests/Unit/Architecture/BladeFreeGuardTest.php L56-59 asserts resources/views does not exist.

**Frontend tests**:
- pages/patient/HomePage.test.tsx: counts + approved therapist and record link; booking only when canBook; approve/decline; no buttons on expired/waiting/declined; guardian banner and dismiss notice; empty state and retry.
- pages/patient/TherapistDetailPage.test.tsx: therapist info and file number; cases grouped active/past; open case with encoded id; empty state and missing contacts.
- pages/patient/CaseDetailPage.test.tsx: case header, counts, pain chart, sessions newest-first; session report opens in new tab and queues PDF; closed case offers report and warns when in progress; exercises load before modal and attachment opens; no-sessions and capped copy.
- pages/patient/ProfilePage.test.tsx: own profile load and save; 422 under field; guardian switches to managed profile; phone-transfer confirm; password change and wrong-password; theme picker; reminders toggle; Lebanese number rule; transfer after confirm; retryable load error.
- pages/patient/BookAppointmentPage.test.tsx: book with one therapist/location; consent cleared on server ask; switch therapist and pick who/where; no-days message; list and cancel bookings after confirm; retryable options error.
- pages/patient/PatientTrail.test.tsx: breadcrumbs registered for shell; back links for therapist and case pages (including on failure); no second breadcrumb.
- shells/PatientShell.test.tsx: header "Your treatment"; account menu items; theme apply/save; theme rollback on failure.

**Blade or Livewire assertions**: none in the patient Feature tests. Strings that look like Blade or Livewire are names only (PatientProfileTest L155, PatientPortalSecurityPassTest L288-336, SpaShellTest L51). Other assertions check SPA host-document HTML markers (data-portal, id="root", noindex), which are served by SpaDocument, not Blade.

**PatientPanelCutoverTest** asserts: guest redirect; therapist redirect; profile page is React (id="root", data-portal="patient", title); book-appointment 404 when booking off and React when on; /view/case PDF inline application/pdf.

## 7. Other patient pages

- BookAppointmentPage (/patient-dashboard/book-appointment, EnsureBookingEnabled).
- NotificationsPage (shared, pages/shared/NotificationsPage.tsx; router.tsx L175; route panels.php L124). It is the only other patient page with a nav item.
- Nav (SpaShellBuilder.php L328-337): only Home, Notifications, Profile. There is no booking nav item. Exercises and Appointments appear only in the PatientShell.test fixture.
- PatientTrail is a test only (see section 6).

## Notable findings
1. Audit gap: patient.case/session_report_downloaded are catalogued and presented but never written. The real download audit is `patient.export_downloaded`, which is not in AuditActionCatalog or ActivityLabels. `patient.export_requested` and `patient.export_failed` are also missing from the catalog.
2. Locale: panels are always APP_LOCALE (default en). No user preference. The patient ar copy is almost all English. There is no language switch in the panels.
3. html dir is hard-coded ltr for all panels (SpaController L50).
4. Server-side English strings reach the UI (see section 5 and PatientCaseDetailResource L55-71).
5. GET /patient-dashboard (HomePage) writes via promoteOncePerSession (PatientHomeController L87-97).
6. The no-JS GET export routes (PatientExportController) flash English strings and are not used by the SPA.
7. `--pt-*` tokens do not exist. patient.css only overrides --primary.
```
