# Storage & Documents Flow

**Last Updated:** June 23, 2026

> This document describes the implemented system. Update it whenever storage logic changes.

---

## Overview

TheraLink stores patient and case documents in private cloud object storage. Therapists upload medical files (PDFs, images) from the Physio dashboard; the system tracks metadata in the database, enforces per-therapist storage quotas, and serves downloads only through authenticated Laravel routes.

> **Patient portal PDF reports are out of scope here.** Case and session reports shown in the patient portal (`/patient-dashboard`) are rendered on demand with DomPDF — they are **not** uploaded to R2, do not create `patient_document` rows, and do not affect therapist storage quotas. See `TheraLink-Patient-Account-and-Portal-Architecture.md` Part II §19.1.

The storage layer is built on **Cloudflare R2** (S3-compatible API) accessed via Laravel's **Storage** facade with the **S3 driver**. All file I/O goes through the `r2` disk defined in `config/filesystems.php`. Business logic lives in the `App\Domains\Storage` domain and in upload/delete actions under `App\Domains\Patients` and `App\Domains\Injuries`.

---

## Infrastructure

| Setting | Value |
|---------|-------|
| Cloud provider | Cloudflare R2 |
| Bucket name | `theralink-documents` (default; overridable via env) |
| Bucket privacy | **Private** — no public access |
| Laravel disk name | `r2` |
| Laravel driver | `s3` |
| Visibility | `private` on every write |

### Why `use_path_style_endpoint: true`

Cloudflare R2 requires path-style S3 URLs (`endpoint/bucket/key`) rather than virtual-hosted-style URLs (`bucket.endpoint/key`). The `r2` disk sets `use_path_style_endpoint` to `true` so the AWS S3 SDK generates URLs and requests in the format R2 expects.

### Environment variables

| Variable | Purpose |
|----------|---------|
| `CLOUDFLARE_R2_ACCESS_KEY_ID` | R2 API access key |
| `CLOUDFLARE_R2_SECRET_ACCESS_KEY` | R2 API secret |
| `CLOUDFLARE_R2_DEFAULT_REGION` | Region — always `auto` for R2 |
| `CLOUDFLARE_R2_BUCKET` | Bucket name |
| `CLOUDFLARE_R2_ENDPOINT` | Account endpoint, e.g. `https://{account_id}.r2.cloudflarestorage.com` |

### Pricing (Cloudflare R2)

- **Free tier:** 10 GB storage per month
- **Beyond free tier:** $0.015 per GB per month
- **Egress:** always free (no bandwidth charges for downloads)

---

## File Path Structure

All objects on R2 use an ID-based folder layout. The original filename is **never** part of the path; it is stored only in the database `file_name` column.

### Patient documents

```
patients/{therapist_profile_id}/{patient_id}/{uuid}.{ext}
```

Example: `patients/3/47/a1b2c3d4-uuid.pdf`

Built by `App\Domains\Storage\Support\R2PathBuilder::patientDocumentPath()`.

### Case documents

```
cases/{therapist_profile_id}/{patient_id}/{case_id}/{uuid}.{ext}
```

Example: `cases/3/47/12/b5c6d7e8-uuid.jpg`

Built by `App\Domains\Storage\Support\R2PathBuilder::caseDocumentPath()`.

### Design rationale

| Choice | Reason |
|--------|--------|
| UUID filenames | Prevents path enumeration — object keys are unguessable |
| Therapist ID in path | Enables per-therapist quota scans and bulk cleanup by prefix |
| Patient / case IDs in path | Groups files logically for operational maintenance |
| No original filename in path | Avoids collisions, encoding issues, and information leakage; display name lives in DB only |

The shared disk accessor is `App\Domains\Patients\Support\PatientDocumentStorage`, which resolves `Storage::disk('r2')`.

---

## Database Tables

### `patient_document`

Stores metadata for files uploaded from the patient Documents page.

