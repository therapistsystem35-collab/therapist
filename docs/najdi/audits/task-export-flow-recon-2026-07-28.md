# Therapist Detail Export — Full Flow Recon (Phase 1, read-only)

**Date:** 2026-07-28 · **Scope:** Read-only recon only. No application code was edited. This document is the only file written during this pass.

This builds on and re-verifies, against current code, three prior recon docs:
- `docs/najdi/audits/therapist-data-export-recon.md` (2026-07-26, pre-build design recon)
- `docs/najdi/audits/task-export-json-and-live-progress-recon.md` (2026-07-27, as-built audit)
- `docs/najdi/audits/r2-orphan-cleanup-recon.md` (2026-07-22, unrelated feature but shares R2/`PatientDocumentStorage` patterns)
- `docs/najdi/audits/redis-db-index-recon.md` (2026-07-23, Redis DB-index incident, unrelated but relevant to item 10)

Both export-specific prior docs are now one and two days stale respectively. Several things they flagged as gaps have since been closed by later commits (`4191f870`, and further uncommitted/committed work after `20053faa`). This document supersedes their claims wherever current code disagrees — each such case is called out explicitly below.

---

## 1. Trigger & eligibility

**Trigger:** "Export data" button in the quick-actions row of the Admin Therapist Details page — `resources/views/filament/admin/TherapistPage/therapist-details.blade.php:390-404`, opens a confirm modal (`resources/views/filament/admin/TherapistPage/partials/export-therapist-confirm.blade.php`) which on confirm calls the Livewire method `App\Filament\Admin\Pages\Therapist\TherapistDetails::confirmExportTherapist()` — `app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1405-1427`. That calls `RequestTherapistExportAction::execute($therapistUserId, auth()->id())` — `app/Domains/Exports/Actions/RequestTherapistExportAction.php:19-53`.

**Admin-only access — confirmed, two layers, both currently effective:**
- Panel level: `App\Providers\Filament\AdminPanelProvider` registers `EnsureUserIsAdmin::class` in `->authMiddleware([...])` (`app/Providers/Filament/AdminPanelProvider.php:82-85`). The Therapist Details page and its trigger button live entirely inside the admin panel, so this gate is already in effect before `confirmExportTherapist()` can be called.
- Download route level: `TherapistExportDownloadController::__invoke()` explicitly re-checks `abort_unless(auth()->user()?->isAdmin(), 403)` (`app/Http/Controllers/Exports/TherapistExportDownloadController.php:19`).

**Discrepancy vs. the 2026-07-27 recon:** that doc described the download route as "a separate route outside the Filament panel" providing "defense in depth." That is not accurate — the route is registered via `Panel::authenticatedRoutes()` (`app/Providers/Filament/AdminPanelProvider.php:93-94`), which is inside the panel's route group and therefore already covered by the same `authMiddleware([EnsureUserIsAdmin::class])` as every other panel route. The controller's own `abort_unless` check is a genuine (harmless) belt-and-suspenders duplicate, not the sole gate as previously implied.

**No additional admin check exists inside the Action/Job layer itself** — confirmed still true; `RequestTherapistExportAction`, `GenerateTherapistExportAction`, and `GenerateTherapistExportJob` contain no `isAdmin()`/role check of their own. Admin-only enforcement is entirely at the two HTTP/panel boundaries above.

**3-day post-cancellation grace window — still NOT FOUND anywhere in code, reconfirmed.**
- `RequestTherapistExportAction::execute()` (`app/Domains/Exports/Actions/RequestTherapistExportAction.php:19-53`) has exactly one guard: a duplicate-in-flight check (`whereIn('status', [Pending, Generating])->exists()` → throws `TherapistExportAlreadyInProgressException`). No subscription-status check, no cancellation-date check, no grace-window arithmetic anywhere in this action, the job, or the Livewire handler.
- Repo-wide search for `grace` in `app/` still turns up only subscription-domain matches, none related to export eligibility:
  - `App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService::CANCELLATION_GRACE_DAYS = 7` — a subscription-renewal grace period, unrelated to export.
  - `App\Domains\Subscriptions\Services\SubscriptionExpiryGraceService::GRACE_DAYS = 3` (`app/Domains/Subscriptions/Services/SubscriptionExpiryGraceService.php:21`) — coincidentally also "3 days," but this is a subscription-expiry-approaching notification grace period ("Auto grace: subscription expiry approaching"), not a post-*cancellation* export-eligibility gate. Worth flagging precisely because the number "3" and the word "grace" both match, which could cause someone to wrongly assume this is the export gate — it is not; it has no relationship to `TherapistExportRequest`, `RequestTherapistExportAction`, or any export code path.
