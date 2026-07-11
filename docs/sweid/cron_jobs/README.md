# Cron jobs (Laravel scheduler)

All scheduled tasks are defined in [`routes/console.php`](../../../routes/console.php). They do **not** run by themselves — the **`scheduler`** Docker service runs `php artisan schedule:work`, which checks every minute and dispatches due jobs.

## Docker services

| Service | Command | Role |
|---------|---------|------|
| `scheduler` | `php artisan schedule:work` | Runs cron schedules (storage reconcile, subscription grace, expiry alerts, etc.) |
| `queue` | `php artisan queue:work` | Processes queued jobs (e.g. auto-decline stale reports) |

Both use the same `therapist-system-app:latest` image as `app`.

## Local — start or update after pulling changes

No image rebuild is required for `docker-compose.yml` changes only (scheduler reuses the existing app image):

```bash
docker compose up -d scheduler
```

If you changed application code or the Dockerfile, rebuild and restart:

```bash
docker compose build app
docker compose up -d
```

## Production / server deploy

On the host (after `git pull` or copying new code):

```bash
# Rebuild app image if Dockerfile or dependencies changed
docker compose build app

# Recreate all services including the new scheduler
docker compose up -d

# Confirm scheduler is running
docker compose ps scheduler
docker compose logs scheduler --tail=20
```

Verify schedules are registered:

```bash
docker compose exec app php artisan schedule:list
```

## Manual test (single job)

```bash
docker compose exec app php artisan theralink:grant-subscription-expiry-grace
docker compose exec app php artisan schedule:run
```

## Job docs

- [grant-subscription-expiry-grace.md](./grant-subscription-expiry-grace.md)