| Column | Type | Purpose |
|--------|------|---------|
| `id` | bigint (PK) | Auto-increment primary key |
| `user_id` | bigint (FK → `users`) | The patient's user ID (documents belong to the patient user, not the therapist) |
| `file_path` | string | R2 object key, e.g. `patients/3/47/uuid.pdf` |
| `file_name` | string | Original display filename shown in the UI and download disposition |
| `file_type` | string | File extension (lowercase), e.g. `pdf`, `jpg` |
| `file_size` | unsigned bigint, nullable | Raw byte size of the file — used for quota accounting and reconciliation |
| `formatted_file_size` | string(32), nullable | Human-readable size at upload time, e.g. `2.4 MB` — used for display without recalculating |
| `file_hash` | string(64), nullable | SHA-256 hex digest of file contents — used for per-therapist deduplication |
| `category` | string, nullable | Optional label (MRI, X-Ray, Scan, etc.) |
| `uploaded_by` | bigint (FK → `users`) | Therapist user who performed the upload |
| `created_at` | timestamp | Row creation time |
| `updated_at` | timestamp | Row last update time |

**Key columns explained:**

- **`file_path`** — The canonical R2 key. Never a public URL. Legacy rows may have held full HTTP URLs; a migration renamed `file_url` → `file_path` and stripped URL prefixes.
- **`file_size`** — Authoritative byte count for quota increment/decrement and nightly reconciliation.
- **`formatted_file_size`** — Cached display string set at upload via `ByteFormatter::format()`.
- **`file_hash`** — 64-character SHA-256 hex string computed from raw file bytes at upload time.

This table has **no** known legacy typo column names.

---

### `injury_documents`

Stores metadata for files uploaded from a case detail page.

| Column | Type | Purpose |
|--------|------|---------|
| `id` | bigint (PK) | Auto-increment primary key |
| `injury_id` | bigint (FK → `injuries`) | The case (injury) this document belongs to |
| `file_path` | string | R2 object key, e.g. `cases/3/47/12/uuid.jpg` |
| `file_name` | string, nullable | Original display filename |
| `file_type` | string | File extension (lowercase) |
| `file_size` | unsigned bigint, nullable | Raw byte size for quota and reconciliation |
| `formatted_file_size` | string(32), nullable | Human-readable size at upload time |
| `file_hash` | string(64), nullable | SHA-256 hex digest for deduplication |
| `category` | string, nullable | Optional document category |
| `uploaded_by` | bigint (FK → `users`) | Therapist user who performed the upload |
| `created_at` | timestamp | Row creation time |
| `updated_at` | timestamp | Row last update time |

**Key columns explained:**

- **`file_path`** — R2 object key. Was originally `file_url`; renamed and normalized by migration `2026_06_09_000002_standardize_injury_documents_table.php`. The artisan command `theralink:normalize-injury-document-paths` strips any remaining full HTTP URLs.
- **`file_size`** — Same role as in `patient_document`.
- **`formatted_file_size`** — Same role as in `patient_document`.
- **`file_hash`** — Same role as in `patient_document`.

This table has **no** known legacy typo column names.

> **Project-wide typo rule:** Elsewhere in the schema, these misspelled column names must never be "corrected" in migrations or code: `reffered_by`, `medicationm_name`, `eequipment`, `target_munscle`, `difficulety_klevel`. (`alchohol_use` was dropped from `medical_history` in `2026_06_02_000003`.) They do not appear on either document table.

---

### `therapist_profiles` storage columns

| Column | Type | Purpose |
|--------|------|---------|
| `storage_quota_mb` | unsigned bigint, default `5120` | Maximum storage allowed for this therapist, in megabytes (default 5 GB) |
| `storage_used_bytes` | unsigned bigint, default `0` | Live counter of bytes consumed; incremented on upload, decremented on delete |

---

## Upload Flow

Both flows follow the same core pipeline. Differences are noted where the presentation layer or path builder diverges.

### Patient document upload

**Entry point:** `App\Filament\Physio\Patients\Pages\PatientFiles::uploadDocument()`

