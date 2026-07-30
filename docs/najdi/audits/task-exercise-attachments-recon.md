# Exercise Attachments (Video URL / Image / PDF / Document) — Phase 1 Recon

Date: 2026-07-21  
Mode: Phase 1 read-only — this report is the only file created/edited. No application code changes.  
Scope: Exercise domain, Storage/upload pipeline, patient portal CaseDetail, test baseline.

---

## 0. Executive summary

| Area | Current state | Gap vs product goal |
|------|---------------|---------------------|
| **Exercise schema** | `exercise` table has text/metadata fields only; no `video_url` | Need nullable `video_url` column |
| **`ExerciseImage` / `exercises_image`** | **Live, R2-backed** gallery on Physio **Exercise Details** only (not create/edit modals) | Parallel image concept; no PDF/doc support; no 5-file cap; no admin-library uploads; no patient portal display |
| **Create/Edit modals** | Admin + Physio list pages capture name/desc/instructions/taxonomy/status only | Need video URL + file uploads in both create/edit modals |
| **Storage pipeline** | Patient/case docs use `DocumentUploadValidator` + `UploadGuard` + `R2PathBuilder` + `file_usage` | Exercise images use a **partial** parallel path (`UploadExerciseImageFileAction`) — quota yes, **`file_usage` no**, SHA dedup no, delete action no |
| **Admin library quota** | No precedent for quota-exempt or owner-less uploads | Open gate question (proposed default: exempt) |
| **Patient portal** | `CaseDetail` lists session exercise **names only** (comma-separated) | Need attachment rendering with ownership checks; no PDF export changes |

**Important correction vs older docs:** `ExerciseImage` is **not** dead scaffolding and **`image_url` is an R2 object key**, not an external URL string. Docs under `docs/[04] Main/` and `docs/[05] Najdi/audits/batch2-validation-findings.md` are stale on this point.

---

## 1. Current exercise data model

### 1.1 `exercise` table

Migration: `database/migrations/2026_04_29_000022_create_exercise_table.php`

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint PK | |
| `user_id` | FK → `users`, **nullable** | `null` = admin/platform library exercise; non-null = therapist-owned custom exercise |
| `name` | string | required |
| `desc` | text, nullable | |
| `instructions` | text, nullable | |
| `target_munscle` | string, nullable | typo preserved |
| `body_area` | string, nullable | |
| `difficulety_klevel` | string, nullable | typo preserved |
| `equipment_needed` | string, nullable | |
| `is_active` | boolean, default `true` | |
| `is_default` | boolean, default `true` | `true` = default library entry visible to all physios |
| timestamps | | |

**No `video_url` column today.**

Model: `app/Domains/Exercises/Models/Exercise.php` — fillable matches above; relationships: `createrUser`, `images`, `sessionExercises`, `sessions`.

### 1.2 `exercises_image` table

Migration: `database/migrations/2026_04_29_000023_create_exercises_image_table.php`

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint PK | |
| `exercise_id` | FK → `exercise`, cascade delete | |
| `image_url` | string | **Stores R2 object key** (e.g. `exercises/{therapistUserId}/{exerciseId}/{uuid}.png`) |
| `order_idx` | unsigned int, default 0 | gallery ordering |
| timestamps | | |

Model: `app/Domains/Exercises/Models/ExerciseImage.php` — minimal fillable; belongs to `Exercise`.

**Missing vs `injury_documents` shape:** no `file_name`, `file_type`, `file_size`, `formatted_file_size`, `file_hash`, `category`, `uploaded_by`.

### 1.3 Domain actions (CRUD)

