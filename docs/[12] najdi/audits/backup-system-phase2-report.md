# Database Backup System — Phase 2 Final Report

**Date:** 2026-07-28  
**Scope:** Phases 2a–2d implemented; Phase 2e feature tests only (full-suite deferred per Najdi).  
**Commits:** None (Najdi-owned).

---

## Status

| Phase | Status |
|---|---|
| 2a Dockerfiles (`postgresql-client-16` + `gnupg`) | Done — fresh image verified (`pg_dump` 16.14, `gpg` 2.2.40) |
| 2b Domain (`app/Domains/Backups/`) | Done |
| 2c Scheduler (`theralink:backup-database` @ 01:00) | Done |
| 2d Admin Settings “Data export” card | Done |
| 2e Feature tests | Done (scoped); **full suite not re-run** (per instruction) |

---

## What shipped

### Scheduled path
- `theralink:backup-database` → dump → gzip → `gpg --symmetric --cipher-algo AES256` → R2 `backup/scheduled/theralink-backup-YYYY-MM-DD.sql.gz.gpg`
- Audit: `system.backup_completed` / `system.backup_failed`
- Failure: `SystemNotificationType::BACKUP_FAILED` → first admin via `INotificationService`
- Retention: not app-managed (R2 lifecycle external)

### Manual path (structurally separate — no `BackupRepository`)
- Settings “Download database backup” → confirm modal → stream download
- Filename: `theralink-backup-manual-YYYY-MM-DD_His.sql.gz.gpg`
- Never uploads to R2; temp file deleted after stream
- Audit: `system.backup_manual_downloaded` (after stream, actor = admin)
- Failures: Filament inline danger notification only

### Shared only
- `DatabaseDumpService` (pg_dump | gzip | gpg)
- Passphrase: `BACKUP_ENCRYPTION_PASSPHRASE` (`config/backup.php`)

---

## File list (new / touched)

**New**
- `config/backup.php`
- `app/Providers/BackupServiceProvider.php`
- `app/Domains/Backups/Actions/CreateScheduledDatabaseBackupAction.php`
- `app/Domains/Backups/Actions/GenerateManualDatabaseBackupAction.php`
- `app/Domains/Backups/Services/DatabaseDumpServiceInterface.php`
- `app/Domains/Backups/Services/DatabaseDumpService.php`
- `app/Domains/Backups/Repositories/BackupRepositoryInterface.php`
- `app/Domains/Backups/Repositories/BackupRepository.php`
- `app/Domains/Backups/DTOs/BackupResultDTO.php`
- `app/Domains/Backups/Exceptions/BackupFailedException.php`
- `app/Domains/Backups/Console/RunDatabaseBackupCommand.php`
- `app/Domains/Notifications/Events/System/BackupFailed.php`
- `tests/Feature/Backups/DatabaseBackupTest.php`

**Touched**
- `Dockerfile`, `dev-testing/Dockerfile.fly`
- `bootstrap/providers.php`
- `routes/console.php`
- `app/Domains/Storage/Support/R2PathBuilder.php` (`backupPath()`)
- `app/Domains/Notifications/Enums/System/SystemNotificationType.php`
- `app/Domains/Notifications/Routing/Rules/System/SystemNotificationRules.php`
- `app/Domains/Notifications/Messages/System/SystemMessageBuilder.php`
- `app/Domains/Notifications/Repositories/NotificationRepository.php`
- `app/Filament/Admin/Pages/SystemSettings.php`
- `resources/views/filament/admin/pages/settings.blade.php`
- `.env.example` (`BACKUP_ENCRYPTION_PASSPHRASE=`)

---

## Interface signatures

```php
interface DatabaseDumpServiceInterface
{
    /** @throws BackupFailedException */
    public function createEncryptedDump(): string; // local temp path
}

interface BackupRepositoryInterface
{
    /** Scheduled path only. @return R2 key backup/scheduled/{filename} */
    public function putScheduledBackup(string $localPath, string $filename): string;
}
```

```php
CreateScheduledDatabaseBackupAction::execute(?DateTimeInterface $date = null): BackupResultDTO
GenerateManualDatabaseBackupAction::execute(int $adminUserId, ?DateTimeInterface $at = null): StreamedResponse
```

---

## Feature test results (Docker PHP 8.4 — updated features only)

### `tests/Feature/Backups/DatabaseBackupTest.php` — two consecutive runs

| Run | Passed | Failed | Assertions |
|---|---:|---:|---:|
| 1 | 6 | 0 | 38 |
| 2 | 6 | 0 | 38 |

Coverage: scheduled R2 upload + filename + audit; scheduled failure → notification + audit; manual stream + no R2 put; Settings Livewire download; path builder; temp cleanup.

### Plus existing Settings page suite (smoke that Settings still green)

`tests/Feature/Filament/Admin/SystemSettingsPageTest.php` + backup file together: **14 passed / 0 failed / 71 assertions**.

**Full-suite baseline (2482 / 3 / 36) was not re-verified in this pass** — deferred intentionally.

---

## Ops checklist before production use

1. Set Fly secret / local `.env`: `BACKUP_ENCRYPTION_PASSPHRASE`
2. Redeploy Fly image built from updated `dev-testing/Dockerfile.fly` (so `pg_dump` + `gpg` exist)
3. Configure R2 lifecycle on prefix `backup/scheduled/` (external)
4. Recreate local containers from rebuilt image if still on drifted pre-2a layers

---

## Open question (explicit — do not assume)

**Should manual downloads stay GPG-encrypted?**

Today both paths encrypt with `BACKUP_ENCRYPTION_PASSPHRASE`. Manual downloads therefore require the admin to know the passphrase to open their own file.

- **Keep encrypted:** same artifact shape as scheduled; safer if the download lands on a shared machine.
- **Plaintext `.sql.gz` for manual only:** admin already authenticated; file never stored server-side / never on R2; simpler for the operator.

Needs Najdi’s decision before changing the manual path.

---

## STOP

Implementation complete for 2a–2d + scoped 2e. Awaiting decision on manual encryption and whether to run the full suite for baseline comparison before any commit.