- The confirm-export modal (`export-therapist-confirm.blade.php`) still mentions no fee, no grace-window messaging, no eligibility date check — only "runs in the background... expires automatically after 48 hours."
- **Conclusion, reconfirmed: the 3-day post-cancellation grace window is not implemented anywhere in code, service layer or job layer, single or duplicated.** Since both places that would enforce it (service layer, job layer) are empty of any such logic, there is no "do they agree" question to answer — there is nothing to disagree. This needs an explicit decision from Najdi: is this an out-of-band/manual process, a misremembered detail, or an actually-missing gate.

---

## 2. Fee calculation

**Flat service-fee-by-patient-count-band logic — NOT FOUND anywhere in the codebase.** Reconfirmed via fresh repo-wide search (not just scoped to `app/Domains/Exports`):
- `grep -rniE "flat.?fee|fee.?band|patient.?count.?band|export.?fee|band.*fee"` across `app/` and `resources/views/` → zero matches.
- The only fee/billing-shaped code that exists at all is the general subscription billing domain (`app/Filament/Admin/Pages/Billing.php`, `app/Domains/Subscriptions/Services/AdminBillingService.php`, `app/Domains/Subscriptions/Services/TherapistBillingService.php`) — none of it is patient-count-banded, and none of it is referenced from, or referenced by, any file under `app/Domains/Exports/`.
- No `Fee`, `PatientCountBand`, or similar class/enum/config key exists anywhere in the repository.

**Conclusion: there is no fee band table, no fee amount, and no charge/enforcement point to quote.** Whatever "flat service-fee-by-patient-count-band" values are expected to exist, they do not exist in code today, in any form (not even a stub, disabled feature flag, or dead code path). This is the single most important open item in this recon — the task explicitly expects exact-value quotes, and there is nothing to quote. Confirm with Najdi whether this is a Phase 2 net-new build, a manual/off-system billing process, or a misunderstanding of what currently exists.

---

## 3. Generation pipeline

**Job/service chain** (all current, re-verified line-by-line against the 2026-07-27 recon, which was largely accurate here):
1. `RequestTherapistExportAction::execute()` (`app/Domains/Exports/Actions/RequestTherapistExportAction.php:19-53`) creates a `TherapistExportRequest` row (`status = Pending`), dispatches `GenerateTherapistExportJob::dispatch($request->id)->afterCommit()` onto the dedicated `exports` connection/queue, and audit-logs `therapist.export_requested`.
2. `GenerateTherapistExportJob::handle()` (`app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:59-94`) re-checks `status === Pending` (idempotency guard), then calls `GenerateTherapistExportAction::execute($request)`.
3. `GenerateTherapistExportAction::execute()` (`app/Domains/Exports/Actions/GenerateTherapistExportAction.php:45-163`) is the real orchestration:
   - Sets `status = Generating`, `progress_percent = 0`, `current_step = 'Starting export...'`, `total_patients`, `patients_processed = 0`, `export_started_at = now()` (lines 51-58).
   - Pulls patients via `Patient::query()->where('therapist_id', ...)->orderBy('id')->chunkById(50, ...)` (lines 76-110), eager-loading the full per-patient relation tree once per chunk (lines 80-94).
   - Per patient, calls `exportPatient()` (lines 165-231), which:
     - Writes one CSV row to `_data/patients.csv`.
     - Renders and adds `{PatientFolder}/Clinical_Data/clinical_intake.pdf` via `ExportPatientRecordAction::execute($patient, [...sections...], $generatedBy)` (line 188-192).
     - **Also writes `{PatientFolder}/Clinical_Data/patient_data.json`** via `$zip->addPatientJson(...)` and a new `buildPatientJsonData()` method (lines 193, 236-313). **This directly contradicts the 2026-07-27 recon's "No JSON is written today" finding** — JSON output has since been implemented. `TherapistExportZipBuilder::addPatientJson()` (`app/Domains/Exports/Support/TherapistExportZipBuilder.php:89-98`) encodes with `JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`. The JSON payload includes the intentional typo-named columns under their real field semantics but with cleaned-up key names in the JSON itself (e.g. `'referred_by' => $patient->reffered_by`, `'name' => $medication->medicationm_name`, `'diagnosis' => $case->diagnose` — lines 254, 265, 297) — the underlying DB columns are read via their real (typo) attribute names, only the JSON *output keys* are renamed; no column was touched.
     - For each case (`Injury`): one CSV row to `_data/cases.csv`, one PDF at `Cases/Case_{n}_{slug}.pdf` via `RenderTherapistExportCaseReportAction` (`app/Domains/Exports/Actions/RenderTherapistExportCaseReportAction.php:23-31`), and one CSV row per session to `_data/sessions.csv`.
     - Original uploaded documents streamed verbatim to `{PatientFolder}/Documents/{original_filename}` via `exportPatientDocuments()` (lines 315-345), using the newly-added therapist-scoped `IPatientDocumentService::listForPatientAndTherapist()` (see §9 below — this resolves a real gap the 2026-07-26 recon flagged).
   - After each patient, `progress_percent`/`current_step`/`patients_processed` are persisted to the DB row (lines 100-108).
   - After the loop: `progress_percent = 95`, `current_step = 'Uploading export...'` (lines 117-120), local zip finished, streamed to R2 (see §4), then `status = Ready`, `generated_at`, `expires_at = +48h`, `r2_path`, `patient_count`, `progress_percent = 100` (lines 143-151), and `therapist.export_generated` is audit-logged (lines 153-162).