| Step | What happens | Where |
|------|--------------|-------|
| 1 | Livewire receives the file via `WithFileUploads` | `PatientFiles.php` |
| 2 | Livewire validation: required file, `mimes:pdf,jpg,jpeg,png,webp`, max 25 600 KB (25 MB) | `PatientFiles.php` |
| 3 | Action invoked with therapist profile ID, patient ID, category, uploader user ID | `UploadPatientDocumentFileAction::execute()` |
| 4 | Server-side validation: MIME (PDF, JPEG, PNG, WebP) and max 26 214 400 bytes (25 MB) | `DocumentUploadValidator::validate()` |
| 5 | File contents read; SHA-256 hash computed | `UploadPatientDocumentFileAction` |
| 6 | Current storage stats fetched (used bytes, quota bytes) | `StorageService::getStats()` |
| 7 | Rate limit (20/min) and quota check | `UploadGuard::check()` |
| 8 | Duplicate check: same `file_hash` for this therapist in `patient_document` | `UploadPatientDocumentFileAction::findDuplicatePath()` |
| 9a | **If duplicate:** reuse existing `file_path`; skip R2 write | `UploadPatientDocumentFileAction` |
| 9b | **If new:** build path via `R2PathBuilder::patientDocumentPath()`, write to R2 with `private` visibility | `PatientDocumentStorage::disk()->put()` |
| 10 | DB row created with path, name, size, hash, category | `UploadPatientDocumentAction` → `PatientDocumentService::upload()` |
| 11 | **If not duplicate:** `storage_used_bytes` incremented atomically | Direct `DB::table('therapist_profiles')->increment()` |
| 12 | Redis cache invalidated (therapist + admin keys) | `cache()->forget()` in upload action |

### Case document upload

**Entry point:** `App\Filament\Physio\Patients\Pages\PatientCaseDetail::uploadCaseDocument()`

| Step | What happens | Where |
|------|--------------|-------|
| 1 | Livewire receives the file via `WithFileUploads` | `PatientCaseDetail.php` |
| 2 | Livewire validation: required file, `mimes:pdf,jpg,jpeg,png`, max 10 240 KB (10 MB) — stricter than the action layer | `PatientCaseDetail.php` |
| 3 | DTO built and passed to upload action | `UploadInjuryDocumentFileData` |
| 4 | Server-side validation: same MIME list and 25 MB max | `DocumentUploadValidator::validate()` |
| 5 | Case loaded; therapist profile ID derived from `injury → patient → therapist_id` | `UploadInjuryDocumentFileAction` |
| 6 | SHA-256 hash computed from file contents | `UploadInjuryDocumentFileAction` |
| 7 | Storage stats fetched | `StorageService::getStats()` |
| 8 | Rate limit and quota check | `UploadGuard::check()` |
| 9 | Duplicate check: same `file_hash` for this therapist in `injury_documents` | `UploadInjuryDocumentFileAction::findDuplicatePath()` |
| 10a | **If duplicate:** reuse existing `file_path`; skip R2 write | `UploadInjuryDocumentFileAction` |
| 10b | **If new:** build path via `R2PathBuilder::caseDocumentPath()`, write to R2 | `PatientDocumentStorage::disk()->put()` |
| 11 | DB row created | `UploadInjuryDocumentAction` → `InjuryDocumentService::upload()` |
| 12 | **If not duplicate:** `storage_used_bytes` incremented | Direct DB increment |
| 13 | Redis cache invalidated | `cache()->forget()` in upload action |

### Side-by-side comparison

| Aspect | Patient documents | Case documents |
|--------|-------------------|----------------|
| Filament page | `PatientFiles` | `PatientCaseDetail` |
| Upload action | `UploadPatientDocumentFileAction` | `UploadInjuryDocumentFileAction` |
| DB table | `patient_document` | `injury_documents` |
| R2 path prefix | `patients/{therapist}/{patient}/` | `cases/{therapist}/{patient}/{case}/` |
| Livewire max size | 25 MB | 10 MB |
| Livewire MIME types | PDF, JPEG, PNG, WebP | PDF, JPEG, PNG (no WebP in Livewire rule) |
| Action-layer max size | 25 MB | 25 MB |
| Dedup scope | `patient_document` rows for therapist | `injury_documents` rows for therapist |

---

## Download Flow

