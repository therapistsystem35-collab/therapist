# Branch Simplification Report

Review date: 2026-11-04. Branch: `work/from-play`. Base commit: `1cc8fbee`, plus the uncommitted work in the tree.

**Yes, the branch can be simplified quite a bit.** There are about 30 verified opportunities, worth roughly 3,500 lines of code and tests. Almost all of them come from the same few things: copies made while porting each screen one at a time, scaffolding from the migration that is no longer needed now that the guards are strict, and interface layers with only one implementation.

One finding is also a security fix, not just a cleanup. The physio export ownership check is copied in several places, and no copy confirms that the case belongs to the acting therapist.

No code was changed and no tests were run. The key claims were verified by reading the code. The line savings are estimates.

**Scope:** the React-only conversion (Tracks A–F and Z: render pipeline, PDF, mail, booking) and the uncommitted work (new physio endpoints, booking services, error and query-client handling). Parity and error-state findings are in [9-migration-audit-report.md](../react-conversion/9-migration-audit-report.md) and aren't repeated here.

---

## High

### 1. Export ownership check: copied, and missing the therapist check (security)

- **Where:**
  - `app/Http/Controllers/Exports/PhysioExportController.php`: lines 283–306 (`authorizePatientOwnership`, `authorizeCaseBelongsToPatient`), and the new `exerciseProgram()` at lines 117–129, which adds an inline `WorkoutSession` query and a `SessionExercise` count.
  - `app/Domains/Exports/Actions/GeneratePhysioExportAction.php`: lines 252–274.
  - `app/Domains/Exercises/Actions/ExportExerciseProgramAction.php`: lines 50–60.
- **Problem:** the case check only tests `injuries.user_id`, never `injuries.therapist_id`. The rules say the patient-user check alone is not enough.
- **Also duplicated:** `sections` is normalised in the controller (line 102) and again in the action (lines 167–170). Then `ExportCaseReportAction::execute(..., array $sections)` ignores it.
- **Simpler:** one guard in the Injuries domain, built on the existing `InjuryRepository::caseBelongsToPatientAndTherapist` or `PhysioCaseSessionGuard`. The controller, the job and the action all call it. The exercise count becomes a service method, one sections normaliser remains, and the unused `$sections` parameter goes.
- **Saving:** about 70 lines, and the tenant gap closes.

### 2. Patient and case lookup helpers copied into every physio controller

- **`case()`:**
  - Existing copies: `PhysioCaseDetailController.php` (lines 560–580), `PhysioCaseSessionController.php` (337–357) and `PhysioCaseDocumentsController.php` (150–170).
  - The new copy in `PhysioCaseBriefHistoryController.php` (98–116) has drifted: it has no `therapist_id` check, uses `Gate` instead of `can()`, and has no `setRelation`.
- **`patient()`:**
  - Existing copies: `PhysioMedicalHistoryController.php` (502–511), `PhysioSubjectiveInfoController.php` (158–169) and `PhysioPatientProfileController.php` (553–563).
  - New inline copies: `PhysioSleepPatternController.php` (27–32) and `PhysioReportsAccessController.php` (25–28).
- **Simpler:** one shared `PhysioPatientCaseResolver` with `patient($enc, $ability)` and `case($patient, $case, $ability)`, built on `findOwnedCaseRowForTherapist`. The new controllers shrink to about 10 lines each.
- **Saving:** about 100 lines.

### 3. The case section in PDFs is written twice in React and twice in PHP

- **React:**
  - The per-case card: `resources/js/print/PatientRecord.tsx` (lines 340–470) and `resources/js/print/TherapistExportCaseReport.tsx` (153–305).
  - The `Field` and `SubTitle` helpers: `PatientRecord.tsx` (164–175) and `TherapistExportCaseReport.tsx` (93–104).
  - The zod case schemas: `PatientRecord.tsx` (18–46) and `TherapistExportCaseReport.tsx` (23–51).
- **PHP:** `app/Domains/Patients/Support/PatientRecordPrintProps.php` (`case()`, lines 132–202) and `app/Domains/Exports/Actions/RenderTherapistExportCaseReportAction.php` (lines 53–123) map the same fields.
- **Real differences:** the export adds referral, pain points and discharge; the record adds documents and has more physical fields.
- **Simpler:** one `print/components/CaseBlock.tsx` with a shared `printCaseSchema` (a superset, with the extras nullable), and one PHP `CasePrintProps::from(Injury)`.
- **Saving:** about 250 lines.