**Folder/file naming conventions, exact as coded** (`app/Domains/Exports/Support/TherapistExportZipBuilder.php`):
- Patient folder: `{FirstName}_{LastName}_({patientId})`, sanitized/limited to 120 chars, falls back to `Patient_({id})` if both names are blank (`patientFolderName()`, lines 43-50).
- `Clinical_Data/clinical_intake.pdf`, `Clinical_Data/patient_data.json` (literal, hardcoded relative paths, lines 192-193 of `GenerateTherapistExportAction.php`).
- Case PDFs: `Cases/Case_{n}{_slug}.pdf`, e.g. `Cases/Case_1_left-knee-sprain.pdf` (`caseFileName()`, lines 52-57); `{n}` is 1-based, `{slug}` from `Str::slug(title ?: body_area ?: 'case')`.
- Documents: `{PatientFolder}/Documents/{sanitized_original_filename}` (`addPatientDocumentStream()`, lines 103-116), with automatic `_2`, `_3`, ... suffixing on name collisions within the same folder (`uniqueEntryName()`, lines 122-135).
- Shared CSVs: `_data/patients.csv`, `_data/cases.csv`, `_data/sessions.csv` — one set per export, not per patient (`finish()`, lines 137-153).
- Path sanitization (`sanitizePath()`/`sanitizeSegment()`, lines 177-198) strips null bytes and path separators per-segment, guarding against a hostile `file_name` containing `../` escaping the patient's folder inside the zip — a real, deliberate zip-slip mitigation, worth noting positively.

---

## 4. R2 staging + delivery

**Staging path convention:** `R2PathBuilder::therapistExportPath()` (`app/Domains/Storage/Support/R2PathBuilder.php:81-89`):
```
therapist-exports/{therapistId}/{Ymd_His}_{uuid}.zip
```
Built and used at `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:124-134`: the finished local temp zip is opened as a stream and `PatientDocumentStorage::disk()->put($r2Path, $stream, 'private')`'d (visibility `private`), then the local temp file is `@unlink()`'d in a `finally` block regardless of upload outcome (lines 139-141) — local disk is treated purely as ephemeral scratch space, matching the "resolves item #2" note from the 2026-07-27 recon; this pass reconfirms it's still true.

