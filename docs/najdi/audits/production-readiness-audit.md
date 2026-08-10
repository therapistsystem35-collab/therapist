# Production Readiness Audit

Date: 2026-08-10

Scope: Phase 1 recon only. No code, environment, bucket, object, database, session, or backup-script changes were made.

Important environment note: the running Docker PHP container that was reachable from this workspace reports `APP_ENV=local`, `FILESYSTEM_DISK=local`, `SESSION_DRIVER=redis`, and `SESSION_LIFETIME=30`. The repo does not contain `.env.production`, and `docker compose -f docker-compose.prod.yml ps` fails because `.env.production` is absent from this checkout. R2 and DB probes below were still read-only and did reach the configured `theralink-documents` R2 bucket from the running PHP container, but this audit cannot honestly claim that a separate VPS `.env.production` file was verified unless that production host/env file is supplied or SSH access is confirmed.

## R2 Migration

### Code/config references found

- `config/filesystems.php:16` uses `FILESYSTEM_DISK` as the default disk.
- `config/filesystems.php:50-61` defines the legacy AWS-shaped `s3` disk using `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT`, and `AWS_URL`.
- `config/filesystems.php:64-74` defines the `r2` disk using `CLOUDFLARE_R2_ACCESS_KEY_ID`, `CLOUDFLARE_R2_SECRET_ACCESS_KEY`, `CLOUDFLARE_R2_DEFAULT_REGION`, `CLOUDFLARE_R2_BUCKET`, and `CLOUDFLARE_R2_ENDPOINT`. The fallback bucket is hardcoded as `theralink-documents`.
- `config/csp.php` derives allowed R2 hosts from `CLOUDFLARE_R2_ENDPOINT`.
- `.env.production.example:86-87` sets `FILESYSTEM_DISK=r2` and `FILESYSTEM_CLOUD=r2`.
- `.env.production.example:92-96` declares the Cloudflare R2 credential variables and `CLOUDFLARE_R2_BUCKET=theralink-documents`.
- `.env.production.example:100-107` declares AWS-style aliases, including `AWS_BUCKET=theralink-documents`.
- `env/.env.example:92` defaults local filesystem to `local`.
- `env/.env.example:97-104` documents the shared `theralink-documents` R2 bucket and endpoint placeholder.
- `env/.env.example:110-115` declares legacy AWS-style variables.
- `app/Domains/Patients/Support/PatientDocumentStorage.php:12-17` hard-pins document storage to the `r2` disk.
- Upload/write paths:
  - `app/Domains/Patients/Actions/UploadPatientDocumentFileAction.php:73-83` writes patient documents.
  - `app/Domains/Injuries/Actions/UploadInjuryDocumentFileAction.php:86-97` writes case documents.
  - `app/Domains/Exercises/Actions/UploadExerciseDocumentFileAction.php:102-107` writes exercise documents.
  - `app/Domains/Exports/Actions/GenerateTherapistExportAction.php` writes therapist exports.
  - `app/Domains/Backups/Repositories/BackupRepository.php:24-38` writes scheduled backups to R2 and verifies existence after upload.
- Download/read paths:
  - `app/Domains/Patients/Services/PatientDocumentService.php:58-74` checks object existence and generates signed URLs.
  - Export download/cleanup services read/delete R2 paths for therapist exports.
- Key builders:
  - `app/Domains/Storage/Support/R2PathBuilder.php:11-93` builds `patients/`, `cases/`, `exercises/`, `therapist-exports/`, and `backup/scheduled/` paths.

### Current R2/object counts

Read-only bucket probe against configured bucket `theralink-documents` from the running PHP container:

| Prefix | Object count |
| --- | ---: |
| `backup` | 13 |
| `cases` | 2 |
| `exercises` | 5 |
| `exports` | 23 |
| `healthcheck.txt` | 1 |
| `patient-reports` | 1 |
| `patients` | 7 |
| `therapist-exports` | 25 |
| **Total** | **77** |

### DB R2 path references

Read-only DB aggregate counts from the running PHP container:

| Table | Path column | Rows with value | R2-key-like values | External URL values | Distinct R2 keys |
| --- | --- | ---: | ---: | ---: | ---: |
| `patient_document` | `file_path` | 3 | 3 | 0 | 3 |
| `injury_documents` | `file_path` | 0 | 0 | 0 | 0 |
| `exercise_documents` | `file_path` | 0 | 0 | 0 | 0 |
| `session_documents` | `file_url` | 0 | 0 | 0 | 0 |
| `therapist_export_requests` | `r2_path` | 0 | 0 | 0 | 0 |
| `file_usage` | `file_path` | 0 | 0 | 0 | 0 |
| **All checked tables** |  |  |  |  | **3** |

Patient/session-specific answer: `patient_document` has **3** records referencing R2-style keys; `session_documents` has **0** records referencing R2 paths/URLs.

### Orphan/missing-object check

- Distinct DB-referenced R2 keys checked: **3**.
- DB-referenced keys missing from the bucket: **3**.
- Missing by table:
  - `patient_document`: **3**
  - `injury_documents`: **0**
  - `exercise_documents`: **0**
  - `session_documents`: **0**
  - `therapist_export_requests`: **0**
  - `file_usage`: **0**
- Bucket objects without a DB reference, excluding `backup/scheduled/`: **64**.

The **64** bucket-only objects include expected non-document categories such as backups, healthcheck, historical exports, or legacy prefixes, but the count is still a migration risk until classified. The **3** patient DB references missing in R2 are a stronger go/no-go blocker because signed download paths for those rows will fail.

### Migration steps required

1. Create the new production-only R2 bucket outside the app.
2. Create/assign production-only R2 credentials with access only to the new bucket.
3. Copy every required object from `theralink-documents` to the new bucket preserving exact keys.
4. Before cutover, verify source and destination object counts match exactly, and perform checksum or ETag spot checks across every active prefix (`patients/`, `cases/`, `exercises/`, `therapist-exports/`, `backup/scheduled/`, plus any classified legacy prefixes that must survive).
5. Resolve or explicitly accept the **3** DB-referenced patient document paths missing from the old bucket before migration verification.
6. Classify the **64** bucket objects without DB references before deciding which prefixes must be migrated.
7. Update production secrets only: `CLOUDFLARE_R2_BUCKET`, relevant R2 credentials, endpoint if changed, and any AWS-style aliases still used by external tooling.
8. Clear cached config / restart app, queue, and scheduler containers.
9. Smoke test document upload, document download, case/exercise document access if applicable, therapist export download if applicable, and scheduled backup upload.
10. Confirm no app code still hardcodes `theralink-documents` except safe examples/defaults that are intentionally updated in Phase 2.
11. Keep the old bucket intact until cutover is explicitly verified and stable.

### Credential note

No secret values were printed. Because the old bucket is known to have mixed test and real usage, any credential still pointing at `theralink-documents` should be treated as mixed-use until Cloudflare token scope proves otherwise. I could not verify whether the active R2 key is test/sandbox or production-only from the read-only app probes.

### Recommendation

**No-go for R2 cutover today.** Exact bucket count is available (**77**), but there are **3** DB-referenced patient document keys missing from R2 and **64** non-backup bucket objects without DB references that need classification before copying/cutover. Also, the currently reachable container is not demonstrably production.

## Session Timeout

### Config comparison

| Source | Observed value |
| --- | --- |
| `.env.production` on VPS | **Not verified**. No `.env.production` is present in this checkout, and no SSH-backed production env file was available in this Phase 1 run. |
| `.env.production.example` | `SESSION_LIFETIME=30` at `.env.production.example:79` |
| `env/.env.example` | `SESSION_LIFETIME=30` at `env/.env.example:83` |
| `config/session.php` | `(int) env('SESSION_LIFETIME', 120)` at `config/session.php:35` |
| Running reachable PHP container | `SESSION_DRIVER=redis`, `SESSION_LIFETIME=30` |

### Idle-expiry message implementation

The idle-expiry flash message **is implemented in code**, not just planned:

- `app/Core/Auth/Middleware/FilamentRedirectToLogin.php:32` defines `Your session expired due to inactivity. Please log in again.`
- `app/Core/Auth/Middleware/FilamentRedirectToLogin.php:39-47` flashes that message and redirects to `/login` when an unauthenticated Filament request still has a shadow indexed session row.
- `app/Core/Auth/Middleware/FilamentRedirectToLogin.php:137-153` implements the stale-session detection.
- The middleware is registered in the admin, patient, and physio Filament panel providers.

Test coverage for the exact idle-expiry flash path was not found by filename/text search, so implementation exists but coverage should be added in Phase 2 if session work is approved.