Files are **never** served via a permanent or public R2 URL. Every download passes through Laravel, which verifies ownership and issues a short-lived signed URL.

### Patient document download

**Entry point:** `PatientFiles::downloadDocument()`

1. Policy check: therapist can view the patient (`authorize('view', $patient)`).
2. Document loaded and verified to belong to the patient's `user_id`.
3. `DownloadPatientDocumentAction` delegates to `PatientDocumentService::temporaryDownloadUrl()`.
4. Path normalized (strips legacy HTTP URL prefix if present) via `PatientDocumentStorage::normalizePath()`.
5. Existence checked on R2; throws `PatientDocumentFileNotFoundException` if missing.
6. Temporary signed URL generated — **5-minute expiry**, `Content-Disposition: attachment` with the DB `file_name`.
7. Browser redirected to the signed URL (`redirect()->away()`).

This flow has existed since Session 4.

### Case document download

**Entry point:** `PatientCaseDetail::downloadCaseDocument()`

1. Encrypted document ID decoded.
2. Document loaded with `injury.patient` relationship.
3. Ownership verified: patient's `therapist_id` must match the logged-in therapist; document must belong to the current case.
4. `InjuryDocumentService::temporaryDownloadUrl()` performs the same signed-URL generation (5 minutes, attachment disposition).
5. Browser redirected to the signed URL.

Case downloads were refactored to use signed URLs instead of embedding public R2 hrefs in the page. Both document types now share the same security model.

---

## Delete Flow

### A — Single document delete (patient or case)

**Patient:** `DeletePatientDocumentAction` (called from `PatientFiles::deleteDocument()`)

**Case:** `DeleteInjuryDocumentAction` (called from `PatientCaseDetail::deleteCaseDocument()`)

Both actions follow identical logic:

1. Load the document row.
2. Normalize `file_path`.
3. **Dedup check:** count other DB rows in the same table (scoped to the therapist) that share the same `file_path`.
4. **If count > 1:** delete only the DB row — the R2 object is still referenced by another row.
5. **If count == 1:** delete the R2 object, decrement `storage_used_bytes` by `file_size`, invalidate caches, then delete the DB row.

Patient dedup counts rows in `patient_document` joined to `patients` where `therapist_id` matches. Case dedup counts rows in `injury_documents` joined through `injuries` and `patients` where `therapist_id` matches.

### B — Delete case (with cascade)

**Entry point:** `DeleteCaseAction::execute()` (called from `PatientCaseDetail::deleteCase()`)

Order matters because DB rows hold the `file_path` values needed for R2 deletion:

1. Load the case with its patient (for therapist profile ID).
2. Fetch all `injury_documents` for the case (`id`, `file_path`, `file_size`).
3. For each document:
   - Normalize path.
   - Count other `injury_documents` rows (any case) with the same `file_path` and a different `id`.
   - If no other references: delete R2 object and decrement `storage_used_bytes`.
4. Invalidate therapist and admin caches (once per case delete).
5. Delete all injury document DB rows (`$injury->documents()->delete()`).
6. Cascade-delete workout sessions and exercises.
7. Delete the injury (case) row.

R2 cleanup happens **before** DB rows are removed so `file_path` is still available.

### C — Therapist "unlink patient"

**Entry point:** `UnlinkPatientFromTherapistAction::execute()` (called from `PatientProfile`)

- Does **not** delete any files from R2.
- Does **not** delete `patient_document` or `injury_documents` rows.
- Does **not** delete the `patients` row.
- Removes only the `patient_therapist_visits` pivot row linking this therapist to the patient.
- The patient record and all document metadata remain intact; files remain on R2.
- A patient may be linked to multiple therapists via separate pivot rows.

---

## Storage Quota System

### Defaults and limits

| Setting | Value |
|---------|-------|
| Default quota | 5120 MB (5 GB) per therapist |
| Quota column | `therapist_profiles.storage_quota_mb` |
| Used counter | `therapist_profiles.storage_used_bytes` |
| Admin-adjustable range | 1024 MB (1 GB) to 102 400 MB (100 GB) |

### Live counter

