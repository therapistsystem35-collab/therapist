# Plan-Based Feature Gating — Task 1 Recon

**Date:** 2026-07-23  
**Scope:** Read-only recon for upcoming plan-based feature gating (`automation_enabled`, `analytics_exports_enabled`, 9-key `analytics_metrics` allowlist). No code, migrations, or tests were modified as part of this audit.  
**Baseline tests:** Full suite run inside the Docker `app` container (see §6).

---

## 1. `subscription_plans` table + model

### 1.1 Current table columns (migrations)

Base table (`2026_04_29_000028_create_subscription_plans_table.php`):

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint PK | |
| `name` | string, unique | Seeded as **Starter** / **Basic** |
| `price` | decimal(10,2) | |
| `max_patients` | unsigned int, default 100 | |
| `max_storage_mb` | unsigned int, default 1024 | |
| `desc` | text, nullable | Intentional short name (do not rename) |
| `is_active` | boolean, default true | |
| `has_1_month` | boolean, default false | |
| `has_3_month` | boolean, default false | |
| `has_6_month` | boolean, default false | |
| `has_12_month` | boolean, default false | |
| `created_at` / `updated_at` | timestamps | |

Added later (`2026_07_20_145726_add_duration_days_to_subscription_plans_table.php`):

| Column | Type | Notes |
|--------|------|-------|
| `duration_days` | unsigned int, nullable | Placed after `has_12_month`; admin “extra days” UI maps here |

**No** `features`, `config`, or other JSON column exists on `subscription_plans`. The only JSON plan snapshot in the subscription domain lives on **`subscriptions.plan_json`** (purchase-time snapshot), not on the plan catalog row.

Related: `discount_subscription_plans` holds per-plan discount rows (billing-period booleans, `discount_type`, `discount_value`, `expiry_date`, `is_active`).

### 1.2 `SubscriptionPlan` model

File: `app/Domains/Subscriptions/Models/SubscriptionPlan.php`

**`$fillable`:** `name`, `price`, `max_patients`, `max_storage_mb`, `desc`, `is_active`, `has_1_month`, `has_3_month`, `has_6_month`, `has_12_month`, `duration_days`

**`casts()`:** `price` → float; `is_active` / billing booleans → boolean; `max_patients`, `max_storage_mb`, `duration_days` → integer

**Relationships:** `subscriptions()` → `Subscription` via `plan_id`; `discounts()` → `DiscountSubscriptionPlan`

There is also an enum `App\Domains\Subscriptions\Enums\SubscriptionPlan` (domain enum, not the Eloquent model).

### 1.3 Seeded plan names

`database/seeders/SubscriptionPlanSeeder.php` defines exactly two active catalog plans:

- **Starter** — $15, 50 patients, 1024 MB
- **Basic** — $30, 150 patients, 3072 MB

Both enable all four billing periods (`has_1_month` … `has_12_month`).

### 1.4 Plan resolution at runtime

**Important:** `TherapistProfile` has **no** Eloquent relationship to `Subscription` or `SubscriptionPlan`. Resolution is **User-centric**, not `TherapistProfile → Subscription → SubscriptionPlan`.

#### Access window (panel on/off)

`TherapistSubscriptionGuard` (`app/Domains/Therapists/Support/TherapistSubscriptionGuard.php`) checks only:

```text
User → therapistProfile.subscription_ends_at (past = expired)
```

It does **not** load `Subscription` or `SubscriptionPlan` for gating.

#### “Current plan” for display / account context

`TherapistSubscriptionAccountService::buildAccountContext()` (`app/Domains/Subscriptions/Services/TherapistSubscriptionAccountService.php`):

```text
User (therapist, auth id = subscriptions.therapist_id)
  → ISubscriptionRepository::findLatestPlanSubscriptionForTherapist(userId)
      → Subscription (latest row with plan_id NOT NULL, orderByDesc id)
          → plan() BelongsTo SubscriptionPlan (plan_id)
          → fallback: subscriptions.plan_json snapshot (name, max_patients, max_storage_mb)
```

