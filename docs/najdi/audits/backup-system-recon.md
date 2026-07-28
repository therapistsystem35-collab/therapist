# Database Backup System — Phase 1 Recon

**Date:** 2026-07-28  
**Scope:** Read-only recon only. No migrations, no new application files, no edits to existing code. This document is the only file written during this pass.  
**STOP:** Awaiting explicit approval before Phase 2.

---

## Executive summary — findings that need a decision before Phase 2

| # | Finding | Why it matters |
|---|---------|----------------|
| 1 | **`pg_dump` and `gpg` are present in the currently running local `app` container, but are not declared in `Dockerfile` or `dev-testing/Dockerfile.fly`.** | A fresh image rebuild (or Fly deploy from Dockerfile) will not include them. Local presence is image drift / manual install, not a reproducible build guarantee. |
| 2 | **No existing scheduled-command failure-alerting pattern.** `ReconcileStorageUsage` and `theralink:check-subscription-expiry` do not call `INotificationService` on failure; they log/print and return `SUCCESS`. Closest reusable failure-alert pattern is the **queued** therapist-export job (`ExportFailed` → `INotificationService::notify`). | Backup failure alerting needs an explicit choice: reuse export-style in-app notifications, LogBull only, or introduce a new scheduler `onFailure` path (none exists today). |
| 3 | **Single R2 disk (`r2`) → bucket `theralink-documents` (default / `.env`).** Document storage, therapist exports (`therapist-exports/…`), and any future `backup/` objects would share the same bucket unless a second disk/bucket is introduced. Path-prefix isolation is already the house style (`patients/`, `cases/`, `exercises/`, `therapist-exports/`). | Decide: same bucket + `backup/` prefix (matches current pattern) vs dedicated backup bucket/disk. |
| 4 | **Admin Settings (`SystemSettings`) has no export/download actions today** — only General / Password / Notifications cards with confirm-modal Save flows. Therapist “Export data” lives on `TherapistDetails`, not Settings. | “Export Data” on Settings is a new card + Action, not an extension of an existing Settings button. |
| 5 | **Test baseline reconfirmed: exactly 36 failed / 3 skipped / 2482 passed on two consecutive Docker PHP 8.4 full-suite runs.** Matches the stable core in `known-issue-pre-existing-full-suite-failures-2026-07-26.md` (which supersedes the stale 2026-07-22 ~27/36 note). | Safe numeric baseline for later phases; do not treat the 2026-07-22 doc as current. |

---

## 1. Scheduler — `routes/console.php`

**App timezone:** `Asia/Beirut` (`config/app.php`). No per-schedule `->timezone(...)` overrides appear in `routes/console.php`; all `dailyAt` / `hourly` / `monthlyOn` times are interpreted in the app timezone.

### Current schedule entries

| Registration | Schedule | Overlap / server guards | Notes |
|---|---|---|---|
| `theralink:clear-stale-device-sessions` | every 15 minutes | `->name('clear-stale-device-sessions')->withoutOverlapping()` | |
| `theralink:reconcile-storage` | `dailyAt('02:00')` | none | |
| Inline `Storage::` livewire-tmp cleanup | `dailyAt('03:00')` | `->name('clean-livewire-tmp')->withoutOverlapping()` | Not a `theralink:*` command |
| `theralink:clean-therapist-exports` | `dailyAt('04:00')` | `withoutOverlapping()` + `onOneServer()` | Comment documents ordering after reconcile + livewire-tmp |
| `theralink:process-addon-expiry` | `dailyAt('07:00')` | none | |
| `theralink:grant-subscription-expiry-grace` | `dailyAt('06:00')` | none | |
| `theralink:check-subscription-expiry` | `dailyAt('08:00')` | none | |
| `theralink:send-subscription-expiry-whatsapp` | hourly | `name` + `withoutOverlapping` + `onOneServer` | |
| `theralink:send-monthly-neglected-cases-report` | `monthlyOn(1, '09:00')` | `name` + `withoutOverlapping` + `onOneServer` | |
| `AutoDeclineStalePendingReportsAccessJob` | every 30 minutes | `name` + `withoutOverlapping` | `Schedule::job`, not Artisan |
| `ResendDuePatientActivationLinksJob` | hourly | `name` + `withoutOverlapping` | `Schedule::job` |

