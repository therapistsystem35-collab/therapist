# Therapist WhatsApp Usage Tracking — Phase 1 Recon

**Date:** 2026-09-04  
**Scope:** Read-only recon for admin Therapist Details WhatsApp send metrics (patient-facing only).  
**Stop gate:** Phase 2 (repository / service / UI) must not start until Najdi confirms this document.

---

## 1. Executive summary

Patient-facing WhatsApp sends are already auditable in `audit_logs` via three actions. No new table or send-path changes are required. Therapist scoping must join through `entity_id` → `patients.therapist_id` or `appointment_schedules.therapist_id` (both are **`users.id`**, not `therapist_profiles.id`). **`audit_logs.user_id` must not be used for therapist scoping** — it is the actor (admin, therapist, or `null` for system/reminder jobs).

Recommended implementation path:

1. Add `IAuditLogRepository::countWhatsAppSendsForTherapist(int $therapistUserId, Carbon $from, Carbon $to): array` returning `activation`, `reminders`, `total`.
2. Wrap in a new domain service (interface + `AppServiceProvider` binding).
3. Add a card on `TherapistDetails` with Pattern C date toolbar and breakdown UI.

**Open decisions for Najdi:**

| # | Topic | Recommendation |
|---|--------|----------------|
| A | Resend double-audit | Resend path may write **both** `patient.portal_activation_sent` and `patient.portal_activation_resent` for one WhatsApp delivery. Spec says sum all three actions — confirm that is intended (resend counts as 2). |
| B | Date presets | Spec asks Day / Week / Month / Year. Closest existing Pattern C uses **calendar** Weekly / Monthly / Yearly (`AdminAnalyticsDateRangeResolver`). Recommend adding **`daily`** preset (today start→end) and mapping UI labels Day / Week / Month / Year to `daily` / `weekly` / `monthly` / `yearly`. |
| C | Card placement | Grid is 2-col (Information \| Subscription). Recommend full-width card **below** that grid (above Storage) or a third grid row — avoids breaking the 2-card layout. |

---

## 2. `audit_logs` schema

**Migration:** `database/migrations/2026_04_29_000025_create_audit_logs_table.php`

| Column | Type | Nullable | Notes |
|--------|------|----------|-------|
| `id` | bigint PK | NO | |
| `user_id` | bigint FK → `users.id` | YES | **Actor** (causer). `null` for system/reminder sends. |
| `action` | varchar | NO | e.g. `reminder.sent` |
| `entity_type` | varchar | YES | Target model morph class when `$target` passed to `AuditLogService::log()` |
| `entity_id` | bigint | YES | Target model primary key |
| `old_values` | json | YES | |
| `new_values` | json | YES | Extra context (`patient_id`, `appointment_id`, template, etc.) |
| `ip_address` | varchar(45) | YES | |
| `user_agent` | text | YES | |
| `created_at` / `updated_at` | timestamp | YES | Filter column for date range |

**Indexes (confirmed via Postgres):**

| Index | Columns |
|-------|---------|
| `audit_logs_pkey` | `id` |
| `audit_logs_entity_type_entity_id_index` | `(entity_type, entity_id)` |
| `audit_logs_user_id_action_index` | `(user_id, action)` |

**Not indexed:** `action` alone, `created_at`, `(action, created_at)`. At current volume, direct queries on filter change are acceptable per spec; add `(action, created_at)` only if profiling shows need.

**No `causer` / `actor` columns** beyond `user_id`.

---

## 3. `IAuditLogRepository` — existing methods & patterns

**Interface:** `app/Domains/System_Loggings/Interface/Repositories/IAuditLogRepository.php`  
**Implementation:** `app/Domains/System_Loggings/Repositories/AuditLogRepository.php`  
**Binding:** `AppServiceProvider` → `IAuditLogRepository` / `AuditLogRepository`

| Method | Pattern |
|--------|---------|
| `countByAction()` | `GROUP BY action`, cached 60s |
| `countByEntityType()` | `WHERE entity_type IS NOT NULL GROUP BY entity_type`, cached 60s |
| `countCreatedSince(Carbon)` | `created_at >= $moment` |
| `countActionLikeSince(pattern, Carbon)` | `action LIKE` + `created_at >=` |
| `paginateForAdminTable(...)` | Private `applyAdminFilters()` — date presets `24h` / `7d` / `30d` / `custom` with inclusive custom range (`startOfDay` / `endOfDay`) |

