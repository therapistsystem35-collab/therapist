# Admin Broadcast Notification — Phase 1 Recon

**Date:** 2026-07-28  
**Scope:** Read-only recon for an Admin "Broadcast" action on the Notifications page. No implementation, migrations, commits, or `.env` changes.  
**Status:** STOP GATE — awaiting decisions listed in §8 before Phase 2.

**Confirmed product decision (carry forward):** No de-duplication for guardians. "All Patients" may produce a duplicate inbox appearance for a guardian-only user who also carries `role = patient` (direct row + ward-aggregation). Accepted as-is.

## Executive Findings

1. Admin `Notifications` extends `BaseNotificationsPage` and has **no Filament `getHeaderActions()`**. The only header action today is a Blade "Mark all as read" button in the admin `x-ui.admin-page-header` actions slot. Broadcast should follow that Blade + Pattern A modal style, not Filament Action registration.
2. Audience resolution is a direct `users.role` enum (`UserRole`: `admin` / `therapist` / `patient`). Therapist identification does **not** require a `therapist_profiles` join for role filtering; profile joins are only needed when you need profile fields.
3. Soft-deleted users are already excluded by Eloquent `SoftDeletes` on `User` for normal `User::query()` — no extra `whereNull('deleted_at')` needed unless raw `DB::table('users')` is used (see `PatientRepository::searchDropdown`).
4. There is **no** Filament `getSearchResultsUsing()` pattern anywhere in Admin. House style is Alpine/Livewire typeahead + repository/page query searching name **and** phone (and usually email). Closest copy-paste analogs: Admin Patients therapist suggestions, `AdminPatientRepository` patient search, `PatientRepository::searchDropdown`.
5. Reuse path is `NotificationRepository::create(CreateNotificationData)` (via Action → Service), **not** `INotificationService::notify(NotifiableEvent)` — the router/message-builder pipeline assumes typed system templates, not admin-authored free text.
6. Closest bulk analog (`CheckSubscriptionExpiryCommand`, patient-limit reconcile) loops and creates one row at a time; no `insert`/`createMany` bulk path exists. Queue on default Redis (`retry_after` 90s) is fine; dedicated `exports` `retry_after` is only for multi-minute jobs.
7. `AuditLogService::log(string $action, …)` is free-form — no registered enum of action names. New action `admin.broadcast_notification_sent` can be used as-is; optionally add a presenter entry later for dashboard activity copy.
8. Broadcast bodies are not PHI. Do **not** put the full message into LogBull/exception context. Prefer audit `new_values` with audience + recipient count + title (and maybe truncated body), never exception/log dumps of the message.

---

## 1. Admin Notifications page

| Item | Finding |
|------|---------|
| Page | `app/Filament/Admin/Pages/Notifications.php` |
| Extends | `App\Filament\Shared\Pages\BaseNotificationsPage` (`Notifications.php:11`) |
| Shared view | `resources/views/filament/shared/pages/notifications.blade.php` |
| Nav | Auto-discovered Filament Page; group `System`, sort `33`, icon `heroicon-o-bell` |

### Header actions today

- **No** `getHeaderActions()` / Filament `Action::make()` on Admin or base page.
- Admin branch uses `<x-ui.admin-page-header>` with an optional `<x-slot:actions>` (`notifications.blade.php:67-84`).
- Sole existing action: **"Mark all as read"** — plain `<button>` opening Alpine store `notifModals.markAllConfirmOpen`, class `pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit`. Shown only when `$globalUnreadCount > 0`.
- Title/subtitle come from Livewire computed props `getPanelTitleProperty()` / `getPanelSubtitleProperty()` on the base page (`BaseNotificationsPage.php:135-147`).

### Phase 2 UI registration pattern (recommended)

- Add a second header button in the same `actions` slot (always visible, unlike Mark-all).
- Open a Pattern A `<x-form-modal>` (see `.cursor/rules/theralink-form-modal-pattern.mdc`) with Alpine `broadcastModalOpen`, Livewire form state, `rules()`, submit → Action.
- Do **not** invent Filament Resource form Actions; Admin Notifications is a custom Page + Blade inbox (Pattern E filters), not a Filament table resource.
- Keep the page thin: validate → DTO → Action → queue dispatch; no notification inserts in the Livewire page.

