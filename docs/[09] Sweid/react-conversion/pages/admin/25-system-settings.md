# Admin · System settings

| | |
|---|---|
| Tracker id | A25 |
| URL | `/admin-dashboard/settings` |
| Page class | `app/Filament/Admin/Pages/SystemSettings.php` |
| Main view | `resources/views/filament/admin/pages/settings.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

While `REACT_PREVIEW` is on and the request is the Filament admin URL, `mount()` redirects to `/next/admin-dashboard/settings`.

## 1. Route and access

- **URL:** `/admin-dashboard/settings` (slug `settings`).
- **Guards:** `update` on the `AdminSetting` row for the page and the general / activation saves. Profile uses `update` on the acting user. Password uses `updatePassword` on that same user. Backup uses the `downloadDatabaseBackup` gate. A therapist receives 403.
- **Title:** "Settings".
- **API:** `GET /api/admin/settings`, `PUT /api/admin/settings/general`, `PUT /api/admin/settings/profile`, `PUT /api/admin/settings/activation-limits`, `PUT /api/admin/settings/password`, `POST /api/admin/settings/database-backup`. 422 field names stay the Livewire names (`formGeneral.*`, `formProfile.*`, `formPassword.*`, `formActivationLimits.*`).

## 2. Source files

| Kind | File |
|---|---|
| Page | `SystemSettings.php`, `settings.blade.php` |
| Domain | `AdminSettingService`, `UpdateAdminProfileAction`, `UserService::updatePassword`, `GenerateManualDatabaseBackupAction`, `PasswordChangeGuard` |
| React | `resources/js/spa/pages/admin/SystemSettings.tsx` |
| API | `AdminSystemSettingsController` |
| CSS | No page stylesheet. `tm-settings-*` lives in `form-modal.css`, loaded by the PCD + form modal bundle (`SystemSettings`) |

`GET` calls `getOrCreate()`, so the singleton row still appears on the first visit. Phone countries come from `PhoneCountryHelper::options()`.

## 3. Layout

`PageFrame` → `.tm-settings-page` → admin page header → two columns.

Left: General Settings, Profile (email, phone, password), Data export.
Right: Notifications (disabled), Activation limits.

Confirm dialogs: settings save, password change, database backup.

## 4. Interactive elements

| # | Trigger | Type | Effect | Where it lived |
|---|---|---|---|---|
| I1 | General toggles | form | On/Off text follows the checkbox. Save opens "Save changes?" | `saveGeneral` |
| I2 | Profile | form | Email and phone. Phone uses `PhoneCountryInput` | `saveProfile` |
| I3 | Password | form | Show/hide, then "Change password?". Success clears the fields | `savePassword` |
| I4 | Notifications | display | Payment, expiry, and verification toggles are disabled. Save is disabled. Text is "Coming soon" | the Blade form does not submit |
| I5 | Activation limits | form | Two required integers, minimum 1 | `saveActivationLimits` |
| I6 | Database backup | confirm | Streams `GenerateManualDatabaseBackupAction`. The browser downloads the file | `downloadDatabaseBackup` |

The confirm dialog closes after the request finishes, including a validation failure, matching the Blade `finally`. Field errors stay on the inputs. A validation failure toasts "Please fix the invalid fields".

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| General, notifications, activation limits | `AdminSettingService::getOrCreate` | Page load |
| Profile | The acting admin | Page load |
| Phone countries | `PhoneCountryHelper::options` | Same response |

## 6. Actions and backend functions

| UI action | Validation | Call | Authorization | Result |
|---|---|---|---|---|
| Save general | four booleans | `updateGeneral` | `update` AdminSetting | "General settings saved successfully" |
| Save profile | required email and phone, unique except the acting user | `UpdateAdminProfileAction` | `update` User | "Profile saved successfully" |
| Save activation limits | required integers, min 1 | `updateActivationLimits` | `update` AdminSetting | "Activation limits saved successfully" |
| Change password | `Password::default()`, confirmation `same` | `UserService::updatePassword` after `PasswordChangeGuard::check` | `updatePassword` | "Password changed successfully". Rate limit is 429, "Too many password change attempts" |
| Download backup | none | `GenerateManualDatabaseBackupAction` | `downloadDatabaseBackup` | File stream, or 500 "Database backup failed" |

`saveNotifications` is not exposed. The toggles stay disabled.

## 7. Logic flows

**Save**
1. The form calls `reportValidity()` before the confirm opens.
2. Confirm runs the matching endpoint.
3. Success toasts the section title and keeps the returned values.
4. 422 keeps the Livewire field names and shows `tm-error` under the control.

**Backup**
1. Confirm, then a blob download using the `Content-Disposition` filename.
2. A dump failure toasts the same danger copy as the Filament page.

## 8. States

| State | What the user sees |
|---|---|
| First paint | Section overlay, "Loading settings…" |
| Saving | Confirm primary shows "Saving…", "Changing…", or "Preparing…" |
| Notifications | Disabled controls, "Coming soon" |
| Validation | Confirm closes, fields stay invalid, danger toast |

## 9. Out of scope

Side-by-side browser checks stay in Phase 7. The backup file is still produced by the existing action and is not stored.