Also present: one-off `Artisan::command('inspire', …)` (not scheduled).

**No backup-related schedule exists today.**

### `theralink:*` naming conventions

- Signature form: `theralink:<kebab-case-verb-noun>` (e.g. `theralink:reconcile-storage`, `theralink:check-subscription-expiry`, `theralink:clean-therapist-exports`).
- Command classes live under `app/Console/Commands/`; class names are PascalCase without a `Theralink` prefix (e.g. `ReconcileStorageUsage`, `CleanTherapistExports`).
- Scheduler `->name(...)` is used when overlap protection / multi-server identity is needed; kebab-case matching the command purpose (sometimes omitting the `theralink:` prefix).
- Longer / multi-server sensitive jobs tend to chain `withoutOverlapping()` and sometimes `onOneServer()`.

**Open question:** preferred daily backup window relative to existing 02:00–08:00 cluster (e.g. before reconcile at 01:00, or after clean-exports at 05:00).

---

## 2. R2 / filesystem config — `config/filesystems.php`

### Default disk

```php
'default' => env('FILESYSTEM_DISK', 'local'),
```

Local `.env`: `FILESYSTEM_DISK` is **unset** → default `local`. Document/clinical object I/O does **not** rely on the default disk; it hardcodes the named `r2` disk (see `PatientDocumentStorage::DISK = 'r2'`).

### `r2` disk definition (current)

| Key | Source | Observed value / default |
|---|---|---|
| `driver` | hardcoded | `s3` |
| `key` / `secret` | `CLOUDFLARE_R2_ACCESS_KEY_ID` / `CLOUDFLARE_R2_SECRET_ACCESS_KEY` | set in `.env` (not logged here) |
| `region` | `CLOUDFLARE_R2_DEFAULT_REGION` | default `auto` |
| `bucket` | `CLOUDFLARE_R2_BUCKET` | `.env` = `theralink-documents` (config default same) |
| `endpoint` | `CLOUDFLARE_R2_ENDPOINT` | set |
| `use_path_style_endpoint` | hardcoded | `true` |
| `visibility` | hardcoded | `private` |
| `throw` | hardcoded | `true` |

There is **no** separate backup disk. The only cloud disks are `s3` (AWS-shaped env vars) and `r2` (Cloudflare-shaped env vars).

### Same bucket + path prefix vs separate disk

**Current house pattern:** one `r2` disk / one bucket, isolated by path prefix via `R2PathBuilder`:

- `patients/{therapistId}/{patientId}/{uuid}.{ext}`
- `cases/{therapistId}/{patientId}/{caseId}/{uuid}.{ext}`
- `exercises/...`
- `therapist-exports/{therapistId}/{timestamp}_{uuid}.zip`

A `backup/` (or `db-backups/`) prefix on the same disk would match this pattern without a new disk config. A separate disk would only be required if a different bucket, credentials, or retention/lifecycle policy is desired.

**Open questions:**

- Same bucket (`theralink-documents`) + `backup/` prefix, or dedicated backup bucket?
- Should backups use `PatientDocumentStorage::disk()` (couples naming to patient docs) or `Storage::disk('r2')` / a thin dedicated helper?

---

## 3. AuditLogService — signatures and export call pattern

### Interface / implementation

`IAuditLogService::log(...)` → `AuditLogService::log(...)`:

```php
public function log(
    string $action,
    ?Model $target = null,
    ?int $actorId = null,
    array $oldValues = [],
    array $newValues = [],
    ?string $entityType = null,
    ?int $entityId = null,
): AuditLog;
```

- Resolves actor from `$actorId` or `Auth::id()`; null if user row missing.
- Persists `ip_address` / `user_agent` from the current request (console/queue contexts → typically null).
- **All audit writes must go through this service** (no inline `AuditLog::create()`).

### Therapist export audit trail (reference pattern)

