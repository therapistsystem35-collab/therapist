# Task 17 Recon — Queued CSV/PDF/Excel Export Generation

**Scope:** All CSV, Excel, and PDF download/export entry points across Admin, Physio, and Patient panels.  
**Branch:** `dev`  
**Date:** 2026-07-15  
**Mode:** Phase 1 recon only (no code changes).

---

## Verdict (read this first)

| Question | Answer |
|---|---|
| Total export/download entry points found? | **14** (12 explicit exports + 2 patient inline-view routes that synchronously render the same PDFs) |
| Anything already queued? | **No** — zero export jobs; all generation is synchronous in the HTTP/Livewire request |
| Queue driver in dev/prod? | **`redis`** (`.env`, `docker-compose.local.yml`, dedicated `queue` service running `queue:work`) |
| Queue in tests/CI only? | **`sync`** forced via `phpunit.xml`, `.env.testing`, GitHub Actions |
| Notification system supports download links today? | **No** — title/message only; no `action_url` / metadata column |
| R2 storage pattern to reuse? | **`PatientDocumentStorage::disk()`** + **`R2PathBuilder`** — not `IStorageService` (quota/stats only) |
| Export-lock UX exists? | **Partial** — double-click guard on Admin Analytics + Physio Analysis PDF/Excel only |
| Hard sync requirements found? | **None confirmed** — inline patient “View” is the closest UX edge case (see §1a note) |
| Recommended job pattern? | **One orchestrator job + per-type generator handlers** (not 12 job classes, not one untyped mega-job) |

---

## 1a. Export / download inventory

### Summary table

| # | Panel | Page / surface | Trigger (UI) | Livewire / route method | Domain action / class | Format | Generation path | Est. time* | Storage today |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Admin | Analytics | “Export CSV” button | `Analytics::exportCsv()` | `ExportAdminAnalyticsAction` | CSV | Sync `response()->streamDownload()` over in-memory rows | Small (1–3 s) | Stream only — no disk/R2 |
| 2 | Admin | Patients | “Export Excel” button | `Patients::exportExcel()` | `AdminPatientsExport::download()` | XLSX | Sync: temp file via `SimpleXlsxWriter::toFile()` → `response()->download()` → `deleteFileAfterSend(true)` | Medium–large (scales with `listAllWithFilters()` — unbounded) | Temp local file only |
| 3 | Physio | Analysis | “Export PDF” button | `Analysis::exportPdf()` | Inline DomPDF in page (`Pdf::loadView('exports.analytics-report')`) | PDF | Sync stream | Medium (multiple analytics queries + DomPDF) | Stream only |
| 4 | Physio | Analysis | “Export Excel” button | `Analysis::exportExcel()` | `AnalyticsExport` (Maatwebsite Excel) | XLSX | Sync `Excel::download()` | Medium | Maatwebsite temp (framework-managed) |
| 5 | Physio | Analysis | Inactive patients “Export” | `Analysis::exportInactivePatients()` | `InactivePatientsExport` | XLSX | Sync `Excel::download()` | Small–medium (therapist-scoped list) | Maatwebsite temp |
| 6 | Physio | Patient profile | Export modal → “Download PDF” | `PatientProfile::exportRecord()` | `ExportPatientRecordAction` | PDF | Sync stream after full patient graph load + form entries | **Large** (worst case: all sections, many cases/sessions/forms) | Stream only |
| 7 | Physio | Case detail | Export modal → “Download PDF” | `PatientCaseDetail::exportCase()` | `ExportCaseReportAction` | PDF | Sync stream | Medium | Stream only |
| 8 | Physio | Finance → Income Statement | “Export PDF” | `IncomeStatement::exportPdf()` | `ExportIncomeStatementAction` | PDF | Sync stream | Small–medium (date-range transactions) | Stream only |
| 9 | Physio | Appointments | “Print Day” | `Appointments::exportDayPdf()` | Inline DomPDF (`day-print` blade) | PDF | Sync stream | Small (single day) | Stream only |
| 10 | Physio | Appointments | “Export week” | `Appointments::exportWeekSchedule()` | Inline DomPDF (`week-print` blade) | PDF | Sync stream | Small–medium (7 days) | Stream only |
| 11 | Patient | Case detail | “Download” (case report) | `CaseDetail::downloadCaseReport()` | `RenderPatientCaseReportAction` | PDF | Sync stream + audit log | Small–medium | Stream only; action comment: *“On-demand render only — nothing is written to storage”* |
| 12 | Patient | Case detail | Session row download icon | `CaseDetail::downloadSessionReport($id)` | `RenderPatientSessionReportAction` | PDF | Sync stream + audit log | Small | Stream only |
| 13 | Patient | Case detail | “View” (case report) | Route `GET /patient-dashboard/view/case/{injuryId}` | `PatientReportViewService::getCaseReportForViewing()` → same render action | PDF inline | Sync inline response (not attachment) | Small–medium | Stream only |
| 14 | Patient | Case detail | Session row “View” icon | Route `GET /patient-dashboard/view/session/{sessionId}` | `PatientReportViewService::getSessionReportForViewing()` | PDF inline | Sync inline response | Small | Stream only |

