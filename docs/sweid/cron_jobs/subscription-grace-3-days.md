# Subscription grace (3 days)

When a subscription ends today or tomorrow, adds 3 free days and notifies the therapist to renew.

## Command

`theralink:grant-subscription-expiry-grace`

## When it runs

Daily at **06:00** — see [`routes/console.php`](../../../routes/console.php) (runs before expiry alerts at 08:00).

Runs in the **`scheduler`** Docker container. See [README](./README.md).

## What it does

1. Finds therapists whose `subscription_ends_at` is **today** or **tomorrow**.
2. Skips blocked users and anyone already granted grace for this window.
3. Adds **3 validity days** (updates `subscription_ends_at`, `add_validity_days`, `subscriptions`).
4. Sends in-app renewal notification to the **therapist** and a **renew plan** reminder to the **admin** (from first admin user).

## Key files

| File | Role |
|------|------|
| [`GrantSubscriptionExpiryGraceCommand.php`](../../../app/Console/Commands/GrantSubscriptionExpiryGraceCommand.php) | Artisan command |
| [`SubscriptionExpiryGraceService.php`](../../../app/Domains/Subscriptions/Services/SubscriptionExpiryGraceService.php) | Business logic |

## Manual test

```bash
docker compose exec app php artisan theralink:grant-subscription-expiry-grace
```

## Tests

[`GrantSubscriptionExpiryGraceCommandTest.php`](../../../tests/Feature/Console/GrantSubscriptionExpiryGraceCommandTest.php)
