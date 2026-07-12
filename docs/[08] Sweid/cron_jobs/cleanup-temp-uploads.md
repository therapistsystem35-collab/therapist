# Cleanup temp uploads

Deletes old Livewire temporary upload files so disk doesn't fill up.

## Schedule name

`clean-livewire-tmp`

## When it runs

Daily at **03:00** — inline closure in [`routes/console.php`](../../../routes/console.php).

Runs in the **`scheduler`** Docker container. See [README](./README.md).

## What it does

1. Opens the Livewire temp upload disk (usually `local`).
2. Scans the `livewire-tmp/` folder.
3. Deletes files older than **24 hours**.

## Key files

| File | Role |
|------|------|
| [`routes/console.php`](../../../routes/console.php) | Scheduled closure (no separate command) |

## Manual test

No dedicated command — trigger via scheduler:

```bash
docker compose exec app php artisan schedule:run
```