Returns `current_plan_id`, `current_plan_name`, and formatted `current_plan` array (limits, status, price labels).

#### Operational limits (patients / storage)

On subscribe/assign, plan limits are **copied onto the profile**, not read live from `subscription_plans` on every request:

- `TherapistSelfSubscriptionService` / `TherapistSubscriptionAssignmentService` call `SubscriptionPlanUsageGuard::profileLimitsFromPlan($plan)` then update `therapist_profiles.max_patients` and `max_storage`.
- Runtime enforcement uses **`therapist_profiles.max_patients` / `max_storage`** (`TherapistProfileUsageGuard`, `SubscriptionPlanUsageGuard` at assignment time only).

So: **catalog plan** → **subscription row + snapshot** → **profile columns** → **runtime guards**. Changing a plan row in admin does not retroactively change existing therapists until they re-subscribe or are reassigned.

#### Repository entry points

| Method | File | Purpose |
|--------|------|---------|
| `findLatestPlanSubscriptionForTherapist(int $therapistUserId)` | `SubscriptionRepository` | Primary “active catalog plan” lookup |
| `findLatestForTherapist(int $therapistUserId)` | same | Includes manual extensions (`plan_id` null) |
| `findLatestCancellablePlanSubscriptionForTherapist(...)` | same | Active + cancellable |

---

## 2. Admin plan-editing UI

### 2.1 Pages

| Page | Slug / nav | View |
|------|------------|------|
| `App\Filament\Admin\Pages\SubscriptionPlans` | Nav: Business → Subscription Plans | `filament.admin.pages.subscription-plans` |
| `App\Filament\Admin\Pages\PlanDetails` | Hidden nav; `?plan_id=` query | `filament.admin.pages.plan-details` |

Both use **Alpine + Livewire tm-* modals** (Pattern A), not Filament Form schemas.

### 2.2 Form fields (create + edit)

Shared field set (from `SubscriptionPlans::$createData` / `$editData`, `planToEditFormData()`, and `subscription-plan-edit-form-fields-alpine.blade.php`):

| Field | UI section |
|-------|------------|
| `name` | Plan identity & pricing |
| `price` | Plan identity & pricing |
| `max_patients` | Feature limits |
| `max_storage_mb` | Feature limits |
| `has_1_month`, `has_3_month`, `has_6_month`, `has_12_month` | Billing periods (toggles partial) |
| `duration_days` | Extra days (`subscription-plan-extra-days-fields` partial; nullable) |
| `desc` | Description & status |
| `is_active` | Description & status |

**PlanDetails** adds discount CRUD (`createDiscountData`: `discount_type`, `discount_value`, `is_active`, `expiry_date`, billing toggles) but reuses the same plan edit fields for the plan itself.

Validation: `SubscriptionPlans::rules()` / `PlanDetails::rules()` delegate constraints to `SubscriptionPlanFieldGuard::constraints()` and billing rules to `SubscriptionPlanFieldGuard::payloadHasDuration()`.

### 2.3 Save persistence path

**Create (SubscriptionPlans only):**

```text
SubscriptionPlans::createPlan()
  → validate createOnlyRules()
  → CreateSubscriptionPlanDTO::fromArray($createData)
  → CreateSubscriptionPlanAction::execute($dto)
  → SubscriptionPlanService::createPlan()
  → SubscriptionPlanRepository::create()
  → Event: SubscriptionPlanCreated
```

**Update (both pages):**

```text
submitEditPlanFromClient(planId, clientEditData) / updatePlan()
  → SubscriptionPlans::normalizeDurationDaysFields()  // strips extra_days*, therapist_* keys
  → UpdateSubscriptionPlanDTO::fromArray($editData)
  → UpdateSubscriptionPlanAction::execute($planId, $dto)
  → SubscriptionPlanService::updatePlan()
  → SubscriptionPlanRepository::update()
  → Event: SubscriptionPlanUpdated (+ audit via RecordSubscriptionPlanAuditLogs)
```

