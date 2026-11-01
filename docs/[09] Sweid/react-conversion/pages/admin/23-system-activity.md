# Admin · System activity

| | |
|---|---|
| Tracker id | A23 |
| URL | `/admin-dashboard/system-activity` |
| Page class | `app/Filament/Admin/Pages/SystemActivity.php` |
| Main view | `resources/views/filament/admin/pages/system-activity.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

While `REACT_PREVIEW` is on and the request is the Filament admin URL, `mount()` redirects to `/next/admin-dashboard/system-activity`.

## 1. Route and access

- **URL:** `/admin-dashboard/system-activity`. Filters are not written to the query string.
- **Guards:** admin panel middleware. The Filament page has no policy of its own. A therapist receives 403 from `EnsureUserIsAdmin`.
- **Title:** "System Activity". Filament heading and subheading are null.
- **API:** `GET /api/admin/system-activity`. Row ids and actor user ids are EncryptedId strings. `all`, `system`, and `patient` stay plain actor values. The cursor token stays the opaque Laravel cursor. `created_at` is not returned.

## 2. Source files

| Kind | File |
|---|---|
| Page | `SystemActivity.php`, `system-activity.blade.php`, `partials/system-activity-details-modal.blade.php` |
| Components | `system-activity-event`, `system-activity-actor-filter` |
| Domain | `SystemActivityAdminService::paginate`, `actionOptions`, `actorOptions`, `entityTypeOptions`, `panelCategoryOptions` |
| Payload | `SystemActivityDetailsPayload::fromPresentedRow` plus `time_ago`, `time_exact`, `time_iso` |
| React | `resources/js/spa/pages/admin/SystemActivity.tsx` |
| API | `AdminSystemActivityController` |
| CSS | page `system-activity.css`. Bundles PCD + form modal (`SystemActivity`) |

Actor options are cached for 60 seconds at `audit_logs:actors`.

## 3. Layout

`PageFrame` → `.system-activity-page` → admin page header → filter toolbar (search, panel pills, actor combobox, action and entity `<details>`, date pills) → feed heading (Newest first, per page 100/200/500) → table or empty state → cursor pagination → details modal.

## 4. Interactive elements

| # | Trigger | Type | Effect | Where it lived |
|---|---|---|---|---|
| I1 | Search | filter | Debounce 300ms, trim, reset the cursor | `wire:model.live.debounce.300ms="search"` |
| I2 | Panel pills | filter | Immediate. An action that is not in the new panel list falls back to all | `selectPanelCategory` |
| I3 | Actor combobox | filter | Search the full list. Values are `all`, `system`, `patient`, or an EncryptedId | `system-activity-actor-filter` |
| I4 | Action / entity | filter | Client filters the option lists (first 12, or the first 12 matches). Choosing one clears the search and resets the cursor | `filterOptions` |
| I5 | Date pills | filter | `all`, `24h`, `7d`, `30d` apply immediately and clear the custom range | `setDatePreset` |
| I6 | Custom | filter | Shows From / To. It does not filter until Apply | `$set('datePreset', 'custom')` |
| I7 | Apply | filter | Both dates required. Inverted range toasts "Invalid date range" and clears the inputs | `applyFilters` |
| I8 | Clear dates | filter | Back to All time | `clearDateRange` |
| I9 | Clear filters | filter | Shown only while a filter is active. Custom alone is not active until both dates are applied | `hasActiveFilters` |
| I10 | Per page | filter | 100, 200, or 500. Resets the cursor and scrolls the feed to the top | `updatedPerPage` |
| I11 | Previous / Next | pagination | Cursor, not page numbers. The client keeps the row offset | `goToPreviousActivityPage` / `goToNextActivityPage` |
| I12 | View details | modal | Opens from the row already loaded. Close stays in the body | details modal |

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| Rows | `SystemActivityAdminService::paginate` | Every filter or cursor change |
| Options | panel, action, actor, and entity lists | Same request. Actions follow the selected panel |

A stale or empty cursor falls back to the first page (`meta.fell_back`). An unknown panel, action, entity, or actor becomes `all`. An unknown per-page becomes 100.

## 6. Actions and backend functions

| UI action | Validation | Call | Authorization | Result |
|---|---|---|---|---|
| Load / filter | search max 254, dates `Y-m-d`, per_page 100/200/500 | `paginate` | admin middleware | Rows, cursors, options |

There is no write endpoint. The details modal does not refetch.

## 7. Logic flows

**Custom range**
1. Choosing Custom only reveals the inputs.
2. Apply is disabled until both dates are set.
3. From after To toasts "Invalid date range" / "From date must be on or before To date." and does not request.
4. A valid Apply sends `date_preset=custom` with both dates and resets the cursor.

**Feed**
1. Row number is the client offset plus the index, formatted with thousands separators.
2. Relative time and the `M j, g:i A` line are computed in PHP from the `Y-m-d H:i` timestamp.
3. The event icon follows the same category rules as `system-activity-event`. The details header icon stays the clipboard icon.

## 8. States

| State | What the user sees |
|---|---|
| First paint | Section overlay, "Loading activity…" |
| Refetch | "Updating activity…" |
| True empty | "No activity recorded yet" |
| Filtered empty | "No activity matches your filters" and a Clear filters action (the Blade includes this action) |
| More pages | "more available", Previous disabled on the first page |

## 9. Out of scope

Side-by-side browser checks stay in Phase 7. Exports are not part of this page.