`storage_used_bytes` is incremented on every non-duplicate upload and decremented when an R2 object is actually deleted (single delete or case cascade). Operations use atomic `increment()` / `decrement()` on the `therapist_profiles` table.

### Redis cache

| Key | TTL | Contents |
|-----|-----|----------|
| `therapist:{id}:storage_used_bytes` | 60 seconds | Cached value of `storage_used_bytes` for stats display |
| `admin:storage:stats` | 60 seconds | System-wide aggregate stats |

### Cache invalidation locations

Both `therapist:{id}:storage_used_bytes` and `admin:storage:stats` are cleared in these six places:

1. `UploadPatientDocumentFileAction` — after non-duplicate upload
2. `UploadInjuryDocumentFileAction` — after non-duplicate upload
3. `DeletePatientDocumentAction` — after R2 object deleted
4. `DeleteInjuryDocumentAction` — after R2 object deleted
5. `DeleteCaseAction` — after case document R2 cleanup
6. `StorageService::updateQuota()` — after admin adjusts quota

The nightly `theralink:reconcile-storage` command also clears `therapist:{id}:storage_used_bytes` when it corrects drift, but does not clear `admin:storage:stats`.

### Enforcement

`UploadGuard::check()` runs before every upload:

- **Rate limit:** 20 upload attempts per minute per therapist (Laravel `RateLimiter`, key `upload:therapist:{id}`). Exceeding throws `UploadRateLimitException`.
- **Quota:** rejects when `currentUsedBytes + incomingFileBytes > quotaBytes`. Exceeding throws `StorageQuotaExceededException`.

There is no separate code path that bypasses these checks.

---

## Deduplication

TheraLink deduplicates file storage using SHA-256 content hashing.

### How it works

1. At upload time, the action reads raw file bytes and computes `hash('sha256', $contents)`.
2. The 64-character hex string is stored in `file_hash`.
3. Before writing to R2, the action queries the relevant document table for an existing row with the same `file_hash`, scoped to the uploading therapist (via join through `patients.therapist_id`).
4. **If duplicate found:**
   - A new DB row is still created (the therapist sees the file in their list).
   - The existing R2 `file_path` is reused — no second upload occurs.
   - `storage_used_bytes` is **not** incremented.
5. **If no duplicate:** normal R2 write and quota increment.

### Scope

- Deduplication is **per therapist**, not system-wide.
- Patient uploads deduplicate against `patient_document` only.
- Case uploads deduplicate against `injury_documents` only.
- The same bytes uploaded once as a patient document and once as a case document would create two R2 objects (separate dedup pools).

### Delete interaction

