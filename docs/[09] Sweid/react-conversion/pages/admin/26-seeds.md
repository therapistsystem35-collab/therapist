# Admin · Seeds

| | |
|---|---|
| Tracker id | A26 |
| URL | `/admin-dashboard/seeds` |
| Page class | `app/Filament/Admin/Pages/Seeds.php` |
| Main view | `resources/views/filament/admin/pages/seeds.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

While `REACT_PREVIEW` is on and the request is the Filament admin URL, `mount()` redirects to `/next/admin-dashboard/seeds` and returns before authorize.

## 1. Route and access

- **URL:** `/admin-dashboard/seeds` (slug `seeds`).
- **Guard:** `runCatalogSeeder`. Active admins pass. A therapist receives 403.
- **Title:** "Seeds".
- **API:** `GET /api/admin/seeds`, `POST /api/admin/seeds` with `{ key }`.

## 2. Source files

| Kind | File |
|---|---|
| Page | `Seeds.php`, `seeds.blade.php` |
| Domain | `CatalogSeederKey`, `RunCatalogSeederAction` |
| React | `resources/js/spa/pages/admin/Seeds.tsx` |
| API | `AdminSeedsController` |
| CSS | `public/css/filament/Admin/Pages/seeds.css` plus the Seeds bundle (PCD + form modals) |

## 3. Layout

`PageFrame` → `.seeds-page` → admin page header → one card per catalog item.

Confirm dialog title is always "Run catalog seeder?". The card's own `confirm_title` and `confirm_body` sit in the body. The button label is "Run seeder" / "Seeding…".

## 4. Interactive elements

| # | Trigger | Type | Effect | Where it lived |
|---|---|---|---|---|
| I1 | Card button | confirm | Opens the dialog for that catalog key | `runCatalogSeeder` |
| I2 | Run seeder | POST | Runs `RunCatalogSeederAction` | same method |

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| Catalog cards | `CatalogSeederKey::catalog()` | Page load |

Keys: `subscription_plans`, `physical_exam_templates`, `admin_accounts`.

## 6. Actions and backend functions

| UI action | Validation | Call | Authorization | Result |
|---|---|---|---|---|
| Run seeder | required `key` | `RunCatalogSeederAction` | `runCatalogSeeder` | "{label} seeded successfully." |
| Unknown key | `CatalogSeederKey::tryFrom` | none | same | 422 `key` = "Unknown catalog seeder." |
| Too many runs | 10 per 60 seconds per admin, before execute | none | same | 429 "Too many seed runs. Please wait a minute and try again." |
| Seeder throws | none | `report($e)` | same | 500 "Could not run {label}. Check logs and try again." |

## 7. States

First paint uses a section overlay ("Loading seeds…"). The confirm stays open and locked while the request runs, then closes on success and on failure. The toast uses the JSON `title`.