**Signed URL generation:** `GenerateTherapistExportDownloadUrlAction::execute()` (`app/Domains/Exports/Actions/GenerateTherapistExportDownloadUrlAction.php:19-51`):
- Guard: `$request->isReadyAndNotExpired()` (`TherapistExportRequest::isReadyAndNotExpired()`, `app/Domains/Exports/Models/TherapistExportRequest.php:57-61` — `status === Ready && (expires_at === null || expires_at->isFuture())`) and `r2_path !== null`; otherwise throws `TherapistExportNotAvailableException` with a status-specific message.
- TTL: **5 minutes** (`now()->addMinutes(5)`, line 36) — matches the existing `PatientDocumentService::temporaryDownloadUrl()` convention elsewhere in the codebase (comment at line 32 makes this explicit).
- Scope/permissions: a single `ResponseContentDisposition: attachment; filename="..."` override is passed (line 37-39); the signed URL itself is never persisted — only `r2_path` is stored on the model (line 32 comment). The download is a full redirect (`redirect()->away($url)` in `TherapistExportDownloadController.php:27`) — nothing is proxied/streamed through the app server at download time, confirmed unchanged from the 2026-07-27 recon.
- Every download audit-logs `therapist.export_downloaded` (lines 42-48).

**Cleanup/expiry of staged files — exists and is scheduled** (this closes a gap the 2026-07-27 recon left open as a "Gap list" item, though it wasn't explicitly flagged there — it's fully built now):
- `App\Console\Commands\CleanTherapistExports` (`app/Console/Commands/CleanTherapistExports.php`), registered in `routes/console.php:19-22`:
  ```php
  Schedule::command('theralink:clean-therapist-exports')
      ->dailyAt('04:00') // after reconcile-storage (02:00) and livewire-tmp clean (03:00)
      ->withoutOverlapping()
      ->onOneServer();
  ```