\*Est. time is qualitative from query/render complexity — no benchmarks in repo. DomPDF on large patient records is the highest risk.

### Per-entry detail

#### Admin panel (2 exports)

**1. Admin Analytics CSV**
- **Trigger:** `resources/views/filament/admin/pages/analytics.blade.php` — `wire:click="exportCsv"` with Alpine `exportLocked` double-click guard.
- **Path:** `ExportAdminAnalyticsAction::execute()` aggregates summary + chart tables, writes CSV via `fputcsv` to `php://output`, audits `admin.analytics_exported`.
- **Auth:** `abort_unless(auth()->user()?->isAdmin(), 403)` in page method.
- **Queued today:** No.

**2. Admin Patients Excel**
- **Trigger:** `resources/views/filament/admin/pages/patients.blade.php` — `wire:click="exportExcel"`.
- **Path:** `AdminPatientsExport` loads **all** patients matching filters via `IAdminPatientRepository::listAllWithFilters()` (no pagination cap), writes XLSX to temp dir, downloads, deletes temp file.
- **Auth:** Admin panel middleware only — no explicit `$this->authorize()` on export method.
- **Queued today:** No.
- **Scale note:** Only export that can grow with entire platform patient count.

#### Physio panel (8 exports)

**3–5. Physio Analysis (PDF, Excel, inactive patients)**
- **Trigger:** `resources/views/filament/physio/pages/analysis.blade.php`.
- **Path:** PDF built in-page; Excel via `AnalyticsExport` (8 sheets); inactive via `InactivePatientsExport`.
- **Auth:** `$this->authorize('viewAny', Patient::class)` on export methods.
- **Export-lock UX:** Alpine `exportLocked` + Livewire commit hook — disables buttons, shows “Downloading…” during sync request (lines 60–123).
- **Queued today:** No.

**6–7. Patient record / case report PDFs**
- **Trigger:** Shared partial `resources/views/filament/physio/patients/partials/export-modal.blade.php` — modal with section checkboxes; `exportSubmitting` lock; calls `$wire.exportRecord()` or `$wire.exportCase()`.
- **Path:** Domain actions return DomPDF instance; page wraps in `response()->streamDownload()`.
- **Auth:** Ownership `abort_unless(Patient::where(...)->where('therapist_id', auth()->id())->exists(), 403)` + section whitelist.
- **Queued today:** No.
- **Scale note:** `ExportPatientRecordAction` eager-loads injuries → sessions → exercises, assessments, documents, plus all `FormEntry` rows — heaviest export in the system.

**8. Income Statement PDF**
- **Trigger:** `resources/views/filament/physio/pages/finance/income-statement.blade.php` — `wire:click="exportPdf"`, `wire:loading` “Generating…”.
- **Path:** Resolves date range + currency, `TransactionService::getStatementForPeriod()`, `ExportIncomeStatementAction`.
- **Queued today:** No.

**9–10. Appointment day/week PDFs**
- **Trigger:** `resources/views/filament/physio/pages/appointments.blade.php` — Alpine `exportDayPdfSubmitting` / `exportWeekScheduleSubmitting` via `runWire()`.
- **Path:** Repository fetch → group by day → DomPDF. Comments explicitly note base64 logo embedding *“keeps the export self-contained for queue jobs”* — forward-looking, not implemented.
- **Auth:** Therapist profile check + scoped repository queries.
- **Queued today:** No.
- **UX note:** Comments describe receptionist handoff / printable schedule — async is acceptable if notification is fast; no hard sync requirement found.

#### Patient panel (4 surfaces, 2 render paths)

**11–12. Download buttons**
- Same render actions as physio-side portal reports but different blade templates (`exports.patient-case-report`, `exports.patient-session-report`).
- Audit events: `patient.case_report_downloaded`, `patient.session_report_downloaded`.