**Consistency guidance for new method:**

- Use `Carbon $from` / `$to` as **inclusive** bounds (`>= $from`, `<= $to`).
- Prefer explicit `whereIn('action', [...])` over LIKE.
- No caching for v1 (per spec).
- Return typed array/DTO, not raw query builder to Filament.

---

## 4. Audit write paths — three in-scope actions

### 4.1 Logging mechanism

`AuditLogService::log()` (`app/Domains/System_Loggings/Services/AuditLogService.php`):

- `entity_type` = `$target->getMorphClass()` when `$target` model provided
- `entity_id` = `$target->getKey()`
- `user_id` = `$actorId` if valid user, else `Auth::id()`, else `null`

No morph map is registered; morph classes are **full FQCNs**.

### 4.2 `patient.portal_activation_sent`

| | |
|---|---|
| **Writer** | `SendActivationMessageListener` (`app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php:34-40`) |
| **Trigger** | `PatientPortalAccountCreated` event after successful WhatsApp send |
| **Target model** | `Patient` |
| **`entity_type`** | `App\Domains\Patients\Models\Patient` |
| **`entity_id`** | `patients.id` |
| **`user_id`** | `$event->actorUserId` (therapist or admin when provided; may be `null` if actor invalid/missing) |
| **`new_values`** | `patient_id`, `actor_user_id` |

Also triggered on **resend** (listener does not check prior-send state) — see §4.4.

### 4.3 `patient.portal_activation_resent`

| | |
|---|---|
| **Writer** | `SendPatientActivationAction` (`app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:60-67`) |
| **Trigger** | Manual/resend when `hadPriorActivationSend()` is true **and** WhatsApp send succeeded |
| **Target model** | `Patient` |
| **`entity_type`** | `App\Domains\Patients\Models\Patient` |
| **`entity_id`** | `patients.id` |
| **`user_id`** | `$data->actorUserId` |
| **`new_values`** | `patient_id`, `actor_user_id` |

Skipped entirely when WhatsApp kill switch off (`areWhatsAppRemindersEnabled()` returns false at line 45-47).

### 4.4 Resend double-audit nuance ⚠️

Flow in `SendPatientActivationAction`:

1. `hadPriorSend = hadPriorActivationSend()` (token exists) — evaluated **before** event dispatch.
2. Event → `SendActivationMessageListener` → on success logs **`patient.portal_activation_sent`**.
3. If `hadPriorSend && $sent` → also logs **`patient.portal_activation_resent`**.

**One resend WhatsApp delivery can produce two audit rows.** Tests assert `resent` on resend but do not assert absence of `sent` (`PatientActivationResendTest.php:109-131`).

If product intent is “one row per WhatsApp message”, aggregation should **not** naively sum all three actions; if intent is “count audit events”, current spec stands.

### 4.5 `reminder.sent`

| | |
|---|---|
| **Writer** | `AppointmentReminderService::send()` (`app/Domains/Appointments/Services/AppointmentReminderService.php:246-259`) |
| **Trigger** | Successful WhatsApp reminder after `markSentIfCurrent()` |
| **Target model** | `AppointmentSchedule` |
| **`entity_type`** | `App\Domains\Appointments\Models\AppointmentSchedule` |
| **`entity_id`** | `appointment_schedules.id` |
| **`user_id`** | **`null`** (system/automation — actor not passed) |
| **`new_values`** | `appointment_id`, `channel` (`whatsapp`), `recipient_kind`, `attempt`, `template`, `content_sid`, `location_type` |

**Verified in local DB:** sample row `entity_id=89` → `appointment_schedules.therapist_id=4`, `user_id=null`.

### 4.6 Explicitly excluded

| Action | Why excluded |
|--------|--------------|
| `therapist.activation_message_sent` | Therapist **receives** onboarding WhatsApp (`SendTherapistActivationMessageListener`, target = `User`) |
| `therapist.activation_message_resent` | Same |
| `reminder.skipped_*`, `reminder.failed_final`, etc. | Not successful patient-facing sends |