- `handle()` (lines 28-91) queries `status = Ready AND expires_at < now()`, chunked by 100 (`chunkById`), deletes the R2 object if it still exists, then flips the row to `status = Expired, r2_path = null`, audit-logging `therapist.export_expired` per row (or `therapist.export_expire_failed` if the R2 delete itself throws — the row is still expired even on R2-delete failure, per the try/catch at lines 41-65; one row's storage failure does not block the rest of the batch or the DB-side expiry).
- Retention window: 48 hours (`GenerateTherapistExportAction::RETENTION_HOURS = 48`, line 34, `146`).
- **Gap not covered by this cleanup command:** rows stuck at `status = Generating` (e.g. from a crashed job — see §7) are never sighted or expired by this command, since its query is scoped to `status = Ready`. A `Generating` row with no matching `Ready`/`expires_at` never gets cleaned up, and — because `RequestTherapistExportAction`'s duplicate-in-flight guard checks for `Pending`/`Generating` — a permanently-stuck `Generating` row would permanently block that therapist from ever being re-exported until someone manually fixes the row. Flagging this as a genuine, currently-live gap.

---

## 5. Progress reporting — `wire:poll` gating

**Confirmed: the previously-flagged bug (progress UI/polling gated to `generating` only, not `pending`) is fixed in current code**, and the fix is intact:
- `wire:poll.3s.keep-alive="refreshExportStatus"` sits on the wrapper `<div class="therapist-details__export-action">` (`resources/views/filament/admin/TherapistPage/therapist-details.blade.php:385-389`) — **unconditional**, not nested inside any `@if`. It fires every 3 seconds whenever the Therapist Details page is mounted, regardless of export status.
- The progress *detail* block itself is now correctly split into two branches (lines 406-438):
  - `@if ($exportPending)` (lines 406-414): shows "Queued — waiting to start…" with an indeterminate striped bar (`--indeterminate` class).
  - `@elseif ($exportGenerating)` (lines 415-437): shows `{percent}% — {current_step} ({processed} of {total} patients done) — ~{N} min remaining`, backed by `progress_percent`, `current_step`, `patients_processed`, `total_patients`, and a computed ETA.
- This directly resolves the exact gap the 2026-07-27 recon called out ("the progress detail block itself is still gated to `generating`, even though the *polling* runs during both states") — now both `pending` and `generating` render meaningful detail, and polling covers both, as intended.

**New finding not previously documented: polling never stops.** `wire:poll.3s.keep-alive` has no `@if` gate around the polling directive itself — it is present in the DOM (and therefore active) at all times the Therapist Details page is open, including when `$exportStatus` is `null` (no export ever run), `ready`, `failed`, or `expired`. The task asked to confirm polling "stops appropriately on completion/failure states" — **it does not**: `refreshExportStatus()` (`app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1558-1584`) runs a fresh, uncached `TherapistExportRequest::query()->where('therapist_id', ...)->latest('id')->first()` every 3 seconds for as long as the admin has the page open, whatever the export's state. This is a live DB hit every 3 seconds per open admin session on this page — not a correctness bug (the UI renders correctly regardless), but a real efficiency/resource-usage gap versus what "correctly gated" would imply. Not fixing this per the read-only scope of this recon; flagging it as a finding.

**ETA computation** (new since the 2026-07-27 recon, which explicitly said no ETA/timing infrastructure existed — that gap is now closed): `TherapistDetails::estimateExportSecondsRemaining()` (`app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1591-1609`) derives `elapsed / patients_processed * (total_patients - patients_processed)` from `export_started_at`, guarding against divide-by-zero and returning `null` until at least one patient has completed. See §8 for why this method's *location* (inside the Filament Page class) is itself a DDD finding.

---

## 6. CSS/UI open item — progress bar styling, current state

**Current state: no open CSS bug is documented anywhere in the audit trail, and the styling appears complete and deliberate, not broken.** Neither prior export recon doc (`therapist-data-export-recon.md`, `task-export-json-and-live-progress-recon.md`) documents an actual CSS defect — the 2026-07-27 doc's only CSS-adjacent remark was descriptive ("a CSS width-bound progress-fill bar"), not a bug report. A repo-wide search of every `docs/najdi/audits/*.md` file for "progress bar" / "progress-bar" / "export-progress" turns up no other document describing a styling defect for this feature.

The compiled stylesheet actually serving this UI, `public/css/filament/Admin/Pages/therapist-details.css:47-150`, is fully built out: separate `--active` (percent-driven width + diagonal stripe sweep animation) and `--indeterminate` (fixed 40%-width sweep, `position: absolute; inset: 0`) fill variants, dark-mode overrides for label/percent/track colors (lines 70-96), and a `@media (prefers-reduced-motion: reduce)` block that disables both animations for accessibility (lines 140-150). This is consistent with the blade markup's two-branch (`pending`/`generating`) structure in §5 — nothing here looks stale or half-wired.

**The one residual layout consideration this recon can identify from static inspection (not confirmed visually — this is read-only recon and no browser/screenshot check was performed):** `.therapist-details__export-action` (line 47-53) is a `flex-direction: column` item sitting inside `.therapist-details__quick-actions` (line 26-31), which is `display: flex; align-items: center;` for its row of otherwise single-line buttons/toggles. When the progress block renders (adding up to ~15rem-wide, multi-line content below the button), the export-action item grows taller than its siblings while carrying `align-self: flex-start` — this could produce a vertically uneven header row compared to when no export is in progress (siblings vertically centered against a short single-button item vs. a tall multi-line one). This is a plausible visual polish item, not a functional defect, and this recon cannot confirm it renders badly without an actual browser check, which is out of scope for a read-only pass. Flagging it as the closest candidate to "the CSS/UI open item," while noting explicitly that no prior doc actually pins down a concrete CSS bug to verify against.

---

## 7. Error handling — partial failure, retry, orphaned files

**Mid-ZIP-build failure (an exception thrown while iterating patients):** caught at `GenerateTherapistExportAction.php:111-115` — the local temp zip file is `@unlink()`'d (via `$zip->finish()`, which closes the archive and returns its path first) and the exception is rethrown. This propagates up through `GenerateTherapistExportJob::handle()`'s try/catch (lines 75-93) into `markFailed()` (lines 96-142), which: sets `status = Failed` + `failure_reason` (redacted via `LogRedactor::maskSensitiveSubstrings()`, line 102), audit-logs `therapist.export_failed`, sends an `ExportFailed` notification to the requesting admin, and logs the exception — each of these three steps is independently wrapped in its own try/catch so one failing (e.g. DB unavailable) doesn't prevent the others from being attempted (lines 104-140). No orphaned local temp file survives this path.

**R2 upload failure:** the `put()` call (`GenerateTherapistExportAction.php:134`) is inside a `try { ... } finally { @unlink($localZipPath); }` (lines 124-141) — the local temp file is always cleaned up, and since `PatientDocumentStorage`'s underlying `r2` disk has `'throw' => true` (per `config/filesystems.php`, reconfirmed from the R2-orphan-cleanup recon), a failed upload throws, is not caught locally, and propagates to the same `markFailed()` path above. No local orphan; and since S3-compatible `put()` is atomic (no partial object on failure), no orphaned/partial R2 object is created by a failed upload either.

**Per-document read failure inside `exportPatientDocuments()`:** each document fetch is individually try/caught (`GenerateTherapistExportAction.php:322-344`) — a missing/corrupt R2 object logs a warning (message redacted via `LogRedactor`) and is skipped, without failing the whole per-patient export or the whole job. This matches the "must not fail the whole job" requirement the 2026-07-26 recon called out for the `r2` disk's `throw => true` setting.

**New finding not previously documented — a hard worker crash/timeout bypasses all of the above and leaves the row stuck forever:**
- `GenerateTherapistExportJob` sets `$tries = 1` and `$timeout = 1800` (30 min), and defines **no `failed(Throwable $exception): void` method**.
- The dedicated `exports` queue connection (`config/queue.php:82-89`) sets `retry_after` to `EXPORTS_QUEUE_RETRY_AFTER` (default **2400s / 40 min**) — correctly longer than the job's own 1800s timeout, which resolves the `retry_after`-too-short risk the 2026-07-26 recon flagged as its executive-summary item #3. `docker/queue-workers.sh` also confirms a dedicated `queue:work exports --queue=exports --sleep=3 --tries=1 --max-time=3600` process now exists, resolving that recon's item #4 (no dedicated queue).
- However: if the job actually hits its 1800s timeout (or the worker process is killed/OOM'd for any other reason) — as opposed to throwing a catchable PHP `Throwable` inside `handle()` — Laravel enforces the timeout via a `pcntl_alarm` signal that terminates the **worker process itself**, not a normal exception inside `handle()`'s try/catch. `markFailed()` never runs in that code path, because it only exists inside that specific catch block. The job's Redis reservation is only released after `retry_after` (40 min) elapses; on the next pickup, since `attempts() >= $tries` (1 >= 1), Laravel immediately marks the job failed via its own internal max-attempts machinery — but that machinery only calls a job-defined `failed()` callback, which this job class does not have. Net effect: **a hard crash/timeout leaves the `TherapistExportRequest` row permanently stuck at `status = Generating`**, with no audit log entry, no admin notification, and no involvement from `CleanTherapistExports` (which only ever looks at `status = Ready` rows — see §4). Because `RequestTherapistExportAction`'s duplicate-in-flight guard blocks on `Pending`/`Generating`, this also permanently blocks that therapist from being re-exported until someone manually fixes the row in the database. This is a real, currently-live gap worth flagging strongly; it was not identified in either prior export recon doc.

---

## 8. DDD compliance check

**Actions → Services → Repositories layering is only partially followed for this flow.**
- There is **no Service layer** interposed between `GenerateTherapistExportJob` and `GenerateTherapistExportAction` — the job calls the Action directly (`app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:76`). This matches what the 2026-07-27 recon already flagged ("There is no `ExportService`/`TherapistExportService`... `GenerateTherapistExportJob::handle()` calls `GenerateTherapistExportAction::execute()` directly"), reconfirmed still true.
- There is **no Repository layer at all** for `TherapistExportRequest`. Every consumer queries the Eloquent model directly with no interface in between:
  - `RequestTherapistExportAction::execute()` — `TherapistExportRequest::query()->where(...)->exists()` and `::create([...])` (`app/Domains/Exports/Actions/RequestTherapistExportAction.php:21-40`).
  - `GenerateTherapistExportJob::handle()` — `TherapistExportRequest::query()->find(...)` (`app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:64`).
  - `CleanTherapistExports::handle()` — `TherapistExportRequest::query()->where(...)->chunkById(...)` (`app/Console/Commands/CleanTherapistExports.php:33-38`).
  - `TherapistDetails::refreshExportStatus()` (Livewire/Filament Page) — `TherapistExportRequest::query()->where(...)->latest('id')->first()` (`app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1572-1575`).
  - This is a real deviation from this codebase's own convention: a comparably single-table, workflow/audit-tracking entity in a sibling domain (`AuditLog`) *does* have a full `IAuditLogRepository`/`AuditLogRepository` pair (`app/Domains/System_Loggings/Interface/Repositories/IAuditLogRepository.php`, `app/Domains/System_Loggings/Repositories/AuditLogRepository.php`), while `TherapistExportRequest` — arguably the same shape of entity — has none. `find(app/Domains/Exports -type d)` confirms the domain has only `Support/`, `Models/`, `Actions/`, `Exceptions/`, `Jobs/`, `Enums/` — no `Interface/`, `Services/`, or `Repositories/` directory exists at all in `App\Domains\Exports`.

**Business logic leaking into the Livewire/Filament component — confirmed, one real instance.** `App\Filament\Admin\Pages\Therapist\TherapistDetails::estimateExportSecondsRemaining()` (`app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1591-1609`) performs a throughput-based ETA calculation (elapsed-time-per-patient-so-far × remaining-patient-count) directly inside the Filament Page class, alongside the raw Eloquent query in `refreshExportStatus()` noted above. Per this task's own compliance bar ("no business logic leaking into Livewire/Filament components"), this is a genuine violation — the ETA math and the export-status read are both domain-shaped logic that belongs in an Action/Service, not the presentation layer. This is new since the 2026-07-27 recon (which predates the ETA feature entirely).

**Interfaces + ServiceProvider bindings for the *relevant, reused* services are present and correctly wired** — this flow does correctly reuse pre-existing, properly-bound interfaces from other domains:
- `IPatientDocumentService` → bound in `app/Providers/PatientServiceProvider.php:91`.
- `IAuditLogService` → bound in `app/Providers/AppServiceProvider.php:198`.
- `INotificationService` — used by the job, an existing binding from the Notifications domain (not re-verified line-by-line in this pass since it predates this feature and is unrelated to Exports-specific code).

But no *new* interface/binding pair was created for anything Exports-domain-specific (`GenerateTherapistExportAction`, `RequestTherapistExportAction`, `GenerateTherapistExportDownloadUrlAction`, `TherapistExportZipBuilder` are all `final` concrete classes with no interface). This matches the codebase's general Action-layer convention (Actions elsewhere, e.g. `ExportPatientRecordAction`, `ExportCaseReportAction`, are likewise interface-free) — **not** flagged as a violation on its own, since it's consistent with how every other Action in this codebase is built. The absence of a Repository layer (previous paragraph) is the actual deviation, not the absence of Action interfaces.

**Positive finding, resolves a real gap from the 2026-07-26 recon:** that recon's item #6 warned that the obvious `IPatientDocumentRepository::listForPatient()` is not therapist-scoped and could leak another therapist's uploads for a shared patient. The as-built code adds a new, correctly-scoped method instead: `IPatientDocumentRepository::listForPatientAndTherapist()` / `PatientDocumentRepository::listForPatientAndTherapist()` (`app/Domains/Patients/Repositories/PatientDocumentRepository.php:20-31`), used via the equivalent `IPatientDocumentService::listForPatientAndTherapist()` at `GenerateTherapistExportAction.php:317-320`. It scopes by `uploaded_by = $therapistUserId` directly (not the join-through-`patients.therapist_id` pattern the 2026-07-26 recon suggested) — the in-code comment (lines 22-27 of the repository) explains this is deliberately correct: a `patients.therapist_id` join only proves *some* relationship exists between this therapist and the patient, whereas `uploaded_by` is what actually identifies whose document it is. This is a discrepancy vs. the prior recon's suggested implementation, but it resolves the same underlying risk, arguably more precisely.

---

## 9. Audit trail

**Every state transition writes through `IAuditLogService`/`AuditLogService`, with one real gap.** `AuditLogService::log()` (`app/Domains/System_Loggings/Services/AuditLogService.php:16-37`) is the only path used throughout this flow — a repo-wide check of the Exports domain, its controller, and the cleanup command finds **zero inline `AuditLog::create()`/`AuditLog::query()->create()` calls** anywhere in this flow. Confirmed clean:
- `therapist.export_requested` — `RequestTherapistExportAction.php:44-50`.
- `therapist.export_generated` — `GenerateTherapistExportAction.php:153-162` (on success/`Ready`).
- `therapist.export_failed` — `GenerateTherapistExportJob.php:113-124` (inside `markFailed()`).
- `therapist.export_downloaded` — `GenerateTherapistExportDownloadUrlAction.php:42-48`.
- `therapist.export_expired` / `therapist.export_expire_failed` — `CleanTherapistExports.php:50-64, 72-77`.

**Gap found: the `Pending → Generating` transition is not separately audited.** `GenerateTherapistExportAction::execute()` sets `status = Generating` as its very first act (`app/Domains/Exports/Actions/GenerateTherapistExportAction.php:51-58`, a plain `forceFill(...)->save()`), with no corresponding `$this->auditLogService->log(...)` call at that point. The next audit entry for this request isn't written until the job finishes (`therapist.export_generated`) or fails (`therapist.export_failed`). So today's audit trail can answer "was it requested," "did it finish," "did it fail," "was it downloaded," and "did it expire" — but not "exactly when did it start actually generating" as a first-class audited event; that has to be inferred from `TherapistExportRequest.export_started_at` (a plain column, not an audit-log row). Flagging as a finding, not fixing.

**PHI in the audit trail itself:** checked every `newValues`/`oldValues` payload passed to `auditLogService->log()` across this flow — all of them contain only `therapist_id`, `patient_count`, and `exception_class` (plus a `LogRedactor`-masked `error` string in the two `CleanTherapistExports` calls). No raw patient name, diagnosis, note, or other PHI field is ever passed into an audit-log payload in this flow.

---

## 10. PHI logging surfaces & encrypted-field Redis caching (additional flags)

**PHI reaching a logging surface without `LogRedactor` — none found in this flow.** Every `Log::` call inside the Exports domain routes its message/context through `LogRedactor::maskSensitiveSubstrings()`:
- `GenerateTherapistExportAction.php:338-342` (`Log::warning`, per-document read failure) — `error` key redacted.
- `GenerateTherapistExportJob.php:102, 147-151` (`markFailed()`'s stored `failure_reason`, and the generic `writeLog()` helper) — both redacted.
- `CleanTherapistExports.php:58-59` — redacted before being passed into the audit log (not a `Log::` call, but same discipline applied).
- The one non-`Log::`-facade output, `CleanTherapistExports::$this->line(...)` (console/artisan stdout, lines 48), contains only a numeric request ID and an exception class name — no PHI.

**Encrypted fields cached in Redis — none found within this flow.** The Export domain (`app/Domains/Exports/`) contains zero `Cache::`/`cache()->` calls of any kind — progress is always read via a fresh, uncached Eloquent query on every `wire:poll` tick (confirmed in §5), and the Action layer reads decrypted `Patient`/`Injury`/`MedicalHistory`/etc. attributes directly into PDF/CSV/JSON output without ever writing them through a cache layer. A broader repo-wide scan for `Cache::remember`/`Cache::put`/`cache()->remember` found caching elsewhere in the codebase (`AnalyticsRepository`, `TherapistService`, `AdminAnalyticsService`, `PatientRepository`, `AdminPatientService`, etc.), but every one of those caches counts/aggregates/stat totals or non-encrypted `User` collections — none of them cache the encrypted `Patient`/`Injury`/`MedicalHistory`/`MedicationHistory`/`SurgicalHistory`/`PreviousRehabilation`/`InjuryPhysicalAssessment`/`InjuryLifestyle`/`InjuryPsychological` fields listed in the 2026-07-26 recon's encrypted-fields table. This is a clean bill of health for this specific concern, scoped to what this flow touches — a full audit of every cache call in the codebase for encrypted-field leakage was out of scope for this pass.

---

## Stop gate

Phase 1 recon is complete. No migrations, models, jobs, controllers, or views were created or modified — this document is the only file written.

**Most important open items for Najdi, in priority order:**
1. **The flat fee-by-patient-count-band and the 3-day post-cancellation grace window still do not exist anywhere in code** (§1, §2) — this needs an explicit decision before any Phase 2 work assumes it's already enforced somewhere.
2. **A hard job timeout/crash leaves a `TherapistExportRequest` permanently stuck at `Generating`**, with no audit entry, no notification, no cleanup path, and it permanently blocks re-export for that therapist (§7) — newly identified in this pass, not in either prior recon.
3. **Business logic (ETA math, direct model queries) lives inside the Filament Page class** rather than an Action/Service (§8) — a DDD-compliance gap.
4. **No Repository layer exists for `TherapistExportRequest`**, inconsistent with the sibling `AuditLog` entity's Repository pattern (§8).
5. The `Pending → Generating` transition is not independently audit-logged (§9).