| Action | Path | Attachment handling |
|--------|------|---------------------|
| `CreateExerciseAction` | `app/Domains/Exercises/Actions/CreateExerciseAction.php` | Text fields only; fires `ExerciseCreated`; audits `exercise.created` |
| `UpdateExerciseAction` | `app/Domains/Exercises/Actions/UpdateExerciseAction.php` | Text fields only; audits `exercise.updated` |
| `DeleteExerciseAction` | `app/Domains/Exercises/Actions/DeleteExerciseAction.php` | Blocks delete if referenced by `session_exercise`; audits `exercise.deleted`; **does not clean up R2 objects** (images cascade-delete at DB level only) |
| `UploadExerciseImageFileAction` | `app/Domains/Exercises/Actions/UploadExerciseImageFileAction.php` | Physio-owned exercises only; see §2 |

DTOs: `CreateExerciseData`, `UpdateExerciseData`, `DeleteExerciseData` — no attachment fields.

### 1.4 Repository & policy

**Repository:** `app/Domains/Exercises/Repositories/ExerciseRepository.php`  
- Admin stats include `with_images` count via `has('images')`.  
- Admin card list uses `withCount('images')`.  
- No attachment/document queries.

**Policy:** `app/Domains/Exercises/Policies/ExercisePolicy.php`

| Ability | Admin | Physio therapist |
|---------|-------|------------------|
| `viewAny` / `create` | ✓ | ✓ |
| `view` | ✓ all | Default library (active) OR own custom |
| `update` / `delete` | ✓ all | **Own custom only** (`is_default === false` AND `user_id === auth id`) |

**Attachment edit implication:** Physios cannot manage attachments on default library exercises (policy blocks `update`). Admins can manage any exercise. This aligns with the product note that admin-library attachments should stay admin-only for therapists.

Binding: `AppServiceProvider` registers `IExerciseRepository` + `ExercisePolicy`.

---

## 2. `ExerciseImage` — actual usage (not dead scaffolding)

### 2.1 Where it is used

| Surface | Attachment UI? | Notes |
|---------|----------------|-------|
| Physio **Exercise Details** (`ExerciseDetails.php` + `exercise-details.blade.php`) | **Yes** — image upload modal + gallery | Only live UI consumer |
| Physio **Exercises list** create/edit modals | No | |
| Admin **Exercises** list create/edit modals | No | |
| Admin **Exercise Details** | No upload UI | Shows `images_count` in presenter data only |
| Patient portal | No | |
| Session/case PDF exports | No | Names only |

**Tests covering live path:**
- `tests/Unit/Domains/Exercises/Actions/UploadExerciseImageFileActionTest.php`
- `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php`

### 2.2 Upload behavior today (`UploadExerciseImageFileAction`)

1. Validates via `ExerciseImageUploadValidator` (JPEG/PNG/WebP, 25 MB max — delegates max size to `DocumentUploadValidator::maxFileSize()`).
2. **Rejects** `is_default === true` library exercises.
3. **Rejects** if `exercise.user_id !== therapistUserId`.
4. Reserves quota via `UploadGuard::guard($therapistProfileId, $fileSize)`.
5. Stores to R2 at `R2PathBuilder::exerciseImagePath($therapistUserId, $exerciseId, $ext)`.
6. Inserts `exercises_image` row with R2 key in `image_url`.
7. Audits `exercise.image_uploaded`.

**Gaps vs patient/injury document pipeline:**

| Feature | Patient/case docs | Exercise images |
|---------|-------------------|-----------------|
| `DocumentUploadValidator` (PDF allowed) | ✓ | Images only (separate validator) |
| SHA-256 dedup | ✓ | ✗ |
| `file_usage` recording | ✓ | ✗ |
| Delete action + R2 cleanup | ✓ | ✗ (no delete UI/action) |
| Per-exercise count cap | ✗ | ✗ |
| Admin library uploads | N/A (always therapist-scoped) | ✗ blocked |

Signed preview: `ExerciseImageStorage::temporaryUrl()` — 5-minute R2 temporary URL (same disk as patient docs).

### 2.3 R2 path pattern (existing)

`app/Domains/Storage/Support/R2PathBuilder.php`:

```
exercises/{therapistUserId}/{exerciseId}/{uuid}.{ext}
```

**No admin/library path exists today.** Admin library exercises have `user_id = null`, so the existing path shape cannot represent them without a sentinel or separate prefix.

**Proposed extension (Phase 2A suggestion):**

```
exercises/library/{exerciseId}/{uuid}.{ext}     # admin-owned (user_id null / is_default)
exercises/{therapistUserId}/{exerciseId}/{uuid}.{ext}   # existing — therapist-owned
```

---

## 3. Document-upload pattern to mirror

### 3.1 Storage domain building blocks

| Component | Path | Role |
|-----------|------|------|
| `DocumentUploadValidator` | `app/Domains/Storage/Support/DocumentUploadValidator.php` | 25 MB max; MIME allow-list: PDF, JPEG, PNG, WebP |
| `UploadGuard` | `app/Domains/Storage/Support/UploadGuard.php` | 20 uploads/min/therapist profile; atomic quota reservation on `therapist_profiles.storage_used_bytes` |
| `R2PathBuilder` | `app/Domains/Storage/Support/R2PathBuilder.php` | Path generation |
| `IStorageService` / `StorageService` | `app/Domains/Storage/` | Stats, post-upload notifications |
| `IFileUsageRepository` | `app/Domains/Storage/Repositories/FileUsageRepository.php` | Records bytes in `file_usage` |
| `PatientDocumentStorage` | `app/Domains/Patients/Support/PatientDocumentStorage.php` | R2 disk wrapper + `normalizePath()` |

### 3.2 Parallel upload actions (reference implementations)

**Patient documents** — `UploadPatientDocumentFileAction`  
- Table: `patient_document` (`user_id` = patient user, not therapist)  
- Path: `patients/{therapistProfileId}/{patientId}/{uuid}.ext`  
- Quota owner: therapist profile  
- Audit: `patient.document_uploaded`

**Case documents** — `UploadInjuryDocumentFileAction`  
- Table: `injury_documents`  
- Path: `cases/{therapistProfileId}/{patientId}/{caseId}/{uuid}.ext`  
- Quota owner: case patient's therapist profile  
- Audit: `injury.document_uploaded`

**Delete reference** — `DeleteInjuryDocumentAction`  
- Deletes R2 object when last path reference gone  
- Decrements `therapist_profiles.storage_used_bytes`

### 3.3 Table shapes (target mirror)

`injury_documents` (`database/migrations/2026_04_29_000018_create_injury_documents_table.php`):

```
id, injury_id, file_path, file_name, file_type, file_size, formatted_file_size,
file_hash, category, uploaded_by, timestamps
```

`patient_document` is identical except FK is `user_id` (patient user) instead of `injury_id`.

### 3.4 UI upload UX to mirror

Case document upload on Physio **Patient Case Detail**:

- Livewire: `PatientCaseDetail.php` → `uploadCaseDocument()` delegates to `UploadInjuryDocumentFileAction`
- Blade: `resources/views/filament/physio/patients/cases/detail.blade.php` (~L395–446)
- Uses `<x-loading.upload-progress>` + `wire:model` file input + busy button pattern
- Accept: `.pdf,.jpg,.jpeg,.png` (note: **WebP accepted by validator but omitted from HTML accept list** on case upload)

Exercise image upload on Physio **Exercise Details** uses a separate modal partial (`exercise-upload-image-modal.blade.php`) with similar busy-state Alpine pattern but image-only accept.

---

## 4. Quota semantics — admin library uploads

### 4.1 Current enforcement

`UploadGuard` **always** requires a `therapistProfileId`. Every upload path found in `app/` uses a therapist profile as quota owner:

- Patient docs → patient's `therapist_id` → profile id
- Case docs → same
- Exercise images → uploading therapist's profile id

### 4.2 Precedent for quota-exempt / owner-less uploads

