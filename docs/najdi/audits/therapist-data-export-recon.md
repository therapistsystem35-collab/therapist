# Therapist Data Export (Admin-Triggered) — Phase 1 Recon

**Date:** 2026-07-26 · **Scope:** Read-only recon only. No migrations, no new application files, no edits to existing code. This document is the only file written during this pass.

## Executive summary — things that need a decision before Phase 2

| # | Finding | Why it matters |
|---|---------|-----------------|
| 1 | **A queued export system with this exact shape existed and was deliberately deleted** on 2026-07-16 (commit `2b29432`), replaced by today's synchronous `ExportBinary` pattern. It used R2 for staging, signed-URL delivery, and a `GeneratedExport` model — all different from this task's locked decisions. | Confirms feasibility (it worked before) but means the new build is a **partial reintroduction with three intentional divergences** (local disk vs R2, direct stream vs signed URL, scheduled command vs queued cleanup job) — worth flagging so it's understood as a deliberate re-divergence, not an oversight. |
| 2 | **Fly topology risk to the "local disk" locked decision:** `app` (web, 2 machines) and `worker` (queue, 1 machine) are **separate Fly process groups with no shared/persistent volume** (`[mounts]` absent) and no session/request affinity configured. A file staged to local disk by the job (running on the `worker` machine) is **not visible** to whichever `app` machine later serves the admin's download HTTP request. | This is a hard architectural conflict with "Storage: local disk only, no R2" as currently deployed. Needs a decision: add a shared/persistent volume mounted to both groups (Fly volumes are still per-machine, not fleet-shared, so this only works if download requests can be pinned back to a specific machine — non-trivial), collapse worker+app onto one machine, or reconsider the "no R2" constraint for this feature specifically. |
| 3 | **`retry_after` (90s default, unset override) is shorter than a multi-minute export job's expected runtime.** No job in this codebase currently runs more than ~60s; this would be a new category. | Without raising `retry_after` (or scoping the job to a dedicated queue/connection with its own value), Laravel's Redis queue driver will consider the job's reservation expired mid-run and may re-dispatch it while the original attempt is still working. |
| 4 | **No dedicated queue exists today** — every job (including time-sensitive OTP/WhatsApp sends) shares one `default` queue processed by one `queue:work` process. | A multi-minute export job would block OTP/account-lockout/WhatsApp jobs queued behind it. Needs its own queue + likely a second worker process group in `fly.toml`. |
| 5 | **No PDF-merge capability exists** in the codebase or dependency tree (past or present). | The "one PDF per case containing the case report + all its session reports" requirement needs either a single composed Blade view (no new dependency, existing precedent) or a new merge library — this is a build decision, not a blocker. |
| 6 | **`patient_document` has no `therapist_id` column**, and a patient can legitimately have multiple `patients` rows across different therapists. The obvious `listForPatient()` method is not therapist-scoped. | Naively reusing it could leak another therapist's uploaded documents into this therapist's export. A therapist-scoped join (pattern already exists in `UploadPatientDocumentFileAction::findDuplicatePath()`) must be used instead. |
| 7 | **The existing "admin" notification recipient resolver is a codebase-wide singleton** (`User::query()->where('role', UserRole::Admin->value)->value('id')`, cached, first match only) — it does not target "the specific admin who requested this," even though the plumbing for that (`RequestingUserRecipientResolver` + `getContextUserId()`) already exists on every notification event and is simply never wired up by any current rule. | If there is ever more than one admin account, "export ready" notifications routed through the existing `admin` role would go to an arbitrary admin, not the one who clicked the button. This matches the codebase's existing convention everywhere else (it's not a new gap introduced by this feature), so it may be an acceptable, consistent tradeoff — but it should be a conscious choice, not an assumption. |
| 8 | Section 9 test baseline: **36 known pre-existing failures, reconfirmed exactly** (see below) — zero new/different failures. | Safe to build on top of current `dev` without extra bisecting; the pre-existing baseline was already established today via stash-compare in a prior task. |

---

## 1. Fly infrastructure — persistent storage

**Config file:** `dev-testing/fly.toml` (only fly.toml for the `thera-link` app; no root-level `fly.toml` exists — confirmed via repo-wide search). There is also `dev-testing/logbull/fly.toml`, a **separate app** (`thera-link-logbull`) with its own `[mounts]` section for the log database — irrelevant to this feature and not shared with `thera-link`.

