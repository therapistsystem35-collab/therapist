# Patient · Notifications (shared Notifications page)

| | |
|---|---|
| Tracker id | P2 (same page reused by Physio **F1** and Admin **A2**) |
| URL | `/patient-dashboard/notifications` (also `/physio-dashboard/notifications`, `/admin-dashboard/notifications`) |
| Page class | `app/Filament/Patient/Pages/Notifications.php` → extends `app/Filament/Shared/Pages/BaseNotificationsPage.php` |
| Main view | `resources/views/filament/shared/pages/notifications.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, `play` @ 7ece837c |

> One React page component serves all three panels. Panel differences are listed in §10. Admin-only **Broadcast** (header button + modal `filament/admin/pages/partials/broadcast-notification-modal.blade.php`) is documented in the Admin spec A2.

---

## 1. Route and access

- **URL:** slug `notifications` in every panel.
- **Guards:** base `mount()` requires a logged-in user. Patient subclass: `abort_unless(isPatient)`, nav sort 5, no group. Physio subclass: `RequiresActiveTherapistSubscription`, group Account, sort 910. Admin subclass: System group, sort 34.
- **Tenant scoping:** every query is scoped to `auth()->id()` (`NotificationRepository`: `user_id` or `to_user_id` = me). Opening a notification that isn't mine → `AuthorizationException`.
- **Title:** "Notifications". No Filament heading/subheading (`getHeading()` = null). Admin shows an `x-ui.admin-page-header` ("Notifications" / panel subtitle); Patient and Physio show no header.
- Panel subtitles (`getPanelSubtitleProperty`): physio "Alerts, updates, and activity for your practice." · admin "Platform alerts and system activity across TheraLink." · patient "Your notifications and activity updates."

## 2. Source files

| Kind | File | Role |
|---|---|---|
| Base class | `app/Filament/Shared/Pages/BaseNotificationsPage.php` | filters, paging, selection, actions |
| Panel classes | `app/Filament/{Patient,Physio,Admin}/Pages/Notifications.php` | access + nav |
| View | `filament/shared/pages/notifications.blade.php` | page, stores, confirm modals |
| Partials | `filament/shared/pages/partials/notifications-controls.blade.php` (search, filters dropdown, bulk actions), `notification-item.blade.php` (row), `notification-detail-modal.blade.php` (detail) | |
| Admin only | `filament/admin/pages/partials/broadcast-notification-modal.blade.php` | see A2 |
| Components | `x-filament-panels::page`, `x-ui.admin-page-header` (admin), `x-confirm-modal` ×2 (+1 admin), `x-form-modal` (detail), `x-loading.busy-button`, `x-ui.empty-state`, `x-ui.pagination-footer`, `x-ui.icon` (megaphone, check, trash, x-mark, bell, download, exclamation-triangle, chevron-right), Heroicons magnifying-glass, x-mark, adjustments-horizontal | |
| CSS | `css/filament/shared/notifications.css`; `css/filament/form-modal.css` pushed on Patient/Admin (Physio already has it from the registry) | |
| Alpine stores | `notifModals` { deleteConfirmOpen, deleteConfirming, markAllConfirmOpen, markAllConfirming, detailModalOpen, broadcastModalOpen, broadcastConfirmOpen, broadcastSubmitting }, `notifUi` { filtersOpen } — kept in stores so Livewire re-renders don't close them | React: local state in the page |

## 3. Layout structure

```
div.notif-page.fi-not-prose
└ div.notif-page__inner
  ├ [admin] x-ui.admin-page-header + actions slot div.notif-broadcast-header-actions > button.tm-btn.tm-btn--compact.tm-btn--secondary (megaphone) "Broadcast"
  ├ section.notif-controls.notif-card aria-label="Search, filter, and notification actions"
  │ └ div.notif-controls__row
  │   ├ div.notif-controls__left
  │   │ ├ div.notif-controls__search > .notif-controls__search-field > icon + input#notif-search-input[type=search] "Search notifications…" + [button.notif-controls__search-clear ×]
  │   │ └ div.notif-controls__filter > button.notif-controls__filter-trigger (adjustments icon, .notif-controls__filter-dot when filters active)
  │   │     div#notif-filters-panel.notif-controls__dropdown (scale/opacity transition)
  │   │       .notif-toolbar__groups > 2 × .notif-toolbar__group: label "Type" / "Period" + .notif-period-pills > button[.is-active] (+ span.notif-pill-badge[--unread] count)
  │   │       [custom] .notif-toolbar__custom > .notif-custom-dates (From/To date inputs) + button.notif-date-clear "Clear range"
  │   │       [period ≠ all_time and 0 results] p.notif-date-empty-hint "No notifications in this period."
  │   └ div.notif-controls__actions
  │       button "Mark read" (check icon; disabled + aria-hidden when nothing selected)
  │       [selection] span.notif-controls__selection-count · button.tm-btn--danger "Delete" (trash) · button.tm-btn--ghost "Cancel"
  │       [global unread > 0] button[data-notifications-mark-all-read] "Mark all as read"
  │   [search length = 1] p.notif-controls__search-hint "Type at least 2 characters to search"
  ├ section.notif-inbox aria-label="Notification inbox"
  │   [unread security alerts on this page] .notif-section-label "Security alerts" + .notif-list.notif-card > rows
  │   per date group (TODAY / THIS WEEK / EARLIER): .notif-section-label + .notif-list.notif-card
  │     (first group) .notif-select-all-row > label.notif-checkbox.notif-checkbox--select-all + label "Select all {n} notifications" | "All {n} selected"
  │     row × n (see below)
  │   or x-ui.empty-state "No notifications yet" / "Notifications will appear here when there is activity on your account." (icon slot: ui.icon bell)
  ├ [total > 0] div.notif-pagination-wrap > x-ui.pagination-footer (per page 50, label "notifications")
  ├ x-confirm-modal "Mark all as read?"
  ├ x-confirm-modal "Delete notifications?"
  ├ notification-detail-modal (x-form-modal)
  └ [admin] broadcast modal