| Action string | Where | Actor | Target | `newValues` highlights |
|---|---|---|---|---|
| `therapist.export_requested` | `RequestTherapistExportAction` | requesting admin | `TherapistExportRequest` | `therapist_id` |
| `therapist.export_generated` | `GenerateTherapistExportAction` | `requested_by` | request | `therapist_id`, `patient_count` |
| `therapist.export_failed` | `GenerateTherapistExportJob::markFailed` | `requested_by` | request | `therapist_id`, `exception_class` (message redacted separately) |
| `therapist.export_downloaded` | `GenerateTherapistExportDownloadUrlAction` | downloading admin | request | `therapist_id` |
| `therapist.export_expired` | `CleanTherapistExports` | `null` (system) | request | `therapist_id` |
| `therapist.export_expire_failed` | `CleanTherapistExports` | `null` | request | `therapist_id`, `exception_class`, redacted `error` |

Call shape consistently:

```php
$this->auditLogService->log(
    'therapist.export_requested',
    $request,           // Model target
    $requestedByAdminId,
    [],                 // oldValues
    ['therapist_id' => $therapistId], // newValues
);
```

Failure paths wrap audit in try/catch so audit failure never blocks status transitions; exception text passes through `LogRedactor::maskSensitiveSubstrings()` before persistence/logging.

**Implication for backups:** follow `domain.event_past_tense` action strings (e.g. `system.backup_completed` / `system.backup_failed` — exact names TBD) and pass a model target if a backup-request row exists, else `entityType`/`entityId` or null actor for scheduled runs.

---

## 4. NotificationService / scheduled-job failure alerting

### `INotificationService`

Primary write API: `notify(NotifiableEvent $event): void` — routes via `NotificationRouter` → recipient resolvers → repository create.

### What scheduled commands actually do today

| Command | Success reporting | Failure / exception alerting |
|---|---|---|
| `theralink:reconcile-storage` (`ReconcileStorageUsage`) | `$this->info` / `$this->line` only | No try/catch around the loop; no `INotificationService`; no LogBull-specific channel. Uncaught exceptions bubble to the scheduler / global reporter. |
| `theralink:check-subscription-expiry` | `$this->info` count | Domain `Log::warning` for expired plans; creates in-app `Notification` rows **directly** via `Notification::query()->create(...)` (not via `INotificationService`). No failure-alert path for command crash. |
| `theralink:send-subscription-expiry-whatsapp` | console output | Per-dispatch: `Log::channel('logbull')->error(...)` on send failure — **logging**, not admin inbox notification. |
| `theralink:clean-therapist-exports` | `$this->info` | Per-object R2 delete failures → audit `therapist.export_expire_failed` + console line; command still returns `SUCCESS`. |

**No** `Schedule::…->emailOutputOnFailure()`, `->onFailure()`, or similar hooks exist in `routes/console.php`.

### Closest reusable failure-alert pattern

Queued job `GenerateTherapistExportJob::markFailed()`:

1. Persist failed status (with redacted reason).
2. `IAuditLogService::log('therapist.export_failed', ...)`.
3. `INotificationService::notify(new ExportFailed(...))` → in-app notification to requesting admin (`getContextUserId()` / requesting_user routing).
4. `Log::…` with `LogRedactor::maskSensitiveSubstrings`.

Events: `App\Domains\Notifications\Events\System\ExportReady` / `ExportFailed` under `SystemNotificationType`.

**Finding:** there is **no** existing pattern where a *scheduled Artisan command* notifies admins on failure. Reusing the export notification pipeline would be the closest product UX match; LogBull/`UncaughtExceptionReporter` covers uncaught exceptions only if they are allowed to bubble.

**Open questions:**

- Should a failed daily backup create an admin in-app notification (new `SystemNotificationType`), LogBull-only, or both?
- For scheduled (no requesting user) failures, is `AdminRecipientResolver` (first admin) acceptable?

---

## 5. `pg_dump` / `gpg` availability in Docker

### Source of truth (Dockerfiles)

| File | Installs `postgresql-client` / `pg_dump`? | Installs `gnupg` / `gpg`? |
|---|---|---|
| Root `Dockerfile` (local compose `app` image) | **No** — only `libpq-dev` for `pdo_pgsql` | **No** |
| `dev-testing/Dockerfile.fly` (Fly runtime) | **No** | **No** |

