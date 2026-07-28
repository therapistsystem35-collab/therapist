# Sidebar Unread Notification Badge - Phase 2 Report

**Date:** 2026-07-28  
**Scope:** Implemented all requested badge flow phases per latest instruction, with testing limited to feature tests for this flow.

## Implementation Summary

### Phase 2A - Data Layer

- Added `App\Domains\PatientPortal\Interface\Services\INotificationVisibleUserResolver`.
- Added `App\Domains\PatientPortal\Services\NotificationVisibleUserResolver`.
  - Resolves the authenticated user's own id plus linked ward user ids through `GuardianPatient::where('guardian_user_id', $userId)->with('patient')`.
- Bound the resolver in `App\Providers\PatientPortalServiceProvider`.
- Updated `App\Domains\Notifications\Services\NotificationService` to resolve visible user ids before list/count/find/read/delete operations.
- Extended `App\Domains\Notifications\Repositories\NotificationRepository` with visible-user-set methods and one shared `baseQueryForUsers()` helper.
  - Keeps existing single-user methods as compatibility wrappers.
  - Counts/listing now include `(user_id IN visibleIds OR to_user_id IN visibleIds)`.
  - Mark-read, mark-all-read, filtered bulk read, filtered bulk delete, and delete ownership checks now use the same visible-user set.
- Added migration `database/migrations/2026_07_28_000001_add_unread_count_indexes_to_notifications_table.php`.
  - Adds `notifications_user_id_read_at_index` on `(user_id, read_at)`.
  - Adds `notifications_to_user_id_read_at_index` on `(to_user_id, read_at)`.
  - Existing notification indexes are untouched.

### Phase 2B - Badge Rendering and Polling

- Added shared Livewire component `App\Livewire\NotificationBadge`.
  - Calls `INotificationService::unreadCount()` only; no inline notification model query.
  - Polls with `wire:poll.15s="refresh"`.
  - Listens for existing `refresh-sidebar` event via `#[On('refresh-sidebar')]`.
  - Supports `filament` and `laralcn` variants from one shared component class.
- Added view `resources/views/livewire/notification-badge.blade.php`.
- Wired LaralCN Admin/Physio custom sidebar in `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php`.
  - Uses the existing `x-laralcn.sidebar.menu-badge` component.
- Wired Patient stock Filament sidebar through `resources/views/vendor/filament-panels/components/sidebar/item.blade.php`.
  - Notifications item uses the same shared Livewire badge component.
- Disabled `BaseNotificationsPage::getNavigationBadge()` static count to avoid static/stale duplicate badge rendering; the live component is now the badge path.

### Phase 2C - Verification Scope

- Per latest user instruction, I did not run the full suite. I ran only focused feature tests for this flow.

## Tests

Command:

```bash
docker compose exec -T app php artisan test tests/Feature/Notifications/SidebarUnreadNotificationBadgeTest.php tests/Feature/Notifications/NotificationsPageTest.php tests/Feature/Filament/Patient/NotificationsPageTest.php tests/Feature/Filament/Admin/NotificationDetailModalTest.php tests/Feature/Filament/Physio/NotificationDetailModalTest.php --colors=never
```

Result:

- Tests: 47 passed
- Assertions: 116
- Failures: 0
- Skipped: 0
- Duration: 5.73s

Additional syntax checks:

- `php -l app/Domains/PatientPortal/Interface/Services/INotificationVisibleUserResolver.php`
- `php -l app/Domains/PatientPortal/Services/NotificationVisibleUserResolver.php`
- `php -l app/Domains/Notifications/Interface/Repositories/INotificationRepository.php`
- `php -l app/Domains/Notifications/Interface/Services/INotificationService.php`
- `php -l app/Domains/Notifications/Repositories/NotificationRepository.php`
- `php -l app/Domains/Notifications/Services/NotificationService.php`
- `php -l app/Livewire/NotificationBadge.php`
- `php -l app/Providers/PatientPortalServiceProvider.php`
- `php -l app/Filament/Shared/Pages/BaseNotificationsPage.php`
- `php -l database/migrations/2026_07_28_000001_add_unread_count_indexes_to_notifications_table.php`
- `php -l tests/Feature/Notifications/SidebarUnreadNotificationBadgeTest.php`

All syntax checks passed.

## Notes

- Unread semantics intentionally reuse existing `Notification::scopeUnread()` / `INotificationService::unreadCount()` behavior, as requested.
- Guardian scoping now applies to both the full Notifications inbox and the sidebar badge, keeping them consistent.
- No commits or pushes were made.