---

## 2. User querying for audience resolution

### Role column

`App\Domains\Users\Enums\UserRole` (`app/Domains/Users/Enums/UserRole.php`):

| Case | DB value |
|------|----------|
| `Admin` | `admin` |
| `Therapist` | `therapist` |
| `Patient` | `patient` |

`User` casts `role` to `UserRole` (`User.php:85`) and exposes `isAdmin()` / `isPhysioTherapist()` / `isPatient()` helpers.

**Query-level audience (recommended):**

```php
// All Therapists
User::query()->where('role', UserRole::Therapist);

// All Patients
User::query()->where('role', UserRole::Patient);

// All Users (role-unrestricted — see open question on admins)
User::query();

// Specific user
User::query()->whereKey($id);
```

No `therapist_profiles` join is required to distinguish therapists from patients. Existing "active therapists for select" code still filters `role = therapist` **and** `is_active = true` via `whereHas('user', …)` on profiles (`TherapistUserSelectRepository.php:45-49`) — that pattern is for select UIs that already start from profiles, not a requirement for role identity.

### Soft deletes

- `User` uses `SoftDeletes` (`User.php:40`); migration adds `deleted_at` (`database/migrations/0001_01_01_000000_create_users_table.php`).
- Eloquent `User::query()` **automatically excludes** soft-deleted rows.
- Raw `DB::table('users')` (e.g. `PatientRepository::searchDropdown`) does **not** — if Phase 2 ever uses query builder, add `whereNull('users.deleted_at')`.
- **Recommendation:** exclude soft-deleted (default Eloquent behavior). No special scope name beyond SoftDeletes.

### Active / blocked users

Separate from soft-delete:

| Flag | Meaning | Used elsewhere |
|------|---------|----------------|
| `users.is_active` | Auth gate for panel access (`User.php:252-255`) | Admin patient list account-status filter; active therapist selects |
| `users.blocked_at` | Blocked account | Subscription expiry command skips `whereNull('blocked_at')` |

**Open decision:** should broadcast audiences exclude `is_active = false` and/or `blocked_at IS NOT NULL`? Soft-deleted is almost certainly exclude; inactive/blocked need product call.

### "All Users" and admins

- Seeded demo has **3** admin accounts (`AdminAccountSeeder` — `admin@example.com`, `admin2@…`, `admin3@…`). Local Docker DB at recon time: **admins=3, therapists=18, patients=38, all=59, trashed=4, inactive=1**.
- Production admin count is expected to stay tiny (handful).
- **No existing "all users" broadcast-style query** was found that explicitly excludes `role = admin`.
- Closest related behavior: system notification `AdminRecipientResolver` targets **one** admin (`User::query()->where('role', admin)->value('id')`) — first admin only, not all admins (`AdminRecipientResolver.php:22-24`). That is for system alerts *to* admins, not bulk *from* admin.
- Audit/export actions use free-form `admin.*` names; they do not define an "exclude admins from audience" convention.

**Open decision:** should "All Users" include `role = admin`? Reasonable default to **exclude** admins (broadcasting to other operators is rarely useful and can create noise), but this is not established convention — needs decision.

---

## 3. Specific-user search (name + phone)

### Filament `getSearchResultsUsing()` — not present

Repo-wide search found **no** `getSearchResultsUsing()` / Filament `Forms\Components\Select` searchable usage in Admin Pages. Admin UX is custom Livewire + Alpine + Pattern A modals.

### Closest house-style patterns

**A. Admin Patients — therapist typeahead suggestions**  
`App\Filament\Admin\Pages\Patients::buildTherapistSuggestions()` (`Patients.php:940-978`):

- Joins `therapist_profiles` → `users`
- Matches: `LOWER(first_name)`, `LOWER(last_name)`, full name concat, email, **`users.phone` LIKE**
- `limit(8)`, returns encrypted id + display name

**B. Admin patient list filter search**  
`AdminPatientRepository::filteredUsersQuery()` (`AdminPatientRepository.php:169-191`):

