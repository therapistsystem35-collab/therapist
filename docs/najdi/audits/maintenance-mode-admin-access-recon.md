# Maintenance mode: admin access recon (Phase 1)

Date: 2026-11-04. Branch `dev` @ `96d9fbd22`. Read only: no code changed, no migration, no git operation. The only dev DB access was one read (`admin_settings.maintenance_mode` is `false`; admin users are `admin@example.com`, `admin2@example.com`, `admin3@example.com`).

## 0. Working tree

Branch confirmed `dev`. 135 entries in `git status`, none mine. They belong to the other sessions:
- **WhatsApp Reminders:** the Appointments/Automation reminder-log files, `WhatsAppReminders` page, `config/whatsapp_reminder_log.php`, the three `2026_11_04_1000*` migrations, `AdminStyleRegistry`, `AppointmentLinkController`, `routes/console.php`, `AppServiceProvider`.
- **Appointments chain:** `PatientAppointmentsChain`, `appointmentsChain.css`, chain stats action/repository/DTO, `SweepOverdueAppointments*`, `config/appointments.php`.
- **Identity lock:** `PatientIdentity*`, `TherapistIdentityPermission*`, `TherapistProfile`, the `2026_11_04_000001` migration.
- **Recent patients / admin patients:** `AdminPatientRepository`, `AdminPatientService`, `PatientDetail`.
- Others: `docker-compose*.yml`, `app/Http/Controllers/Api/`, `tests/Feature/Api/`, `bootstrap/ssr/`.

None of the files this fix needs are modified, except **`bootstrap/app.php`** (not modified, but on your ask-first list). See decision D1.

## 1. How maintenance mode works today

**Storage.** `admin_settings.maintenance_mode` (boolean, singleton row id 1).
- Model cast: `app/Domains/Settings/Models/AdminSetting.php:17,33`. Default `false`: `app/Domains/Settings/Support/AdminSettingDefaults.php:19`.
- Read through `AdminSettingService::getOrCreate()` (`app/Domains/Settings/Services/AdminSettingService.php:22`). No cache, one query per call.

**Settings page.** Admin → Settings → General: the toggle `formGeneral.maintenance_mode` (`resources/views/filament/admin/pages/settings.blade.php:113-118`). It saves through `SystemSettings::saveGeneral()` (`app/Filament/Admin/Pages/SystemSettings.php:171-188`) → `UpdateGeneralSettingsDTO` → `AdminSettingService::updateGeneral()` (`:78`) → `AdminSettingRepository::update()`.
- **It is already audited.** `applyUpdateWithAudit()` (`AdminSettingService.php:105-124`) writes `settings.updated` with the actor (the logged-in admin), and `{maintenance_mode: {old, new}}`. System Activity renders it as "X updated system settings (…)".

**Enforcement: login only, by email, in two places.**