```

**Row** (`notification-item`): `div.notif-item[.unread][.selected][.notif-item--export-ready|--export-failed]` role=button tabindex=0 aria-label="Unread notification: {title}" →
`div.notif-item__controls` (checkbox `label.notif-checkbox > input + span.notif-checkbox__box`) · `span.notif-item__from` (sender) · `div.notif-item__main` > `span.notif-item__subject` ([type icon download / exclamation-triangle for export ready/failed] + title) + `span.notif-item__sep` "—" + `span.notif-item__preview` · `time.notif-item__date` · `span.notif-item__trail` (chevron-right).
Date label: today → `g:i A`; this year → `M j`; older → `M j, Y`; title attr `M d, Y g:i A`.
Sender: "TheraLink" for system notifications, else sender's full name, else type label (`NotificationPresenter::senderName`).

## 4. Interactive elements

| # | Trigger | Type | What opens or changes | File:line | Alpine / Livewire |
|---|---|---|---|---|---|
| I1 | search input | search | filters list (≥2 chars; 300 ms debounce); resets page + selection | controls:34 | Livewire `search` |
| I2 | × in search | button | clears search | controls:43 | `$set('search','')` |
| I3 | filter icon | dropdown | opens filters panel; closes on outside click / Esc | controls:56,70,78,79 | Alpine store `notifUi.filtersOpen` |
| I4 | Type pills All / Unread / System / Activity (with counts) | filter (tabs) | `setTab(key)` | controls:90 | Livewire |
| I5 | Period pills Today / This Week / This Month / All Time / Custom | filter | `setDateRange(key)`; Custom shows date inputs | controls:113 | Livewire |
| I6 | From / To dates | filter | `customFrom` / `customTo` live | controls:132,141 | Livewire |
| I7 | "Clear range" | button | back to All Time | controls:149 | `clearDateRange()` |
| I8 | "Mark read" | bulk action | marks selected (or all filtered when select-all) read | controls:169 | `bulkMarkAsRead()` |
| I9 | "Delete" | opens confirm modal | | controls:188 | Alpine store `deleteConfirmOpen` |
| I10 | "Cancel" (selection) | button | clears selection | controls:196 | `cancelSelection()` |
| I11 | "Mark all as read" | opens confirm modal | | controls:207 | Alpine store `markAllConfirmOpen` |
| I12 | Select-all row / checkbox | toggle | select all rows on the page (label shows filtered total) | view:155,159 | `$toggle('selectAll')` / `selectAll` live |
| I13 | Row checkbox | toggle | `selectedIds` live (click doesn't open row) | item:43 | Livewire |
| I14 | Row click / Enter | opens detail modal **or** downloads | see A5 | item:35 | `openNotificationDetail(id)` |
| I15 | Detail modal Close / × / Esc / overlay | close | | detail:49 | Alpine `closeNotificationDetailModal()` → `$wire.closeNotificationDetail()` |
| I16 | Detail "Download" link | link | opens `metadata.action_url` in a new tab (only when not expired) | detail | native |
| I17 | Mark-all modal Cancel / "Mark all as read" | confirm | `markAllAsRead()` (busy "Marking…") | view:233,241 | Alpine + Livewire |
| I18 | Delete modal Cancel / "Delete" | confirm | `bulkDelete()` (busy "Deleting…") | view:283,291 | Alpine + Livewire |
| I19 | Pagination "← Prev" / "Next →" | pagination | `gotoPage(n)` | pagination-footer | Livewire |
| I20 | [admin] "Broadcast" | form modal | see A2 | view:113 | Alpine store |

**Browser events**
- `open-notification-detail` (Livewire → window) → open detail modal.
- `download-notification-export {url}` (Livewire → window) → `window.__theralinkOpenExportUrl(url)` or hidden iframe download.
- `refresh-sidebar` (Livewire) → nav badge refresh.
- `notification-inbox-updated` (from realtime JS) → page refetch (`#[On]`).
- Body scroll locked while any modal is open (`x-effect`).

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| rows (50/page) | `NotificationService::listForUser(me, NotificationFilterData{tab, dateRange, customFrom, customTo, search, limit 50, offset})` → `NotificationRepository` ordered by `created_at desc, id desc` | every render |
| total for filters | `countFiltered(me, filters)` | render |
| tab counts | `countsByTab(me, filters with tab=all)` → `{total, unread, system, activity}` (one SQL with SUM CASE) | render |
| global unread | `unreadCount(me)` (cached: `NotificationUnreadCountCache`) | render |
| detail | `findForUser(viewingId, me)` | when open |