---

## 5. Therapist resolution joins

Both owning tables FK `therapist_id` → **`users.id`**:

- `patients.therapist_id` — migration `2026_04_29_000002_create_patients_table.php`, index `idx_patients_therapist_id`
- `appointment_schedules.therapist_id` — migration `2026_04_29_000033_create_appointment_schedules_table.php`

**Therapist Details page IDs:**

| Property | Meaning |
|----------|---------|
| `$therapistId` | `therapist_profiles.id` (from encrypted query param) |
| `$therapistUserId` | `users.id` — **use this for joins** |

Confirmed in `TherapistDetails::loadTherapist()`: `Patient::where('therapist_id', $profile->user_id)`.

### Proposed aggregation query shape

```sql
-- Activation bucket (sent + resent)
SELECT COUNT(*)
FROM audit_logs al
INNER JOIN patients p ON p.id = al.entity_id
WHERE al.action IN ('patient.portal_activation_sent', 'patient.portal_activation_resent')
  AND al.entity_type = 'App\Domains\Patients\Models\Patient'
  AND p.therapist_id = :therapistUserId
  AND al.created_at >= :from AND al.created_at <= :to;

-- Reminders bucket
SELECT COUNT(*)
FROM audit_logs al
INNER JOIN appointment_schedules a ON a.id = al.entity_id
WHERE al.action = 'reminder.sent'
  AND al.entity_type = 'App\Domains\Appointments\Models\AppointmentSchedule'
  AND a.therapist_id = :therapistUserId
  AND al.created_at >= :from AND al.created_at <= :to;
```

**Cross-therapist leakage:** prevented by join on `therapist_id`, not by `audit_logs.user_id`.

Optional sub-breakdown for UI (not required v1): count `sent` and `resent` separately within activation bucket.

Implementation can use two counts or conditional aggregation in one query per bucket; keep logic in repository.

---

## 6. Therapist Details page — layout & integration points

| Item | Value |
|------|-------|
| **Class** | `App\Filament\Admin\Pages\Therapist\TherapistDetails` |
| **View** | `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` |
| **Route slug** | `therapist-details` → `/admin-dashboard/therapist-details?therapist_id={encrypted}` |
| **CSS** | `public/css/filament/Admin/Pages/therapist-details.css` |

**Current layout (top → bottom):**

1. Header + quick actions (edit, export, account toggle)
2. **Overview row** — 2 stat cards (`therapist-details__overview`): Total patients, Current plan
3. **2-column grid** (`therapist-details__grid` @ ≥1024px):
   - **Information** card (`therapist-details__section-card`)
   - **Subscription** card (`therapist-details__section-card--subscription`)
4. **Storage** section (full width, below grid)
5. Subscription actions + subscriptions table partials

**Suggested WhatsApp card placement:** New `therapist-details__section-card` in the grid (may need CSS tweak for 3rd card) **or** dedicated full-width section between grid and Storage — matches “alongside Information/Subscription” without crowding.

**Livewire state to add:** date period props, counts props, methods delegating to service (no SQL in page).

---

## 7. Pattern C date toolbar — reuse API

**Trait:** `App\Filament\Concerns\ValidatesCustomDateRangeApply`

| Method / property | Behavior |
|-------------------|----------|
| `dateFrom`, `dateTo` | Custom range inputs (`wire:model.live`) |
| `applyFilters()` | Calls `applyCustomDateRangeOrNotify($callback)` — requires **both** dates; rejects incomplete/invalid ranges with Filament notification |
| `canApplyCustomDateRange()` | `true` when both dates non-blank |
| `clearDateRange()` | Clears custom dates (page-specific: often also resets period preset) |

**Reference implementations:**

| Page | Presets | Custom Apply |
|------|---------|--------------|
| **Admin Analytics** | `weekly`, `monthly`, `yearly` pills → immediate `setPeriod()` | From/To + Apply → `loadAnalytics()` |
| **System Activity** | `all`, `24h`, `7d`, `30d` pills + Custom pill | Custom row hidden until `datePreset === 'custom'` |
| **Contact Submissions** | Dropdown: all / last_7 / last_30 / last_90 / custom | Custom row when `custom` |

