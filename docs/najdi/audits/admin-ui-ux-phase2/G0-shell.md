# G0 Shell and shared

## Files changed
- `resources/js/spa/lib/admin/nav.ts` (new): `navRouteKey`, `splitDeveloperItems`, `DEVELOPER_ROUTE_KEYS`.
- `resources/js/spa/lib/admin/nav.test.ts` (new): route key, regroup by key (not label), no-op case.
- `resources/js/spa/shells/shared/SidebarNavGroups.tsx`: admin only, renders the Developer block at the end of the last labelled group.
- `resources/js/spa/lib/admin/statusTone.ts` + `statusTone.test.ts`: two statuses added.
- `resources/js/spa/styles/admin.css`: placeholder token, helper text, dialog footer on phones.
- `resources/js/spa/components/common/modal/FormModal.tsx`, `ConfirmModal.tsx`: `data-slot="modal-footer"` hook only (no visual change).
- `resources/js/spa/components/common/DataTable.tsx`: `primary` column option; sticky column `whitespace-nowrap` (admin only).
- `resources/js/spa/components/common/List.tsx` + `List.test.tsx`: `ListRow` `status` slot.
- `resources/js/spa/components/common/layout/PageHeader.tsx`: stable admin primary placement.
- `components/common/Pagination.tsx`, `StatCard.tsx`, `admin/AdminStatCard.tsx`, `CollapsibleCard.tsx`; `pages/admin/WhatsAppMessages.tsx`, `Dashboard.tsx`, `BlogPostForm.tsx` (one spot each, as requested); `lang` status keys `queued`..`not_sent`.
- `resources/js/spa/components/common/IconButton.tsx`: opt-in `busy` prop (G3's `ExercisesPage.tsx` already passes it and failed `tsc` without it).
- `lang/en/admin.php`, `lang/ar/admin.php`: `admin.shell.developer`, `admin.ui.status.current`, `admin.ui.status.highlighted`.

## Item 29 Sidebar
- The payload has no separate route key. The item `url` is the panel path, so the key is its last path segment (`whish-pay`, `seeds`). Regroup is by that key, never by label (tested with swapped labels).
- Whish Pay leaves Business and Seeds leaves System. Both go to the end of the last labelled group (System), under a small "Developer" label (`admin.shell.developer`), Whish Pay then Seeds. On the icon rail the label becomes a thin rule.
- Kept: every item, badge, active state (a group stays open when a developer item is current), tooltips, the icon rail, the footer.
- Admin panel only; Physio and Patient code paths are untouched. No route-key field was added, so there is no *needs backend* item. A dedicated `key` on the nav item would be sturdier than the URL tail, but it is not required.
- Relabel: none. New string: "Developer".
- Note: `Api/SpaShellTest` pins server group labels only; the server order is unchanged.

## Item 28 Dialogs (shared parts)
| Need | Result |
|---|---|
| Primary at the end, Cancel beside it | Already true in both modals (Cancel, then primary, then `extra`). Added `data-slot="modal-footer"`; below 640px in admin the footer buttons share the row at 44px min height. |
| Lighter placeholder | `--placeholder` token in admin (`#98a2b3` light, 50% white dark) applied to `input` and `textarea` placeholders under `:root[data-portal="admin"]`. |
| Helper text | Admin rule on `[data-slot="field-description"]`: 12px, muted, one line height. Page groups keep the hint to one plain sentence. |
| ConfirmModal "Confirm" default | Default `kit.confirm` is unchanged for Physio and Patient. `confirmLabel` already overrides it; admin pages must pass the action name. No new prop was needed. |
| Create admin hints "First name", "name@clinic.com" | Page text, owned by G1. |

## T1 / T3 / T6 support
- T1: `DataTable` column option `primary: true` (admin appearance only) gives the name column `min-w-44`. The actions column with `sticky: 'end'` already existed; it now also never wraps. The 768 icon rail was already in `AdminShell` (`tabletRail`). Pages must set `primary: true` on the name column and `sticky: 'end'` on actions.
- T3: `ListRow status={<StatusBadge .../>}` renders the badge on its own line under the meta. Pages pass it inside their `mobile` render. Default (no `status`) is unchanged.
- T6: admin `PageHeader` title block is `flex-1 basis-64` and the actions `shrink-0`, so from 640px up the actions stay at the end of the row (they no longer drop under a long subtitle at 768). Below 640 the existing full-width stack applies. Not checked in a browser (no screenshots in this phase).

## Run-together words ("Phonenumber")
Not from `admin.css` or any shared CSS: no `letter-spacing`, `word-spacing` or `text-rendering` rule applies to labels (grep over `styles/`, `ui/label`, `ui/field`, `common/Label`). In a real Chromium render of the shipped Manrope woff2 at 12px/500, "Phone number" measures 85.7px against 82.6px for "Phonenumber", so the space renders. The dev server (`localhost:8080`) was down, so the real page could not be checked. Most likely cause is the downscaled JPEG screenshots. Nothing was changed.

## Statuses
Lead stages (not_contacted, contacted, interested, follow_up_later, not_interested, subscribed), error types (csp_violation, uncaught_exception, job_failed, skipped, other_error), draft, published, active, inactive and expired already existed with the brief's tones. Added now:

| Key | Tone | Icon | Label key | Label |
|---|---|---|---|---|
| `current` | primary | CircleCheck | `admin.ui.status.current` | Current |
| `highlighted` | primary | Pin | `admin.ui.status.highlighted` | Highlighted |

Use `current` and `highlighted` for the plan cards; `active` stays success. Notification expired is `expired` (danger). Unknown error types fall back to `errorTypeStatus` (`job_failed` when the type contains "failed", `skipped`, else `other_error`).

Added on the coordinator's request (WhatsApp delivery, for G2's page): `queued` neutral (Clock), `sent` info (Send), `delivered` success (CircleCheck), `read` success (Eye), `not_sent` danger (CircleX); labels `admin.ui.status.{queued,sent,delivered,read,not_sent}` = Queued, Sent, Delivered, Read, Not sent in both lang files. `failed` already existed (danger).

