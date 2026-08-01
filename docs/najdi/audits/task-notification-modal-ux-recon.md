# Notification Detail Modal — UX Cleanup Recon

Phase 1 (read-only). Scope: `BaseNotificationsPage` and the shared notification detail modal used by Admin/Physio/Patient panels.

## 1. Modal file(s) — fully shared, not duplicated

- Modal markup: [resources/views/filament/shared/pages/partials/notification-detail-modal.blade.php](resources/views/filament/shared/pages/partials/notification-detail-modal.blade.php)
- Included once from the shared page view: [resources/views/filament/shared/pages/notifications.blade.php:413](resources/views/filament/shared/pages/notifications.blade.php#L413) — `@include('filament.shared.pages.partials.notification-detail-modal')`
- Backing Livewire class: [app/Filament/Shared/Pages/BaseNotificationsPage.php](app/Filament/Shared/Pages/BaseNotificationsPage.php) (abstract), extended by:
  - `App\Filament\Admin\Pages\Notifications`
  - `App\Filament\Physio\Pages\Notifications`
  - `App\Filament\Patient\Pages\Notifications`
- All three panel classes use `protected string $view = 'filament.shared.pages.notifications';` from the base — **there is exactly one modal template and one page view for all panels.** No per-panel duplication to reconcile; a single edit to the partial covers all three panels.

Relevant Livewire methods (all on `BaseNotificationsPage`):
- `openNotificationDetail(int $id)` (line 217) — loads the notification, marks it read if unread, sets `viewingNotificationId`.
- `closeNotificationDetail()` (line 267) — clears `viewingNotificationId`.
- `getViewingNotificationProperty()` (line 272) — computed property backing `$this->viewingNotification` used by the modal partial.

## 2. Current modal markup (as-is)

```blade
<div class="notif-detail-header__badges">
    <span class="notif-badge">{{ $notification->displayTypeLabel() }}</span>
    <span class="notif-badge notif-badge--status">
        {{ $notification->isUnread() ? 'Unread' : 'Read' }}
    </span>
</div>
...
@if ($notification->fromUser)
    <div class="tm-section">
        <p class="tm-label">From</p>
        <p class="notif-detail-from">{{ $notification->fromUser->fullName() }}</p>
    </div>
@endif
```

Modal title is already `$notification?->title` (via `<x-form-modal :title="...">`), so for a Case Closed notification the title reads "Case Closed" **and** the first badge (`displayTypeLabel()`) also reads "Case Closed" — this is the duplicate the task refers to. `displayTypeLabel()` resolves via `Notification::resolveNotificationType()` (app/Domains/Notifications/Models/Notification.php:98-131), which maps `type` through `SystemNotificationType` / `ClinicalNotificationType` / `PhysioNotificationType` enums — for `ClinicalNotificationType::CASE_CLOSED` the label is literally `'Case Closed'` (app/Domains/Notifications/Enums/Clinical/ClinicalNotificationType.php:30).

The second badge (`notif-badge--status`, "Read"/"Unread") is the one Phase 2 bullet 1 targets for removal — it's driven by `Notification::isUnread()`.

## 3. "From" line — how it's populated today

- `fromUser` is a real `BelongsTo` relation (`from_user_id` → `users.id`), not a hardcoded string — see [app/Domains/Notifications/Models/Notification.php:54-57](app/Domains/Notifications/Models/Notification.php#L54-L57).
- **However**, for the clinical events this task cares about (Case Opened / Case Closed), `from_user_id` is populated with a **generic system user id**, not the therapist or admin who actually performed the action:
  - [app/Domains/Injuries/Services/InjuryService.php:279](app/Domains/Injuries/Services/InjuryService.php#L279) (`notifyCaseOpened`) and line 301 (`notifyCaseClosed`) both do `$fromUserId = $this->systemUserId();` before building the `CaseClosed`/`CaseOpened` event. The event itself (`app/Domains/Notifications/Events/Clinical/CaseClosed.php`) only carries `patientName` and `caseTitle` — no reference to which staff member closed the case.
  - So today, "From: <Name>" on a Case Closed notification resolves to whatever the system/service-account user's `fullName()` is (e.g. an internal "System"/admin-style account) — **it is not true actor attribution**. It's effectively a generic label wearing a real user record, not a hardcoded string, but not meaningful to the reader either.
  - Other notification types (broadcast, export-ready, subscription, storage, etc.) similarly set `fromUserId` to an admin/system id resolved by the dispatching service (`RunDatabaseBackupCommand`, `GenerateTherapistExportJob::systemUserId()`, `SubscriptionExpiryGraceService`, etc.) — same pattern: a real user row, but not a meaningful "who did this" signal for the recipient.
  - The task's example title "From: Admin User" is consistent with this: the fromUser is likely an admin/system account whose display name renders generically, not a specific human actor tied to the case action.

**Recommendation input for Phase 2:** the "From" line has no meaningful attribution value for Case Closed (and most system-originated types) since it always resolves to a system/admin service account, not the person who acted. Whether to remove it entirely or keep it only for genuinely peer-to-peer notification types (if any exist — none were found in this recon) needs a decision; recon did not find any notification type where `fromUser` reliably reflects a real, recipient-relevant actor.

## 4. Entity link (e.g. injury_id) — does NOT exist on Notification today

- `notifications` table schema ([database/migrations/2026_04_29_000004_create_notifications_table.php](database/migrations/2026_04_29_000004_create_notifications_table.php)): `id, user_id, from_user_id, to_user_id, title, body, message, type, read_at, severity, status, timestamps`. A later migration ([2026_07_15_100002_add_metadata_to_notifications_table.php](database/migrations/2026_07_15_100002_add_metadata_to_notifications_table.php)) adds a nullable `metadata` JSON column — currently only used for `action_url` / `action_expires_at` (export-download links), read in the modal partial itself (lines 3-6 of the modal blade).
- `CreateNotificationData` DTO ([app/Domains/Notifications/DTOs/CreateNotificationData.php](app/Domains/Notifications/DTOs/CreateNotificationData.php)) has no `entityId`/`entityType`/injury reference field — only `type, toUserId, fromUserId, title, message, metadata`.
- `CaseClosed` / `CaseOpened` events ([app/Domains/Notifications/Events/Clinical/CaseClosed.php](app/Domains/Notifications/Events/Clinical/CaseClosed.php)) carry only `therapistUserId, fromUserId, patientName, caseTitle` — **no `injury_id`**, even though `InjuryService::notifyCaseClosed()` (app/Domains/Injuries/Services/InjuryService.php:299-319) has the `Injury $injury` model in hand at the call site and simply doesn't pass its id through.
- The **System Activity** domain's entity-link pattern (`ActivityDescriptionResolver`, `app/Domains/System_Loggings/Services/ActivityDescriptionResolver.php:108-110`, using `$log->entity_type` / `$log->entity_id`) lives entirely on the **activity log** model (a different table/domain: `System_Loggings`), not on `Notification`. It is not reusable as-is because `Notification` has no equivalent `entity_type`/`entity_id` columns, and nothing currently populates such a reference for notifications.

**Conclusion: no entity link exists on the Notification model today.** Adding a "View Case" button that navigates to `/physio-dashboard/case/{injuryId}` requires:
1. A schema change to `notifications` (e.g. `entity_type` + `entity_id`, or reuse `metadata` JSON to store `injury_id` similar to how `action_url` is stored today), and
2. Threading the `injury_id` through `CaseClosed`/`CaseOpened` events → `ClinicalMessageBuilder`/`NotificationRouter` → `CreateNotificationData` → `NotificationRepository::create()`.

Per the task's own stop-gate condition, **this is a data-model addition, not a template tweak** — Phase 2's "View Case" button cannot be implemented without this additional work and separate approval.

## 5. Tests that assert on current modal markup

- [tests/Feature/Filament/Admin/NotificationDetailModalTest.php](tests/Feature/Filament/Admin/NotificationDetailModalTest.php) — no assertion on the badges or the "From" line specifically. Assertions cover title/body text, `viewingNotificationId`, `refresh-sidebar` dispatch, Download action visibility (metadata-driven), and pagination. **Safe from the badge/From changes as written today.**
- [tests/Feature/Filament/Physio/NotificationDetailModalTest.php](tests/Feature/Filament/Physio/NotificationDetailModalTest.php) — line 90-107, "opens detail for an already-read notification": asserts `->assertSee('Read notice')` (the notification's title) and `->assertSee('Read')`. The second assertion is **coincidentally satisfied** by the title text "Read notice" containing the substring "Read" — it does not strictly depend on the status badge chip. Removing the "Read"/"Unread" badge will **not** break this test, but it's worth a manual double check post-change since the assertion's intent was ambiguous (may have originally been written to also cover the badge).
- No other notification test files (`tests/Feature/Notifications/NotificationsPageTest.php`, `tests/Feature/Filament/Patient/NotificationsPageTest.php`) assert on `notif-badge`, `notif-detail-from`, or "From" text.
- CSS classes involved: `.notif-badge`, `.notif-badge--status`, `.notif-detail-header__badges`, `.notif-detail-from` all defined in [public/css/filament/shared/notifications.css](public/css/filament/shared/notifications.css) (lines ~911-1183) — will need corresponding CSS cleanup once the badge/From markup is trimmed (dead CSS), though this wasn't explicitly requested and can be left for a follow-up unless Najdi wants it bundled in.

## Summary / stop-gate flag for Phase 2

- Badge removal (Read/Unread) and title/badge de-duplication (Case Closed) are safe, isolated template changes — no data model impact, no test breakage expected.
- The "From" line can be re-evaluated/removed per recon: it never reflects a real per-notification actor for system/clinical-generated types (Case Closed included) — always a system/service-account user.
- **"View Case" button is blocked**: no entity link exists on `Notification` today. Implementing it requires a schema addition (`entity_type`/`entity_id` or metadata field) plus threading `injury_id` through the event/DTO/repository chain — out of scope for a template-only Phase 2 per the task's own instructions. Flagging back to Najdi before any implementation work on that specific bullet.