**13–14. Inline view routes (related, not labeled “export”)**
- Registered in `PatientPanelProvider::authenticatedRoutes()`.
- Return `Content-Disposition: inline` PDF in new tab — **same synchronous DomPDF render** as downloads.
- **Sync edge case:** Users clicking “View” expect immediate tab content. Phase 2 should either (a) keep view routes sync for small reports, (b) redirect to a signed R2 URL after pre-generation, or (c) show a “preparing…” page that polls — **flag for product review**, not a technical blocker for queued downloads.

### Confirmed absent

- No `GenerateExportJob`, `ExportJob`, or export-related queued work anywhere in `app/`.
- No `generated_exports` (or similar) database table.
- No CSV exports besides Admin Analytics.
- Admin dashboard, storage page, subscription plans, exercises, templates — **no export triggers found**.
- Grep for `streamDownload`, `Excel::download`, `response()->download`, `Pdf::loadView('exports` — complete set captured above.

---

## 1b. Existing infrastructure to reuse

### Queue driver / config

| Environment | `QUEUE_CONNECTION` | Worker |
|---|---|---|
| Local dev (`.env`) | `redis` | `docker-compose.yml` → `queue` service: `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` |
| Docker Compose override | `redis` (explicit on `app`, `queue`, `scheduler`) | Same |
| `.env.example` | `redis` (comment: Fly dev may use `database`) | — |
| `config/queue.php` default | `env('QUEUE_CONNECTION', 'database')` | — |
| Tests (`phpunit.xml`, `.env.testing`) | **`sync`** | No worker |
| CI (`.github/workflows/tests.yml`) | **`sync`** | — |

**Conclusion:** Production-shaped local/dev uses **Redis + dedicated worker**. Tests correctly force sync. Phase 2 must account for async behavior in feature tests (Queue::fake or sync override per test).

**Existing job patterns to mirror:**
- `CloseAppointmentAtEndTimeJob` — single-purpose, `ShouldQueue`, `$tries = 1`, typed constructor args.
- `DispatchAccountLockoutNotificationJob` — queued side-effect + LogBull fallback on failure.

**Scheduler:** `routes/console.php` already runs daily commands — natural home for export cleanup.

### Notification system

**Current model** (`notifications` table): `title`, `message`/`body`, `type`, `severity`, `status`, `read_at` — **no link, action, or JSON metadata**.

**Flow today:**
1. Domain event implements `NotifiableEvent` (e.g. `StorageThresholdReached`).
2. `NotificationService::notify()` → `NotificationRouter` → message builders → `NotificationRepository::create()`.
3. UI: `BaseNotificationsPage` + `notification-item.blade.php` (click opens read-only detail modal).

**Templates to extend (not copy verbatim):**
- **Storage threshold:** `StorageService::notifyAfterUpload()` → `StorageThresholdReached` event → therapist (+ admin at 95%/full).
- **Subscription expiry:** `CheckSubscriptionExpiryCommand` builds typed messages for 7d/1d/expired.

**Gap for “export ready”:**
- No way to attach a download URL or export ID to an in-app notification.
- Detail modal has only “Close” — no action button.
- **Phase 2 needs:** new notification type(s) (e.g. `SystemNotificationType::EXPORT_READY`, `EXPORT_FAILED`), optional `metadata` JSON column (export UUID, filename, expires_at), and detail-modal “Download” button when metadata present.

**Immediate UI feedback (separate from in-app inbox):**
- Filament toast `Notification::make()->title(...)->success()->send()` used widely — appropriate for “Your export is being prepared…”.

### R2 / file storage (`IStorageService` vs actual upload path)

**Important distinction:**

| Component | Role |
|---|---|
| `IStorageService` / `StorageService` | Quota stats, threshold notifications, admin storage overview — **no file put/get** |
| `PatientDocumentStorage::disk()` | R2 S3 disk (`config/filesystems.php` → `r2`) |
| `R2PathBuilder` | Path conventions: `patients/{therapistId}/{patientId}/{uuid}.ext`, `cases/...` |
| `UploadPatientDocumentFileAction` | Validates quota → `disk()->put()` → `file_usage` record |
| `DownloadPatientDocumentAction` | `temporaryUrl()` (5 min default) → Livewire `redirect()->away()` |

**Exports should:**
- Use **`PatientDocumentStorage::disk()`** (same R2 bucket, private visibility).
- Extend **`R2PathBuilder`** with e.g. `exports/{userId}/{exportUuid}.{ext}` — do **not** invent a parallel disk or local-only path.
- **Not** record in `file_usage` / therapist quota (ephemeral generated files; separate cleanup policy).
- Serve downloads via **signed temporary URLs** (same pattern as patient documents), authorized through a `DownloadExportAction` that verifies ownership before issuing URL.