**`thera-link`'s `dev-testing/fly.toml` has no `[mounts]` section at all.** Confirmed by direct read and by grep (`grep -rn "mounts" **/*.toml` only matches the unrelated logbull config). There is no Fly persistent volume attached to the `thera-link` app today.

**Process groups / machine count** (per `docs/najdi/audits/env-fly-parity-recon.md`, recorded 2026-07-22, 4 days old — current `[processes]` block confirms the same three groups still exist):

| Process group | Command | Machine count (as of 2026-07-22) |
|---|---|---|
| `app` | empty string → container default (nginx + php-fpm via supervisord) | **2** (`fra` × 2) |
| `worker` | `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` | 1 |
| `scheduler` | `php artisan schedule:work` | 1 |

**No session/request affinity is configured anywhere** — no `fly-replay` header usage, no sticky-session directive in `[http_service]`, no `[[services.concurrency]]` pinning found in `fly.toml`. Fly's default HTTP routing balances across all `app` machines round-robin/least-connections; there is no mechanism ensuring a later "download" request lands on any particular machine, let alone the `worker` machine that isn't even in the `app` process group's routing pool in the first place.

**Consequence for this feature (flagged in the executive summary, restated here for completeness):** even if a `[mounts]` volume were added, Fly volumes are **single-machine-attached, not fleet-shared** — adding one to the `worker` machine would make the staged ZIP visible only on that machine, and the admin's download HTTP request goes to an `app` machine, not the `worker` machine, under the current process-group split. The "local disk on `thera-link`, admin downloads via direct authenticated stream" design as currently specified cannot reliably work unless one of the following changes: (a) downloads are proxied through a mechanism that can reach the specific worker machine that generated the file, (b) app and worker collapse into the same machine/process group for this purpose, or (c) shared storage is used after all. This is a decision for Najdi, not something resolved in this recon.

No infra config was changed as part of this recon.

---

## 2. Existing PDF generation patterns

Two parallel DomPDF (`barryvdh/laravel-dompdf` `^3.1`) families exist, both producing an in-memory string via `Pdf::loadView(...)->output()` — **no PDF is ever `->save()`d to disk or written via `Storage::` anywhere in the codebase**, past or present.