**Delete:** `PlanDetails::confirmDeletePlan()` → `DeleteSubscriptionPlanAction` (blocked if subscriptions exist).

### 2.4 JSON-editing patterns to match stylistically

There is **no** admin UI today for editing arbitrary JSON on plans. Closest conventions:

1. **Alpine draft + JSON bootstrap script** — plan rows embedded in `<script type="application/json" id="subscription-plans-rows-payload">` and parsed client-side (`plansById = JSON.parse(...)`). Same pattern on Plan Details for subscriptions-by-id.
2. **Boolean toggles** — billing period checkboxes via `subscription-plan-billing-period-toggles` partial (`x-model="editPlanDraft.has_*"`).
3. **Sectioned tm-* form** — `subscription-plan-edit-form-fields-alpine.blade.php` with `tm-section`, `tm-grid`, `tm-field`.
4. **DTO + Action + Service** — all plan writes go through readonly DTOs; pages stay thin.

For a 9-key `analytics_metrics` allowlist, a **CheckboxList-style multi-select** (billing-period toggles) or explicit boolean columns would match existing plan-editing UX better than a raw JSON textarea.

---

## 3. Analysis page (`/physio-dashboard/analysis`)

### 3.1 Page + service stack

| Layer | File |
|-------|------|
| Filament page | `app/Filament/Physio/Pages/Analysis.php` (slug `analysis`, uses `RequiresActiveTherapistSubscription`) |
| Blade | `resources/views/filament/physio/pages/analysis.blade.php` |
| Service | `app/Domains/Analytics/Services/AnalyticsService.php` |
| Repository | `app/Domains/Analytics/Repositories/AnalyticsRepository.php` |
| Filter DTO | `AnalyticsFilterData(therapistId, from, to)` |

`Analysis::loadAnalytics()` builds `AnalyticsFilterData` with `therapistId = (int) auth()->id()` (therapist **user id**, same as `appointment_schedules.therapist_id` / `patients.therapist_id`).

### 3.2 Nine allowlist metrics vs page widgets

The task’s nine gated metrics map to code as follows. **Two additional widgets** on the page are **not** in that list: **Appointments booked vs completed** and **Key insight** (derived text).

| # | Task name | Livewire property | Service method | Repository method | Cache metric slug | Blade location |
|---|-----------|-------------------|----------------|-------------------|-------------------|----------------|
| 1 | Stat cards | `$statCards` | `getStatCards()` | `getStatCards()` | `stat-cards` | `analysis.blade.php` L86–136 `.analytics-stat-grid` (4 cards: sessions completed, total patients, new patients, no-show rate) |
| 2 | Session status breakdown | `$appointmentStatus` | `getAppointmentStatusBreakdown()` | `getAppointmentStatusBreakdown()` | `appointment-status` | L174–199 `#chart-appointment-status` doughnut + legend |
| 3 | Session peak hours | `$peakHours` | `getPeakHours()` | `getPeakHours()` | `peak-hours` | L228–242 `#chart-peak-hours` bar chart |
| 4 | Session busiest days | `$busiestDays` | `getBusiestDays()` | `getBusiestDays()` | `busiest-days` | L317–331 `#chart-busiest-days` bar chart |
| 5 | Case opened vs closed | `$casesOpenedVsClosed` | `getCasesOpenedVsClosed()` | `getCasesOpenedVsClosed()` | `cases-opened-closed` | L203–227 `#chart-cases-opened-closed` |
| 6 | Case body areas | `$bodyAreas` | `getBodyAreas()` | `getBodyAreas()` | `body-areas` | L246–261 `#chart-body-areas` horizontal bar |
| 7 | Case severity | `$caseSeverity` | `getCaseSeverity()` | `getCaseSeverity()` | `case-severity` | L262–286 `#chart-case-severity` doughnut |
| 8 | Case completion rate | `$caseCompletionRate` | `getCaseCompletionRate()` | `getCaseCompletionRate()` | `case-completion-rate` | L287–313 `.analytics-case-completion-card` (numeric card, not Chart.js) |
| 9 | Inactive patients list | `$inactivePatients` | `getInactivePatients()` | `getInactivePatients()` | *(separate key, see §5)* | L333–407 table in `.analytics-inactive-card` |

