# Admin · System errors

| | |
|---|---|
| Tracker id | A24 |
| URL | `/admin-dashboard/system-errors` |
| Page class | `app/Filament/Admin/Pages/SystemErrors.php` |
| Main view | `resources/views/filament/admin/pages/system-errors.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

While `REACT_PREVIEW` is on and the request is the Filament admin URL, `mount()` redirects to `/next/admin-dashboard/system-errors`.

## 1. Route and access

- **URL:** `/admin-dashboard/system-errors`.
- **Guards:** `viewAny` on `SystemError` (admin). Delete uses `delete`. Clear all uses `deleteAny`. A therapist receives 403.
- **Title:** "System Errors". Filament heading and subheading are null.
- **API:** `GET /api/admin/system-errors`, `DELETE /api/admin/system-errors/{error}`, `POST /api/admin/system-errors/clear`. Ids are EncryptedId strings. The list includes the stack trace because the view modal reads the row already on the page.

## 2. Source files

| Kind | File |
|---|---|
| Page | `SystemErrors.php`, `system-errors.blade.php`, `partials/view-system-error-modal.blade.php` |
| Domain | `SystemErrorRepository::paginate`, `DeleteSystemErrorAction`, `ClearSystemErrorsAction` |
| React | `resources/js/spa/pages/admin/SystemErrors.tsx` |
| API | `AdminSystemErrorController` |
| CSS | page `system-errors.css`. Bundles PCD + form modal (`SystemErrors`) |

## 3. Layout

`PageFrame` → `.system-errors-page` → admin page header → search + Clear all → table or empty state → Livewire Tailwind paginator when there is more than one page → view modal and two confirm modals.

## 4. Interactive elements

| # | Trigger | Type | Effect | Where it lived |
|---|---|---|---|---|
| I1 | Search | filter | Debounce 300ms, trim, page 1. Matches message and URL | `wire:model.live.debounce.300ms="search"` |
| I2 | View | modal | Opens the row payload. Delete from the modal uses the same confirm | `openViewById` |
| I3 | Delete | confirm | "Delete this error?" then `DeleteSystemErrorAction`. Toast "Error deleted." | `deleteError` |
| I4 | Clear all | confirm | Disabled when total is 0. Toast "No errors to clear." or "Cleared {n} error(s)." | `clearAllErrors` |

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| Rows | `SystemErrorRepository::paginate` | Search and page changes. 20 per page |

A page past the end resets to page 1. The table URL is `Str::limit` of 48 characters (`url_preview`). The modal shows the full URL. User is the formatted name, otherwise the email, otherwise "System". Preview collapses whitespace and limits to 120 characters.

## 6. Actions and backend functions

| UI action | Validation | Call | Authorization | Result |
|---|---|---|---|---|
| Load / search | search max 254, page min 1 | `paginate` | `viewAny` | Rows + paginator meta |
| Delete | EncryptedId | `DeleteSystemErrorAction` | `delete` | `{ title: "Error deleted." }` |
| Clear all | none | `ClearSystemErrorsAction` | `deleteAny` | `{ deleted, title }` |

## 7. Logic flows

**Delete**
1. The confirm stays open and locked while the request runs.
2. Success closes the confirm and, when that row is open, the view modal.
3. A missing id is 404.

**Clear all**
1. Confirm copy matches the Blade, including the retention-window sentence.
2. Success closes the confirm and the view modal and returns to page 1.

## 8. States

| State | What the user sees |
|---|---|
| First paint | Section overlay, "Loading system errors…" |
| Refetch | Table overlay |
| True empty | "No system errors recorded yet", ExclamationTriangle icon, no action |
| Filtered empty | "No matching system errors" |
| Clear all | Disabled when the total is 0 |

## 9. Out of scope

Side-by-side browser checks stay in Phase 7. The scheduled prune job is unchanged.