Filter rules (`NotificationRepository`):
- tab `unread` → unread scope (`read_at` null or status `unread`); `system` → type in all `SystemNotificationType` values + `security`; `activity` → everything else.
- date `today`; `this_week` = last 7 days incl. today; `this_month` = month start → now; `custom` = from start-of-day / to end-of-day (either optional).
- search (≥2 chars) → `title` / `message` / `body` ILIKE.
Grouping (in page): unread `security` rows on the current page are pinned under "Security alerts"; the rest grouped TODAY / THIS WEEK (Carbon `isCurrentWeek`) / EARLIER.

## 6. Actions and backend functions

| # | UI action | Method | Service | Side effects | Result in UI |
|---|---|---|---|---|---|
| A1 | change tab / period / custom dates / search | `setTab`, `setDateRange`, `updatedCustomFrom/To`, `clearDateRange`, `updatedSearch` | — | resets to page 1, clears selection; picking a non-custom period clears custom dates | list refresh |
| A2 | page | `gotoPage(n)` (`nextPage`/`prevPage`) | — | clamps to last page, clears selection | |
| A3 | select | `updatedSelectAll`, `updatedSelectedIds` | — | select-all = all ids on **this page**; becomes true when every row is ticked | |
| A4 | mark one read | `markAsRead(id)` (not wired in the view directly; used by open) | `NotificationService::markAsRead(id, me)` | `refresh-sidebar` | |
| A5 | open row | `openNotificationDetail(id)` | `findForUser` (else `AuthorizationException`); if unread → `markAsRead`; `ExportReadyDownloadGate::actionUrl()` = type `export_ready` with a non-expired `metadata.action_url` | `refresh-sidebar`; if a download URL exists → dispatch `download-notification-export {url}` and **no modal**; else dispatch `open-notification-detail` | modal or file download |
| A6 | Mark all as read (confirm) | `markAllAsRead()` | `markAllAsRead(me)` (all, ignores filters) | `refresh-sidebar` | modal closes, list refresh |
| A7 | Mark read (bulk) | `bulkMarkAsRead()` | select-all → `markAllAsReadFiltered(me, filters)`; else `markAsRead` per id | `refresh-sidebar` | selection cleared |
| A8 | Delete (confirm) | `bulkDelete()` | select-all → `deleteAllFiltered(me, filters)` (every filtered row, not just the page); else `bulkDelete(ids, me)` | `refresh-sidebar`, back to page 1 | modal closes |
| A9 | Cancel selection | `cancelSelection()` | — | | |
| A10 | Close detail | `closeNotificationDetail()` | — | | |
| A11 | realtime push | `#[On('notification-inbox-updated')] onNotificationInboxUpdated()` | — | `refresh-sidebar` | list/counts refresh |