When deleting a document, the system counts how many DB rows share the same `file_path` (within the therapist's scope for single deletes). The R2 object is deleted only when the last referencing row is removed.

---

## Storage Stats & Caching

### Per-therapist stats — `StorageService::getStats()`

Returns:

| Field | Description |
|-------|-------------|
| `used_bytes` | Current `storage_used_bytes` (cached 60s) |
| `quota_mb` | Assigned quota in MB |
| `quota_bytes` | Quota converted to bytes |
| `file_count` | Total rows in `patient_document` + `injury_documents` for this therapist |
| `used_percent` | Rounded percentage (capped at 100) |
| `used_label` | e.g. `1.2 GB / 5.0 GB` |
| `status` | `normal`, `warning`, or `full` |
| `remaining_label` | Human-readable bytes remaining |

### System-wide stats — `StorageService::getSystemStats()`

Returns (cached under `admin:storage:stats`, 60s TTL):

| Field | Description |
|-------|-------------|
| `total_used_bytes` | Sum of `storage_used_bytes` across all therapists |
| `near_limit_count` | Therapists at 80–94% usage |
| `at_limit_count` | Therapists at ≥ 95% usage |
| `total_therapists` | Total therapist profile count |

### Where stats are displayed

| Location | URL / page | What is shown |
|----------|------------|---------------|
| Admin storage page | `/admin-dashboard/storage` | System-wide totals, therapist list with usage bars, quota adjust modal |
| Admin therapist detail | Therapist detail page in admin panel | Per-therapist storage section with quota adjust |
| Therapist settings | `/physio-dashboard/settings` | Read-only storage overview for the logged-in therapist |

---

## Status Thresholds

| Status | Condition | Color | Where shown |
|--------|-----------|-------|-------------|
| NORMAL | < 80% used | Blue / Green | Progress bar + badge |
| WARNING | 80–94% used | Amber | Progress bar + badge + alert |
| FULL | ≥ 95% used | Red | Progress bar + badge + alert |

When status is FULL, the therapist settings page displays a message that new uploads are blocked. Actual upload blocking is enforced by `UploadGuard` when the incoming file would push `storage_used_bytes` past the quota limit (100% of allocated bytes). A therapist at 95% can still upload small files that fit within the remaining 5%.

---

## Scheduled Tasks

Defined in `routes/console.php`:

### `theralink:reconcile-storage`

- **Schedule:** nightly at 02:00
- **Purpose:** Recalculates `storage_used_bytes` for every therapist by summing `file_size` from all `patient_document` and `injury_documents` rows linked to that therapist.
- **When it fixes drift:** Direct R2 deletions outside the app, failed decrement edge cases, or any other counter mismatch.
- **Cache:** Clears `therapist:{id}:storage_used_bytes` for each corrected therapist.

### `clean-livewire-tmp`

- **Schedule:** nightly at 03:00
- **Purpose:** Deletes Livewire temporary upload files older than 24 hours from the configured Livewire upload disk (under the `livewire-tmp` directory).
- **Why:** Livewire stages uploads locally before actions push them to R2; stale temp files are housekeeping waste.

---

## Security Model

- The R2 bucket is **private** — no public access, ever.
- Files are never served via a direct permanent R2 URL in the UI.
- All access flows through Laravel with ownership verification (patient → therapist, or case → patient → therapist).
- File paths use UUIDs — unguessable even if the bucket prefix structure is known.
- Quota is enforced before every upload via `UploadGuard` — no bypass path exists in the action layer.
- Rate limiting prevents upload abuse (20 attempts per minute per therapist).
- MIME type and file size are validated in both the Livewire layer (UX, immediate feedback) and the Action layer via `DocumentUploadValidator` (security, cannot be skipped by API manipulation).
- Signed download URLs expire after 5 minutes and force `Content-Disposition: attachment`.
- Legacy full HTTP URLs in `file_path` are normalized at read time; migrations and `theralink:normalize-injury-document-paths` clean persisted data.

---

## Known Artisan Commands

### `theralink:reconcile-storage`

| | |
|---|---|
| **Signature** | `theralink:reconcile-storage` |
| **Class** | `App\Console\Commands\ReconcileStorageUsage` |
| **What it does** | Loops all therapist profiles, sums actual document `file_size` totals, updates `storage_used_bytes` where it differs from the recorded counter |
| **When to run** | Runs automatically nightly; run manually after bulk data fixes, direct R2 maintenance, or suspected quota drift |

### `theralink:normalize-injury-document-paths`

| | |
|---|---|
| **Signature** | `theralink:normalize-injury-document-paths` |
| **Class** | `App\Console\Commands\NormalizeInjuryDocumentPaths` |
| **What it does** | Finds `injury_documents.file_path` values that still start with `http://` or `https://`, strips the URL down to the storage key only |
| **When to run** | One-time or occasional cleanup after migrating from public URL storage; not needed for new uploads |

---

## Environment Variables Reference

| Variable | Purpose | Example |
|----------|---------|---------|
| `CLOUDFLARE_R2_ACCESS_KEY_ID` | R2 API key | `...` |
| `CLOUDFLARE_R2_SECRET_ACCESS_KEY` | R2 API secret | `...` |
| `CLOUDFLARE_R2_DEFAULT_REGION` | Always `auto` for R2 | `auto` |
| `CLOUDFLARE_R2_BUCKET` | Bucket name | `theralink-documents` |
| `CLOUDFLARE_R2_ENDPOINT` | Account endpoint URL | `https://{account_id}.r2.cloudflarestorage.com` |

> Never commit real credentials. Never run `php artisan key:generate` on production — `APP_KEY` encrypts patient data.
