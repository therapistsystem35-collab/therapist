# Grant Subscription Expiry Grace

Daily cron job that auto-extends subscriptions nearing expiry and reminds therapists to renew.

## Command

`theralink:grant-subscription-expiry-grace`

## Schedule

Registered in [`routes/console.php`](../../../routes/console.php) — runs daily at **06:00** (before `theralink:check-subscription-expiry` at 08:00).

Requires the **`scheduler`** Docker service (`php artisan schedule:work`). See [cron_jobs README](./README.md).

## What it does

1. Finds therapists where `therapist_profiles.subscription_ends_at` is **today** or **tomorrow** (via `users` → `therapistProfile`).
2. Skips blocked users and therapists already granted grace for the current window.
3. Adds **3 validity days** through [`AssignManualDaysToTherapistAction`](../../../app/Domains/Subscriptions/Actions/AssignManualDaysToTherapistAction.php), which:
   - Inserts an `add_validity_days` row
   - Creates a manual-extension `subscriptions` row
   - Extends `therapist_profiles.subscription_ends_at`
4. Sends an in-app renewal notification to the therapist (`type`: `subscription_renewal_grace`) with `from_user_id` set to the first admin user.

## Key files

| File | Role |
|------|------|
| [`GrantSubscriptionExpiryGraceCommand.php`](../../../app/Console/Commands/GrantSubscriptionExpiryGraceCommand.php) | Artisan entry point |
| [`SubscriptionExpiryGraceService.php`](../../../app/Domains/Subscriptions/Services/SubscriptionExpiryGraceService.php) | Query, idempotency, grant + notify logic |

## Tables touched

- `therapist_profiles` — `subscription_ends_at` extended
- `add_validity_days` — grace record (`days = 3`, cron notes)
- `subscriptions` — manual extension row
- `notifications` — renewal reminder to therapist

## Manual test

```bash
docker compose exec app php artisan theralink:grant-subscription-expiry-grace
docker compose exec app php artisan schedule:list
docker compose exec app php artisan schedule:run
```

## Tests

[`tests/Feature/Console/GrantSubscriptionExpiryGraceCommandTest.php`](../../../tests/Feature/Console/GrantSubscriptionExpiryGraceCommandTest.php)