**Not in the 9-key list (present today):**

| Widget | Property | Service | Repository cache slug |
|--------|----------|---------|-------------------------|
| Appointments booked vs completed | `$bookedVsCompleted` | `getBookedVsCompleted()` | `booked-vs-completed` |
| Key insight banner | `$keyInsight` | `getKeyInsight()` | *(derived; no dedicated cache)* |

**Repository methods exist but are unused on this page:** `getSessionsOverTime()`, `getAvgSessionsPerCase()` (no Livewire load / no blade widget).

### 3.3 Data shapes (service output)

Brief shapes after `AnalyticsService` formatting (all period-scoped except inactive patients):

- **statCards:** counts + trend labels (`sessions_completed`, `total_patients`, `new_patients`, `noshow_rate`, `*_trend`, `*_display`)
- **appointmentStatus:** `has_data`, `donut_data`, `legend[]` with label/pct/color
- **peakHours / busiestDays:** `has_data`, `labels[]`, `counts[]`, `peak_index`, `peak_value`
- **casesOpenedVsClosed:** `has_data`, `labels[]`, `opened[]`, `closed[]`, `sparse`
- **bodyAreas:** `has_data`, `labels[]`, `counts[]`
- **caseSeverity:** `has_data`, `donut_data`, `legend[]`
- **caseCompletionRate:** `closed_this_period`, `total_active`, `caseload_in_period`, `rate`, `period_range`, trend flags
- **inactivePatients:** `patients[]` (patient_id, full_name, initials, last_session_date, days_inactive, open_cases_count), `flagged_count`

Charts hydrate from `#analytics-chart-payload` JSON + Chart.js in `@script` block (L434–979).

### 3.4 Export buttons

| Export | UI trigger | Route | Controller | Action |
|--------|------------|-------|------------|--------|
| **PDF (full analytics)** | Header link L12–22 | `GET /physio-dashboard/exports/analytics/pdf` | `PhysioExportController::analyticsPdf` | `ExportPhysioAnalyticsPdfAction` |
| **Excel (multi-sheet)** | Header link L23–33 | `GET /physio-dashboard/exports/analytics/xlsx` | `PhysioExportController::analyticsXlsx` | `ExportPhysioAnalyticsExcelAction` → `AnalyticsExport` (sheets: stat cards, booked vs completed, status, cases, body areas, severity, busiest days, peak hours, inactive patients) |
| **Inactive patients Excel (standalone)** | In-widget button L340–346 (only when `flagged_count > 0`) | `GET /physio-dashboard/exports/inactive-patients` | `PhysioExportController::inactivePatients` | `ExportPhysioInactivePatientsExcelAction` |

Query params for PDF/XLSX: `period`, optional `date_from`, `date_to` (same as page filters). Inactive export has **no** date params; uses `getInactivePatientsForExport()` (bypasses widget cache).

Routes registered in `PhysioPanelProvider::authenticatedRoutes()`. All analytics exports call `authorizePhysioAnalytics()` → therapist profile + `viewAny` Patient policy.

**Note:** `Analysis.php` defines private `buildExportData()` but exports are **HTTP GET routes**, not Livewire actions — the page never calls `buildExportData()` for downloads.

### 3.5 Ambiguity: `AnalyticsService::getStatCards()` profile lookup

Inside `getStatCards()`, after repository fetch, the service runs:

```php
DB::table('therapist_profiles')->where('id', $filter->therapistId)->value('user_id');
```

But `$filter->therapistId` is the **therapist user id** everywhere else. This lookup treats it as **`therapist_profiles.id`**, which is inconsistent and likely wrong for trend’s `total_patients` previous-period adjustment. Flag for later tasks — do not assume this path is correct without verification.

---

## 4. Automation dispatch path

### 4.1 Appointment reminders (`SendAppointmentReminderJob`)

**Not driven by a scheduled console command.** Reminders are **event-driven per appointment**:

```text
AppointmentService (create appointment)
  → AppointmentReminderService::arm($appointment, 'create', $therapistId)
      → guards: patient present, status Scheduled, reminder_sent_at null, start >= now+24h
      → SendAppointmentReminderJob::dispatch($appointmentId, $jobId)->delay($remindAt)
```

Also armed on:

- `resetAndReconcileAfterStartChange()` → `'reschedule'`
- `reconcileAfterRestore()` → `'restore'`

Job handle chain:

```text
SendAppointmentReminderJob
  → SendAppointmentReminderAction
  → AppointmentReminderService::send()
  → IMessageChannel (WhatsApp template: config services.twilio.whatsapp_appointment_reminder_template)
```

Invalidation: `AppointmentReminderService::invalidate()` clears `reminder_job_id` on cancel/status change (called from appointment lifecycle elsewhere).

### 4.2 Subscription expiry WhatsApp

**Scheduled**, not per-appointment:

| Command | Schedule | Behavior |
|---------|----------|----------|
| `theralink:send-subscription-expiry-whatsapp` | Hourly (`routes/console.php`) | Queries `TherapistProfile` where `subscription_ends_at` in next 24h (tomorrow’s date), respects `AdminSetting.expiry_reminders`, inserts `SubscriptionExpiryWhatsAppDelivery`, dispatches `SendSubscriptionExpiryWhatsAppJob` |
| `theralink:check-subscription-expiry` | Daily 08:00 | In-app notifications at 7d/1d/expired; marks subscription expired |
| `theralink:grant-subscription-expiry-grace` | Daily 06:00 | Grace days + renewal notification |

WhatsApp job: `SendSubscriptionExpiryWhatsAppJob` → `IMessageChannel` with `whatsapp_subscription_expiry_template`.

### 4.3 Case-closed notification

**Not a queue/WhatsApp automation.** On case close:

```text
InjuryService (update/close paths)
  → notifyCaseClosed($injury)
  → INotificationService::notify(new CaseClosed(...))  // in-app inbox only
```

Event: `App\Domains\Notifications\Events\Clinical\CaseClosed`. No `ShouldQueue` job in this path.

### 4.4 Other scheduled automation-adjacent jobs (for context)

| Scheduled item | Type |
|----------------|------|
| `theralink:send-monthly-neglected-cases-report` | Console command (monthly) |
| `ResendDuePatientActivationLinksJob` | Queue job, hourly |
| `AutoDeclineStalePendingReportsAccessJob` | Queue job, every 30 min |

These are separate from appointment reminders; include in “automation category” scoping decisions for Task 2+.

### 4.5 OTP send — must stay unconditional

**Entry:** Password recovery flow (not subscription-gated today).

```text
PasswordRecoveryController::sendRecovery / resendOtp
  → InitiatePasswordRecoveryAction
  → PasswordRecoveryService::initiateRecovery($input)
```

Phone path (`initiatePhoneRecovery`):

1. Rate limit: `password-reset-otp:{userId}` (3/hour)
2. Persist hashed OTP on `users.otp_code` / `otp_expires_at`
3. `DispatchPasswordResetOtpJob::dispatch($userId, $plainOtp, 'whatsapp', $phone)->afterResponse()`

Job sends via `IMessageChannel` + `config('services.twilio.whatsapp_otp_template')`.