### 4. Debt-counter scaffolding left over now that every ceiling is 0

- **Where:**
  - `scripts/ui-debt.sh` (142 lines; nothing in CI or `package.json` runs it, only tests).
  - `tests/Unit/Architecture/react-only-ceilings.php` (every ceiling is 0).
  - `tests/Support/ReactOnlyDebt.php` (lines 160–191).
  - `tests/Unit/Architecture/BladeFreeGuardTest.php` (17–33), `TranslationSourceGuardTest.php` (71–79, 85–109) and `UiDebtGuardTest.php` (170–201).
- **Duplicated:**
  - The counts are computed twice, in bash and in PHP, and some tests exist only to check the two agree.
  - The "at or below the ceiling" tests repeat the "is 0" tests.
  - `UiDebtGuardTest`'s `css_lines` and `filament_imports` checks overlap `FilamentRemovedGuardTest` and `BladeFreeGuardTest`.
- **Stale text:** "not 0 yet" at `UiDebtGuardTest.php` (lines 25–27) and `ui-debt.sh` (19–22). The rule file still calls `spa/` "report mode".
- **Simpler:** delete the script and the ceilings file, and keep one strict guard per area that lists any hits as `file:line`.
- **Saving:** about 250 lines.

### 5. The static-page prerender path is used only by tests

- **Where:**
  - `app/Core/Render/SitePage.php`: `NONCE_PLACEHOLDER` (lines 35–36) and `static()` / `serveStatic()` (55–91).
  - `resources/js/renderer/prerender.ts`: lines 20, 104–118 and 136–163.
  - `resources/js/renderer/registry/types.ts`: the `static` / `locales` / `staticProps` / `output` / `hydrate` options (lines 25–43).
  - `app/Http/Errors/ErrorPageResponder.php`: the nonce substitution (lines 136–148).
- **Problem:** the only static entries are the 500, 502 and 503 pages, which have no hydration and are English only. A page with no scripts doesn't need a nonce, and nginx already serves the same file without the substitution.
- **Simpler:** the prerender step writes plain `errors/{code}.html` files for a fixed list of codes, and the responder serves them as they are.
- **Saving:** about 150 lines.

### 6. The booking controller repeats its setup in every action and holds presentation code

- **Where:** `app/Http/Controllers/PublicSite/BookingPublicController.php` (about 1,200 lines).
- **Repeated setup:** `active()` plus `isResponse()` about 15 times, `(int) $link->settings->therapist_id` 18 times and `offeredLocation(...)` 13 times. `offeredCount` runs twice per call with no caching.
- **Presentation in the controller:** the time-step builder (`timeScreen` and `calendar`, lines 283–414). `Api/Patient/PatientBookingController.php` (lines 61–88) has a second, simpler copy that hard-codes 90 days instead of `horizon_days`.
- **Implicit payload pipeline:**
  - `BookingScreenData.php` (lines 58–151) sniffs keys out of a loose array, and `BookingViewSerializer.php` uses reflection.
  - Together they send fields React never reads: `headerMode`, `callUrl`, `whatsAppUrl`, `dateCarbon`, the whole `view` object and the full `result`.
- **Simpler:** a readonly flow context resolved once (an inactive link throws `HttpResponseException`), plus one explicit presenter per screen. The time step moves to `Presentation/BookingTimeStepData`, which the portal can share.
- **Saving:** about 300 lines. The booking snapshots would need re-recording.

---

## Medium

- **16 single-implementation `I*` interfaces in Booking.**
  - `BookingServiceProvider.php` (lines 73–94) binds them, and `Interface/` holds 605 lines.
  - They break the "polymorphic drivers only" rule, and the uncommitted work extends three of them (`IBookingBlockRepository`, `IBookingLinkVisitRepository`, `IStrikeRepository`).
  - Only `IAvailabilityService` is mocked (`PublicBookingRedesignTest.php`, lines 174–177).
  - This is a wide mechanical change (about 60 files), so it belongs in its own PR. About −600 lines.
- **The new booking block endpoints copy existing code.**
  - `PhysioBookingBlockImpactController::data` (lines 51–72) is a verbatim copy of `PhysioSettingsController::storeBookingBlock` (510–528).
  - The physio check runs three times: route middleware, controller and the action trait `ResolvesBookingTherapist`.
  - `abort_unless(config('booking.enabled'), 404)` appears 13 times.
  - **Simpler:** one `PhysioBookingBlocksController` with one `StoreBookingBlockRules`, and a booking-flag middleware. About −50 lines.