**None found.** Grep for `reserveQuota: false` shows only the rate-limit-only code path in tests (`UploadGuardTest`). No production upload bypasses quota except duplicate-file dedup (reservation skipped when hash matches existing path).

Admin users are not linked to `therapist_profiles` in the upload flow. Admin Exercise Library entries typically have `user_id = null`.

### 4.3 Gate question — proposed default

**Admin-uploaded attachments on library exercises are exempt from any therapist's storage quota** (upload action skips `UploadGuard::reserve()` but may still call `assertWithinRateLimit()` — decide at gate whether admin uploads share therapist rate limits or need an admin-specific key).

Alternative (not recommended without product input): charge uploads against a designated "platform" therapist profile — no such profile exists today.

---

## 5. Patient portal — assigned exercise data path

### 5.1 Data chain

```
session_exercise (exercise_id, session_id, reps, sets, …)
    → WorkoutSession (injury_id, session_date, …)
        → Injury (user_id, therapist_id, status, …)
            → Patient (user_id, therapist_id, reports_access_status)
```

Models: `SessionExercise`, `WorkoutSession`, `Injury`, `Patient`, `Exercise`.

### 5.2 CaseDetail page (render point)

**Page:** `app/Filament/Patient/Pages/CaseDetail.php`

Mount guards (all must pass):
1. Authenticated user is patient (`isPatient()`)
2. Encrypted injury id decodes to real injury
3. Patient row exists matching injury's `user_id` + `therapist_id`
4. `IPatientPortalRepository::userOwnsPatient(auth id, patient id)` — same pattern as reports/exports
5. `reports_access_status === Approved`

Eager load (`injury()` computed property):

```php
'workoutSessions' => fn ($q) => $q->orderBy('session_date')->orderBy('id'),
'workoutSessions.sessionExercises.exercise',
```

**View:** `resources/views/filament/patient/pages/case-detail.blade.php`

- Session table column "Exercises" renders **comma-separated exercise names only** (L108–118).
- No per-exercise detail, no attachments, no expand/collapse.
- PDF view/download links point to session/case **reports** (names only in PDF templates — out of scope per product decision).

### 5.3 Ownership pattern for attachment downloads

Mirror existing document access:

- `PatientDocumentService::temporaryDownloadUrl()` — 5-minute signed URL, attachment disposition
- `ExerciseImageStorage::temporaryUrl()` — same expiry, no disposition override

**Recommended Phase 2C approach:** New `ExerciseDocumentService` (or extend patient-portal service) that:
1. Resolves exercise only through an owned session chain (injury → patient ownership check).
2. Never exposes exercise-library browse routes.
3. Returns signed URLs for file attachments; external link for `video_url`.

`PatientReportViewService` handles PDF report viewing with the same `userOwnsPatient()` guard — useful precedent but PDF exports stay unchanged.

### 5.4 CSS

Patient case detail styles: `public/css/filament/Patient/Pages/case-detail.css` — will need attachment UI tokens if inline expansion is added to session rows.

---

## 6. Signed URL pattern

`PatientDocumentService::temporaryDownloadUrl()` (`app/Domains/Patients/Services/PatientDocumentService.php`):

- Normalizes path via `PatientDocumentStorage::normalizePath()`
- Verifies object exists on R2 disk
- Default expiry: `now()->addMinutes(5)`
- Sets `ResponseContentDisposition` attachment header with original filename

`ExerciseImageStorage::temporaryUrl()` already mirrors expiry (5 min) without disposition header (inline display for gallery).

**Reusable for exercise documents:** same disk, same `temporaryUrl()` API; add disposition for PDF/downloadables.

---

## 7. Proposed schema (Phase 2A draft)

### 7.1 Alter `exercise`

```sql
ALTER TABLE exercise ADD COLUMN video_url VARCHAR(2048) NULL;
```

Validate as URL at action/form layer (`nullable|url|max:2048` or similar).

### 7.2 New table `exercise_documents`

