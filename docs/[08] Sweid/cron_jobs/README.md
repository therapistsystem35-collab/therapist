# Cron jobs

All scheduled tasks live in [`routes/console.php`](../../../routes/console.php).

The **`scheduler`** container runs `php artisan schedule:work` (checks every minute).  
The **`queue`** container runs jobs that are dispatched to the queue.

## All jobs at a glance

| Doc | Plain English | When | Command / name |
|-----|---------------|------|----------------|
| [fix-storage-usage](./fix-storage-usage.md) | Fix therapist storage counts | Daily 02:00 | `theralink:reconcile-storage` |
| [cleanup-temp-uploads](./cleanup-temp-uploads.md) | Delete old temp upload files | Daily 03:00 | `clean-livewire-tmp` |
| [subscription-grace-3-days](./subscription-grace-3-days.md) | Add 3 grace days before subscription ends | Daily 06:00 | `theralink:grant-subscription-expiry-grace` |
| [subscription-expiry-alerts](./subscription-expiry-alerts.md) | Send subscription expiry notifications | Daily 08:00 | `theralink:check-subscription-expiry` |
| [decline-old-report-requests](./decline-old-report-requests.md) | Decline report requests pending 7+ days | Every 30 min | `auto-decline-stale-pending-reports` |

## Start scheduler (Docker)

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d scheduler queue
```

After code changes:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml build app
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d
docker compose -f docker-compose.yml -f docker-compose.local.yml ps scheduler queue
```

## Quick checks

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec app php artisan schedule:list
docker compose -f docker-compose.yml -f docker-compose.local.yml exec app php artisan schedule:run
```

## Job docs

- [Fix storage usage](./fix-storage-usage.md)
- [Cleanup temp uploads](./cleanup-temp-uploads.md)
- [Subscription grace (3 days)](./subscription-grace-3-days.md)
- [Subscription expiry alerts](./subscription-expiry-alerts.md)
- [Decline old report requests](./decline-old-report-requests.md)