### Current live behavior

Laravel/Redis behavior: with `SESSION_DRIVER=redis` and `SESSION_LIFETIME=30`, session payload keys are written with a 30-minute TTL and idle expiry is enforced on the next request after idle timeout.

Observed from the running container:

- Effective session config: `driver=redis`, `lifetime=30`.
- Redis session key sample count at probe time: **0**.
- DB `sessions` table exists with **9** rows, used as a shadow index for device/session metadata, not as the active Redis session store.

Because there were **0** Redis session keys during the probe and no authenticated browser session was exercised for 30 idle minutes, this audit cannot claim an end-to-end live idle expiry was observed. It can confirm the reachable container is configured for 30 minutes and the flash-message code exists. It cannot verify the separate `.env.production` value on the VPS without production env access.

### Recommendation

**Conditional go for code/config design, no-go for production confirmation.** The app code and reachable container are consistent with 30-minute idle timeout, and the flash message is implemented. Production readiness still requires verifying the real VPS `.env.production` value/effective config and running an end-to-end idle expiry smoke test on production.

## Backups

### Mechanism located

- `routes/console.php:18-24` schedules `theralink:backup-database` daily at **01:00**.
- `app/Domains/Backups/Console/RunDatabaseBackupCommand.php` owns the command.
- `app/Domains/Backups/Actions/CreateScheduledDatabaseBackupAction.php:20-60` creates the scheduled backup, audits success, and deletes the local temp file afterward.
- `app/Domains/Backups/Services/DatabaseDumpService.php:13-16` documents the mechanism: `pg_dump` -> `gzip` -> `gpg`.
- `app/Domains/Backups/Services/DatabaseDumpService.php:53-61` runs `pg_dump`, compresses, and encrypts with GPG.
- `app/Domains/Backups/Repositories/BackupRepository.php:24-38` uploads to R2 and verifies the object exists after upload.
- `app/Domains/Storage/Support/R2PathBuilder.php:91-93` stores scheduled backups under `backup/scheduled/`.
- `docker top myproject-scheduler-1` showed the scheduler process running as `php artisan schedule:work`.

### Schedule evidence

`php artisan schedule:list --timezone=Asia/Beirut` showed:

- `theralink:backup-database`: `0 1 * * *`, next due about 3 hours from the check.
- Other scheduled commands are also registered, including storage reconcile, export cleanup, and Livewire temp cleanup.

### Actual backup object history

Read-only R2 listing under `backup/scheduled/` found **13** scheduled backup objects.

Last 5 backup objects by R2 last-modified timestamp:

| Last modified | Size bytes |
| --- | ---: |
| 2026-08-10T01:00:04+03:00 | 1,538,858 |
| 2026-08-09T01:00:03+03:00 | 1,538,577 |
| 2026-08-08T01:00:03+03:00 | 1,538,553 |
| 2026-08-07T01:00:03+03:00 | 59,039 |
| 2026-08-06T01:00:04+03:00 | 1,537,881 |

Audit log evidence from the reachable DB showed **2** recent `system.backup_completed` rows:

| Created at | Audit size bytes |
| --- | ---: |
| 2026-08-09 01:00:03 | 63,286 |
| 2026-08-07 01:00:04 | 59,039 |

The audit-log sizes do not match the corresponding R2 object sizes for 2026-08-09. That likely means the DB observed by the app and the R2 object history are not perfectly aligned, or old/demo/local runs share the same bucket. This is another sign that the current bucket mixes environments.

### Storage location and best-practice fit

Scheduled backups are stored in Cloudflare R2 under `backup/scheduled/`, not only on the VPS local disk. The backup code deletes local temp files after upload. That avoids the worst single point of failure of local-only backups.

However, backups currently share the same `theralink-documents` bucket as documents, exports, healthcheck, and mixed test/real usage. That is better than local-only, but weaker than a dedicated production backup bucket with separate credentials, lifecycle policy, and access controls.

### Recommendation

**Conditional go for backup mechanism, no-go for final production assurance.** Backups are genuinely being created in R2 on a daily cadence through 2026-08-10, and the scheduler is running. Before relying on this as production-complete, verify the real production `.env.production`/container identity, explain the audit-log-vs-R2 size mismatch, and move backups to a production-only bucket or at least production-only credentials/lifecycle rules.