| Where | What |
|---|---|
| `app/Core/Auth/Services/MaintenanceModeLoginService.php:15-22` | `canLogin($email)`: true when the email is in `config('maintenance.super_admin_emails')`, otherwise true only when maintenance is off. |
| `config/maintenance.php:17-19` | `super_admin_emails` = `['admin@example.com']`. The comment points at `docs/sweid/private/maintenance-bypass-emails.md`, which does not exist. |
| `app/Providers/FortifyServiceProvider.php:82-87` | Inside `Fortify::authenticateUsing`, after the password check: throws a validation error with the maintenance message. Runs before any login, and before the 2FA challenge (Fortify's 2FA redirect calls the same callback). |
| `app/Core/Auth/Responses/LoginResponse.php:90-102` | Same check again after login (also reached after 2FA via `TwoFactorLoginResponse`): logs out and invalidates the session. |

Nothing else reads the flag. No middleware, no panel check, no `isDownForMaintenance()` anywhere in `app/`. Laravel's own `php artisan down` (with `PreventRequestsDuringMaintenance` in the global stack and `resources/views/errors/503.blade.php`) is a separate mechanism, and the setting does not use it.

**Why admin gets locked out.** The bypass is a hardcoded email list, not the admin role. Any admin whose email is not exactly `admin@example.com` gets "The system is currently under maintenance" at `/login`. On this dev DB that is `admin2` and `admin3`. On production, the real admin email is almost certainly not `admin@example.com`, so with maintenance ON **every real admin is refused at login**. An admin already logged in can still turn it off, because nothing checks after login. The lockout happens once that session ends.

**What the setting does not do today** (it differs from the goal):
- Logged-in therapists and patients are **not** blocked. They keep working until they log out.
- The **public site is not blocked**. It does not show a maintenance page today; the only 503 page is Laravel's `artisan down` page. See D2.
- Physio/Patient panels, Livewire and APIs are not checked at all.

## 2. What admin needs to reach

There is **one login for everyone**: Fortify `GET|POST /login`. No panel has its own login (`->login(false)` / `->login(null)` in all three panel providers). There is no separate "admin login page". See D3.

| Need | Routes |
|---|---|
| Login | `GET /login`, `POST /login` (Fortify; middleware `web`, `VerifyTurnstile`, `RedirectAuthenticatedUsersByRole`, `PreventDoubleLoginSubmission`) |
| 2FA | `GET|POST /two-factor-challenge`; enabled with `confirm` + `confirmPassword` (`config/fortify.php:165`) |
| Confirm password / 2FA setup | `/user/confirm-password`, `/user/confirmed-password-status`, `/user/two-factor-*` |
| Email verification | `/email/verify`, `/email/verify/{id}/{hash}`, `/email/verification-notification` |
| Password recovery | `/forgot-password`, `/verify-reset-otp` (+ `/resend`), `/reset-password/{token}`, `POST /reset-password`. None of these logs the user in. |
| Logout | `POST /logout`, `POST /admin-dashboard/logout` |
| Admin panel | `/admin-dashboard/*` (34 routes incl. exports), `/admin-api/*`, `/blog-preview/*` |
| Assets | `/css/*`, `/js/*`, `/fonts/*`, `/build/*` are static files served by nginx and never reach PHP. `livewire/livewire.js` is a GET route. |
| Livewire | `POST /livewire/update`, `POST /livewire/upload-file`, `GET /livewire/preview-file/{f}`. Shared by **all** panels, middleware `web` only. |
| Echo | `/broadcasting/auth` (Reverb private channels, all panels) |

**Livewire.** `/livewire/update` carries no panel prefix, and the panel `authMiddleware` lists are not persistent (`isPersistent` defaults to false). Telling an admin request from a physio request by path is therefore impossible. It has to be done by the **authenticated user's role** at that request, which is reliable because Livewire runs the `web` group (session + auth) first.

**Filament panel routes do not run the `web` group.** Each panel lists its own stack (`EncryptCookies … PreventSensitiveResponseCaching`, e.g. `PhysioPanelProvider.php:98-111`). A middleware appended to the `web` group alone would **not** cover `/physio-dashboard` or `/patient-dashboard`. It must also be added to the panels' `->middleware([...])`.

## 3. What must stay open for the system

| Endpoint | Middleware today | Blocked by maintenance today? | Notes |
|---|---|---|---|
| `GET /up` | none (Laravel health route, no group) | No | Outside `web`, so unaffected. |
| `GET|POST /webhooks/meta/whatsapp` | `throttle:meta-webhook` (+ signature), **no `web`** | No | Unaffected by a `web` middleware. |
| `/map/{code}`, `/contact/{code}` (appointment links) | `PrivatePageHeaders`, throttle, **no `web`** | No | Patients click these from reminders. Unaffected. |
| `/whish/callback/*`, `/whish/redirect/*` | `web` | No | **Needs the allowlist.** `redirect/*` is the payer's browser coming back after paying. |
| `POST /webhooks/twilio/status` | `web` | No | Needs the allowlist. |
| `POST /csp-violation-report` | throttle, no `web` | No | Unaffected. |
| `GET /csrf-token` | `web` | No | Allowlist (the login form uses it). |
| `/activate/{token}` (patient portal activation) | `web` | No | D4. |
| `/e/{token}` (exercise share links) | `web` | No | D4. |
| `/sitemap.xml`, `/llms.txt`, `/media/blog/*` | `web` | No | Part of the public site, so D2. |

Nothing external is blocked today, because the flag only gates login.

## 4. Queue and scheduler

- The flag is DB-only. `app()->isDownForMaintenance()` stays false, so **the scheduler and the queue workers ignore it today**. That is the right behaviour, and Phase 2 keeps it: no `artisan down`, no `evenInMaintenanceMode` needed.
- For contrast, `php artisan down` would stop every scheduled task (`Console/Scheduling/Event.php:274`) and pause `queue:work` without `--force` (`Queue/Worker.php:311`). `docker/queue-workers.sh` and `schedule:work` pass neither flag. So `artisan down` is not a safe stand-in, and the safety-net command must not use it.
- **Appointment reminders keep running during maintenance:**
  - `theralink:send-fixed-time-appointment-reminders` (scheduled);
  - delayed `SendAppointmentReminderJob`s;
  - the WhatsApp status webhook that updates them.

  Patients therefore still receive reminders with map/contact links, and those links stay open (section 3). Recommended: keep it so. Maintenance is about the apps, not about stopping clinic communication. See D5.

## 5. Role check

- `User::isAdmin()` is `role === UserRole::Admin` (`app/Domains/Users/Models/User.php:118`). `role` is a DB column and never comes from the request. `EnsureUserIsAdmin` (`app/Core/Auth/Middleware/EnsureUserIsAdmin.php:22`) and `AdminSettingPolicy` use the same check.
- **Bypass rule proposed:** `isAdmin() && is_active && ! trashed()`. This matches `LoginResponse::redirectPathForUser()` (`:42`), and `RejectSoftDeletedAuthenticatedUser` already handles trashed users.
- **Before login:** the only point where the user is known but no session exists is `Fortify::authenticateUsing`, after the password check. Rejecting there (validation error) means no authenticated session is created; the guest CSRF session is untouched. Fortify's 2FA redirect calls this same callback first, so a non-admin never reaches the 2FA challenge.
- **After login:** the middleware reads `$request->user()`.
  - A therapist visiting `/admin-dashboard/*` fails the role check and gets 503 from the maintenance middleware, before `EnsureUserIsAdmin`'s 403 is reached.
  - The URL never grants access, only the role does. That is also why `/livewire/update` and `/broadcasting/auth` are decided by role and not by path.
  - A guest on any panel URL is not blocked there: they get the normal redirect to `/login`, which stays open so admin can reach the form.

## 6. Existing tests

Checked first: no `pest`/`artisan test` process in the app container and no connection to `therapist_testing*` in `pg_stat_activity`. Run serially:

```
artisan test tests/Feature/Auth/MaintenanceModeLoginTest.php \
  tests/Unit/Core/Auth/Services/MaintenanceModeLoginServiceTest.php \
  tests/Feature/Filament/Admin/SystemSettingsPageTest.php \
  tests/Unit/Domains/Settings/Services/UpdateGeneralSettingsServiceTest.php
Tests: 23 passed (121 assertions)
```

| File | Tests | Maintenance coverage |
|---|---|---|
| `tests/Feature/Auth/MaintenanceModeLoginTest.php` | 3 | login allowed when off; refused when on; `admin@example.com` bypass |
| `tests/Unit/Core/Auth/Services/MaintenanceModeLoginServiceTest.php` | 3 | the email-allowlist logic |
| `tests/Feature/Filament/Admin/SystemSettingsPageTest.php` | 13 | toggle persists (`:38-53`) |
| `tests/Unit/Domains/Settings/Services/UpdateGeneralSettingsServiceTest.php` | 4 | save + audit diff (for another field) |

`WaitingListFormTest` only sets `maintenance_mode => false` in fixtures. No test covers logged-in users, panels, Livewire, webhooks or the public site during maintenance, because none of those are enforced.

## Phase 2 plan

1. **One decision, in `App\Core\Maintenance`:**
   - `Interface/IMaintenanceModeRepository` + `MaintenanceModeRepository` read and write `admin_settings.maintenance_mode` (request-memoized read, so one query per request).
   - `MaintenanceAccessService` holds:
     - `isOn()`;
     - `allowsUser(?User)`: admin + active + not trashed;
     - `allowsRequest(Request)`: allowlist from config first, then the user rule;
     - `blockedMessage()`.
   - `SetMaintenanceModeAction(bool, ?User actor, string source)` writes through `AdminSettingService` so the audit is the same `settings.updated` diff (plus `source: settings|artisan`).
2. **`config/maintenance.php` rewritten as code defaults:**
   - `always_open_routes`: route names such as `login`, `login.store`, `two-factor.*`, `password.*`, `verification.*`, `logout`, `csrf-token`, `whish.*`, `webhooks.*`, `appointment-links.*`;
   - `always_open_paths`: `up`, `livewire/livewire.js`, …;
   - `super_admin_emails` is removed (D6).
3. **`BlockDuringMaintenance` middleware**, the only enforcement point:
   - when on and not allowed, it returns the 503 maintenance page;
   - for Livewire, a 503 that Livewire shows in its error modal;
   - it does not log the user out and leaves the session alone.
   - Registered on: the `web` group (D1, `bootstrap/app.php`), and the Physio, Patient and Public panel `->middleware()` lists. The Admin panel does not need it: admin passes by role, and a non-admin on admin pages is already stopped by the middleware ahead of it. I'll add it to Admin too, for symmetry, if you prefer.
   - Guests on panel paths go to `/login` as today, so admin can reach the form.
4. **Login:**
   - `FortifyServiceProvider` calls `MaintenanceAccessService::allowsUser()` in place of `canLogin($email)`;
   - the duplicate check in `LoginResponse` is removed, since the middleware covers the edge case of maintenance switched on mid-2FA on the very next request;
   - `MaintenanceModeLoginService` is deleted;
   - `/login` shows a maintenance notice above the form while it is on.
5. **Admin banner:** a render hook on the Admin panel, a scoped `<style>` with `.admin-maintenance-banner` and raw `@media`. It shows "Maintenance mode is on. Only admins can use TheraLink." only while the flag is on.
6. **Command:** `theralink:maintenance {on|off|status}` → `SetMaintenanceModeAction`, audited with no actor (`source: artisan`). It does not touch `artisan down`.
7. **Tests:** everything in the brief's list; the old `MaintenanceModeLoginServiceTest` is rewritten for the new service, and `MaintenanceModeLoginTest` is updated: the `admin@example.com` case becomes "any admin".

## Decisions I need from you

- **D1. `bootstrap/app.php`:** may I add one line, `$middleware->web(append: [BlockDuringMaintenance::class])`? The file is not modified by anyone right now, but it is on your ask-first list. Without it, `/login`, Fortify, `/livewire/update`, `/broadcasting/auth`, `/physio-api` and the public routes cannot be covered from one place.
- **D2. Public site:** today it is **not** blocked; it never shows a maintenance page for this setting. Should Phase 2 block it, with the 503 page for `/{locale}/*`, `/sitemap.xml`, the blog media and the contact/waiting-list POSTs? Or should it stay open as it is today? I recommend **leaving it open**: it is marketing, has no patient data, and blocking it hurts SEO for no safety gain.
- **D3. One shared `/login`:** there is no separate admin login. I plan to keep `/login` open to everyone with a maintenance notice, and to reject non-admins on submit with the maintenance message, with no session. That covers goals 2 and 4 together. OK?
- **D4. Patient-facing token links** `/activate/{token}` (portal activation) and `/e/{token}` (exercise shares): block during maintenance (my default, since they are part of the patient experience), or keep them open?
- **D5. Reminders:** keep the scheduler, the queue and the appointment-link redirects running during maintenance, as today (recommended)? Or should reminders pause?
- **D6. Email bypass:** remove `super_admin_emails` completely and rely on the admin role (recommended)? Or keep it as an extra bypass for non-admin accounts?
