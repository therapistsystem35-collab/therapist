# Subscription expiry alerts

Sends notifications when a therapist subscription is about to expire or has expired.

## Command

`theralink:check-subscription-expiry`

## When it runs

Daily at **08:00** — see [`routes/console.php`](../../../routes/console.php).

Runs in the **`scheduler`** Docker container. See [README](./README.md).

## What it does

1. Skips if expiry reminders are turned off in admin settings.
2. Checks every therapist's `subscription_ends_at`.
3. Sends alerts at:
   - **7 days left** → `subscription_expiry_7d`
   - **1 day left** → `subscription_expiry_1d`
   - **Expired** → `subscription_expired` (also marks subscription row as expired)
4. Notifies **therapist** and **admin** (one alert per therapist per day — admin message says they should renew their plan).

## Key files

| File | Role |
|------|------|
| [`CheckSubscriptionExpiryCommand.php`](../../../app/Console/Commands/CheckSubscriptionExpiryCommand.php) | Artisan command |

## Manual test

```bash
docker compose exec app php artisan theralink:check-subscription-expiry
```

## Tests

[`CheckSubscriptionExpiryCommandTest.php`](../../../tests/Feature/Console/CheckSubscriptionExpiryCommandTest.php)