- Uses `NameSearchService` tiers for names
- Also `email LIKE` and **`users.phone` LIKE**

**C. Physio patient dropdown (raw query builder)**  
`PatientRepository::searchDropdown()` (`PatientRepository.php:486-538`):

- `role = patient`
- Name fields + concat + middle name + **phone** + email
- Explicit soft-delete handling on *patient* rows via correlated subqueries; users table itself is raw (no SoftDeletes auto-scope)

**D. Preloaded active therapist combobox (no live search)**  
`TherapistUserSelectRepository::activeTherapistsForPatientAssignCombobox()` — includes phone in payload for client-side filter; loads all active therapists.

### Phase 2 recommendation for "Specific User"

- Do **not** introduce Filament Select `getSearchResultsUsing()` as a one-off; match Pattern A + Livewire wire method returning suggestion rows (same shape as therapist suggestions).
- Search **all non-soft-deleted users** (or role-filtered if product wants), by name **and** phone (and email for parity with existing patterns).
- Prefer Eloquent `User::query()` so SoftDeletes applies; optionally reuse `NameSearchService` for name tiers + `orWhere('phone', 'like', …)`.
- Cap results (existing precedent: 5–8).

---

## 4. Notification creation path — reuse, don't duplicate

### Repository create signature

```php
// INotificationRepository / NotificationRepository
public function create(CreateNotificationData $data): Notification;
```

`CreateNotificationData` (`app/Domains/Notifications/DTOs/CreateNotificationData.php`) — readonly, constructor promotion only:

| Property | Type |
|----------|------|
| `type` | `NotificationType` (interface; typically a `SystemNotificationType` case) |
| `toUserId` | `int` |
| `fromUserId` | `int` |
| `title` | `string` |
| `message` | `string` |
| `metadata` | `?array` (default `null`) |

`NotificationRepository::create()` writes (`NotificationRepository.php:17-34`):

| Column | Value |
|--------|--------|
| `from_user_id` | `$data->fromUserId` |
| `to_user_id` | `$data->toUserId` |
| `user_id` | `$data->toUserId` (same as recipient) |
| `title` | `$data->title` |
| `message` | `$data->message` |
| `body` | `$data->message` (duplicated) |
| `type` | `$data->type->value()` |
| `status` | `'unread'` |
| `read_at` | `null` |
| `severity` | from private `severityForType($type)` (broadcast type not mapped → `null` unless new case added) |
| `metadata` | `$data->metadata` |

**No separate `severity` on the DTO** — severity is derived inside the repository.

### Why not `INotificationService::notify()`

`notify(NotifiableEvent)` → `NotificationRouter` → role rules + message builders + recipient resolvers → `create()`. That pipeline is for typed events (`ExportReady`, `StorageThresholdReached`, etc.) with template titles/bodies. Admin-authored broadcast title/message does not fit `SystemMessageBuilder`. Phase 2 should:

1. Add a `SystemNotificationType` case (e.g. `ADMIN_BROADCAST = 'admin_broadcast'`) so the inbox "System" tab / `systemTypeValues()` includes it (`NotificationRepository.php:352-361` spreads all `SystemNotificationType` cases).
2. Action/Service builds `CreateNotificationData` per recipient and calls `INotificationRepository::create()` (or a thin service wrapper). Optionally skip Router entirely.
3. Set `fromUserId` to the acting admin (`auth` resolved in the Action after authorize — never read Auth inside the repository).

### Bulk-creation precedent

| Path | How it creates many | Volume handling |
|------|---------------------|-----------------|
| `CheckSubscriptionExpiryCommand` | Per therapist profile loop; `Notification::query()->create([...])` **bypassing** repository; same-day de-dupe query | Synced artisan command; N ≈ therapist count |
| `PatientLimitNotificationService::reconcileAlreadyAtOrOverLimit()` | Loop profiles → `INotificationService::notify(PatientLimitReached)` | Synced; N ≈ at-limit therapists |
| `StorageService::notifyAfterUpload()` | One/few events on threshold cross | Not bulk |

