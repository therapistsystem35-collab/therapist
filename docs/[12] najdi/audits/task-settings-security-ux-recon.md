# Settings Security UX Recon

Date: 2026-08-01

## Scope

Phase 1 read-only recon for the Physio panel Settings > Security password change form.

## Located Files

- Page class: `app/Filament/Physio/Pages/Settings.php`
- Blade view: `resources/views/filament/physio/pages/settings.blade.php`
- Existing feature test: `tests/Feature/Filament/Physio/SettingsPageTest.php`

## Action Wiring

- The Physio Settings security save method is `saveSecurity(UpdateAuthenticatedUserPasswordAction $action)` in `Settings.php`.
- The Blade confirmation flow calls `$wire.saveSecurity()` from `confirmPasswordChange()` and the form opens the confirmation modal through `requestPasswordChange($el)`.
- `saveSecurity()` authorizes `updatePassword`, checks rate limiting, validates `securityRules()`, then calls `UpdateAuthenticatedUserPasswordAction::execute()` with `UpdateAuthenticatedUserPasswordDTO`.
- Patient-panel gotcha note: the Patient profile uses `savePassword`, but this Physio page is currently wired consistently to `saveSecurity` in the class, Blade, and tests. There is no `changePassword` call here.

Relevant references:

- `app/Filament/Physio/Pages/Settings.php:262`
- `app/Filament/Physio/Pages/Settings.php:285`
- `resources/views/filament/physio/pages/settings.blade.php:105`
- `tests/Feature/Filament/Physio/SettingsPageTest.php:85`

## Server Validation Confirmed

Physio security rules are:

- `formSecurity.current_password`: `required`, `string`, `current_password`
- `formSecurity.new_password`: `required`, `string`, `Password::default()`
- `formSecurity.confirm_password`: `required`, `string`, `same:formSecurity.new_password`

There is no app-level `Password::defaults(...)` customization found under `app`, `bootstrap`, `config`, or `routes`. Therefore `Password::default()` resolves to Laravel's default minimum of 8 characters in this app.

Important UI wording implication:

- Helper text should say `At least 8 characters`.
- Do not mention uppercase/lowercase/number/symbol requirements; they are not enforced here.
- The server uses `same:formSecurity.new_password`, not Laravel's `confirmed` rule, because this form names the confirmation field `confirm_password`.
- The current Blade has `minlength="8"` on current password, new password, and confirm password. Server-side minimum policy is only attached to the new password via `Password::default()`.

References:

- `app/Filament/Physio/Pages/Settings.php:375`
- `app/Filament/Physio/Pages/Settings.php:378`
- `app/Filament/Physio/Pages/Settings.php:379`
- `app/Filament/Physio/Pages/Settings.php:380`

## Rate Limiting Confirmed

- Rate limiting is enforced before validation through `PasswordChangeGuard::check($user->id)`.
- Limit: 2 password change attempts per authenticated user.
- Decay window: 3600 seconds / 1 hour.
- When exceeded, the page sends the existing danger notification and returns without changing the password.

References:

- `app/Filament/Physio/Pages/Settings.php:269`
- `app/Domains/Users/Support/PasswordChangeGuard.php:12`
- `app/Domains/Users/Support/PasswordChangeGuard.php:14`
- `tests/Feature/Filament/Physio/SettingsPageTest.php:108`

## Current Blade Layout

- The Security card starts at `resources/views/filament/physio/pages/settings.blade.php:457`.
- The password form currently uses `<div class="tm-grid">`, so fields are laid out by the shared grid rather than a dedicated single-column password stack.
- Field order is already natural in source order: current password, new password, confirm password.
- Inputs are plain `type="password"` fields with no show/hide toggle in the Physio Settings view.

References:

- `resources/views/filament/physio/pages/settings.blade.php:461`
- `resources/views/filament/physio/pages/settings.blade.php:465`
- `resources/views/filament/physio/pages/settings.blade.php:470`
- `resources/views/filament/physio/pages/settings.blade.php:487`
- `resources/views/filament/physio/pages/settings.blade.php:504`

## Shared Password Input / Toggle Recon

No shared password-input Blade component with show/hide behavior was found.

Found related patterns:

- `resources/views/components/admin-masked-password-field.blade.php` exists, but it is a display-only masked password status component, not an input.
- Login/reset auth views include inline `form-input-toggle` markup and inline JavaScript.
- Patient profile uses Alpine-only show/hide controls for current/new/confirm password fields.
- Admin settings and admin patient/therapist forms use local `tm-input-wrap` + `tm-input-toggle` Alpine patterns with inline SVG eye/eye-off icons.
- `resources/views/components/physio/icon.blade.php` supports `eye`, but not an `eye-off` mapping in the checked component output; several password forms therefore inline the eye-off SVG.

Recommendation for Phase 2:

- Reuse the existing `tm-input-wrap` / `tm-input-toggle` Alpine pattern already used in Admin settings for visual consistency with `tm-input`.
- Do not create a broad shared component as part of this narrow presentation-only task unless Phase 2 approval explicitly expands scope.

## Test To Run In Phase 3

Focused existing test file:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test tests/Feature/Filament/Physio/SettingsPageTest.php --colors=never
```

Relevant password coverage in that file:

- rejects password change when current password is wrong
- changes the therapist password when security form is valid
- rate limits therapist password change attempts to two per hour

## Stop Gate

Phase 1 recon is complete. Stop here and wait for approval before Phase 2 implementation.