Mirror `injury_documents`:

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint PK | |
| `exercise_id` | FK → `exercise`, cascade delete | |
| `file_path` | string | R2 key |
| `file_name` | string, nullable | original filename |
| `file_type` | string | extension |
| `file_size` | unsigned bigint, nullable | |
| `formatted_file_size` | string(32), nullable | |
| `file_hash` | string(64), nullable | SHA-256 |
| `category` | string, nullable | e.g. `image`, `pdf`, `document` — confirm enum at gate |
| `uploaded_by` | FK → `users` | |
| timestamps | | index on `(exercise_id, category)` |

Model: `ExerciseDocument` with `belongsTo(Exercise)`.

`file_usage.source_type`: add value `exercise_document` (parallel to `patient_document`, `injury_document`).

### 7.3 `ExerciseImage` / `exercises_image` fate (gate decision)

**Finding:** Table is **actively used** with production UI + tests. Cannot silently drop.

**Proposed default (pending gate approval):** Deprecate in favor of unified `exercise_documents`, with a **one-time data migration** copying `exercises_image` rows:

| Old (`exercises_image`) | New (`exercise_documents`) |
|---------------------------|----------------------------|
| `image_url` | `file_path` |
| — | `file_name` derived from path or `'image-{order_idx}'` |
| — | `file_type` from extension |
| — | `category` = `'image'` |
| — | `uploaded_by` = exercise `user_id` or admin uploader if unknown (needs gate rule) |

Then remove Physio Exercise Details gallery UI in favor of unified attachment list, or keep gallery as read-only shim during transition.

**Alternative:** Keep both tables — increases complexity; not recommended unless migration risk is unacceptable.

---

## 8. Files to touch (Phase 2 checklist)

### 8.1 Database / domain (new or modified)

| File | Change |
|------|--------|
| `database/migrations/*_add_video_url_to_exercise_table.php` | New |
| `database/migrations/*_create_exercise_documents_table.php` | New |
| `database/migrations/*_migrate_exercises_image_to_exercise_documents.php` | Optional data migration |
| `app/Domains/Exercises/Models/Exercise.php` | `video_url` fillable; `documents()` relation |
| `app/Domains/Exercises/Models/ExerciseDocument.php` | New |
| `app/Domains/Exercises/DTO/UploadExerciseDocumentFileData.php` | New |
| `app/Domains/Exercises/DTO/DeleteExerciseDocumentData.php` | New |
| `app/Domains/Exercises/Actions/UploadExerciseDocumentFileAction.php` | New |
| `app/Domains/Exercises/Actions/DeleteExerciseDocumentFileAction.php` | New |
| `app/Domains/Exercises/Actions/CreateExerciseAction.php` | Accept/persist `video_url` |
| `app/Domains/Exercises/Actions/UpdateExerciseAction.php` | Accept/persist `video_url` |
| `app/Domains/Exercises/DTO/CreateExerciseData.php` | Add `?string $videoUrl` |
| `app/Domains/Exercises/DTO/UpdateExerciseData.php` | Add `?string $videoUrl` |
| `app/Domains/Exercises/Interface/Repositories/IExerciseDocumentRepository.php` | New |
| `app/Domains/Exercises/Repositories/ExerciseDocumentRepository.php` | New |
| `app/Domains/Exercises/Services/ExerciseDocumentService.php` | Signed URLs |
| `app/Domains/Exercises/Interface/Services/IExerciseDocumentService.php` | New |
| `app/Domains/Storage/Support/R2PathBuilder.php` | Add `exerciseDocumentPath()` (+ library variant) |
| `app/Providers/AppServiceProvider.php` (or new provider) | Bind new interfaces |
| `app/Domains/Exercises/Policies/ExercisePolicy.php` | Possibly add `uploadDocument`/`deleteDocument` abilities |
| Deprecate/remove (post-migration): `UploadExerciseImageFileAction`, `ExerciseImageUploadValidator`, `ExerciseImageStorage`, `ExerciseImage` model | After gate |