**There is no bulk `insert` / chunked notification writer today.** Closest analog for broadcast is "loop + create one row per recipient." For current scale (~tens–low hundreds of users) a queued job looping `create()` is adequate. If production ever hits thousands, add chunking (`chunkById` / batched inserts) later — not required by existing patterns.

**DDD note:** Prefer repository `create(CreateNotificationData)` over the command's direct `Notification::query()->create()` (the command is a known layer violation / inconsistency called out in prior recon).

---

## 5. Queue precedent

### Driver / workers

| Item | Value |
|------|--------|
| Default connection | `QUEUE_CONNECTION=redis` (`.env.example` / local Compose) |
| Default Redis queue | `config/queue.php` `redis` — `retry_after` default **90s** (`REDIS_QUEUE_RETRY_AFTER`) |
| Dedicated exports | Connection `exports`, queue `exports`, `retry_after` default **2400s** — only for long export jobs |
| Workers | `docker/queue-workers.sh`: `queue:work redis --queue=default --tries=3` **and** separate `queue:work exports --queue=exports --tries=1` |

Comment in `queue-workers.sh` / `config/queue.php`: `retry_after` is per **connection**, not per queue name — that is why exports are isolated.

### Job templates

| Job | `ShouldQueue` | tries | timeout | backoff | connection |
|-----|---------------|-------|---------|---------|------------|
| `DispatchAccountLockoutNotificationJob` | yes | 1 | 30 | — | default |
| `SendSubscriptionExpiryWhatsAppJob` | yes | 1 | 60 | — | default |
| `SendAppointmentReminderJob` | yes | 3 | 30 | `[60, 300]` | default |
| `GenerateTherapistExportJob` | yes | 1 | 1800 | — | **`exports`** |

Structural template for broadcast (short–medium fan-out):

- Namespace: `App\Domains\Notifications\Jobs\…` (or Admin/Notifications domain equivalent)
- `final class … implements ShouldQueue` + `Dispatchable`, `InteractsWithQueue`, `Queueable`, `SerializesModels`
- Constructor: broadcast request id / DTO scalars (audience, title, message, actor id, optional specific user id) — avoid serializing large Eloquent graphs
- `$tries = 1` (or 3 with backoff if partial failure retry is desired — open decision)
- `$timeout` sized to expected fan-out (e.g. 60–120s for hundreds of single inserts); must stay **under** default `retry_after` (90s) **or** raise timeout carefully / use a dedicated connection

### Does broadcast need its own `retry_after`?

**No**, unless Phase 2 expects multi-minute runs (thousands of recipients with slow DB). At current/typical scale, share the default `redis` connection (`retry_after` 90s). Only mirror the exports isolation pattern if `$timeout` would approach or exceed 90s.

---

## 6. Audit logging

### Service signature

```php
// IAuditLogService / AuditLogService
public function log(
    string $action,
    ?Model $target = null,
    ?int $actorId = null,
    array $oldValues = [],
    array $newValues = [],
    ?string $entityType = null,
    ?int $entityId = null,
): AuditLog;
```

- `action` is a **free-form string** — no enum / allow-list in `AuditLogService`.
- Logs UI filter options come from **distinct values already stored** (`AuditLogRepository::listDistinctActions()`), so a new action appears automatically after first write.
- Dashboard activity copy uses an optional match map in `AdminDashboardActivityPresenter` (`admin.analytics_exported`, `admin.contact_submissions_exported`, …) with a `default => humanizeAction($action)` fallback — new actions work without a presenter entry; add one only for nicer copy.

### Naming precedent

| Action | Domain |
|--------|--------|
| `admin.analytics_exported` | Admin analytics export |
| `admin.contact_submissions_exported` | Contact export |
| `user.account_lockout_notified` | Auth job |

Proposed: `admin.broadcast_notification_sent`.

Suggested `new_values` (no full PHI dump): `audience`, `recipient_count`, `title`, optional `specific_user_id`, maybe truncated body. Route all writes through `IAuditLogService` — never `AuditLog::create()`.

---

## 7. PHI / log redaction

`App\Core\Logging\LogRedactor` redacts emails/phones in exception context and contact-like strings. It does **not** treat arbitrary message text as PHI.