### Currently running local container (`therapist-system-app:latest` / compose `app`)

| Binary | Path | Version / package |
|---|---|---|
| `pg_dump` | `/usr/bin/pg_dump` | PostgreSQL **16.14** (`postgresql-client-16` from PGDG) |
| `gpg` | `/usr/bin/gpg` | GnuPG **2.2.40** (`gnupg`) |

Also present: `/etc/apt/sources.list.d/pgdg.list` (apt.postgresql.org). These packages are **not** installed by the checked-in Dockerfile; presence indicates **image drift** relative to the build recipe (manual `apt-get` into a long-lived image, or an untracked rebuild step).

**Implication:** Phase 2+ must treat both tools as **to be added explicitly** to `Dockerfile` and `dev-testing/Dockerfile.fly` for reproducible local + Fly environments. Do not assume Fly production already has them.

**Open questions:**

- Pin `postgresql-client-16` to match `postgres:16-alpine` server major version (already matches locally)?
- GPG recipient / key management approach (env secret vs mounted keyring) — out of scope for recon detail, but tooling install is confirmed as a hard prerequisite for the Fly image.

---

## 6. Admin Settings page — where “Export Data” would attach

### Structure

| Piece | Location |
|---|---|
| Filament page class | `app/Filament/Admin/Pages/SystemSettings.php` |
| Slug / nav | `settings`, group `System`, sort `34`, label `Settings` |
| Blade view | `resources/views/filament/admin/pages/settings.blade.php` |
| Domain | `App\Domains\Settings\` — `IAdminSettingService`, `UpdateGeneralSettingsAction`, `UpdateNotificationSettingsAction`, DTOs |
| Tests | `tests/Feature/Filament/Admin/SystemSettingsPageTest.php` |

### Existing UI / action pattern

- Custom Blade (not Filament form builder): `tm-settings-*` cards in a two-column grid.
- Cards today: **General Settings** (maintenance toggle + Save), **Account password** (Change password), **Notifications** (toggles currently disabled / “Coming soon”).
- Saves go through Alpine confirm modal (`requestSettingsSave` → `$wire.saveGeneral` / etc.) then thin Livewire methods that authorize + call Actions with DTOs.
- Buttons: `pcd-btn pcd-btn--primary pcd-btn--section-edit` with `pcd-btn__label`.
- Filament flash notifications for success/failure; exceptions caught and user-facing “Save failed” (note: `notifySaveFailed` logs via `Log::error` and swallows — separate from the workspace “don’t swallow” rule for listeners; existing Settings behavior).

### Where an “Export Data” control fits

- **No existing export control on Settings.** Natural fit: a new `tm-settings-card` (e.g. “Data export” / “Database backup”) in the grid, with a primary button that calls a Livewire method which only invokes a domain Action (DDD: no business logic in the page).
- Confirm-modal pattern already on the page can be reused for destructive/expensive actions.
- Therapist “Export data” on `TherapistDetails` is a **different** feature (per-therapist PHI ZIP) and should not be confused with a system DB backup button.

**Open questions:**

- Manual export = full DB dump download (like backup) vs something else labeled “Export Data”?
- Synchronous vs queued (therapist export is queued + polled; Settings currently has no poll/progress UX)?

---

## 7. Therapist data export — R2 staging + signed URL reference

### End-to-end flow (implemented)

1. **Request** — `RequestTherapistExportAction` creates `TherapistExportRequest`, dispatches `GenerateTherapistExportJob` on connection/queue `exports`, audits `therapist.export_requested`.
2. **Generate** — `GenerateTherapistExportAction` builds ZIP locally (`TherapistExportZipBuilder`), uploads via stream to R2:
   - Path: `R2PathBuilder::therapistExportPath($therapistId, $timestamp)` → `therapist-exports/{id}/{Ymd_His}_{uuid}.zip`
   - Disk: `PatientDocumentStorage::disk()` (= `Storage::disk('r2')`)
   - Local temp file deleted in `finally`
3. **Notify ready** — job calls `INotificationService::notify(new ExportReady(...))` with app route as download link (not the raw signed URL).
4. **Download** — admin hits named route `filament.admin.therapist-exports.download` → `TherapistExportDownloadController` → `GenerateTherapistExportDownloadUrlAction`:
   - `temporaryUrl($r2_path, now()->addMinutes(5), ResponseContentDisposition …)`
   - Audits `therapist.export_downloaded`
   - Controller `redirect()->away($url)`
5. **Cleanup** — scheduled `theralink:clean-therapist-exports` deletes R2 object + marks expired.

### Reusable vs feature-specific

| Piece | Reuse for DB backups? |
|---|---|
| Named `r2` disk + private visibility + `throw => true` | Yes |
| `R2PathBuilder` static helpers (add a `backupPath(...)` sibling) | Yes — same style |
| `PatientDocumentStorage::disk()` | Usable, but name is patient-doc-centric; optional thin alias |
| `temporaryUrl(..., 5 minutes, Content-Disposition)` | Yes, if admin downloads from R2 |
| Authenticated app route that mints a fresh signed URL (never store signed URL) | Yes, good security pattern |
| `TherapistExportRequest` model / progress fields / `exports` queue / ZIP builder / PHI PDF pipeline | **No** — therapist-export specific |
| `ExportReady` / `ExportFailed` event copy (therapist name, export download route) | **No** — would need backup-specific events/copy if notifications are desired |
| 48h retention + `CleanTherapistExports` | Pattern inspirational only; backup retention policy TBD |

### Difference relevant to DB backups

Therapist export stages a **ZIP of PHI documents/PDFs**; a DB backup stages a **`pg_dump` (likely GPG-encrypted) artifact**. Upload mechanics (stream put to R2 under a prefix) can mirror export; content generation, encryption, retention, and who may download cannot be copied blindly.

---

## 8. Existing tests baseline

**Documented source of truth:** `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-26.md` (stable **36** failures; supersedes 2026-07-22 which is stale).

**Command (Docker PHP 8.4, non-parallel, as required):**

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app \
  sh -c 'COLUMNS=300 php artisan test --compact'
```