No toasts on this page (except admin broadcast).

## 7. Logic flows

**Flow 1 — read a notification:** click row → server marks read + badge drops → detail modal: title, subtitle `M d, Y · g:i A`, "Message" section (`div.notif-detail-message`, or "No additional message provided."), Close (+ Download when an action URL is valid). Expired export → warning "This download link has expired. Please request a new export."
**Flow 2 — export ready:** click an "export ready" row with a valid link → file downloads directly, no modal.
**Flow 3 — clean up:** tick rows (or select all) → Delete → confirm "Delete notifications?" / "This action cannot be undone." / "Are you sure you want to permanently delete **{n}** notification(s)?" (select-all shows the filtered total) → Delete.
**Flow 4 — mark everything read:** "Mark all as read" (only visible when global unread > 0) → confirm "Mark all as read?" / "All {n} unread notifications will be marked as read." / "This will mark all **{n}** unread notification(s) as read. This cannot be undone." → confirm.

## 8. States

| State | When | What is shown |
|---|---|---|
| Empty | no rows and no pinned alerts | empty-state "No notifications yet" (same copy for filtered/unfiltered — note §12) |
| Filtered empty period | period ≠ All Time and total 0 | hint inside the dropdown "No notifications in this period." |
| Search too short | 1 character | "Type at least 2 characters to search" |
| Filters active | tab ≠ all or period ≠ all_time | dot on the filter button |
| Selection | ≥1 selected | count "{n} selected" / "All {n} selected", Delete + Cancel visible, "Mark read" enabled |
| Busy | confirm actions | busy-button labels, modal locked |
| Row tones | unread / selected or currently viewed / export ready / export failed | `.unread`, `.selected`, `--export-ready`, `--export-failed` |

## 9. Realtime and polling

Echo inbox event → realtime JS dispatches `notification-inbox-updated` (only when on a `/notifications` page) → `onNotificationInboxUpdated()`; plus toast + badge handled globally (`_shared/scripts.md` §3). React: invalidate the notifications queries on the inbox event.

## 10. Rules and edge cases / panel differences

| | Patient | Physio | Admin |
|---|---|---|---|
| Page header | none | none | `admin-page-header` + Broadcast |
| `form-modal.css` push | yes | no (registry) | yes |
| Activity stat meta (unused in view) | "Account updates" | "Practice updates" | "Practice updates" |
| Access | patient | physio + subscription gating | admin |

- Per page = 50 (`PER_PAGE`).
- "Select all" bulk delete/mark affects **all filtered** rows, not only the visible page.
- Security alerts pinned only when unread and on the current page.

## 11. React mapping

| Method | Path | Request | Response | Calls |
|---|---|---|---|---|
| GET | `/api/me/notifications` | `tab, range, from, to, search, page` | `{ rows: [{id, title, preview, from, type, unread, createdAt, dateLabel}], total, page, lastPage, counts: {total, unread, system, activity}, globalUnread }` | §5 |
| GET | `/api/me/notifications/{id}` | — | `{ notification, downloadUrl|null, actionUrl, actionExpired }` (marks read) | A5 |
| POST | `/api/me/notifications/read` | `{ ids? , allFiltered?: filters }` | 204 | A7 |
| POST | `/api/me/notifications/read-all` | — | 204 | A6 |
| DELETE | `/api/me/notifications` | `{ ids? , allFiltered?: filters }` | 204 | A8 |
| GET | `/api/me/notifications/unread-count` | — | `{count}` | nav badge |

Components: `PageFrame`, `AdminPageHeader` (admin), `ConfirmModal` ×2, `FormModal` (detail), `BusyLabel`, `EmptyState`, `PaginationFooter`, `UiIcon`. New: `NotificationsPage` (shared), `NotificationControls`, `NotificationRow`, `NotificationDetailModal`.
CSS: `shared/notifications.css` (+ `form-modal.css` where the panel doesn't load it).
After any mutation: invalidate the unread-count query (replaces `refresh-sidebar`).

## 12. Open questions

- The empty state uses the same copy for "no notifications at all" and "nothing matches the filters", which goes against the empty-state rule (different copy when filtered). Keep parity now; fix later.
