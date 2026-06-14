# Maintenance mode — super admin bypass emails

When **Maintenance mode** is enabled in Admin → Settings (`admin_settings.maintenance_mode = true`), normal logins are blocked. Only emails listed in the bypass list can log in.

## Where to edit the bypass email list

**File:** `config/maintenance.php`

**Key:** `super_admin_emails`

```php
'super_admin_emails' => [
    'admin@example.com',
],
```

Add or remove email addresses in that array. Comparison is case-insensitive.

After changing the config file, run `php artisan config:clear` (or restart the app) if config is cached in production.

## Login behaviour

| `maintenance_mode` | Email in bypass list | Can log in? |
|--------------------|--------------------|-------------|
| `false` (off)      | any                | Yes         |
| `true` (on)        | yes                | Yes         |
| `true` (on)        | no                 | No          |

Bypass emails skip the maintenance check — they can log in whenever credentials are valid, even while maintenance mode is on.

## Implementation

- Login gate: `app/Core/Auth/Services/MaintenanceModeLoginService.php`
- Fortify hook: `app/Providers/FortifyServiceProvider.php` (`Fortify::authenticateUsing`)
- Post-login safety check: `app/Core/Auth/Responses/LoginResponse.php`
