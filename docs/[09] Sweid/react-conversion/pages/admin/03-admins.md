# Admin · Admins

| | |
|---|---|
| Tracker id | A3 |
| URL | `/admin-dashboard/admins` |
| Page class | `app/Filament/Admin/Pages/Admins.php` |
| Main view | `resources/views/filament/admin/pages/admins.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

While `REACT_PREVIEW` is on, Filament's `/admin-dashboard/admins` redirects to `/next/admin-dashboard/admins`. The Filament page stays when the preview is off.

## 1. Route and access

- **URL:** `/admin-dashboard/admins`. Pagination uses `?page=`.
- **Guards:** `viewAny` on `User` (admin). Create uses `create`. Edit uses `update` on the target admin.
- **API:** `GET /api/admin/admins`, `POST /api/admin/admins`, `PUT /api/admin/admins/{admin}`. `{admin}` is an EncryptedId. A therapist receives 403. A therapist id on update is 404.
- **Title:** "Admins". Header crumb: Admins. The React heading reads "Admins - react".

## 2. Source files

| Kind | File |
|---|---|
| Page | `Admins.php`, `admins.blade.php`, create and edit modal partials |
| React | `resources/js/spa/pages/admin/Admins.tsx` |
| API | `AdminUserController`, `AdminUserResource`, `StoreAdminUserRules`, `UpdateAdminUserRules` |
| CSS | page `admins.css`; bundles `physio-pcd-components.css`, `form-modal.css` |

## 3. Layout

`PageFrame` → `.admins-page` → page header with Create admin, table, pagination footer, create modal, edit modal. Delete stays disabled.

## 4. Interactive elements

| # | Trigger | Effect |
|---|---|---|
| I1 | Create admin | Opens the create modal |
| I2 | Create admin submit | `POST` the form. Success closes the modal, toasts, and returns to page 1. Validation failure keeps it open |
| I3 | Edit | Opens the edit modal with that row. Password starts blank |
| I4 | Save changes | `PUT` the encrypted id. A blank password keeps the current one. Validation failure keeps the modal open. A missing admin toasts and closes |
| I5 | Cancel, overlay, Escape | Close, unless a save is in progress |
| I6 | Prev / Next | `?page=` |

## 5. Data loaded

`AdminUserRepository::paginateAdmins` (10 per page, newest first). Each row: encrypted id, name parts, display name, initials, email, stored phone, display phone, formatted created date. `phone_countries` comes from `PhoneCountryHelper::options()` for the create phone field.

## 6. Actions

`CreateAdminUserAction` and `UpdateAdminUserAction`. No delete.

## 7. Logic flows

1. Preview on → `/admin-dashboard/admins` redirects to `/next/admin-dashboard/admins`.
2. Preview off → the Filament page still renders.
3. Create and edit use the same field rules and messages as the Filament page. 422 keys are `first_name`, `last_name`, `email`, `phone`, `password`, `password_confirmation`.

## 8. States

Loading overlay until the list and page CSS resolve. Table overlay while a later page loads. Empty: "No admin accounts yet".