### Export-lock UX (Task 14 cross-reference)

Task 14 recon did **not** document export-lock (FOUC/CSS scope). Export-lock is a **separate, export-specific** pattern:

| Location | Behavior | Purpose today |
|---|---|---|
| `analysis.blade.php` (Physio) | Alpine `exportLocked` + `exportType`; disables PDF/Excel buttons; “Downloading…” label; unlocks on Livewire commit hook | Prevent double-click during **blocking** sync download |
| `analytics.blade.php` (Admin) | Same pattern for CSV only | Same |

**Not present on:** patient export modal (`exportSubmitting` — modal-scoped, still blocking), appointments (`exportDayPdfSubmitting`), income statement (`wire:loading`), admin patients export, patient portal downloads.

**vs what Task 17 needs:** Replace blocking lock with immediate toast + non-blocking button state; optional “export pending” indicator if same user requests duplicate export.

---

## 1c. Shared vs per-export — recommended architecture

### Recommendation: **one orchestrator job + per-type generator handlers**

**Not recommended:** A single monolithic `GenerateExportJob` with an untyped payload bag and giant switch — fights existing typed DTOs/actions and is hard to test.

**Not recommended:** Twelve independent job classes with duplicated store/notify/cleanup logic.

**Recommended structure:**

```
[Filament trigger]
    → RequestExportAction(ExportRequestData)
        → INSERT generated_exports (status=pending, kind, payload JSON, user_id, expires_at)
        → ProcessExportJob::dispatch(exportId)
            → ExportGeneratorRegistry → handler for ExportKind
                → existing domain Action (Render*, Export*, etc.)
                → ExportStorageService::put(bytes, path)
                → UPDATE generated_exports (status=ready, path, size)
                → NotificationService::notify(ExportReady)
        ON FAILURE:
            → UPDATE status=failed
            → LogBull via UncaughtExceptionReporter pattern / job failed handler
            → NotificationService::notify(ExportFailed)
```

**Per-type handlers (12 `ExportKind` values)** — thin adapters over existing actions:

| ExportKind | Handler delegates to | Payload fields (stored JSON) |
|---|---|---|
| `admin_analytics_csv` | `ExportAdminAnalyticsAction` (refactored to return bytes/path, not response) | filter, period, dates, adminUserId |
| `admin_patients_xlsx` | `AdminPatientsExport` | AdminPatientFilterData |
| `physio_analytics_pdf` | Extract PDF build from `Analysis` page | therapistId, period, dateFrom/To |
| `physio_analytics_xlsx` | `AnalyticsExport` | stat payload or filter keys |
| `physio_inactive_patients_xlsx` | `InactivePatientsExport` | therapistId |
| `physio_patient_record_pdf` | `ExportPatientRecordAction` | patientId, sections[] |
| `physio_case_report_pdf` | `ExportCaseReportAction` | patientId, caseId, sections[] |
| `physio_income_statement_pdf` | `ExportIncomeStatementAction` | therapistId, from, to, currency, lbpRate |
| `physio_appointments_day_pdf` | Extract from `Appointments::exportDayPdf` | therapistId, date |
| `physio_appointments_week_pdf` | Extract from `Appointments::exportWeekSchedule` | therapistId, weekStart |
| `patient_case_report_pdf` | `RenderPatientCaseReportAction` | injuryId, userId |
| `patient_session_report_pdf` | `RenderPatientSessionReportAction` | sessionId, userId |

**Refactor note:** Several Filament pages inline DomPDF/Excel logic — Phase 2 should extract to domain Actions (matching `ExportIncomeStatementAction` pattern) so handlers stay thin.

### New shared domain artifacts (proposed)

| Artifact | Responsibility |
|---|---|
| `generated_exports` table | `uuid`, `user_id`, `kind`, `status` (pending/ready/failed/expired), `payload` (json), `file_path`, `file_name`, `mime_type`, `file_size`, `error_message`, `expires_at`, `downloaded_at`, timestamps |
| `ExportKind` enum | Typed export identifiers |
| `RequestExportAction` | Auth + dedupe check + persist + dispatch |
| `ProcessExportJob` | Single `ShouldQueue` job (`$timeout` ≥ 120 for large PDFs, `$tries = 1` or 2) |
| `ExportGeneratorInterface` + registry | One handler per `ExportKind` |
| `ExportStorageService` | `put`, `delete`, `temporaryDownloadUrl` via R2 |
| `R2PathBuilder::exportPath()` | `exports/{userId}/{uuid}.{ext}` |
| `ExportReady` / `ExportFailed` events | In-app notification routing |
| `DownloadExportController` or Filament action | Authorize owner → signed URL redirect |
| `CleanupExpiredExportsJob` | Scheduled; delete R2 objects + rows where `expires_at < now()` |

