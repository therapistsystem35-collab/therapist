# Admin · Storage

| | |
|---|---|
| Tracker id | A22 |
| URL | `/admin-dashboard/storage` |
| Page class | `app/Filament/Admin/Pages/Storage/StoragePage.php` |
| Main view | `resources/views/filament/admin/pages/storage.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

While `REACT_PREVIEW` is on and the request is the Filament admin URL, `mount()` redirects to `/next/admin-dashboard/storage`. The Filament page stays when the preview is off.

## 1. Route and access

- **URL:** `/admin-dashboard/storage`. No query params. The list is not paginated.
- **Guards:** admin panel middleware, then `viewAny` on `FileUsage`. A therapist receives 403 from `EnsureUserIsAdmin`.
- **Title:** "Storage". Filament heading and subheading are null.
- **API:** `GET /api/admin/storage?search=`. Profile ids are EncryptedId strings. The payload has no numeric profile id and no phone (phone is searchable on the server only).
- **View link:** `/admin-dashboard/therapist-details?therapist_id={EncryptedId}` of `therapist_profiles.id`. The Filament page used `encrypt()`; the React therapist page reads EncryptedId, which is the same id the preview redirect already emits.

## 2. Source files

| Kind | File |
|---|---|
| Page | `StoragePage.php`, `storage.blade.php` |
| Domain | `StorageService::getSystemStats`, `listTherapistsWithUsage` |
| Formatting | `ByteFormatter::compact`. Quota label: `N MB`, or `N GB` when the quota is at least 1024 MB (`round(mb / 1024, 1)` concatenated, so 1024 MB is "1 GB") |
| React | `resources/js/spa/pages/admin/Storage.tsx` |
| API | `AdminStorageController` |
| CSS | page `storage.css` plus the `<style>` block in the Blade (bars, badges, quota input, the column and card breakpoints). Bundles PCD + form modal (`StoragePage`) |

The empty-search therapist list is cached for 30 seconds at `admin:storage:therapists_usage`. System stats are cached at `admin:storage:stats`. A non-empty search is not cached.

## 3. Layout

`PageFrame` → `.storage-page` → admin page header → three stat cards (Total used, Near limit, At limit) → search + Clear filters → desktop table (`.strg-table-wrap`, hidden at 640px) → mobile cards (`.strg-cards-wrap`, hidden from 641px).

Table columns: Therapist, Files, Used, Quota (hidden at 1024px), Usage, Status, Actions.

The Blade `<style>` block is copied into the React page. Bar width is the only inline style (`width: min(100, percent)%`).

## 4. Interactive elements

| # | Trigger | Type | Effect | Where it lived |
|---|---|---|---|---|
| I1 | Search | filter | Debounce 300ms, trim. Matches name, email, phone, and profile id text | `wire:model.live.debounce.300ms="search"` |
| I2 | Clear filters | filter | Clears the search. The button is always visible | `clearFilters` |
| I3 | Adjust quota | button | Disabled, `aria-disabled`, title "Adjust quota is not available from this page yet". It does not open the modal | both the table and the cards |
| I4 | View | link | Therapist details | `TherapistDetails::getUrl` |
| I5 | Quota modal | form modal | Included and closed. `openQuotaModal` is never called from this page, so Save, presets, and Cancel have no entry point | `adjust-storage-quota-modal.blade.php` |

Status is `full` at 95% or more, `warning` at 80% up to but not including 95%, otherwise `normal`. The badge text is that word in uppercase.

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| Stat cards | `StorageService::getSystemStats` | Every search change, including the empty search |
| Therapist rows | `StorageService::listTherapistsWithUsage` | Same request |

`file_count` comes from the usage query (`uploaded_by` = the therapist user id). The page does not call `therapistFileCount` per row.

## 6. Actions and backend functions

| UI action | Validation | Call | Authorization | Result |
|---|---|---|---|---|
| Load / search | `search` nullable string max 254 | `getSystemStats` + `listTherapistsWithUsage` | `viewAny` FileUsage | Stats labels + rows |

`saveQuota` exists on the Filament page and is not exposed here, because both Adjust quota buttons are disabled.

## 7. Logic flows

**Search**
1. Typing waits 300ms, then trims and refetches.
2. Clear filters sets the search back to empty and refetches the cached full list.
3. The table and the cards render the same rows. Below 640px the stylesheet hides the table and shows the cards.

## 8. States

| State | What the page shows |
|---|---|
| Loading | Section overlay "Loading storage…" until styles and the first response are ready. Later searches use the table overlay |
| No rows | Table: "No therapists found." and "Try adjusting your search." Cards: "No therapists found." The Blade does not use `<x-ui.empty-state>` here |
| Adjust quota | Disabled in both layouts |

## 9. Realtime and polling

None.

## 10. Rules and edge cases

- Near limit is utilization at or above 80% and below 95%. At limit is at or above 95%. Those counts come from `getSystemStats`, not from a second pass over the rows.
- The View target is the therapist profile id, encrypted. A patient user id is not accepted by therapist details.
- The quota modal stays mounted and closed so the page still contains the Pattern A shell the Blade includes.

## 11. React mapping

- Page: `StoragePage`.
- Shared: `PageFrame`, `AdminPageHeader`, `FormModal`, `SectionOverlay`, `TableOverlay`, `PanelLink`.
- CSS: `usePageStyles({ page: ['css/filament/Admin/Pages/storage.css'], bundles: adminBundleStyles('StoragePage') })` plus the copied `<style>` block.

## 12. Open questions

None. Adjust quota stays disabled until the Filament page enables it.