### 8.2 Admin UI

| File | Change |
|------|--------|
| `app/Filament/Admin/Pages/Exercises.php` | Create/edit: video URL + file uploads |
| `app/Filament/Admin/Pages/ExerciseDetails.php` | Edit/details: attachments section |
| `app/Filament/Admin/Concerns/HandlesAdminExercisePayload.php` | Validation rules for `video_url` |
| `resources/views/filament/admin/pages/partials/add-admin-exercise-modal.blade.php` | Attachment fields |
| `resources/views/filament/admin/pages/partials/edit-admin-exercise-modal.blade.php` | Attachment fields |
| `resources/views/filament/admin/pages/partials/admin-exercise-form-fields.blade.php` | Shared fields |
| `resources/views/filament/admin/pages/exercise-details.blade.php` | Attachment list/upload/remove |
| `resources/views/filament/admin/pages/partials/edit-exercise-details-modal.blade.php` | If attachments editable inline |
| `public/css/filament/Admin/Pages/exercises.css` (if exists) | Attachment UI |

### 8.3 Physio UI

| File | Change |
|------|--------|
| `app/Filament/Physio/Pages/Exercises.php` | Create modal attachments |
| `app/Filament/Physio/Pages/ExerciseDetails.php` | Replace/extend image gallery with unified attachments + video URL |
| `app/Filament/Physio/Concerns/HandlesPhysioExerciseWrite.php` | Payload rules for `video_url` |
| `resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php` | Attachment fields |
| `resources/views/filament/physio/pages/partials/exercise-form-modal.blade.php` | Edit-from-library modal |
| `resources/views/filament/physio/pages/partials/exercise-details-edit-modal.blade.php` | Video URL field |
| `resources/views/filament/physio/pages/partials/exercise-upload-image-modal.blade.php` | Replace with unified upload or remove |
| `resources/views/filament/physio/pages/exercise-details.blade.php` | Attachment list UI |
| `public/css/filament/Physio/Pages/exercises.css` | Attachment UI |

### 8.4 Patient portal

| File | Change |
|------|--------|
| `app/Filament/Patient/Pages/CaseDetail.php` | Eager-load `exercise.documents` (+ `video_url` on exercise) |
| `resources/views/filament/patient/pages/case-detail.blade.php` | Render attachments per session exercise |
| `public/css/filament/Patient/Pages/case-detail.css` | Attachment display styles |
| New patient-portal action/service method for authorized signed download | Ownership via session chain |

**Explicitly out of scope (per product):**
- `resources/views/exports/patient-session-report.blade.php`
- `resources/views/exports/patient-case-report.blade.php`

### 8.5 Tests (new/updated)

| File | Change |
|------|--------|
| `tests/Unit/Domains/Exercises/Actions/UploadExerciseDocumentFileActionTest.php` | New |
| `tests/Unit/Domains/Exercises/Actions/DeleteExerciseDocumentFileActionTest.php` | New |
| `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php` | Rewrite for unified attachments |
| `tests/Unit/Domains/Exercises/Actions/UploadExerciseImageFileActionTest.php` | Deprecate or migrate |
| `tests/Feature/Filament/Patient/CaseDetailExerciseAttachmentsTest.php` | New feature test |
| Admin exercise attachment feature tests | New |

---

## 9. Cap enforcement (gate confirmation)

**Proposed default:** Count rows in `exercise_documents` for the exercise; reject upload when count ≥ 5 with validation message. **`video_url` is a column on `exercise`, not counted toward 5.**

If legacy `exercises_image` rows remain during transition, include them in the cap count or migrate first — recommend migration so cap applies to `exercise_documents` only.

---

## 10. Audit events (naming convention)

Existing exercise audits: `exercise.created`, `exercise.updated`, `exercise.deleted`, `exercise.image_uploaded`.