### Notification / retrieval flow

1. User clicks export → `RequestExportAction` → Filament toast: *“Your export is being prepared — we'll notify you when it's ready.”*
2. Job completes → in-app notification (System tab) with title e.g. “Export ready: patient-record-….pdf”.
3. User opens notification detail → **Download** button → authorized signed R2 URL (15–60 min TTL per click).
4. Optional: mark `downloaded_at` on first successful download (for metrics; cleanup still driven by `expires_at`).

### Expiry / cleanup policy

**Proposed default (flag for review): 48 hours** from job completion.

| Policy | Rationale |
|---|---|
| Retention **48 h** | Balances “user didn't check notifications” vs R2 growth; aligns with typical async export UX |
| Cleanup **daily** (scheduler) | Delete R2 object + DB row when `expires_at` passed |
| Undownloaded files | Same expiry — no indefinite retention |
| Failed exports | No R2 object; row kept 48 h for debugging then purged |
| Quota | Exports excluded from `file_usage` / therapist storage limits |

**Alternative to confirm:** 24 h (more aggressive) or 7 d (more forgiving) — **do not pick silently in Phase 2 without sign-off**.

### Failure surfacing

- Job `failed()` hook → `ExportFailed` notification to requesting user.
- Log via existing LogBull pattern (`LogRedactor::exceptionContext()`, `logbull` channel) — mirror `DispatchAccountLockoutNotificationJob` safe logging wrapper.
- Do not rely solely on Laravel `failed_jobs` table for user-visible feedback.

### Sync exceptions (flagged, not confirmed)

| Surface | Concern | Recommendation |
|---|---|---|
| Patient portal “View” (inline PDF routes) | User expects instant new-tab PDF | Phase 2: keep sync for view **or** redirect to pre-generated/cached file; downloads go fully async |
| Appointment print at desk | Receptionist may want immediate paper | Async + notification is sufficient unless product insists; queue worker latency in local dev is seconds |
| Admin Patients Excel (full table) | May exceed job timeout if dataset huge | Set `$timeout = 300` on export job; consider chunking in handler |

**No export currently has a technical requirement that prevents queuing.**

---

## Phase 2 checklist (for post-approval)

1. Add `generated_exports` migration + Export domain (DTOs, actions, job, handlers).
2. Refactor inline page exports (Analysis PDF, Appointments PDF) into domain Actions returning raw bytes.
3. Refactor response-returning actions (`ExportAdminAnalyticsAction`, `AdminPatientsExport`) to separate generate vs deliver.
4. Extend notifications schema + UI for download action.
5. Wire all 12 export triggers to `RequestExportAction`.
6. Add `CleanupExpiredExportsJob` to scheduler.
7. Update/create feature tests per export kind (Queue::fake for dispatch, integration test for one happy path + one failure path).
8. Decide patient inline-view route strategy with product.

---

## Files referenced (primary)

| Area | Key paths |
|---|---|
| Admin exports | `app/Filament/Admin/Pages/Analytics.php`, `Patients.php`, `app/Domains/AdminAnalytics/Actions/ExportAdminAnalyticsAction.php`, `app/Domains/Patients/Exports/AdminPatientsExport.php` |
| Physio exports | `app/Filament/Physio/Pages/Analysis.php`, `Appointments.php`, `Finance/IncomeStatement.php`, `Patients/Pages/PatientProfile.php`, `PatientCaseDetail.php` |
| Patient exports | `app/Filament/Patient/Pages/CaseDetail.php`, `app/Providers/Filament/PatientPanelProvider.php` (view routes) |
| Domain renderers | `ExportPatientRecordAction`, `ExportCaseReportAction`, `ExportIncomeStatementAction`, `RenderPatientCaseReportAction`, `RenderPatientSessionReportAction`, `InactivePatientsExport`, `AnalyticsExport` |
| Storage | `PatientDocumentStorage`, `R2PathBuilder`, `UploadPatientDocumentFileAction`, `DownloadPatientDocumentAction` |
| Notifications | `NotificationService`, `SystemMessageBuilder`, `notifications` migration, `BaseNotificationsPage` |
| Queue | `config/queue.php`, `docker-compose.yml` (`queue` service), `CloseAppointmentAtEndTimeJob` |

---

**Stop here — awaiting review before Phase 2 implementation.**
