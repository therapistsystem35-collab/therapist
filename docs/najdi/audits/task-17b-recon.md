# Task 17b Recon — Non-Blocking Native Browser Downloads for All Exports

**Scope:** Convert all 12 download/export triggers from Livewire `wire:click` to plain HTTP GET routes that stream files directly.  
**Branch:** `dev`  
**Date:** 2026-07-16  
**Mode:** Phase 1 recon only (no code changes).  
**Supersedes:** Queued-export architecture from `task-17-recon.md` — that approach is scrapped.

---

## Verdict (read this first)

| Question | Answer |
|---|---|
| Inventory still 14 surfaces (12 downloads + 2 views)? | **Yes** — same list; no new export triggers found |
| Any export already a native GET download? | **Only the 2 patient “View” inline PDF routes** (out of scope) |
| Current trigger mechanism for all 12 downloads? | **Livewire `wire:click` → `RequestsQueuedExport::queueExport()`** — partial Task 17 queued-export implementation is already on `dev` |
| Does queued export fix the UX complaint? | **No** — triggers still go through Livewire; user gets a toast + notification round-trip instead of an immediate browser download |
| Signed URLs required? | **No** — session cookie auth + route-level ownership checks are sufficient |
| Any export blocked on non-serializable UI state? | **None blocked** — patient export modal is the richest case but fits a GET form cleanly (see §1b #6–7) |
| Code to back out in Phase 2? | **Yes** — `generated_exports`, `ProcessExportJob`, `ExportKind`, R2 export storage, `RequestsQueuedExport`, `DownloadExportController`, generators registry, `QueuedExportTest` |

---

## Changes since `task-17-recon.md` (2026-07-15)

The original recon described **synchronous** Livewire downloads blocking the request cycle. Since then, a **queued-export MVP was partially implemented** on `dev`:

| Area | Then (recon) | Now (`dev`) |
|---|---|---|
| Trigger | `wire:click` → direct `streamDownload()` / `Excel::download()` | `wire:click` → `queueExport()` → toast “Export queued” |
| Generation | Inline in Livewire request | `ProcessExportJob` → generator handler → R2 via `ExportStorageService` |
| Domain actions | Some inline in Filament pages | Extracted: `ExportPhysioAnalyticsPdfAction`, `ExportPhysioAnalyticsExcelAction`, `ExportPhysioInactivePatientsExcelAction`, `ExportAppointmentsDayPdfAction`, `ExportAppointmentsWeekPdfAction`; others already existed |
| Export-lock UX | Alpine `exportLocked` on Admin Analytics + Physio Analysis | **Removed** — no `exportLocked` / `exportSubmitting` / `exportDayPdfSubmitting` in blades today |
| Loading UX | Partial double-click guards | Admin Patients + Income Statement still use `wire:loading` “Generating…” on export buttons |
| Tests | None for exports | `tests/Feature/Exports/QueuedExportTest.php` (12 triggers via Livewire) |
| Routes | None | `GET /exports/{uuid}/download` → `DownloadExportController` (R2 signed redirect) |

**Phase 2 must revert the queued layer** and wire GET controllers to the existing domain actions’ direct-download paths (`execute()` / `download()` / `GeneratedExportBinary` wrapped in `streamDownload`).

---

## 1a. Export / download inventory (confirmed)

Same 14 surfaces as `task-17-recon.md` §1a. No additions or removals.

| # | Panel | Surface | In scope for Task 17b? |
|---|---|---|---|
| 1 | Admin | Analytics CSV | ✅ Download trigger |
| 2 | Admin | Patients Excel | ✅ Download trigger |
| 3 | Physio | Analysis PDF | ✅ Download trigger |
| 4 | Physio | Analysis Excel | ✅ Download trigger |
| 5 | Physio | Analysis inactive patients Excel | ✅ Download trigger |
| 6 | Physio | Patient profile export modal | ✅ Download trigger |
| 7 | Physio | Case detail export modal | ✅ Download trigger |
| 8 | Physio | Income Statement PDF | ✅ Download trigger |
| 9 | Physio | Appointments “Print Day” | ✅ Download trigger |
| 10 | Physio | Appointments “Export week” | ✅ Download trigger |
| 11 | Patient | Case report Download | ✅ Download trigger |
| 12 | Patient | Session row Download | ✅ Download trigger |
| 13 | Patient | Case report View | ❌ Out of scope — already GET inline PDF |
| 14 | Patient | Session View | ❌ Out of scope — already GET inline PDF |

---

## 1b. Per-download trigger recon (12 rows)

### Auth pattern summary (§1c preview)

| Panel middleware | Role gate | Extra route-level check needed |
|---|---|---|
| Admin: `EnsureUserIsAdmin` | `abort_unless(auth()->user()?->isAdmin(), 403)` | None — admin sees all platform data |
| Physio: `EnsureUserIsPhysioTherapist` | `$this->authorize('viewAny', Patient::class)` where used today | **Therapist-scoped resources:** derive `therapistId` from `auth()->id()`, never trust URL; verify patient/case ownership when IDs appear in URL |
| Patient: `EnsureUserIsPatient` | `mount()` checks on `CaseDetail` | Replicate `PatientReportViewService` / `CaseDetail` guards: `userOwnsPatient`, `reports_access_status === Approved`, case closed + `hasReport()` for case PDF |

**Signed URLs:** Not required. User is logged into the Filament panel; session cookie authenticates the GET. Ownership checks at the controller prevent IDOR (e.g. physio A cannot pass physio B’s `patient_id`).

---

### Download inventory table

| # | Panel / surface | Current Livewire method | Current auth (where it runs) | URL parameters needed | Parameter source today | Serialization / trigger notes | Route auth (Phase 2) |
|---|---|---|---|---|---|---|---|
| 1 | Admin · Analytics CSV | `Analytics::exportCsv()` | `abort_unless(isAdmin)` in page `mount()` + export method (now only in `mount`; export delegates to queue) | `period` (`weekly`\|`monthly`\|`yearly`), `date_from`, `date_to` (optional; empty = period preset) | `$this->period`, `$this->dateFrom`, `$this->dateTo` | Trivial query string. Link built at render: `href="{{ route(..., ['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo]) }}"` | Panel admin middleware + `isAdmin()` in controller |
| 2 | Admin · Patients Excel | `Patients::exportExcel()` | Admin panel middleware only (no explicit check on export) | `search`, `therapist_search`, `status` (`active`\|`disabled`\|empty) | `$this->search`, `$this->therapistSearch`, `$this->statusFilter` | Trivial query string. Omit empty params. | Panel admin middleware + `isAdmin()` in controller |
| 3 | Physio · Analysis PDF | `Analysis::exportPdf()` | `$this->authorize('viewAny', Patient::class)` in export method | `period`, `date_from`, `date_to` | Same as #1 + server derives `from`/`to` via `resolveDateRange()` | Controller must replicate `resolveDateRange()` from `Analysis` (or shared helper). `therapistName` from `auth()->user()->fullName()` — not from URL. | Panel physio middleware + `authorize('viewAny', Patient::class)` + `therapistId = auth()->id()` |
| 4 | Physio · Analysis Excel | `Analysis::exportExcel()` | Same as #3 | Same as #3 | Same as #3 | Same as #3 | Same as #3 |
| 5 | Physio · Inactive patients Excel | `Analysis::exportInactivePatients()` | Same as #3 | **None** (therapist implied) | Queue payload: `{ therapistId }` only | Export uses `InactivePatientsExport($therapistId)` — **not** filtered by analytics date range (matches page behavior: full inactive list for therapist). Plain `<a href="...">` with no query params. | Panel physio middleware + `viewAny` + `therapistId = auth()->id()` |
| 6 | Physio · Patient record PDF | `PatientProfile::exportRecord()` | `abort_unless(Patient::where(id, therapist_id)->exists())` + section whitelist in page | `patient_id` (encrypted), `sections[]` (repeatable: `personal_info`, `referral`, `medications`, `medical_history`, `surgical_history`, `rehabilitation`, `cases`, `notes`) | `$this->patientId` (from encrypted query on page), `$this->exportSections` | **Flag — richest UI state, still clean:** Modal has Alpine scope (`full`/`case`) + `wire:model` checkboxes. **Recommended:** replace Download button with `<form method="GET" action="...">` using plain checkboxes `name="sections[]"` (scope pills toggle `checked` client-side, mirroring `applyExportScope`). Drop `wire:click` on submit. `patient_id` = `$encryptedPatientId` hidden field. | Decode `patient_id` → `authorizePatientOwnership($patientId)` + whitelist sections (same as page) |
| 7 | Physio · Case report PDF | `PatientCaseDetail::exportCase()` | Same ownership `abort_unless` as #6 | `patient_id` (encrypted), `case_id` (encrypted), `sections[]` (`personal_info`, `referral`, `cases`, `notes` only) | `$this->patientId`, `$this->caseId`, `$this->exportSections` | Same GET-form approach as #6. Case page already has `$encryptedPatientId` / `$encryptedCaseId`. Controller must `authorizePatientOwnership` + `authorizeCaseBelongsToPatient`. | Same as #6 + case belongs to patient |
| 8 | Physio · Income Statement PDF | `IncomeStatement::exportPdf()` | Implicit via `resolveTherapistId()` (0 → empty data; no explicit policy call on export) | `period`, `date_from`, `date_to`, `currency` (`USD`\|`LBP`) | `$this->period`, `$this->dateFrom`, `$this->dateTo`, `$this->displayCurrency`; `bucket` + `lbpRate` derived server-side | `bucket` from `resolveBucket($from, $to)` — **do not pass in URL**; recompute in controller. `lbpRate` from `auth()->user()->therapistProfile->lbp_rate`. Link reflects live currency toggle. | Panel physio middleware + `therapistId = auth()->id()` + therapist profile exists |
| 9 | Physio · Appointments day PDF | `Appointments::exportDayPdf()` | `abort_unless(auth()->check() && therapistProfile !== null)` | `year`, `month`, `day` | `$this->currentYear`, `$this->currentMonth`, `$this->currentDay` | **Status filter intentionally excluded** (comment in page: printout is complete schedule). Link built from current calendar position at render. | Panel physio middleware + `therapistId = auth()->id()` + profile check; repository scoped by therapist |
| 10 | Physio · Appointments week PDF | `Appointments::exportWeekSchedule()` | Same as #9 | `year`, `month`, `day` (anchor day; week = Sun–Sat containing that day) | Same as #9 | Same as #9. `ExportAppointmentsWeekPdfAction` resolves week start from Y/M/D. | Same as #9 |
| 11 | Patient · Case report Download | `CaseDetail::downloadCaseReport()` | `mount()`: `isPatient`, injury exists, `userOwnsPatient`, `reports_access_status === Approved`; export: `injury->status === 'closed' && hasReport()` | `injuryId` (route param) | `$this->injuryId` from page slug `case/{injuryId}` | Plain `<a href="{{ route('patient.exports.case-report', $injuryId) }}">`. View link already uses GET pattern (`report.case.view`). | Panel patient middleware + replicate `PatientReportViewService` checks + download audit `patient.case_report_downloaded` |
| 12 | Patient · Session Download | `CaseDetail::downloadSessionReport($id)` | `mount()` guards + `session->injury_id === $this->injuryId` | `injuryId` (route or query), `sessionId` | Session id from loop; injury from page | Per-row `<a href="{{ route(..., ['injuryId' => $injuryId, 'sessionId' => $session->id]) }}">`. | Panel patient middleware + session belongs to injury + `userOwnsPatient` + reports approved |

---

### Per-entry notes

#### Admin (2)

**1. Admin Analytics CSV**
- **Trigger:** `resources/views/filament/admin/pages/analytics.blade.php` — `wire:click="exportCsv"` (export-lock Alpine removed since original recon).
- **Domain:** `ExportAdminAnalyticsAction::execute()` → `streamDownload()` (also `generate()` → `GeneratedExportBinary` for queued path).
- **Queued today:** Yes — `ExportKind::AdminAnalyticsCsv`.

**2. Admin Patients Excel**
- **Trigger:** `resources/views/filament/admin/pages/patients.blade.php` — `wire:click="exportExcel"` + `wire:loading` spinner.
- **Domain:** `AdminPatientsExport::download()` (temp file + `deleteFileAfterSend`).
- **Queued today:** Yes — `ExportKind::AdminPatientsXlsx`.

#### Physio (8)

**3–5. Physio Analysis**
- **Trigger:** `resources/views/filament/physio/pages/analysis.blade.php` — PDF, Excel, inactive Export buttons (all `wire:click`).
- **Domain:** `ExportPhysioAnalyticsPdfAction`, `ExportPhysioAnalyticsExcelAction`, `ExportPhysioInactivePatientsExcelAction`.
- **Auth:** `PatientPolicy::viewAny` (therapist role).
- **Queued today:** Yes — three `ExportKind` values.

**6–7. Patient / case export modals**
- **Trigger:** `resources/views/filament/physio/patients/partials/export-modal.blade.php` — `$wire.exportRecord()` / `$wire.exportCase()` on button click; checkboxes use `wire:model="exportSections.*"`; scope pills call `$wire.applyExportScope()`.
- **Domain:** `ExportPatientRecordAction`, `ExportCaseReportAction` (return DomPDF; caller streams).
- **Auth:** `Patient::where(id)->where('therapist_id', auth()->id())->exists()` + section whitelist (record: 8 keys; case: 4 keys).
- **Queued today:** Yes — `PhysioPatientRecordPdf`, `PhysioCaseReportPdf`.
- **Phase 2 form choice:** GET form with `sections[]` checkboxes — least rework vs wiring Alpine to build a query string; aligns with Pattern A modal footer (replace submit button, keep scope pills as client-side checkbox toggles).

**8. Income Statement**
- **Trigger:** `resources/views/filament/physio/pages/finance/income-statement.blade.php` — `wire:click="exportPdf"` + `wire:loading`.
- **Domain:** `ExportIncomeStatementAction` + `TransactionService::getStatementForPeriod()`.
- **Queued today:** Yes — `PhysioIncomeStatementPdf`.

**9–10. Appointments**
- **Trigger:** `resources/views/filament/physio/pages/appointments.blade.php` — `wire:click="exportDayPdf"` / `exportWeekSchedule"`; visibility toggled by Alpine `calView` (day vs week).
- **Domain:** `ExportAppointmentsDayPdfAction`, `ExportAppointmentsWeekPdfAction`.
- **Queued today:** Yes — `PhysioAppointmentsDayPdf`, `PhysioAppointmentsWeekPdf`.

#### Patient portal (2 downloads)

**11–12. Case / session downloads**
- **Trigger:** `resources/views/filament/patient/pages/case-detail.blade.php` — `wire:click` Download buttons; View already uses native `<a href>` to `report.case.view` / `report.session.view`.
- **Domain:** `RenderPatientCaseReportAction`, `RenderPatientSessionReportAction`.
- **Audit:** Queued generators log `patient.case_report_downloaded` / `patient.session_report_downloaded`; view service logs `*_viewed`. Direct-download controller should preserve download audit events.
- **Queued today:** Yes — `PatientCaseReportPdf`, `PatientSessionReportPdf`.

---

## 1c. Auth pattern for signed vs plain routes

### Recommendation: **plain authenticated GET routes** (no Laravel signed URLs)

| Concern | Assessment |
|---|---|
| Session auth for same-tab download | ✅ Filament panels already run `StartSession` + `authMiddleware`. A `<a href>` or `<form method="GET">` from an authenticated page sends the session cookie. |
| CSRF on GET | Not required for idempotent file downloads. |
| IDOR via manipulated query params | ⚠️ Must enforce in **controller**, not only panel middleware — especially physio `patient_id` / `case_id` and patient `injuryId` / `sessionId`. |
| Therapist ID in URL | ❌ **Never accept `therapistId` from client** — always `auth()->id()` for physio exports. |
| Admin exports | Admin role sufficient; no per-resource ownership. |
| Signed URLs | Only needed for unauthenticated or email links. Neither applies here. |

### Ownership checks to replicate per panel

```
Admin controller:
  abort_unless(auth()->user()?->isAdmin(), 403)

Physio controller (patient-scoped):
  Patient::where('id', $patientId)->where('therapist_id', auth()->id())->exists()
  + authorizeCaseBelongsToPatient($caseId, $patientUserId) when case involved

Patient controller:
  IPatientPortalRepository::userOwnsPatient(auth()->id(), $patientId)
  + reports_access_status === Approved
  + case: closed && hasReport()
  + session: session.injury_id matches injury context
```

---

## Export-lock / loading UX to remove

| Location | Current state | Phase 2 action |
|---|---|---|
| Admin Analytics | No lock (removed) | Replace button with `<a>` — no lock needed |
| Physio Analysis | No lock (removed) | Same |
| Admin Patients | `wire:loading` on export | Remove with `<a>` |
| Income Statement | `wire:loading` “Generating…” | Remove with `<a>` |
| Appointments | Plain `wire:click` | Replace with `<a>` |
| Export modal | No `exportSubmitting` today | GET form submit — optional brief disabled state on click (polish only) |
| Patient portal | `wire:loading` on download buttons | Replace with `<a>` |

---

## Proposed route layout (Phase 2 sketch — not implemented)

Register via panel `authenticatedRoutes()` (mirrors patient view routes) or dedicated controller groups:

| Route (illustrative) | Handler delegates to |
|---|---|
| `GET /admin-dashboard/exports/analytics` | `ExportAdminAnalyticsAction::execute()` |
| `GET /admin-dashboard/exports/patients` | `AdminPatientsExport::download()` |
| `GET /physio-dashboard/exports/analytics/pdf` | `ExportPhysioAnalyticsPdfAction` → stream |
| `GET /physio-dashboard/exports/analytics/xlsx` | `ExportPhysioAnalyticsExcelAction` → stream |
| `GET /physio-dashboard/exports/inactive-patients` | `ExportPhysioInactivePatientsExcelAction` → stream |
| `GET /physio-dashboard/exports/patient-record` | `ExportPatientRecordAction` → stream |
| `GET /physio-dashboard/exports/case-report` | `ExportCaseReportAction` → stream |
| `GET /physio-dashboard/exports/income-statement` | `ExportIncomeStatementAction` → stream |
| `GET /physio-dashboard/exports/appointments/day` | `ExportAppointmentsDayPdfAction` → stream |
| `GET /physio-dashboard/exports/appointments/week` | `ExportAppointmentsWeekPdfAction` → stream |
| `GET /patient-dashboard/exports/case/{injuryId}` | `RenderPatientCaseReportAction` → stream + audit |
| `GET /patient-dashboard/exports/session/{sessionId}` | `RenderPatientSessionReportAction` → stream + audit |

---

## Code to back out (queued-export scrapped)

| Artifact | Path / note |
|---|---|
| Trait on all 12 pages | `app/Filament/Concerns/RequestsQueuedExport.php` |
| Orchestration | `RequestExportAction`, `DownloadExportAction`, `ProcessExportJob`, `CleanupExpiredExportsJob` |
| Storage | `generated_exports` migration, `GeneratedExport` model, `ExportStorageService`, `R2PathBuilder::exportPath()` |
| Enum / events | `ExportKind`, `ExportReady`, `ExportFailed` |
| HTTP | `DownloadExportController`, `routes/web.php` `exports.download` |
| Registry | `ExportServiceProvider`, 12 `*Generator` classes |
| Tests | `tests/Feature/Exports/QueuedExportTest.php` — replace with direct-route feature tests |

**Keep:** Domain actions (`Export*Action`, `AdminPatientsExport`, `Render*Action`, `InactivePatientsExport`, etc.) — generation logic is correct; only the delivery path changes.

---

## Flags / risks

| Item | Severity | Note |
|---|---|---|
| Patient export modal | Low | GET form with `sections[]` is straightforward; scope pills need client-side checkbox sync (replace `$wire.applyExportScope` on submit path, or keep it for preview only) |
| Large patient record PDF | Info | Still synchronous generation in GET request — browser won't lock UI, but very large exports may take time to start download; acceptable per task scope (no queue) |
| Admin Patients Excel scale | Info | Unbounded `listAllWithFilters()` — same as today; not a regression |
| `ExportAdminAnalyticsAction` / others dual API | Low | Controllers call `execute()` or wrap `generate()` in `streamDownload` — generators can be deleted |
| Inactive patients vs analytics period | Info | Export ignores date filters by design — document in tests |

**No export requires a workaround outside URL/GET form.**

---

## Phase 2 checklist (post-approval)

1. Back out queued-export infrastructure (table, jobs, trait, generators, download controller).
2. Add 12 GET routes + thin controllers (auth + param validation + domain action + `streamDownload`/`download`).
3. Replace all `wire:click` export buttons with `<a href>` or GET `<form>` (modal).
4. Build query strings from Livewire state at Blade render time for filter-driven exports.
5. Remove `wire:loading` / any remaining export-lock UX on export buttons.
6. Add feature tests: auth rejection per panel + happy path per panel (at least one export each).
7. Run full test suite vs baseline.

---

## Files referenced

| Area | Key paths |
|---|---|
| Livewire triggers | `app/Filament/Admin/Pages/Analytics.php`, `Patients.php`; `app/Filament/Physio/Pages/Analysis.php`, `Appointments.php`, `Finance/IncomeStatement.php`; `app/Filament/Physio/Patients/Pages/PatientProfile.php`, `PatientCaseDetail.php`; `app/Filament/Patient/Pages/CaseDetail.php` |
| Blades | `resources/views/filament/admin/pages/analytics.blade.php`, `patients.blade.php`; `resources/views/filament/physio/pages/analysis.blade.php`, `appointments.blade.php`, `finance/income-statement.blade.php`; `resources/views/filament/physio/patients/partials/export-modal.blade.php`; `resources/views/filament/patient/pages/case-detail.blade.php` |
| Domain actions | `ExportAdminAnalyticsAction`, `AdminPatientsExport`, `ExportPhysioAnalyticsPdfAction`, `ExportPhysioAnalyticsExcelAction`, `ExportPhysioInactivePatientsExcelAction`, `ExportPatientRecordAction`, `ExportCaseReportAction`, `ExportIncomeStatementAction`, `ExportAppointmentsDayPdfAction`, `ExportAppointmentsWeekPdfAction`, `RenderPatientCaseReportAction`, `RenderPatientSessionReportAction` |
| Auth helpers | `AuthorizesPhysioPatientAccess`, `PatientPolicy`, `PatientReportViewService` |
| Queued (to remove) | `RequestsQueuedExport`, `ProcessExportJob`, `generated_exports`, `ExportServiceProvider`, `DownloadExportController` |
| Panels | `AdminPanelProvider`, `PhysioPanelProvider`, `PatientPanelProvider` |

---

**Stop here — awaiting review before Phase 2 implementation.**