Full list of status keys added by G0: `current`, `highlighted`, `queued`, `sent`, `delivered`, `read`, `not_sent`.

## Coordinator requests
1. WhatsApp statuses: done as above. `pages/admin/WhatsAppMessages.tsx` now uses `StatusBadge status={row.status} label={statusLabel(...)}` in the table and the phone row (the existing `row_statuses` wording is kept as the label; an unknown server status falls back to a neutral pill). The unused `TONE` import was removed from that file (the export stays in `whatsappMessageDisplay.ts`; its drawer and timeline still use it).
2. `Pagination look="admin"` has an opt-in `alwaysShow` (default false): the pager stays on a single page when there are rows, so rows per page stays reachable; hidden with 0 rows. `DataTable appearance="admin"` sets it automatically whenever `perPageOptions` and `onPerPage` are both passed. In `WhatsAppMessages.tsx` the pagination object was only built when `last_page > 1`; it is now built whenever `meta` exists so the pager shows. System Activity already passed it unconditionally. Other admin pages that gate `pagination` on `last_page > 1` must drop that gate to benefit.
3. 44px targets, `admin.css` only: below 1024px every native select (FilterSelect, rows per page) has `min-height: 2.75rem`; popover triggers (Combobox, the DatePicker inside DateRangeFilter; any non-icon `[data-slot="button"][aria-haspopup]`) keep 36px and get a 44px hit area through an `::after`, at all widths. At 1440 the native selects stay 36px. Not measured in a browser.
4. Whole-card control: `StatCard variant="compact"` and `AdminStatCard` have opt-in `to` (panel link) or `onClick`, plus `actionLabel` (accessible name). One stretched control over the card (never a button around the `<p>`s), hover tint and `focus-visible:shadow-focus`; not applied while loading. `pages/admin/Dashboard.tsx` "Users online" now uses `onClick={onViewOnline}` and `actionLabel`, and the hand-written `relative` wrapper and stretched `<button>` are gone. Note: Users online opens a callback, not a URL, so it is `onClick`, not `to`.
5. `CollapsibleCard` has opt-in `titleCase="sentence"` (default `upper`, unchanged). `pages/admin/BlogPostForm.tsx` More options card passes it and the `normal-case` span is gone (title is now a plain string).

## Relabels and removed duplicates
None.

## Test changes
None. Added tests: `nav.test.ts`, one in `statusTone.test.ts`, one in `List.test.tsx`.

## Needs backend
- None required. Optional: a `key` field on each shell nav item.

## Needs from another group
- G1/G2/G3: set `primary: true` on name columns and `sticky: 'end'` on action columns; pass `status` to `ListRow` in `mobile` renders.
- G3: `IconButton` now accepts `busy` (already used in `pages/shared/exercises/ExercisesPage.tsx`).

## Skipped
- No dialog prop for the footer order (already correct), no `ConfirmModal` guard against a missing `confirmLabel`.

## Results
- `npx vitest run --config vitest.config.ts resources/js/spa/components resources/js/spa/shells resources/js/spa/lib`: 926 passed, 1 failed (`lib/i18n/messages.test.ts`, the known `booking` group failure). After the later `IconButton` edit, the touched areas (components/common/admin, List, DataTable, lib/admin, shells) re-ran green: 134 passed.
- Final re-run of components, shells, lib/admin and the three touched pages: 118 files, 643 tests passed (one unrelated sonner timer error in `Toaster.test.tsx` teardown, a test that passed in the first run). Earlier full run: only the known `messages.test.ts` failure.
- `npx tsc --noEmit`: only the known errors remain (`lib/api/physio/exercises.ts` x2, `lib/booking/mobile.test.ts`, `pages/physio/settings/LocationFormModal.tsx`). The `ExercisesPage.tsx` `busy` error is gone.
- `php -l` on both lang files: no syntax errors. `i18n:export` re-run.