Email path uses `ResetPasswordNotification` (mail), same OTP storage.

Verify/resend: `PasswordRecoveryController`, `PasswordRecoveryService::verifyOtp()`.

**Do not gate:** `PasswordRecoveryService`, `DispatchPasswordResetOtpJob`, or Twilio OTP template dispatch.

### 4.6 Account activation WhatsApp — must stay unconditional

**Patient portal activation**

```text
PatientPortalAccountCreated event
  → SendActivationMessageListener
  → SendPatientActivationMessageAction
  → NotificationDispatcher::sendActivationMessage()
  → IMessageChannel (ActivationWhatsAppVariables / whatsapp_activation_template)
```

Also: `ResendDuePatientActivationLinksJob` (hourly schedule) for due resends.

**Therapist account activation**

```text
TherapistAccountCreated event
  → SendTherapistActivationMessageListener (ShouldQueue)
  → SendTherapistActivationMessageAction
  → IAccountActivationService::issueActivationUrl + IMessageChannel (same activation template)
```

**Do not gate:** activation listeners/actions, `NotificationDispatcher::sendActivationMessage`, `SendTherapistActivationMessageAction`, or scheduled `ResendDuePatientActivationLinksJob`.

---

## 5. Caching conventions (plan-adjacent / therapist-scoped)

### 5.1 Analytics (primary reference for metric gating cache)

File: `AnalyticsRepository`

| Key pattern | TTL | Invalidation |
|-------------|-----|--------------|
| `analytics:version:{therapistUserId}` | Persistent counter | `bustAnalyticsCache()` → `Cache::increment` |
| `analytics:{therapistUserId}:v{version}:{metric}:{from}:{to}` | 120s (`ANALYTICS_TTL_SECONDS`) | Version bump busts all period metrics |
| `therapist:{therapistUserId}:inactive_patients` | 300s (`INACTIVE_PATIENTS_TTL_SECONDS`) | **Not** tied to version bump; no observer bust today |

Metric slugs used in `rememberForPeriod()`: `stat-cards`, `booked-vs-completed`, `appointment-status`, `cases-opened-closed`, `peak-hours`, `body-areas`, `case-severity`, `case-completion-rate`, `busiest-days`, `sessions-over-time`, `avg-sessions-per-case`.

**Invalidation triggers:** Eloquent observers call `AnalyticsRepository::bustAnalyticsCache($therapistUserId)` on create/update/delete/restore of:

- `Patient` (`PatientAnalyticsObserver`)
- `AppointmentSchedule` (`AppointmentScheduleAnalyticsObserver`)
- `Injury` (`InjuryAnalyticsObserver`)
- `WorkoutSession` (`WorkoutSessionAnalyticsObserver`)

### 5.2 Admin therapist stats

`TherapistService`:

| Key | TTL | Invalidation |
|-----|-----|--------------|
| `admin:therapists:stats` | 60s | `forgetStatsCache()` on therapist create/update/delete/suspend paths |
| `admin:dashboard:subscription_stats` | 60s | same |

### 5.3 Patient / case counts (therapist-scoped)

`PatientRepository`:

| Key | TTL | Invalidation |
|-----|-----|--------------|
| `therapist:{therapistUserId}:open_case_count` | 60s (`ACTIVE_COUNT_TTL_SECONDS`) | Documented: bust explicitly from `PatientService` / unlink actions |
| `therapist:{therapistUserId}:closed_case_count` | 60s | same |
| `system:patients_user_list` | 120s | Bust on any therapist patient create |

`countForTherapist()` is **not** cached (live query).

### 5.4 Suggested style for new plan feature-access cache

Follow analytics version-key pattern or a dedicated key:

```text
plan_features:{therapistUserId}          // or subscription_plan:{planId}:features
TTL: 60–120s
Invalidate on: SubscriptionPlanUpdated, therapist subscribe/assign, optional manual bust
```