- **`BookingPageStatusService` re-implements `BookingOpenGate`.**
  - Its lines 36–49 repeat `BookingOpenGate::openSettingsFor`, and it also repeats `BookingSetupService::enablingProblems`.
  - `BookingLinkStatsService` has a single caller.
  - **Simpler:** one `closedReason(): ?string` on the gate, with the stats folded into `BookingPageStatusData`. About −50 lines.
- **Dead code in the new template responses read model.**
  - In `TemplateResponseService.php`: `submissionsForPicker`, `questionChoices` and `question()` have no callers, `submissions()` is called only from a test, and `chartType()`, the page-size constants and the `$fieldId` filter are unused.
  - In `TemplateResponseRepository.php`: `paginateSubmissions`, the picker and `SUBMISSION_PICKER_MAX` are unused, and the search path always receives `''`.
  - In `TemplateQuestionSummaryData.php`: `fieldId`, `samplePage`, `sampleLastPage` and `chartType` are never emitted.
  - About −160 lines.
- **The three `Physiotherapy*` support classes are the same JSON loader.**
  - `app/Domains/Injuries/Support/{PhysiotherapyCaseCauses,PhysiotherapyCaseTitles,PhysiotherapyInjuryTypes}.php` and their three identical tests differ only in the file path and the `{causes: [...]}` wrapper.
  - **Simpler:** one `SuggestionList::load($file)`, or a static module in the case-form chunk. About −150 lines.
- **Four pages still send their own export POST.**
  - `IncomeStatementPage.tsx` (lines 85–104), `admin/Analytics.tsx` (261–282), `PatientProfilePage.tsx` (689–700) and `ContactSubmissions.tsx` (232–250).
  - `queuePanelExport.ts` ignores `already_in_progress`, bypasses the 419 retry and hard-codes English.
  - `CaseDetailPage` and `AnalysisPage` keep their busy state in `useState`.
  - **Simpler:** one `usePanelExport()` hook built on `useMutation`. About −70 lines.
- **Error toasts on individual mutations repeat the new global `MutationCache.onError`.**
  - New copies: `BookingStrikesCard.tsx` (line 26) and `CaseBriefExtras.tsx` (97). Existing copies: `Exercises.tsx`, `SubjectiveInfoPage.tsx` and `ExerciseDetails.tsx`.
  - Some copies suppress the global fallback message, which leaves an empty toast on network errors.
- **`FormModal` has four close-guard paths, and two are dead.**
  - `beforeClose`, `dirtyKey` and `data-unsaved` have no callers, and `DraftRestoredNote` is used only by the dev showcase.
  - `OverlayPrimitiveGuardTest.php` (lines 107–109) must change in the same edit, and the rule's `SubjectiveInfoPage` reference is stale.
  - About −40 lines.
- **The brief history and diff endpoints repeat existing formatting.**
  - `PhysioCaseBriefHistoryController::show()` re-formats what `CaseAgentBriefSheetQuery::historyItems` already builds, but as `can_delete` instead of `canDelete`.
  - `diff()` handles the "no snapshot" case three times.
  - About −35 lines.
- **Three booking mail classes differ only in `KIND` and the subject key.**
  - `app/Domains/Booking/Mail/Booking{Request,Confirmed,CancelledByPatient}Mail.php`.
  - Merge them into one `BookingTherapistMail(kind)`. Queued jobs store class names, so drain the queue first. About −110 lines.
- **Each mail subject is defined twice.** It's set in every PHP `envelope()` and also required in `renderer/registry/mail.ts`. The `ReactMailable::buildSubject()` fallback never runs, so keep one source. About −40 lines.
- **The site page cache is invalidated by hand,** even though the props are rebuilt on every request anyway.
  - `SitePageCache.php` (lines 55–79), `MarketingHomeCache.php`, and the hooks in `BlogServiceProvider.php`.
  - **Simpler:** key the cache on a hash of page, locale, props and deploy. This changes a documented cache contract. About −90 lines.
- **There are two error-page systems.**
  - `SpaController::errorPage` / `errorDocument` (lines 252–270), `routes/web.php` `/errors/{code}` (86–89), `router.tsx` (84) and `spa/pages/public/ErrorPage.tsx` duplicate `ErrorPageResponder`.
  - Nothing links to them. About −70 lines.
- **Four host HTML templates are copies of each other.**
  - `documents/app.html` is the same as `site.html`, and `auth.html` the same as `booking.html`.
  - `SpaDocumentData` is built five times with the same boilerplate.
  - Other classes call `SpaController` through the container.
  - **Simpler:** one template plus a host factory in `Core/Spa`. About −120 lines.