### Two consecutive clean runs (2026-07-28, current working tree, no code changes in this phase)

| Run | Passed | Skipped | Failed | Assertions | Duration |
|---|---:|---:|---:|---:|---:|
| 1 | 2482 | 3 | 36 | 13988 | 374.95s |
| 2 | 2482 | 3 | 36 | 13988 | 324.22s |

Failing-test name lists from run 1 and run 2 are **byte-for-byte identical** (`diff` empty). The 36 names match the stable core list in the 2026-07-26 known-issue doc (Addons / Contact / Batch3–4 / AdminPatients / NotificationDetailModal / AnalysisInactivePatients / ExerciseDetails / ExercisesPage / PatientProfile / PatientsList / PanelPageSearch / Homepage / Policies / CdnIntegrity / CspAndAssetUrl / UserRoleMassAssignment / LockedTherapistJobGating / PanelNavigationSearchIndexBuilder / UpdateAddonCatalog / PortalAccessBadge).

**Verdict:** Pre-existing failure count **matches the documented 36**. Passed count is higher than the July 26 recording (2482 vs ~2403) because the suite has grown; failure set size is unchanged. No stash-and-compare bisect was required for this recon because both runs agreed and the failure names match the already-documented baseline.

---

## Open questions (no implementation proposals)

1. Daily schedule slot vs existing 02:00–08:00 jobs; `withoutOverlapping` / `onOneServer` required?
2. Same R2 bucket + `backup/` prefix vs dedicated backup bucket/disk?
3. Failure alerting: in-app (`INotificationService` + new system type), LogBull only, or both? Recipient = first admin?
4. Explicitly add `postgresql-client-16` + `gnupg` to both Dockerfiles (required for reproducible Fly)?
5. Manual “Export Data” on Settings: full encrypted dump download UX — sync vs queue + notify (export-style)?
6. Retention / cleanup command parallel to `theralink:clean-therapist-exports`?
7. GPG key handling (env passphrase, public-key encrypt-only, key storage on Fly secrets)?

---

## STOP

Phase 1 recon complete. No implementation started. Awaiting explicit approval before Phase 2.
