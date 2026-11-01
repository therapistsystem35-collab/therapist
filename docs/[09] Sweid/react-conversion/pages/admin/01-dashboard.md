# Admin · Dashboard

| | |
|---|---|
| Tracker id | A1 |
| URL | `/admin-dashboard` |
| Page class | `app/Filament/Admin/Pages/Dashboard.php` |
| Main view | `resources/views/filament/admin/pages/dashboard.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

The admin portal home renders inside `AdminShell` only. The page component is the dashboard body (`PageFrame` + `.admin-dashboard`). While `REACT_PREVIEW` is on, Filament's `/admin-dashboard` redirects to `/next/admin-dashboard`. Other admin URLs stay on Filament until their own page is migrated.

## 1. Route and access

- **URL:** `/admin-dashboard` (Filament slug is empty). No query params.
- **Guards:** admin role. `mount()` aborts 403 unless `isAdmin()`.
- **API:** `GET /api/admin/dashboard`, `POST /api/admin/dashboard/online-accounts`. Same `EnsureUserIsAdmin` middleware. A therapist receives 403.
- **Title:** "Admin Dashboard". Header crumb: Dashboard.

## 2. Source files

| Kind | File |
|---|---|
| Page | `Dashboard.php`, `dashboard.blade.php` |
| React | `resources/js/spa/pages/admin/Dashboard.tsx` |
| API | `DashboardController`, `AdminDashboardResource` |
| CSS | registry bundles: `admin-dashboard.css`, `physio-pcd-components.css`, `form-modal.css` |

## 3. Layout

`PageFrame` → `.admin-dashboard` → page header, key metrics, needs attention, recent activity + quick actions, online-accounts sheet.

## 4. Interactive elements

| # | Trigger | Effect |
|---|---|---|
| I1 | View (users online) | Opens the online accounts sheet and posts the current presence ids |
| I2 | Sheet backdrop, Close, Escape | Closes the sheet |
| I3 | Quick action links | Leave the SPA for the Filament page (not migrated yet) |

Presence counts come from the `online` presence channel. The shell joins it on its own (not after the inbox channel) and publishes `theralink:presence-online`, the same event the Blade page listens to. While the sheet is open, a change in who is online reloads the account list.

## 5. Data loaded

Same services as `Dashboard::getViewData()`: therapist stats, patient stats, storage, subscription stats, monthly revenue, attention, WhatsApp 24h, recent activity, storage labels.

Online rows: `AdminUserRepository::listOnlineAccountsByIds`. Patients in the id list are dropped. The response has name, role, and `is_you` (no numeric id).

## 6. Actions

No writes. The sheet is a read of the presence id list.

## 7. Logic flows

1. Admin opens `/admin-dashboard` with the preview on → redirect to `/next/admin-dashboard` → React shell + this page.
2. Preview off → the Filament page still renders.
3. View online → sheet lists admins and therapists from the live presence ids. Empty list shows the empty state.

## 8. States

Loading overlay until the dashboard request and page CSS resolve. Empty: no therapists, no patients, nobody online, no activity, no prior-month revenue, empty online sheet.
