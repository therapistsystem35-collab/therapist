# Sidebar Unread Notification Badge - Phase 1 Recon

**Date:** 2026-07-28  
**Scope:** Read-only recon for a live unread-count badge on the Notifications sidebar item across Admin, Physio, and Patient Filament panels. No implementation, migrations, commits, or `.env` changes.

## Executive Findings

1. The Notifications domain already has the right high-level service/repository surface for Phase 2: `INotificationService::unreadCount(int $userId): int` and `countUnread(int $userId): int` both exist and route to `NotificationRepository` (`app/Domains/Notifications/Interface/Services/INotificationService.php:18,37`, `app/Domains/Notifications/Services/NotificationService.php:35,78`, `app/Domains/Notifications/Repositories/NotificationRepository.php:53,109`).
2. `BaseNotificationsPage` already dispatches `refresh-sidebar` after single-read, detail-open read, mark-all-read, bulk-read, and delete actions (`app/Filament/Shared/Pages/BaseNotificationsPage.php:202-232,276-332`). This is the existing instant-decrement hook Phase 2 should reuse.
3. The three Notifications nav entries are auto-discovered Filament `Page` classes, not manually registered `NavigationItem`s. Admin has a manual `Logs` item only (`app/Providers/Filament/AdminPanelProvider.php:65`); Notifications is discovered in all panels.
4. Patient uses stock Filament sidebar rendering, but Admin and Physio use a custom LaralCN sidebar partial. That custom partial currently renders label/icon/active state only and does not call `NavigationItem::getBadge()` or render a badge (`resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php:61-78,99-116`). This is likely the main Phase 2 UI integration point for Admin/Physio.
5. Existing export polling precedent is `wire:poll.3s.keep-alive="refreshExportStatus"` on the admin therapist details export wrapper (`resources/views/filament/admin/TherapistPage/therapist-details.blade.php:386-388`). It is not `visible`, not lazy, and currently never stops while the page is mounted; use carefully as a precedent, not blindly.
6. There is no `(user_id, read_at)` or `(to_user_id, read_at)` index on `notifications`. Existing indexes are `(to_user_id, status)` and `(from_user_id, to_user_id)` only (`database/migrations/2026_04_29_000004_create_notifications_table.php:27-28`). Phase 2 should add/plan an index before polling counts frequently.
7. Guardian scoping is ambiguous: `BaseNotificationsPage` and its nav badge use only `auth()->id()`, while Patient portal pages such as Reports explicitly include guardian-linked wards. Product decision needed before making the Patient badge include only the logged-in guardian's rows or also ward patient rows.

## 1. Notification Model and Query Surface

### Model and columns

`App\Domains\Notifications\Models\Notification` (`app/Domains/Notifications/Models/Notification.php`) confirms:

- Fillable includes `from_user_id`, `to_user_id`, `user_id`, `type`, `title`, `message`, `body`, `read_at`, `severity`, `status`, and `metadata` (`Notification.php:30-41`).
- Casts include `read_at => datetime` and `metadata => array` (`Notification.php:44-47`).
- Relationships exist for `user()`, `fromUser()`, and `toUser()` (`Notification.php:49-62`).
- `scopeUnread()` currently means `read_at IS NULL OR status = 'unread'` (`Notification.php:64-70`), which is broader than the Phase 2 requirement's strict `notifications.read_at IS NULL`.
- `isUnread()` returns false if `read_at` is non-null, otherwise true when `status` is `unread` or null (`Notification.php:84-91`).
- `recipientUserId()` falls back from `user_id` to `to_user_id` (`Notification.php:122-125`).

Migration state:

- Base table has nullable `user_id`, required `from_user_id`, required `to_user_id`, `read_at`, `severity`, and `status` (`database/migrations/2026_04_29_000004_create_notifications_table.php:15-24`).
- `metadata` is added later as nullable JSON (`database/migrations/2026_07_15_100002_add_metadata_to_notifications_table.php:13-15`).

### Service and repository

Existing classes:

- Interface: `App\Domains\Notifications\Interface\Services\INotificationService`.
- Service: `App\Domains\Notifications\Services\NotificationService`.
- Interface: `App\Domains\Notifications\Interface\Repositories\INotificationRepository`.
- Repository: `App\Domains\Notifications\Repositories\NotificationRepository`.
- Binding: `NotificationServiceProvider` binds `INotificationRepository` to `NotificationRepository`, singletons `NotificationRouter`, and binds `INotificationService` to `NotificationService` (`app/Domains/Notifications/Providers/NotificationServiceProvider.php:18-22`).

Unread-count methods already exist:

- `INotificationService::countUnread(int $userId): int` and `::unreadCount(int $userId): int` (`INotificationService.php:18,37`).
- `NotificationService::countUnread()` delegates to repository `countUnread()`, and `NotificationService::unreadCount()` delegates to repository `unreadCount()` (`NotificationService.php:35-38,78-81`).
- `NotificationRepository::countUnread()` delegates to `unreadCount()` (`NotificationRepository.php:53-56`).
- `NotificationRepository::unreadCount()` uses `baseQueryForUser($userId)->unread()->count()` (`NotificationRepository.php:109-113`).

Important query detail:

- `baseQueryForUser(int $userId)` scopes to `(user_id = $userId OR to_user_id = $userId)` (`NotificationRepository.php:223-228`). This matters because some direct-created patient notifications set `to_user_id` but not `user_id`.
- `NotificationRepository::create()` writes both `to_user_id` and `user_id` to the recipient (`NotificationRepository.php:21-32`).
- Some existing code bypasses the repository and creates notifications directly, including `NotifyPatientTherapistLinkedAction` (`app/Domains/PatientPortal/Actions/NotifyPatientTherapistLinkedAction.php:29-36`), login/device/security paths, and subscription-expiry command paths. Those may not populate `user_id` consistently.

DDD concern to flag for Phase 2:

- `markAllAsReadFiltered()` and `deleteAllFiltered()` use only `where('user_id', $userId)`, not `baseQueryForUser()` (`NotificationRepository.php:195-216`). This is not the badge count itself, but it means some direct-created `to_user_id`-only rows may be counted/listed yet missed by filtered bulk operations.
- For the badge requirement, avoid inline queries in Filament/Livewire. The existing DDD-compliant route is a Service method, but the method's semantics currently include `status = unread`; if the requirement is strictly `read_at IS NULL`, Phase 2 should either adjust/add a repository method that counts strict unread-by-read-at, or explicitly accept the current broader semantics.

## 2. BaseNotificationsPage

Shared base class:

- `App\Filament\Shared\Pages\BaseNotificationsPage` (`app/Filament/Shared/Pages/BaseNotificationsPage.php`).
- Used by all three panel pages:
  - `App\Filament\Admin\Pages\Notifications` (`app/Filament/Admin/Pages/Notifications.php:11`).
  - `App\Filament\Physio\Pages\Notifications` (`app/Filament/Physio/Pages/Notifications.php:12`).
  - `App\Filament\Patient\Pages\Notifications` (`app/Filament/Patient/Pages/Notifications.php:11`).

How it queries:

- `mount()` only asserts an authenticated user (`BaseNotificationsPage.php:41-43`).
- `getNotificationsProperty()` calls `INotificationService::listForUser((int) auth()->id(), NotificationFilterData(...))` (`BaseNotificationsPage.php:45-61`).
- `getTotalFilteredCountProperty()` calls `INotificationService::countFiltered((int) auth()->id(), filters)` (`BaseNotificationsPage.php:64-76`).
- `getTabCountsProperty()` calls `INotificationService::countsByTab((int) auth()->id(), filters)` (`BaseNotificationsPage.php:98-110`).
- `getGlobalUnreadCountProperty()` calls `INotificationService::unreadCount((int) auth()->id())` (`BaseNotificationsPage.php:123-126`).
- `getNavigationBadge()` already exists and calls `INotificationService::unreadCount((int) $user->id)`, returning a string only when count > 0 (`BaseNotificationsPage.php:384-395`), with `danger` color (`BaseNotificationsPage.php:398-401`).

Read/delete actions:

- `markAsRead(int $id)` calls `INotificationService::markAsRead($id, auth()->id())`, refreshes computed state, then dispatches sidebar refresh (`BaseNotificationsPage.php:202-207`).
- `openNotificationDetail(int $id)` loads through `INotificationService::findForUser()`, marks unread notifications read through `INotificationService::markAsRead()`, refreshes state, dispatches sidebar refresh, then opens the detail modal (`BaseNotificationsPage.php:209-225`).
- `markAllAsRead()` calls `INotificationService::markAllAsRead(auth()->id())`, clears selection, refreshes state, dispatches sidebar refresh (`BaseNotificationsPage.php:276-283`).
- `bulkMarkAsRead()` calls `INotificationService::markAllAsReadFiltered()` when `selectAll` is true, otherwise loops selected ids through `INotificationService::markAsRead()`; then clears selection, refreshes state, dispatches sidebar refresh (`BaseNotificationsPage.php:311-333`).
- `bulkDelete()` similarly uses service methods, not direct model deletion from the page (`BaseNotificationsPage.php:286-309`).

Existing event hook:

- `refreshSidebarBadge()` dispatches Livewire event `refresh-sidebar` (`BaseNotificationsPage.php:232-235`).
- Comment says "Sidebar nav badge is a separate Livewire component"; current stock Filament sidebar is Livewire, and Admin/Physio custom shells are rendered from `Filament::getNavigation()`.

Legacy/unused-looking concern:

- `App\Filament\Concerns\InteractsWithNotificationInbox` also exposes read actions and `getNavigationBadge()` (`app/Filament/Concerns/InteractsWithNotificationInbox.php:82-90,165,216-229`), but the active three panel pages extend `BaseNotificationsPage`; they do not use this trait.

## 3. Panel Providers and Nav Registration

### Admin

- Provider: `App\Providers\Filament\AdminPanelProvider`.
- Manual nav item only for Logs: `->navigationItems(LogsAccess::getNavigationItems())` (`app/Providers/Filament/AdminPanelProvider.php:65`), implemented in `App\Filament\Admin\Navigation\LogsAccess`.
- Notifications page is auto-discovered: `->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')` (`AdminPanelProvider.php:67`).
- `App\Filament\Admin\Pages\Notifications` sets icon `heroicon-o-bell`, sort `33`, group `System`, slug `notifications` (`app/Filament/Admin/Pages/Notifications.php:11-21`).
- Admin disables stock navigation with `->navigation(false)` and renders a custom LaralCN shell via layout hooks (`AdminPanelProvider.php:42,109-110`).
- Admin custom shell gets `$navGroups = Filament::getNavigation()` (`resources/views/filament/admin/laralcn/shell-open.blade.php:17`) and includes the shared custom sidebar groups partial (`shell-open.blade.php:82`).

### Physio

- Provider: `App\Providers\Filament\PhysioPanelProvider`.
- No manual Notifications nav item.
- Notifications page is auto-discovered by `->discoverPages(in: app_path('Filament/Physio/Pages'), for: 'App\Filament\Physio\Pages')` (`app/Providers/Filament/PhysioPanelProvider.php:87`).
- `App\Filament\Physio\Pages\Notifications` sets icon `heroicon-o-bell`, sort `90`, group `System`, slug `notifications`, and uses `RequiresActiveTherapistSubscription` (`app/Filament/Physio/Pages/Notifications.php:12-24`).
- Physio also disables stock navigation with `->navigation(false)` and renders the custom LaralCN shell via layout hooks (`PhysioPanelProvider.php:57,184-185`).
- Physio custom shell gets `$navGroups = Filament::getNavigation()` (`resources/views/filament/physio/laralcn/shell-open.blade.php:19`) and includes the same custom nav partial (`shell-open.blade.php:92`).

### Patient

