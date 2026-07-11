# Decline old report requests

Auto-declines patient report-access requests that have been pending too long.

## Schedule name

`auto-decline-stale-pending-reports`

## When it runs

**Every 30 minutes** — queued job in [`routes/console.php`](../../../routes/console.php).

- **`scheduler`** dispatches the job
- **`queue`** worker runs it

See [README](./README.md).

## What it does

1. Finds patients with `reports_access_status = pending` for more than **7 days**.
2. Sets status to `declined`.
3. Logs `patient.reports_access_auto_declined` in audit log.

## Key files

| File | Role |
|------|------|
| [`AutoDeclineStalePendingReportsAccessJob.php`](../../../app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php) | Queued job |

## Manual test

```bash
docker compose exec app php artisan tinker --execute="(new \App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob)->handle();"
```

## Tests

[`AutoDeclineReportsAccessTest.php`](../../../tests/Feature/Domains/Patients/AutoDeclineReportsAccessTest.php)
