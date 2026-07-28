# Admin Broadcast Notification — Phase 2 Notes

**Date:** 2026-07-28  
**Status:** Phase 2B complete — awaiting manual eyeball before 2C.

## Phase 2A — Domain layer (done)

### What landed

| Piece | Path |
|-------|------|
| Type | `SystemNotificationType::AdminBroadcast` (`admin_broadcast`) — included via `SystemNotificationType::cases()` in `systemTypeValues()` / System inbox tab |
| Audience enum | `app/Domains/Notifications/Enums/BroadcastAudience.php` |
| DTO | `app/Domains/Notifications/DTOs/BroadcastNotificationData.php` |
| Recipient resolution | `INotificationService::resolveBroadcastRecipientIds()` / `NotificationService` |
| Policy | `NotificationPolicy::broadcast` (admin-only), registered in `AppServiceProvider` |
| Action | `BroadcastNotificationAction` |
| Job | `BroadcastNotificationsJob` (`$tries = 1`, `$timeout = 120`, default redis connection) |
| Router safety | `SystemNotificationRules`: `AdminBroadcast => []`; `SystemMessageBuilder` throws if misused |

### Decisions applied

- Soft-deleted excluded (Eloquent SoftDeletes).
- Bulk audiences: `is_active = true`, `blocked_at` null; All Users excludes `role = admin`.
- Specific User: no active/blocked filter; soft-deleted still excluded (empty → Action throws).
- Severity left unmapped (`null`).
- Audit `new_values`: `audience`, `recipient_count`, `title`, `specific_user_id`, `body` truncated to 200 chars.
- Job continues past per-row failures (log recipient id + exception class only; never title/body on error channels). Safer than aborting mid-audience.

### Audit-then-dispatch ordering

`RequestTherapistExportAction` audits **after** job dispatch because a `TherapistExportRequest` row already records the attempt. Broadcast has no request table, so Phase 2A audits **before** dispatch so a failed/lost job still leaves an audit trail of the send attempt. Documented divergence from export; matches the product requirement for this feature.

### Phase 2A test counts (Docker PHP 8.4)

```
tests/Unit/Domains/Notifications/BroadcastNotificationTest.php
Tests:    10 passed (40 assertions)
Failed:   0
Skipped:  0
```

---

## Phase 2B — UI (done)

### Sidebar-badge conflict check

Sidebar badge Phase 2 was already complete and wired in LaralCN/Filament sidebar partials + `NotificationBadge` Livewire — **not** in `notifications.blade.php`. Safe to edit the Notifications page Blade without merge conflict against that work.

### What landed

| Piece | Path |
|-------|------|
| Admin page Livewire | `app/Filament/Admin/Pages/Notifications.php` — form state, typeahead, preview, prepare/confirm |
| Shared Blade (Admin branch only) | `resources/views/filament/shared/pages/notifications.blade.php` |
| Modal partial | `resources/views/filament/admin/pages/partials/broadcast-notification-modal.blade.php` |
| Search (DDD) | `INotificationService::searchBroadcastUsers()` — name + phone + email, all roles, excludes inactive/blocked/soft-deleted |
| Scoped CSS | `public/css/filament/shared/notifications.css` (`.notif-broadcast-*`) |

### Anchoring (no positional matching)

Broadcast lives in the Admin Notifications page’s own `<x-ui.admin-page-header>` **actions** slot, wrapped in `data-admin-notifications-header-actions`, with the button tagged `data-admin-notifications-broadcast`. It is not “insert after Mark all” / last-child DOM logic. Physio/Patient branches never render this slot content.

### Preview = send path

`refreshBroadcastRecipientPreview()` and the Action both call the same `INotificationService::resolveBroadcastRecipientIds()`. Preview count and queued recipient ids cannot diverge by query shape.

### UX details

- Pattern A `<x-form-modal>` + `tm-*`; open/close via Alpine.store `notifModals` (same remorph-safe store as Mark-all / delete on this page).
- Bulk audiences: validate → confirm modal → send.
- Specific User: validate → send (no bulk confirm).
- All Patients: inline guardian double-delivery helper under the audience radios.
- Specific-User search excludes inactive/blocked (consistent with bulk filters). Resolution for an explicitly selected id still allows inactive/blocked if somehow targeted — UI search will not surface them. Flagged for product if you want search to include inactive accounts later.

### Phase 2B test counts (Docker PHP 8.4)

```
tests/Unit/Domains/Notifications/BroadcastNotificationTest.php
+ tests/Feature/Filament/Admin/AdminBroadcastNotificationTest.php
Tests:    15 passed (57 assertions)
Failed:   0
Skipped:  0
```

---

## Multi-select Specific User fix (post-2B)

- `BroadcastNotificationData::$specificUserIds` is now `list<int>` (empty for non-specific audiences).
- `resolveBroadcastRecipientIds($audience, array $specificUserIds = [])` resolves the full array; soft-deleted ids dropped; no active/blocked filter on explicit picks.
- Audit `new_values.specific_user_ids` (array); bulk audiences store `[]`.
- UI: typeahead **adds** chips (`Name · role` + ×); search stays open; already-picked ids excluded from further search results via `searchBroadcastUsers(..., $excludeUserIds)`.
- Dropdown still shows full name · role · phone/email for disambiguation.

### Test counts after multi-select fix (Docker PHP 8.4)

```
tests/Unit/Domains/Notifications/BroadcastNotificationTest.php
+ tests/Feature/Filament/Admin/AdminBroadcastNotificationTest.php
Tests:    16 passed (63 assertions)
Failed:   0
Skipped:  0
```

---

## Phase 2C — Full suite (not started)

Awaiting eyeball approval of 2B UI.