**Proposed (parallel to injury/patient):**
- `exercise.document_uploaded`
- `exercise.document_deleted`

Deprecate `exercise.image_uploaded` after migration.

---

## 11. Test baseline (Docker PHP 8.4)

Environment: `docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test`  
PHP: **8.4.22**

Two consecutive runs (2026-07-21):

| Run | Passed | Skipped | Failed | Assertions | Duration |
|-----|--------|---------|--------|------------|----------|
| 1 | **2110** | **3** | **59** | 12348 | 283.46s |
| 2 | **2111** | **3** | **58** | 12431 | 291.87s |

**Not a clean baseline.** Failures are pre-existing environment drift (not caused by this recon). Dominant failure signature:

```
SQLSTATE[42703]: Undefined column: "name_metaphone" of relation "users" does not exist
```

Migration exists (`database/migrations/2026_07_15_000001_add_name_search_trigram_and_metaphone_to_users.php`) but appears not applied to the `therapist_testing` database used by Docker tests. ~57 failures share this root cause.

Other failure clusters (non-exhaustive):
- `Tests\Feature\Public\HomepageTest` — homepage/plan rendering assertions
- `Tests\Feature\Public\PoliciesPageTest` — legal page content structure
- `Tests\Feature\Security\CspAndAssetUrlFixesTest` — Filament SPA inline script markers
- `Tests\Unit\Core\Filament\PanelNavigationSearchIndexBuilderTest` — physio nav index
- `Tests\Feature\Filament\Shared\PanelPageSearchTest` — brand logo assertion

**Exercise-specific tests passing in suite:** `UploadExerciseImageFileActionTest`, `ExerciseDetailsImageUploadTest` (when not blocked by `name_metaphone` factory failures in same run).

Phase 2 should run `php artisan migrate` on test DB before claiming baseline, then require two consecutive clean runs per project rules.

---

## 12. Gate questions — confirm or override

| # | Question | Proposed default | Recon note |
|---|----------|------------------|------------|
| 1 | **Admin-upload quota owner** | Exempt from therapist quota | No precedent; implement `UploadGuard::assertWithinRateLimit()` only OR skip guard entirely for admin |
| 2 | **Cap enforcement** | Max **5 uploaded files** (image+PDF+doc combined) per exercise; `video_url` separate | No cap exists today on `exercises_image` |
| 3 | **`ExerciseImage` fate** | Deprecate → migrate rows to `exercise_documents` | **Actively used** on Physio Exercise Details; do not drop without migration |
| 4 | **Therapist edit on default library attachments** | View-only for physios (policy already blocks `update`) | Patients still see attachments when exercise assigned in session |
| 5 | **Admin rate limit** | Apply global admin rate limit key? | No existing admin upload rate limit |
| 6 | **`category` values** | `image`, `pdf`, `document` | Maps to product's three upload types |
| 7 | **Create-modal uploads before exercise exists** | Two-step: create exercise first, then upload in same modal session after ID returned OR defer uploads to edit/details | Create modal currently atomic text-only save |

---

## 13. Additional risks flagged for Phase 2

1. **`DeleteExerciseAction` / exercise delete** — no R2 cleanup for images or future documents; cascade DB delete leaves orphaned objects. Delete action should mirror `DeleteInjuryDocumentAction` reference counting or add exercise-delete listener.
2. **`file_usage` gap** — current exercise images charge quota via reservation but are invisible to `file_usage` / admin storage stats reconciliation. New actions should record `file_usage` like injury docs.
3. **WebP in HTML accept lists** — `DocumentUploadValidator` allows WebP; case upload HTML does not. Exercise attachment UI should accept `.webp` consistently if validator allows it.
4. **Duplicate document pipeline** — keeping both `ExerciseImage` and `exercise_documents` long-term doubles maintenance; migration preferred.

---

## STOP — awaiting explicit go-ahead before Phase 2

No application files were modified except this recon document.