**A. Patient-portal family (already proven to run inside a real queued job):**
- `App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction::execute(Injury $injury): DomPdf` — [RenderPatientCaseReportAction.php:21-46](app/Domains/PatientPortal/Actions/RenderPatientCaseReportAction.php#L21-L46). Eager-loads `patient.user`, `therapist.therapistProfile`, `workoutSessions`, `workoutSessions.sessionExercises.exercise`; renders `exports.patient-case-report`.
- `App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction::execute(WorkoutSession $session): DomPdf` — [RenderPatientSessionReportAction.php:21-48](app/Domains/PatientPortal/Actions/RenderPatientSessionReportAction.php#L21-L48). Renders `exports.patient-session-report`.
- Both are called directly (no service wrapper) from `App\Domains\PatientPortal\Actions\SendPatientCaseReportEmailAction:74`, which itself runs inside `App\Domains\PatientPortal\Jobs\SendPatientCaseReportEmailJob` — a real, currently-working queued job. **This is the strongest existing proof that DomPDF rendering works fine outside a request context.**
- Views `resources/views/exports/patient-case-report.blade.php` and `resources/views/exports/patient-session-report.blade.php` have **no `auth()`/`session()`/`request()` calls at all** — confirmed by grep across all four export blade views.

**B. Patients/physio-admin family (section-driven, closer to what "clinical intake" and "case + sessions" need):**
- `App\Domains\Patients\Actions\ExportCaseReportAction::execute(Patient $patient, Injury $case, array $sections): DomPdf` — [ExportCaseReportAction.php:23-49](app/Domains/Patients/Actions/ExportCaseReportAction.php#L23-L49).
- `App\Domains\Patients\Actions\ExportPatientRecordAction::execute(Patient $patient, array $sections): DomPdf` — [ExportPatientRecordAction.php:23-79](app/Domains/Patients/Actions/ExportPatientRecordAction.php#L23-L79). Section allow-list already includes exactly what the clinical-intake PDF needs: `personal_info, referral, medications, medical_history, surgical_history, rehabilitation` (plus `cases`, `notes` which the intake PDF likely should omit). Data sources are already wired: `medicalHistory()`, `surgicalHistory()`, `previousRehabilation()`, `medicationHistory()` relations on `Patient`, plus referral/insurance columns directly on `Patient` (`reffered_by`, `referred_date`, `diagnosis`, `pmh`, `family_history`, `general_health_status`, `insurance_provider`, `insurance_holder_name`, `insurance_phone`).
- **This action essentially already is the clinical-intake PDF** — calling `ExportPatientRecordAction::execute($patient, ['personal_info','referral','medications','medical_history','surgical_history','rehabilitation'])` per patient inside the job needs no new view/model work.

**Request-scoped dependency found (real, but narrow) — case-report/patient-record views only:**
- `resources/views/exports/case-report.blade.php:7-8` and `resources/views/exports/patient-record.blade.php:8` call `$auth = auth()->user()` to print a "By: {name}" line in the PDF header. In a job, `auth()->user()` is `null`, and due to null-safe access this **does not throw** — it silently prints `—` instead of a name. This is a pre-existing latent gap, not new: the same call existed in these exact views when they were rendered from the old (now-deleted) `ProcessExportJob` queued job (verified via `git show 2b29432^:resources/views/exports/patient-record.blade.php`). For the new job, pass an explicit `generatedBy` string into the view data rather than relying on `auth()`.
- The Action classes themselves (`RenderPatientCaseReportAction`, `RenderPatientSessionReportAction`, `ExportCaseReportAction`, `ExportPatientRecordAction`) call no `auth()`/`session()` — safe to invoke directly from a job.
- `App\Domains\PatientPortal\Services\PatientReportViewService` wraps the portal-family actions with `abort_unless(...)` HTTP-abort checks tied to patient-portal consent/access state (e.g. `Injury::hasReport()`, i.e. `report_generated_at !== null`) — these are web-request-shaped gates irrelevant to an admin-triggered internal export. **The job must call the render Actions directly and skip this service**, otherwise a case that the therapist hasn't yet "finalized" for patient-portal visibility would be silently excluded from the admin's export.
- Controller-level `auth()->id()`/`auth()->user()->isAdmin()` checks exist only in the HTTP controllers (`PhysioExportController`, `PatientExportController`, `AdminExportController`) — none of that leaks into the Action/view layer, so nothing needs stripping there; the job just needs its own admin/therapist-id resolution from constructor arguments.

**"One PDF per case including all its sessions" — no merge capability exists to build this from separately-rendered PDFs.** Confirmed via `composer.json` (no `setasign/fpdi`, `tcpdf`, `pdftk`) and repo-wide search — DomPDF has never been used to merge/concatenate documents in this codebase, past or present. Two real options:
1. **Compose one new Blade view per case** that inlines the case-report markup followed by a loop over sessions (`Injury::workoutSessions`), using CSS `page-break-before: always` between sections — one `Pdf::loadView()` call, one render pass, **no new dependency**. `resources/views/exports/patient-record.blade.php:501-624` already does almost exactly this shape (loops a case's sessions inside one document) and can be used as the structural template.
2. Add a PDF-merge library and literally concatenate N separately-rendered PDFs (one per session, reusing the exact patient-portal session-report layout unchanged) — higher fidelity to the existing standalone "Session report" look, but N DomPDF render passes per case and a new composer dependency.

**Memory note:** every existing render path holds the full PDF as an in-memory string (`->output()`) before it goes anywhere — there's no streaming/chunked-render fallback anywhere in the codebase. Worth watching for a patient with an unusually large case/session history, though DomPDF's HTML-to-PDF conversion is the more likely memory pressure point than the string handling itself.

---

## 3. Existing document storage (R2) per patient

**Model:** `App\Domains\Patients\Models\PatientDocument` ([PatientDocument.php:13](app/Domains/Patients/Models/PatientDocument.php#L13)), table `patient_document`.

**Fetching all documents for a patient — exists, but is NOT therapist-scoped:**
`IPatientDocumentRepository::listForPatient(int $patientUserId)` → `PatientDocumentRepository::listForPatient()` ([PatientDocumentRepository.php:13-19](app/Domains/Patients/Repositories/PatientDocumentRepository.php#L13-L19)) does `PatientDocument::query()->where('user_id', $patientUserId)->get()` — scoped only by patient, not by therapist.

**This matters:** `patient_document` has **no `therapist_id` column** at all (only `user_id` = patient, `uploaded_by` = uploading therapist). `patients` has a `unique(['user_id', 'therapist_id'])` constraint ([create_patients_table.php:51](database/migrations/2026_04_29_000002_create_patients_table.php#L51)), meaning the **same patient `user_id` can have multiple `patients` rows across different therapists** (existing "link existing user to another therapist" path in `AdminCreatePatientAction`/`PatientService::createForTherapist`). Calling `listForPatient()` as-is for the export would return documents uploaded by *any* therapist that patient has ever been linked to, not just the exporting one.

**The correct scoping pattern already exists elsewhere and should be reused**, not reinvented — `UploadPatientDocumentFileAction::findDuplicatePath()` ([UploadPatientDocumentFileAction.php:153-162](app/Domains/Patients/Actions/UploadPatientDocumentFileAction.php#L153-L162)):
```php
DB::table('patient_document')
    ->join('patients', 'patient_document.user_id', '=', 'patients.user_id')
    ->where('patients.therapist_id', $therapistUserId)
    ->where('patient_document.file_hash', $fileHash)
    ->value('patient_document.file_path');
```
A new repository method following this join shape (scoped by `therapist_id`, not just `user_id`) is needed for the export.

**Fetching raw bytes for the ZIP — genuinely new usage.** Every existing download path (`PatientDocumentService::temporaryDownloadUrl()`, used by `DownloadPatientDocumentAction` and `PatientFiles::downloadDocument()`) only ever generates a 5-minute signed URL and redirects the browser (`redirect()->away($url)`) — confirmed via repo-wide grep, **zero existing calls to `->get()` or `->readStream()` against the `r2` disk anywhere**. For the ZIP, use `PatientDocumentStorage::disk()->get($path)` (whole-file string, simplest) or `->readStream($path)` (better for larger files, avoids loading everything into memory before writing into the `ZipArchive`). Always call `PatientDocumentStorage::normalizePath()` first (legacy rows may hold full HTTP URLs), and wrap each fetch in a try/catch — the `r2` disk has `'throw' => true` ([config/filesystems.php:73](config/filesystems.php#L73)), so one missing/corrupt object must not fail the whole job.

**Size/count concerns:** No per-patient size/count aggregation exists today — `StorageService::getStats()` and `FileUsageRepository` are therapist-wide only (sum across all patients combined). Per-file upload is capped at 25 MB, but there's no cap on total document count per patient, and no seed/demo data gives a signal of realistic scale. `database/scripts/seed-patient-export-demo.php` exists but seeds case/session data for testing the *PDF* export path, not `patient_document`/R2 scale — it gives no data point here. Recommend adding a lightweight pre-flight count/size query (e.g. against `file_usage` filtered by `source_type = 'patient_document'` and `user_id`) so the job/UI can surface an estimate, though this is a Phase 2 design detail, not a blocker.

**Documents/ folder scope confirmed correct:** the patient overview "Documents" count and the dedicated Documents tab both query `patient_document` only (`Patient::documents()` → `hasMany(PatientDocument::class, ...)`, used in [profile.blade.php:143](resources/views/filament/physio/patients/profile.blade.php#L143) and `PatientFiles::loadDocuments()`). Case/injury documents (`injury_documents`) live entirely under the separate Cases tab/PDF pipeline, with their own R2 path prefix and dedup pool. The requested folder layout (`Documents/` = `patient_document` only, `Cases/` PDFs = case + session content) matches the existing architecture with no ambiguity.

---

## 4. Encrypted fields and decryption for export

All encryption uses Laravel's built-in `'encrypted'` Eloquent cast (no custom cast classes, no `encrypted:array`). Confirmed encrypted fields:

| Model | Table | Encrypted fields |
|---|---|---|
| `App\Domains\Patients\Models\Patient` | `patients` | `family_tel`, `diagnosis`, `clinical_note`, `note`, `pmh`, `family_history`, `emergency_contact_name`, `emergency_contact_relation`, `insurance_provider`, `insurance_holder_name`, `insurance_phone` |
| `App\Domains\Injuries\Models\Injury` | `injuries` | `diagnose`, `notes`, `cause` |
| `App\Domains\Sessions\Models\WorkoutSession` | `workout_sessions` | `progression_evaluation`, `notes` |
| `App\Domains\Patients\Models\MedicalHistory` | `medical_history` | `chronic_disease`, `allergies`, `notes` |
| `App\Domains\Patients\Models\MedicationHistory` | `medication_history` | `medicationm_name`, `dosage` |
| `App\Domains\Patients\Models\SurgicalHistory` | `surgical_history` | `surgery_name`, `hospital`, `surgeon`, `notes` |
| `App\Domains\Patients\Models\PreviousRehabilation` | `previous_rehabilation` | `condition`, `clinic`, `notes` |
| `App\Domains\Injuries\Models\InjuryPhysicalAssessment` | — | `inspection`, `palpation`, `medications_for_problem`, `functional_limitations`, `sensory_motor_reflexes`, `ergo_gait` (note: `rom_data`/`strength_data` are cast `'array'`, **not** encrypted — plaintext-in-JSON at rest) |
| `App\Domains\Injuries\Models\InjuryLifestyle` | — | `notes` |
| `App\Domains\Injuries\Models\InjuryPsychological` | — | `notes`, `mental_barriers` |

`PatientDocument`/`InjuryDocument` have no encrypted casts (metadata only); file *content* encryption, if any, is at the storage layer, out of scope here.

**Decryption path confirmed to be plain, request-independent Eloquent casts.** No `auth()`/`Auth::` reference exists in any of the above model files — no accessor/mutator is coupled to the authenticated user or a policy. The one-time retrofit command `app/Console/Commands/EncryptExistingPatientData.php` (`theralink:encrypt-existing-data`) already proves these casts read/write correctly from a console context with no HTTP request present — reading `$model->field` in a queued job will decrypt exactly as it does in a controller. Nothing new needs to be built.

**N+1 / memory risk is real for a naive "loop everything" traversal**, but a proven pattern to avoid it already exists: `App\Domains\Patients\Actions\ExportPatientRecordAction::execute()` ([ExportPatientRecordAction.php:30-56](app/Domains/Patients/Actions/ExportPatientRecordAction.php#L30-L56)) eager-loads the full per-patient tree in one `load()` call with nested dotted relations (`injuries.workoutSessions.sessionExercises.exercise`, `injuries.physicalAssessments`, `injuries.lifestyles`, `injuries.psychologicalRecords`, `injuries.documents`, plus the four history relations). For a therapist-wide export (500 patients), the same relation shape should be applied via `Patient::where('therapist_id', ...)->with([...])->chunk()`/`cursor()` rather than per-patient `load()`, to bound both query count and memory. This generalizes safely across a patient collection because `Patient::injuries()` is backed by a custom relation class (`App\Domains\Patients\Relations\PatientInjuriesRelation`) specifically built to support `addEagerConstraints`/`match` across multiple parent patients (composite `user_id`+`therapist_id` key) — confirmed this isn't just a single-instance `load()` trick.

`App\Domains\Injuries\Repositories\InjuryRepository` and `App\Domains\Patients\Repositories\AdminPatientRepository` show the same bulk-eager-load idiom applied to paginated/multi-patient sets — good secondary references. `theralink:reconcile-storage` does **not** touch patient/injury/session data (only `therapist_profiles` byte counters) and is not a useful template here. Notably, **no `chunk()`/`chunkById()`/`cursor()`/`lazy()` usage exists anywhere in `app/` today** — the export job would be introducing Laravel's chunked-query pattern to this codebase for the first time; default to `cursor()` or `chunkById()` rather than `TherapistProfile::query()->get()`-style full loads (which is what `ReconcileStorageUsage` does today and is explicitly not a pattern to copy for this larger dataset).

**Typo columns** — locations confirmed, none touched: `reffered_by`/`family_tel` on `Patient`/`patients`; `medicationm_name` on `MedicationHistory`/`medication_history`; `diagnose` on `Injury`/`injuries`; `eequipment` on the `session_exercise` pivot; `target_munscle`/`difficulety_klevel` on `Exercise`/`exercise`. `alchohol_use` no longer exists — dropped from `medical_history` by migration `2026_06_02_000003`; do not reintroduce it.

**`LogRedactor`** exists at `app/Core/Logging/LogRedactor.php` (`exceptionContext()`, `maskSensitiveSubstrings()`, `maskContact()`/`maskEmail()`/`maskPhone()`), already the standard sink for `UncaughtExceptionReporter::report()`. Any diagnostic logging added during export job development must route free-text/exception messages through `maskSensitiveSubstrings()`/`exceptionContext()` and never log raw decrypted attributes (`$patient->diagnosis`, `$session->notes`, etc.) directly.

---

## 5. Queue infrastructure

**Current config:** `.env` and `dev-testing/fly.toml` both set `QUEUE_CONNECTION=redis` (confirmed current; production was migrated from `database` to `redis` on 2026-07-22 per `docs/najdi/audits/env-fly-parity-recon.md` Phase 3 — that migration is already live, not merely proposed). Worker process: `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` — `--max-time=3600` caps the **worker process's** total lifetime (it restarts after an hour, finishing its current job first); it is not a per-job timeout. No `--timeout=` flag is passed, so each job's timeout falls back to that job class's own `public int $timeout` property (Laravel default 60s if unset).

**`retry_after` risk (real, flagged in the executive summary):** `config/queue.php`'s `redis` connection block sets `'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 90)` — 90 seconds, and `REDIS_QUEUE_RETRY_AFTER` is not set anywhere (`.env`, `.env.example`, `dev-testing/fly.toml` all checked). A job running several minutes will have its queue reservation considered expired by the Redis driver well before it finishes, risking a duplicate re-dispatch of the same export while the original attempt is still running. This needs either a job-specific queue/connection with a longer `retry_after`, or raising the global value (which affects every other job on the same connection) — a Phase 2 design decision, not something to fix in this recon.

**No job in this codebase runs anywhere close to "several minutes" today** — this would be a new category. Longest/most relevant existing patterns:
- `SendAppointmentReminderJob` ([SendAppointmentReminderJob.php:25-34](app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php#L25-L34)): `$tries=3`, `$timeout=30`, custom `backoff(): array` returning `[60, 300]`, manual `$this->release($delay)` retry logic — good model for class-level config style and documented rationale comments.
- `ReconcileStorageUsage` (`app/Console/Commands/ReconcileStorageUsage.php`) is a **scheduled Artisan command, not a queued Job** (no `ShouldQueue`), registered via `Schedule::command(...)->dailyAt('02:00')` with no `withoutOverlapping()`. It's the closest thing to a "loop everything" pattern in the repo, but notably **loads all therapist rows in one `get()` call with no chunking** — explicitly not a pattern to imitate for the larger, per-patient-tree export dataset (see §4).
- No job anywhere uses `middleware()` (zero `WithoutOverlapping` job-middleware usage in `app/`) — the only `withoutOverlapping()` usage is at the **scheduler** level (`routes/console.php`), applied to `Schedule::command()`/`Schedule::job()`/`Schedule::call()` definitions, two of which also chain `->onOneServer()`.

**Queue priority: none exists today.** `queue:work` has no `--queue=` flag, and `REDIS_QUEUE` (default queue name) is unset everywhere → every job, including OTP/WhatsApp sends, shares the single `default` queue on the single worker process (`grep -rn "onQueue(" app` → zero hits). As flagged in the executive summary, a multi-minute export job on this same queue would block time-sensitive jobs behind it; a dedicated queue name (and likely a second `[processes]` worker entry in `fly.toml`, or `--queue=exports,default` on the existing one) is worth considering in Phase 2 design.

---

## 6. Notification delivery for "export ready"

The `Notifications` domain (`app/Domains/Notifications/`) has a clean routing pipeline: `NotificationRouter` → per-category `*NotificationRules` (return a list of role strings) → per-role `NotificationRecipient` resolvers → `*MessageBuilder`. Adding a new `SystemNotificationType::EXPORT_READY` (and `EXPORT_FAILED`, mirroring the deleted `ExportReady`/`ExportFailed` events' shape) is a small, well-understood addition consistent with the existing `SystemNotificationType` enum ([SystemNotificationType.php](app/Domains/Notifications/Enums/System/SystemNotificationType.php)) and `SystemNotificationRules` match arm ([SystemNotificationRules.php:23-36](app/Domains/Notifications/Routing/Rules/System/SystemNotificationRules.php#L23-L36)).

**Important nuance on "admin" targeting (flagged in the executive summary):** the registered `'admin'` resolver, `AdminRecipientResolver` ([AdminRecipientResolver.php](app/Domains/Notifications/Recipients/AdminRecipientResolver.php)), does **not** target a specific admin — it's `User::query()->where('role', UserRole::Admin->value)->value('id')`, cached, first match by default DB order. This is the same singleton pattern used pervasively elsewhere in the codebase (`TherapistService`, `PatientService`, `CheckSubscriptionExpiryCommand`, `AddonExpiryProcessingService`, etc. — over a dozen call sites all do the identical `where('role', UserRole::Admin->value)` lookup), and the seeder is literally named `AdminAccountSeeder` (singular), suggesting the system is generally designed around one admin account.

Separately, the plumbing for "notify the specific requesting user" **already exists but is currently dead code**: every `NotifiableEvent` implementation has `getContextUserId(): int`, and `RequestingUserRecipientResolver` ([RequestingUserRecipientResolver.php](app/Domains/Notifications/Recipients/RequestingUserRecipientResolver.php)) is registered in `NotificationRouter` under the `'requesting_user'` key — but **no rule class (`SystemNotificationRules`, `ClinicalNotificationRules`, `PhysioNotificationRules`) ever returns `'requesting_user'`** as a role, so this resolver is never actually invoked today. If the export-ready notification needs to reach the *specific* admin who clicked the button (not just "an admin"), the clean path is: give the new `EXPORT_READY`/`EXPORT_FAILED` notification types a `'requesting_user'` role in `SystemNotificationRules`, and have the new export event's `getContextUserId()` return the requesting admin's ID (the same shape `TherapistCreationPostCommitFailed` and others already use, just routed through the resolver that's already sitting unused). This is a very small addition, not new infrastructure.

**Conclusion:** the notification system can be reused as-is (add one enum case + one message-builder branch + one rules match arm), with the one open question above (single generic "admin" vs. the specific requesting admin) being a product decision, not a technical blocker.

---

## 7. Existing scheduled command patterns

Registration convention, all in `routes/console.php`:

```php
Schedule::command('theralink:reconcile-storage')->dailyAt('02:00');

Schedule::command('theralink:send-monthly-neglected-cases-report')
    ->monthlyOn(1, '09:00')
    ->name('send-monthly-neglected-cases-report')
    ->withoutOverlapping()
    ->onOneServer();
```

The new `theralink:clean-therapist-exports` command should follow the same shape as `theralink:reconcile-storage` (a plain `Illuminate\Console\Command` under `app/Console/Commands/`, registered with `Schedule::command('theralink:clean-therapist-exports')->dailyAt(...)`), and should add `->withoutOverlapping()` (most other scheduled entries in this file already do, `reconcile-storage` being the one exception) since a cleanup command scanning/deleting files should not run concurrently with itself. `->onOneServer()` is used only by the two jobs/commands that could plausibly run on more than one machine simultaneously (`send-subscription-expiry-whatsapp`, `send-monthly-neglected-cases-report`) — worth adding here too, since `scheduler` and any future multi-machine setup could otherwise double-run the cleanup.

The nightly `livewire-tmp` cleanup (`Schedule::call(...)->dailyAt('03:00')->name('clean-livewire-tmp')->withoutOverlapping()`) is an inline closure rather than a dedicated command class — the export cleanup should follow `reconcile-storage`'s dedicated-command-class shape instead, since it needs to touch a DB table (`TherapistExportRequest` or similar) as well as the filesystem, which is cleaner as a testable command class than an inline closure.

---

## 8. Admin Therapist Detail page structure

**Class:** `App\Filament\Admin\Pages\Therapist\TherapistDetails` — `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` (confirmed current post-reorg location; sibling list page is `App\Filament\Admin\Pages\Therapist\Therapists`). This is a plain `Filament\Pages\Page`, **not** a Filament Resource — it does not use `getHeaderActions()`; everything is hand-rolled Livewire methods + Alpine + Blade.

**Where a new button attaches:** the page header uses a custom `<x-ui.admin-page-header>` component with an `<x-slot:actions>` block ([therapist-details.blade.php:306-373](resources/views/filament/admin/TherapistPage/therapist-details.blade.php#L306-L373)) that already holds "Edit therapist," "Resend activation link," and the Active/Suspend toggle inside a `.therapist-details__quick-actions` div (line 334) — the natural attach point for "Export Data," following the same `pcd-btn pcd-btn--secondary` class convention.

**Hard-delete guard button pattern (best "destructive/consequential admin action" precedent, lives on the list page `Therapists.php`/`therapists.blade.php`):**
- Trigger: `<button class="pcd-icon-btn pcd-icon-btn--danger">` + `<x-physio.icon name="trash">` ([therapists.blade.php:296-303](resources/views/filament/admin/TherapistPage/therapists.blade.php#L296-L303)).
- Confirmation: a **custom Blade/Alpine `<x-confirm-modal>` component** (not Filament's `requiresConfirmation()`) — `resources/views/filament/admin/TherapistPage/DeleteTherapistConfirm.blade.php`, taking `title`/`subtitle`/`alpine-show`/`lock-when` props.
- Loading state: Alpine boolean `deleteConfirming`, bound to `lock-when` on the modal and `x-bind:disabled` on the footer buttons, with `x-show`-swapped label text ("Delete therapist" ↔ "Deleting…").
- Submit flow: Alpine method awaits a Livewire call (`$wire.confirmDeleteTherapist(...)`), guarded against double-submit.
- Server-side guard: `TherapistService::deleteTherapist()` throws `\DomainException` with a reason if blocked; the Livewire handler ([Therapists.php:535-559](app/Filament/Admin/Pages/Therapist/Therapists.php#L535-L559)) catches it and shows `Notification::make()->danger()->send()`, or `->success()->send()` on completion.

**No existing "admin button triggers a background job" pattern exists anywhere in this codebase.** Every current export (`AdminExportController`, `ContactSubmissions`, `Analysis`, all domain `Export*Action` classes) is synchronous — built and streamed back in the same request, none implement `ShouldQueue`. The only "queue + no synchronous wait" precedent (`QueuePatientCaseReportEmailAction` → `SendPatientCaseReportEmailJob::dispatch(...)->afterCommit()`) is not admin-button-triggered — it fires automatically on case closure, with no user-facing toast. **This feature will be establishing a new "button → queued job → toast/notification" convention for this codebase**, not following an existing one. Reusable pieces: the `Notification::make()->success()/danger()->send()` toast idiom (used throughout `TherapistDetails.php`, e.g. `activateAiAssistantAddon()`, `resendActivationLink()`) and the `->dispatch()->afterCommit()` job-dispatch idiom from `QueuePatientCaseReportEmailAction`.

**Existing per-therapist "Storage" section as a visual precedent:** `TherapistDetails` already renders a dedicated card ([therapist-details.blade.php:484-554](resources/views/filament/admin/TherapistPage/therapist-details.blade.php#L484-L554)) with a `tsd-section-header` (title + right-aligned action button, including a disabled/"Available in a later phase" feature-flagged variant already in use) and a stats row. A new "Export" section can reuse this exact card shell, header layout, and even the feature-flag-disabled-button convention, placed alongside the other `@include(...)` partials (lines 556-560) as its own new partial.

---

## 9. Test baseline

Run via Docker (confirmed `myproject-app-1` container, `PHP 8.4.22`, not the local PHP 8.3.6 host):

```
docker exec myproject-app-1 sh -c "cd /var/www/html && COLUMNS=300 php artisan test --compact"
```

**Result (run twice for stability — identical both times):**

| Passed | Skipped | Failed | Assertions | Total |
|---:|---:|---:|---:|---:|
| **2403** | **3** | **36** | **13765** | **2442** |

**All 36 failing test names were extracted and compared 1:1 against `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-26.md`** (recorded earlier the same day, already stash-and-compare bisected against a clean baseline as part of the unrelated Addons/Devices domain reorg task) — **the set matches exactly**, same 36 tests, same counts, same assertion total. No new failures, no resolved failures, no drift. Per the standing project rule, this recon does **not** claim these are pre-existing on its own authority — it relies on the bisect already performed and documented in that same-day known-issue file, which proved zero regressions between the reorg tree and a clean stash-reverted baseline. No fresh stash/bisect was necessary since the working tree has not changed since that recording (same `dev` branch, same tip commit `b15fc35`).

**Environment note:** Docker was unreachable at the start of this session (WSL integration for Docker Desktop was disabled for this distro) and local PHP was 8.3.6. The user enabled WSL integration mid-session; the suite above was run immediately after confirming `myproject-app-1` reports PHP 8.4.22, satisfying the project rule against running artisan/PHP commands on the non-Docker 8.3 host.

---

## Stop gate

Phase 1 recon is complete. No migrations, models, jobs, controllers, or views were created or modified — this document is the only file written. Eight items in the executive summary need a decision or explicit sign-off from Najdi before Phase 2 implementation begins, most importantly **#2 (Fly local-disk-staging vs. the actual app/worker machine split)**, since it directly contradicts the locked "local disk only, no R2" storage decision as currently deployed.
