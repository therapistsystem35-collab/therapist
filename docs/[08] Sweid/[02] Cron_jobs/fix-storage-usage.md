# Fix storage usage

Recalculates each therapist's storage count from real files and fixes wrong numbers.

## Command

`theralink:reconcile-storage`

## When it runs

Daily at **02:00** — see [`routes/console.php`](../../../routes/console.php).

Runs in the **`scheduler`** Docker container. See [README](./README.md).

## What it does

1. Loops every therapist profile.
2. Compares stored `storage_used_bytes` vs actual bytes from file records.
3. Updates the profile when they don't match.
4. Clears storage cache for that therapist (and admin stats if anything changed).

## Key files

| File | Role |
|------|------|
| [`ReconcileStorageUsage.php`](../../../app/Console/Commands/ReconcileStorageUsage.php) | Artisan command |
| [`IStorageRepository`](../../../app/Domains/Storage/Interface/Repositories/IStorageRepository.php) | Byte calculation |

## Manual test

```bash
docker compose exec app php artisan theralink:reconcile-storage
```