- Provider: `App\Providers\Filament\PatientPanelProvider`.
- No manual Notifications nav item.
- Notifications page is auto-discovered with `->discoverPages(in: app_path('Filament/Patient/Pages'), for: 'App\Filament\Patient\Pages')` (`app/Providers/Filament/PatientPanelProvider.php:49-52`).
- `App\Filament\Patient\Pages\Notifications` sets icon `heroicon-o-bell`, sort `5`, no group, slug `notifications`, and `mount()` adds `auth()->user()?->isPatient()` guard (`app/Filament/Patient/Pages/Notifications.php:11-25`).
- Patient does not call `->navigation(false)`, so it uses the stock Filament sidebar. The overridden stock sidebar reads `filament()->getNavigation()` (`resources/views/vendor/filament-panels/livewire/sidebar.blade.php:3`) and renders Filament sidebar groups (`sidebar.blade.php:109-126`). The copied `topbar` view demonstrates normal Filament nav badge usage via `$item->getBadge()` and `$item->getBadgeColor($itemBadge)` (`resources/views/vendor/filament-panels/livewire/topbar.blade.php:168-180,199-213`).

### Custom sidebar badge gap

`resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php` currently pulls:

- `$label = $item->getLabel()` (`sidebar-nav-groups.blade.php:61,99`).
- `$isActive = $item->isActive()` (`sidebar-nav-groups.blade.php:62,100`).
- `$icon = $item->getIcon()` (`sidebar-nav-groups.blade.php:63,101`).

It does not call `$item->getBadge()`, `$item->getBadgeColor()`, or `$item->getBadgeTooltip()`, and it does not render the existing LaralCN badge component (`resources/views/components/laralcn/sidebar/menu-badge.blade.php`). Phase 2 likely needs to add badge rendering there for Admin/Physio, and confirm Patient stock Filament already displays the page badge.

## 4. Existing Polling Precedent

Current export progress implementation:

- View: `resources/views/filament/admin/TherapistPage/therapist-details.blade.php`.
- Directive: `wire:poll.3s.keep-alive="refreshExportStatus"` on `<div class="therapist-details__export-action">` (`therapist-details.blade.php:386-388`).
- Pending branch shows queued state with indeterminate progress (`therapist-details.blade.php:406-414`).
- Generating branch shows percent/current step/patient counters/ETA (`therapist-details.blade.php:415-437`).
- Livewire method: `App\Filament\Admin\Pages\Therapist\TherapistDetails::refreshExportStatus()` (`app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1558-1584`).
- It reads the latest `TherapistExportRequest` directly from the DB every tick, copies status/progress/current step/patient counters/timestamps into public properties, and computes ETA (`TherapistDetails.php:1558-1584,1591-1609`).

House style observations:

- Interval used today is 3 seconds, not 15 seconds.
- Existing directive uses `.keep-alive`, not `.visible`.
- Existing directive is not lazy-loaded and is not gated by status; it remains active whenever the page is mounted. This was already flagged in `docs/najdi/audits/task-export-flow-recon-2026-07-28.md:103-114`.
- For notification badges, a 15 second interval would be materially lighter than the export precedent. If using polling in a sidebar component, prefer a scoped count method and avoid an always-on 3 second DB hit.
- No `wire:poll.visible` convention was found in first-party code. `rg` found `wire:poll` only in the export progress UI.

## 5. DB Indexing

Existing `notifications` indexes:

- `(to_user_id, status)` (`database/migrations/2026_04_29_000004_create_notifications_table.php:27`).
- `(from_user_id, to_user_id)` (`database/migrations/2026_04_29_000004_create_notifications_table.php:28`).

Missing for Phase 2:

- No `(user_id, read_at)` index.
- No `(to_user_id, read_at)` index.
- No combined index supporting the existing `baseQueryForUser(user_id OR to_user_id)` plus `read_at IS NULL` shape.

Why this matters:

- Current service `unreadCount()` resolves to `baseQueryForUser($userId)->unread()->count()` (`NotificationRepository.php:109-113,223-228`).
- `scopeUnread()` is `(read_at IS NULL OR status = 'unread')` (`Notification.php:64-70`), so the current count can use `(to_user_id, status)` only for the status half and only for `to_user_id`, not for `user_id` and not cleanly for strict `read_at IS NULL`.
- If Phase 2 follows the requirement exactly (`notifications.read_at IS NULL` for authenticated user), add an index before shipping polling. Because rows may be addressed by either `user_id` or `to_user_id`, decide whether to normalize creation to always set `user_id`, count only `user_id`, or index both recipient columns.