Use static key helpers (like `inactivePatientsCacheKey()`) and document bust sites alongside subscription/plan mutations.

---

## 6. Baseline test suite

**Command:**

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test
```

**Result (2026-07-23):**

| Outcome | Count |
|---------|------:|
| Passed | 2216 |
| Failed | 29 |
| Skipped | 3 |
| Assertions | 12956 |
| Duration | 341.76s |
| Exit code | 2 |

Failures are pre-existing (navigation search, CSP/asset tests, public homepage, several Filament feature tests, etc.) — not introduced by this recon. See `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-22.md` for overlap.

---

## 7. Ambiguities & inconsistencies to resolve in Task 2+

1. **No feature columns yet** — Task assumes `automation_enabled`, `analytics_exports_enabled`, and `analytics_metrics`; none exist on `subscription_plans`. Need migration + DTO/form updates.

2. **Profile snapshot vs live plan** — Limits/features on the profile are copied at subscribe time. Should feature flags apply from **live plan row**, **subscription snapshot**, or **profile**? Current patient/storage limits use profile columns.

3. **Nine metrics vs page widgets** — Page has 11 visual sections if counting booked-vs-completed and key insight. Confirm whether exports gate as one `analytics_exports_enabled` or per-export.

4. **`analytics_metrics` key names** — Repository uses kebab slugs (`stat-cards`, etc.). Task says “9-key allowlist”; align naming in migration/UI with cache slugs or service method names.

5. **Inactive patients cache isolation** — Widget cache is not version-busted; export uses uncached `getInactivePatientsForExport()`. Feature gating should account for both paths.

6. **`AnalyticsService` therapist_profiles.id lookup** — Likely bug/inconsistency with `therapistId` semantics (see §3.5).

7. **`desc` column** — Intentional short name; preserve in any plan form/audit work.

8. **Automation scope** — Appointment reminders are per-appointment delayed jobs, not batch-scheduled. Subscription expiry WhatsApp is batch-scheduled. Case-closed is in-app only. Task should define which paths `automation_enabled` covers.

9. **OTP / activation** — Clearly separate from subscription automation; document as allowlisted in policy/service layer to prevent accidental gating.

---

## 8. Files index (primary touchpoints for Task 2)

| Area | Paths |
|------|-------|
| Plan model / migrations | `app/Domains/Subscriptions/Models/SubscriptionPlan.php`, `database/migrations/2026_04_29_000028_*`, `2026_07_20_145726_*` |
| Plan admin UI | `app/Filament/Admin/Pages/SubscriptionPlans.php`, `PlanDetails.php`, `resources/views/filament/admin/pages/subscription-plans*.blade.php`, `partials/subscription-plan-edit-form-fields-alpine.blade.php` |
| Plan writes | `Create/UpdateSubscriptionPlanAction`, `SubscriptionPlanService`, `UpdateSubscriptionPlanDTO` |
| Plan resolution | `SubscriptionRepository`, `TherapistSubscriptionAccountService`, `TherapistSelfSubscriptionService` |
| Analysis | `app/Filament/Physio/Pages/Analysis.php`, `resources/views/filament/physio/pages/analysis.blade.php`, `AnalyticsService`, `AnalyticsRepository` |
| Exports | `PhysioExportController`, `ExportPhysioAnalytics*Action`, `ExportPhysioInactivePatientsExcelAction`, `PhysioPanelProvider` routes |
| Appointment automation | `AppointmentReminderService`, `SendAppointmentReminderJob`, `AppointmentService` |
| Subscription WhatsApp | `SendSubscriptionExpiryWhatsAppCommand`, `SendSubscriptionExpiryWhatsAppJob` |
| OTP / activation | `PasswordRecoveryService`, `DispatchPasswordResetOtpJob`, `SendActivationMessageListener`, `SendTherapistActivationMessageListener` |
| Caching | `AnalyticsRepository`, analytics observers, `TherapistService`, `PatientRepository` |