- **Two circuit breakers use the same algorithm.** Merge `RendererCircuitBreaker` and `OpenAiCircuitBreaker` into one parameterised `Core\Support\CircuitBreaker`. `RendererCircuitBreaker::isOpen()` is never called. About −75 lines.
- **Print templates repeat their headers and footers.**
  - The clinic frame is repeated in `CaseReport`, `TherapistExportCaseReport` and `PatientRecord`, and the therapist frame in `PatientCaseReport` and `PatientSessionReport`.
  - The `dash` helper is defined in six templates, and the `statusTone` match appears three times.
  - Templates wrap `PrintTable` in empty checks it already handles.
  - **Simpler:** `ClinicReportFrame` and `TherapistReportFrame` components, plus a `ReportHeaderProps` class. About −185 lines.
- **Four export download controllers and four URL actions are near copies.**
  - `app/Http/Controllers/Exports/{Admin,Patient,Physio,Therapist}ExportDownloadController.php` and the `Generate*ExportDownloadUrlAction` classes.
  - One controller plus a strategy route default would replace them. This predates the branch. About −150 lines.
- **PDF actions return different types.** Callers rebuild `{contents, file_name, mime_type}` by hand, and all eight calls pass the logo and `'en'` explicitly. **Simpler:** every action returns `ExportBinary`, and `PdfRenderer` defaults the locale and fills in the logo. About −40 lines.
- **Booking `/times` is the same as `/time`.** Only the selected day differs. Drop the route, the `Times` screen case and two snapshots. About −25 lines.
- **The PHP test helper rebuilds React text.** `tests/Feature/Domains/Booking/Support/BookingScreenTestHelpers.php` feeds about 171 `assertBookingSee` / `assertManageSee` calls; assert on props instead. This is known debt. About −450 test lines.

---

## Low

- **Render internals:**
  - `RenderContext` is provided but never read.
  - The `RenderedPage` fields `html`, `locale` and `dir` are read only in tests.
  - The `=== 'ar'` locale normalisation is copied five times.
- **Dead flags:**
  - `TemplateManagementHold::active()` always returns `false`.
  - `->defaults('cutover', true)` at `routes/web.php` line 96 is read by nothing.
  - The `SpaShellBuilder` nav fields `ghost` and `new_tab` are always false, but the client still branches on them.
- **Small helpers copied around:** the cache-busting asset URL helper exists four times, the panel theme list is defined twice, and the blog chrome fixture repeats the marketing fixture.
- **Print and mail kit:**
  - The PDF footer builder is copied in `ExerciseProgram.tsx`.
  - `registry/print.ts` writes `pdf: () => reportPdf()` five times.
  - The mail parts repeat `portal=` on every line.
- **PDF contract tests:** `PdfContractCases.php` has a dead Blade branch and duplicated helpers. `PdfRenderContractTest.php` reads `print.ts` as text, which the rules forbid.
- **Appointment status:** `PhysioAppointmentStatusController` copies the calendar controller's lookup and hard-codes the statuses instead of using the `AppointmentStatus` enum. The stats cache is forgotten from six controllers.
- **422 errors:** the new single-endpoint controllers return them in different shapes, one as a hand-built `{message}` and one as a `ValidationException` with a field key.
- **`MedicalHistoryPage.tsx`:** it builds five config factories on every render, and duplicates its row actions and delete `ConfirmModal` across sections.
- **`CaseAgentContextDiffService`:** it builds the `CaseAgentContextChange` DTO and immediately flattens it, and it returns English UI labels from Core.
- **Booking small rules:**
  - The session length by patient type is computed six times.
  - `BookingBlockValidator::timezoneFor` repeats `IAppointmentClock::practiceZone`.
  - The block-overlap check differs between the impact preview and the slot engine around daylight-saving changes.
- **Booking snapshots:** they carry the full 242-country list about 8 times (about 240 KB).
- **Booking phone:** the number loses its country when the patient goes back, because `phoneNational` drops it.

---

## Suggested order

1. Fix the export tenant check (High 1), since it's the security item.
2. Do the cheap deletions: dead code, debt scaffolding, dead flags and the static-page path.
3. Merge the copied helpers: physio lookups, `Physiotherapy*` loaders, the export hook and the mail classes.
4. Give the booking presenter rework (High 6) and the interface removal (Medium) a PR each.