## 6. Auth and User Resolution Per Panel

### Admin

- Panel middleware: `EnsureUserIsAdmin` in `AdminPanelProvider::authMiddleware()` (`app/Providers/Filament/AdminPanelProvider.php:82-85`).
- Notifications badge/page use `auth()->id()` through `BaseNotificationsPage`; no tenant or alternate recipient scope was found for Admin.
- Admin recipient routing elsewhere may target a singleton admin resolver, but the badge count itself should count rows addressed to the authenticated admin user id.

### Physio

- Panel middleware: `EnsureUserIsPhysioTherapist` in `PhysioPanelProvider::authMiddleware()` (`app/Providers/Filament/PhysioPanelProvider.php:129-132`).
- Physio Notifications page additionally uses `RequiresActiveTherapistSubscription` (`app/Filament/Physio/Pages/Notifications.php:12`), so nav visibility/access can be affected by subscription lockout rules through that concern.
- Badge/page use `auth()->id()` through `BaseNotificationsPage`; no alternate therapist/user context was found for notification counts.

### Patient and guardian ambiguity

- Panel middleware: `EnsureUserIsPatient`; it allows active users where `user->isPatient()` (`app/Core/Auth/Middleware/EnsureUserIsPatient.php:14-37`).
- Patient Notifications page `mount()` also aborts unless `auth()->user()?->isPatient()` (`app/Filament/Patient/Pages/Notifications.php:21-25`).
- `BaseNotificationsPage` uses only `auth()->id()` for list/count/read actions and `getNavigationBadge()` (`BaseNotificationsPage.php:45-61,123-126,384-395`).
- Guardian-aware Patient pages use a different pattern. For example, Reports builds `visiblePatients` from both `patients.user_id = auth()->id()` and `GuardianPatient.guardian_user_id = auth()->id()` (`app/Filament/Patient/Pages/Reports.php:55-70`). It then includes notification recipients for all visible patient user ids plus the guardian auth id when finding pending care-team notices (`Reports.php:211-226`).
- `PatientRecipientResolver` is currently a stub returning null with comment "Phase 2 - patient portal notifications not yet implemented" (`app/Domains/Notifications/Recipients/PatientRecipientResolver.php:10-15`), but there are direct patient notification creators such as `NotifyPatientTherapistLinkedAction` writing to `to_user_id = $patientUserId` (`app/Domains/PatientPortal/Actions/NotifyPatientTherapistLinkedAction.php:29-36`).

Open product question:

- Should the Patient sidebar Notifications badge count only notifications addressed to the logged-in user (`auth()->id()`), or should a guardian see unread notifications addressed to linked ward patient user ids as well?
- Existing full Notifications inbox currently shows only the logged-in user's rows. Existing Reports care-team notices intentionally aggregate guardian-visible ward rows. Phase 2 should not silently choose between these patterns.

## Open Questions for Phase 2

1. Strict unread semantics: should the badge use exactly `read_at IS NULL`, as requested, even though current `scopeUnread()` also treats `status = 'unread'` as unread?
2. Recipient column normalization: should new count logic rely on `user_id`, `to_user_id`, or both? Current repository-created notifications set both, but direct-created rows may set only `to_user_id`.
3. Guardian patient badge scope: auth user only, or auth user plus linked ward patient user ids?
4. Custom Admin/Physio sidebar integration: should badge rendering be added to the shared LaralCN nav partial using existing `x-laralcn.sidebar.menu-badge`, or should there be a dedicated Livewire badge component per nav item?
5. Polling interval: requirement says approximately 15 seconds. Existing export precedent is 3 seconds `.keep-alive`; for sidebar badge counts, 15 seconds is safer and should be considered the intended interval unless product says otherwise.
6. Index migration: likely needed before Phase 2 ships. The exact index depends on the recipient-column decision above.

## Stop Gate

Recon complete. No implementation performed. This document is the only file added for this task.