**Calendar range resolver (Analytics):** `AdminAnalyticsDateRangeResolver` / `App\Core\Export\ResolvesPeriodDateRange`

| Preset key | Range |
|------------|-------|
| `weekly` | Current week Mon–Sun |
| `monthly` (default) | Current calendar month |
| `yearly` | Current calendar year |
| Custom (both dates set) | `startOfDay(from)` → `endOfDay(to)` |

**Gap vs spec:** No **`daily`** preset exists today. Add `daily` → `now()->startOfDay()` … `now()->endOfDay()` in a shared resolver (or therapist-specific copy) for “Day” pill.

**Recommended toolbar for WhatsApp card (match Analytics UX):**

- Pills: Day / Week / Month / Year → `setPeriod('daily'|'weekly'|'monthly'|'yearly')` — immediate refresh
- Custom From/To + Apply button (`@disabled(! $this->canApplyCustomDateRange())`)
- Clear when custom applied
- `wire:loading` on stat numbers targeting `setPeriod, applyFilters, clearDateRange`

Reuse markup/CSS classes from `filament/admin/pages/analytics.blade.php` (`admin-analytics__period-pills`, `admin-analytics__date-range`, `pcd-btn`).

---

## 8. Service layer proposal (Phase 2 sketch)

**New interface:** e.g. `App\Domains\System_Loggings\Interface\Services\ITherapistWhatsAppUsageService`

```php
public function getUsageForTherapist(
    int $therapistUserId,
    string $period,      // daily|weekly|monthly|yearly
    string $dateFrom,
    string $dateTo,
): TherapistWhatsAppUsageDTO; // activation, reminders, total
```

- Resolve date range via shared resolver (extend `AdminAnalyticsDateRangeResolver` with `daily` or new small VO).
- Delegate counts to repository.
- Bind in `AppServiceProvider` alongside existing `IAuditLogService` / `ISystemActivityAdminService`.

**Do not** extend send paths, `WhatsAppChannel`, `NotificationDispatcher`, `SendAppointmentReminderJob`, or `AccountActivationService`.

---

## 9. Local data snapshot (dev DB, 2026-09-04)

| Action | Row count |
|--------|-----------|
| `patient.portal_activation_sent` | 0 |
| `patient.portal_activation_resent` | 0 |
| `reminder.sent` | 4 |
| `therapist.activation_message_sent` | 0 |

**Mohammad Ali Abdul Elah Alaaeddine** (34 patients, Epic plan): **not present** in local dev DB. Manual spot-check must run on staging/production where that therapist exists.

**Sanity-check query (reminders vs `reminder_sent_at`):**

```sql
SELECT COUNT(*)
FROM appointment_schedules
WHERE therapist_id = :therapistUserId
  AND reminder_sent_at IS NOT NULL
  AND reminder_sent_at >= :from
  AND reminder_sent_at <= :to;
```

Compare to `reminder.sent` audit count for same therapist/range. Counts may differ if audits were added after legacy sends or if sends failed after marking (unlikely given current code). Useful as plausibility check only.

---

## 10. Phase 2 file checklist (pending approval)

| Layer | Files |
|-------|-------|
| Repository | `IAuditLogRepository.php`, `AuditLogRepository.php` |
| Service | New interface + service + DTO; `AppServiceProvider` binding |
| Date helper | Extend `AdminAnalyticsDateRangeResolver` (or parallel) with `daily` |
| UI | `TherapistDetails.php`, blade partial/card, optional CSS in `therapist-details.css` |
| Tests | Pest unit (repository/service): scoping, boundaries, zero activity, resend double-row behavior; Feature (Therapist Details): card render + filter updates |

---

## 11. Verification plan (Phase 2)

1. Repository/service tests with factory audit rows + patients/appointments for two therapists.
2. Date boundaries: day/week/month/year presets + custom inclusive range edges.
3. Feature test: Livewire `TherapistDetails` — card visible, `setPeriod` / `applyFilters` updates counts.
4. Full Pest suite ×2 in Docker — identical pass/fail/skip before baseline report.
5. Manual: Mohammad Ali record on target environment — compare reminder audit count vs `reminder_sent_at` plausibility.

---

**End of Phase 1 recon — awaiting Najdi confirmation before implementation.**