| Concern | Finding |
|---------|---------|
| Need to pass broadcast body through `LogRedactor`? | **No** for storage/display. Body is admin-authored operational text, not clinical PHI. |
| Risk | If a job `catch` logs `$exception` or dumps the full payload to LogBull/`Log::error`, a failure message that *includes* the broadcast body (or a phone typed into the Specific User search) could leak into observability. |
| Mitigation for Phase 2 | Log only `audience`, `recipient_count`, `actor_id`, `broadcast_id`; never log full `message`/`title` on error channels. Audit `new_values` can keep title; omit or truncate body. Use `LogRedactor::maskSensitiveSubstrings` only if concatenating user-entered search terms into log strings. |

Existing notification create paths do not log message bodies to LogBull. Keep that invariant.

---

## 8. Open questions (need decision before Phase 2)

1. **Soft-deleted users:** Exclude from all audiences? *(Recon recommendation: yes — Eloquent default.)*
2. **Inactive (`is_active = false`) and blocked (`blocked_at` set):** Exclude from bulk audiences?
3. **"All Users" vs admins:** Include `role = admin`, or exclude operators from bulk send?
4. **Notification type:** Confirm new `SystemNotificationType` case (e.g. `admin_broadcast`) and desired inbox tab behavior (System vs Activity). Severity: leave `null` or map to `info`?
5. **Specific User search scope:** All roles, or restrict to therapist+patient (no admin targets)?
6. **Job retries:** `$tries = 1` (idempotent re-send is admin-driven) vs retry with risk of partial duplicate rows if the job fails mid-loop? *(If retries > 1, Phase 2 needs an idempotency key / delivery ledger.)*
7. **Audit payload:** Store title only, or title + truncated body in `new_values`?
8. **Guardian double-delivery:** Confirmed accepted — document in UI copy? (optional "Patients may see this more than once if they are also guardians" note)

---

## 9. Suggested Phase 2 shape (not implementing)

```
Admin Notifications Blade header button
  → Pattern A modal (audience, specific-user typeahead, title, message)
  → Filament Page validate + DTO
  → BroadcastNotificationAction::execute(DTO)
       → authorize (Policy)
       → resolve recipient user IDs (User query by role / specific id)
       → AuditLogService::log('admin.broadcast_notification_sent', …)
       → dispatch BroadcastNotificationsJob
  → Job loops recipients → INotificationRepository::create(CreateNotificationData)
```

Layers stay DDD-strict: no notification creation in Filament/Livewire; no cross-domain service calls; no inline `AuditLog::create()`.

---

## Key file index

| Area | Path |
|------|------|
| Admin page | `app/Filament/Admin/Pages/Notifications.php` |
| Base page | `app/Filament/Shared/Pages/BaseNotificationsPage.php` |
| Blade + header | `resources/views/filament/shared/pages/notifications.blade.php` |
| Header component | `resources/views/components/ui/admin-page-header.blade.php` |
| User / role | `app/Domains/Users/Models/User.php`, `…/Enums/UserRole.php` |
| Create DTO | `app/Domains/Notifications/DTOs/CreateNotificationData.php` |
| Repository | `app/Domains/Notifications/Repositories/NotificationRepository.php` |
| Service notify | `app/Domains/Notifications/Services/NotificationService.php` |
| System types | `app/Domains/Notifications/Enums/System/SystemNotificationType.php` |
| Name+phone search | `Patients.php` `buildTherapistSuggestions`, `AdminPatientRepository`, `PatientRepository::searchDropdown` |
| Name search helper | `app/Domains/Users/Services/NameSearchService.php` |
| Bulk analog | `app/Console/Commands/CheckSubscriptionExpiryCommand.php` |
| Queue config | `config/queue.php`, `docker/queue-workers.sh` |
| Job templates | `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php`, `app/Domains/Exports/Jobs/GenerateTherapistExportJob.php` |
| Audit | `app/Domains/System_Loggings/Services/AuditLogService.php` |
| Redactor | `app/Core/Logging/LogRedactor.php` |
| Form modal rule | `.cursor/rules/theralink-form-modal-pattern.mdc` |
