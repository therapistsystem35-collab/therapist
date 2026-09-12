# Phased plan — cross-domain coupling (Events, ports, orchestrators)

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§3.4, §3.2 Events, §10 Layering)  
**Architecture rule:** `.cursor/rules/theralink-ddd-laravel-architecture.mdc` — *“Cross-domain communication MUST use Events + Listeners only. Domains must never directly call services from another domain.”*  
**Type:** Execution plan (no code changes in this document)  
**Goal:** Remove **command / side-effect** coupling between domains without turning reads, entitlement checks, or money writes into fire-and-forget events — **without** changing product behavior, notification copy, audit event names, or queue contracts.

**Status:** Phase 0 done (2026-09-12) — Phases 1–9 not started

---

## 0. What this plan fixes (and what it must not “fix”)

Audit §3.4 counted **~140 import sites** of `App\Domains\{Other}` inside `app/Domains`. A later full scan is closer to **~600 cross-domain `use` lines / ~132 domain pairs**. Most of those are **not** the bug.

If you “event everything,” you will break:

- Dashboards / exports that need **an answer now** (empty briefing, missing PDF).
- Feature gates that need a **boolean before a write** (WhatsApp spam, reminders armed for unpaid therapists).
- Therapist create that **charges a plan** (partial charge + rolled-back user, or user without subscription).

### In scope

| Audit example | Real problem | Correct tool |
|---------------|--------------|--------------|
| `PatientService` → PatientPortal + Therapists limit notify | Write path **calls other domains’ Actions/Services** after patient create | Domain Event + Listener (`afterCommit`) |
| `InjuryService` → `QueuePatientCaseReportEmailAction` | Clinical close **orchestrates portal email** | Domain Event + queued Listener (keep Queue action in PatientPortal) |
| `GetDailyBriefingAction` → Analytics + Patients (+ Appointments, Finance) | **Read composition** living in Therapists | Keep composition; optional query ports. **Do not event.** |
| `GeneratePhysioExportAction` → Analytics, Appointments, Finance, Patients | **Application orchestrator** calling per-domain export Actions | Keep Exports as orchestrator; optional export ports. **Do not event.** |
| `AppointmentReminderService` → `IFeatureAccessService` | Entitlement **question**, not a fact-that-happened | Capability port (keep sync). **Do not event.** |

### Explicitly out of scope (do later / other checkpoint tracks)

- Fat Filament page extraction → `docs/[01] Checkpoints/filament pages/`
- Forms / Pattern A → `docs/[01] Checkpoints/forms/`
- Policies for domains that lack them (do **not** block decoupling; add Policy only if a phase touches an unauthorized write)
- ValueObjects, UUID migration, `DTO` vs `DTOs` rename
- Deleting unused Notifications DTO classes until Phase 9 (they are dead, not coupling)

**Coordination with fat-pages plan:** that plan already says *only introduce Events when an extraction creates a new cross-domain side effect*. This plan is the home for **existing** side-effect coupling. Do not invent new `DomainAService::execute()` calls from Domain B while thinning pages — call an Action in the owning domain, or fire an event.

---

## 1. Decision taxonomy (read this before any PR)

Every cross-domain `use` is one of six kinds. **Only category E becomes Events.**

| Cat | Meaning | Example | Allowed? | Tool |
|-----|---------|---------|----------|------|
| **A** | Shared kernel / identity | `Users\Models\User`, `UserRole` | **Yes** | Leave (or later move helpers into `app/Core` / Users Support) |
| **B** | Shared infra hub | `INotificationService`, `IAuditLogService`, `IAdminSettingService`, `IMessageChannel`, Storage cleanup | **Yes** (intentional) | Keep injecting the **interface**. Notifications “events” under `app/Domains/Notifications/Events` are **payload DTOs** for `notify()`, not Laravel listeners. |
| **C** | Eloquent relation models | `Patient` has `Injury`, `AppointmentSchedule` | **Yes** (Laravel hybrid) | Models may type-hint other domains’ Models. Do not start calling their Services from the Model. |
| **D** | Query / read composition | Daily briefing, Analytics, AdminAnalytics, export **data** pulls | **Yes as composition** | Application orchestrator or **query port**. Never events. |
| **E** | Command / side-effect | Create patient → portal inbox row; close case → email job; therapist create → charge card | **No direct Service/Action call** | Domain Event + Listener **or** a named Application orchestrator that owns **multiple writes** |
| **F** | Support / guard leakage | `TherapistSubscriptionGuard` in Appointments; `PhoneE164Normalizer` in Patients used by Therapists; `PatientDocumentStorage` used by Exports | **Move, don’t event** | Relocate class to the owning domain or Core; keep the same public API |

### When to use which pattern

```
Did a fact already happen, and another domain should react (notify, email, cache bust)?
  → Domain Event owned by the originating domain
  → Listener in the reacting domain
  → Dispatch AFTER DB commit (Event::dispatch after transaction, or ShouldDispatchAfterCommit / listener afterCommit)
  → Queue the listener if it does I/O (WhatsApp, mail, R2)
  → Listener failure MUST NOT roll back the originating write
     (isolate: queued listener + try/catch that reports via SystemErrorReporter, same as today)

Do you need a yes/no BEFORE doing work (plan feature, lockout, quota)?
  → Sync capability / billing port (IFeatureAccessService, IBillingAccess)
  → Never a listener — you cannot ask a listener for a boolean

Do several WRITES have to succeed together or compensate (user + subscription + payment)?
  → Application orchestrator Action (Admin/Therapists provisioning)
  → Not a fan-out of events for the charge itself
  → Events only for optional after-effects (activation WhatsApp — already TherapistAccountCreated)

Do you need a document / dashboard assembled from many domains?
  → Orchestrator (Exports) or Query Action (GetDailyBriefing)
  → Optional ports so the orchestrator depends on interfaces, not concrete foreign Actions
```

### Copy these existing patterns (do not invent a third event style)

| Pattern | Where it already works | Reuse |
|---------|------------------------|--------|
| Origin event + same-domain queued listener | `Therapists\TherapistAccountCreated` → `SendTherapistActivationMessageListener` (`ShouldQueue`) | I/O after create |
| Origin event + listener that calls another domain | `PatientPortal\PatientPortalAccountCreated` → `SendActivationMessageListener` → Automation | Activation WhatsApp |
| Origin event + infra listeners | `Subscriptions\PaymentAmountUpdated` → audit + `BustAdminBillingCacheListener` | Cache + audit |
| Notifications hub (not Laravel Event) | `InjuryService` → `INotificationService::notify(new CaseClosed(...))` | In-app inbox only |

Wire new listeners in `app/Providers/AppServiceProvider.php` next to the existing `Event::listen(...)` block (~lines 402–415). Do **not** introduce a second EventServiceProvider unless Phase 0 explicitly adds one for discoverability.

---

## 2. Safety rules (every phase)

1. **One coupling cluster per PR.** Example: patient-create side effects is one PR. Do not also move `TherapistSubscriptionGuard` in that PR.
2. **Behavior freeze.** Same audit log names (`patient.created`, `reminder.skipped_feature_gate`, `reminder.skipped_subscription_lockout`), same notification types, same queue job classes, same `afterCommit` job dispatch for mail/export/reminders.
3. **Commit first, side effect second.** Today `PatientService::createForTherapist` already runs limit/link notify **after** `DB::transaction`. Keep that. If you fire a Laravel event **inside** the transaction, use `ShouldDispatchAfterCommit` on the event **or** dispatch only after the transaction closure returns.
4. **Quota / entitlement stays synchronous.** `TherapistProfileUsageGuard` (hard fail before insert) and `IFeatureAccessService::hasAutomation` must remain in the command path. Moving them to listeners creates over-quota patients and reminder spam.
5. **Idempotency stays in the reacting domain.** Case-report email already uses a claim token + lock in `QueuePatientCaseReportEmailAction`. The listener must call that Action, not reimplement send.
6. **Do not swallow listener exceptions** in Filament Pages. Queued listeners may catch ops failures and call `SystemErrorReporter::report` (existing therapist activation pattern). Sync listeners that run in the HTTP request must not hide 500s.
7. **Feature/Unit gate.** After every phase: `./vendor/bin/pest` green. Add `Event::fake([NewEvent::class])` assertions **in addition to** existing behavior tests — never replace “inbox row exists” with “event was dispatched” only.
8. **Dual-write window.** For one merge, it is acceptable to dispatch the event **and** keep the old direct call behind a flag **only if** tests prove no double notify. Prefer strangler: extract listener that contains the **moved** call, swap the producer to event-only in the **same** PR, run the existing Feature tests.
9. **Do not rename Events/DTO folders** in these PRs.
10. **Rollback.** Prefer: new Event + Listener additive, then delete the direct `use` in the producer. Revert = producer still compiles if listener is unused; avoid deleting the old Action until the producer no longer references it.

### Definition of done (whole program)

- [ ] No domain Service/Action **writes** another domain by constructing/injecting that domain’s Action/Service, except: (1) Application orchestrators listed in §6 (Exports, therapist provisioning), (2) infra hubs (B), (3) capability ports (Phase 3).
- [ ] Every new domain Event has: owner domain, listener domain, `afterCommit` story, Feature test that still asserts the **user-visible** effect.
- [ ] Architecture Pest test (Phase 0 allowlist → Phase 9 fail-on-new) is green.
- [ ] Unused Laravel events are either wired or deleted so the catalog matches runtime.

---

## 3. Current state (snapshot for planning)

### 3.1 Laravel `Event::listen` (the real bus)

Registered in `AppServiceProvider`:

| Event | Listener | Notes |
|-------|----------|--------|
| `Users\AdminUserCreated` / `AdminUserUpdated` | `RecordAdminUserAuditLogs` | Infra |
| `Subscriptions\SubscriptionPlanCreated/Updated/Deleted` | audit + `BustPlanFeaturesCacheListener` on Updated | Good |
| `Subscriptions\PaymentAmountUpdated` | audit + `BustAdminBillingCacheListener` | Good (hits AdminAnalytics cache — D/B) |
| `PatientPortal\PatientPortalAccountCreated` | `SendActivationMessageListener` | Template for Phase 1–2 |
| `Therapists\TherapistAccountCreated` | `SendTherapistActivationMessageListener` | Template for queued I/O |
| Login / lock / health | System_Loggings + session | Infra |

**Dispatched with no listeners:** `DiscountSubscriptionPlanCreated/StatusChanged`, `Exercises\ExerciseCreated/Updated/Deleted`. Harmless noise; clean in Phase 9.

### 3.2 Notifications hub DTOs (~19)

Consumed via `INotificationService::notify()`. This **is** cross-domain, but it is the **allowed B hub**. Do not convert these to Laravel listeners just to look more DDD — you would duplicate the inbox writer.

**Unused DTOs** (delete or wire in Phase 9): `PatientInactivity`, `AssessmentDue`, `ExercisePlanAssigned`, `SessionCompleted`, `SubscriptionStatusChanged`.

### 3.3 The five audit sites (as-built)

**A. `Patients/Services/PatientService` (and duplicate `AdminCreatePatientAction`)**

After the users+patients transaction:

- `TherapistProfileUsageGuard` — **sync gate, keep**.
- `PatientLimitNotificationService::notifyAfterCountIncrease($therapistUserId, $previous, $current)` — **E**, best-effort inbox when count crosses a plan max.
- `NotifyPatientTherapistLinkedAction::execute($patientUserId, $therapistUserId)` — **E**, in-app `therapist_linked` when linking an **existing** user that already had another relationship.
- `IPatientPortalService` is **constructor-injected and unused** on this path — dead DI.
- Reports access still uses Notifications hub (`ReportsAccessRequested`) — **B, keep**.

Same two E calls exist in `Patients/Actions/Admin/AdminCreatePatientAction.php`. **Both producers must change in the same phase** or Admin create stays coupled / doubles later.

**B. `Injuries/Services/InjuryService`**

On first close that now has a report (`updateCase` when status becomes closed, and `closeCase`):

```php
$this->queueCaseReportEmail->execute($closed, 'first_close');
```

`QueuePatientCaseReportEmailAction` re-loads the injury, requires closed + report + reports access Approved, claim-token under lock, `SendPatientCaseReportEmailJob::dispatch(...)->afterCommit()`. Failures are skipped/audited — close must not fail because mail failed.

`PatientPortalService` also calls the same Queue action on `'reports_access_approved'` — **same domain**, leave it.

**C. `Therapists/Actions/GetDailyBriefingAction`**

`execute(User $therapist): DailyBriefingData` — **all reads**: appointments today/week, pending follow-ups, open-case count, analytics key insight, finance cached stat cards, unread notification count. Category **D**.

**D. `Exports/Actions/GeneratePhysioExportAction`**

Match on `PhysioExportType`, call per-domain export Actions, `PatientDocumentStorage::disk()->put` to R2, mark request Ready. Invoked from **queued** `GeneratePhysioExportJob` (already `afterCommit` from request Actions). Category **D orchestrator** + Storage **F**.

**E. `Appointments/Services/AppointmentReminderService::arm`**

```php
if (! $this->featureAccessService->hasAutomation((int) $appointment->therapist_id)) {
    // audit reminder.skipped_feature_gate; return
}
if ($therapist instanceof User && TherapistSubscriptionGuard::isLockedOut($therapist)) {
    // audit reminder.skipped_subscription_lockout; return
}
```

Then delayed `SendAppointmentReminderJob`. Same pair of gates appears on `MonthlyNeglectedCasesReportService`, `SendFixedTimeAppointmentRemindersCommand`, `SendSubscriptionExpiryWhatsAppCommand`. Category **capability port + F guard**, not E-that-should-be-an-event.

### 3.4 Other E / F you will hit later (ranked)

| Rank | Coupling | Phase |
|------|----------|--------|
| 1 | `TherapistService` → Subscriptions repos + payment gateway on create/update | 6 |
| 2 | Patient create limit + link notify (duplicate Admin path) | 1 |
| 3 | Injury close → queue case report email | 2 |
| 4 | Reminder / neglected-cases / commands → feature + lockout | 3 |
| 5 | `UpdateTherapistReminderTimingAction` → `RearmTherapistUpcomingRemindersAction` | 4 |
| 6 | Therapists/Automation → `IAccountActivationService` (lives in PatientPortal) | 7 |
| 7 | `TransferGuardianPortalAccessAction` → activation + send message | 7 |
| 8 | Phone normalizer / `PatientDocumentStorage` sprawl | 5 |
| 9 | Exports + Daily briefing composition | 8 (optional tightening) |

---

## 4. Phase overview (order is the safety mechanism)

```
Phase 0  Guardrails, allowlist, event conventions, architecture test (warn-only)
   ↓
Phase 1  Patient create side effects → events   [audit example 1]
   ↓
Phase 2  Case closed report email → event       [audit example 2]
   ↓
Phase 3  Capability / billing ports (no events) [audit example 5]
   ↓
Phase 4  Therapist reminder timing → Appointments listener
   ↓
Phase 5  Shared kernel moves (phone + document disk) — F only
   ↓
Phase 6  Therapist provisioning orchestrator (money) — last of the writes
   ↓
Phase 7  Activation port (stop Therapists/Automation depending on PatientPortal)
   ↓
Phase 8  Exports + Daily briefing — document + optional ports  [audit examples 3–4]
   ↓
Phase 9  Unused events cleanup + architecture test fail-on-new
```

**Why this order**

| Earlier | Later | Reason |
|---------|-------|--------|
| 1–2 Events for **optional I/O** | 6 Money orchestrator | Side-effect events are revert-safe and already look like today’s after-transaction calls. Charging a card is not. |
| 3 Ports before more Events | — | Stops people from “eventing” `hasAutomation` while touching reminder tests. |
| 4 Rearm | 6 Provision | Isolated write-follow-up; does not touch billing. |
| 5 Kernel moves | 8 Exports ports | Moving `PatientDocumentStorage` unblocks Exports cleanup without changing export orchestration. |
| 8 Read composition last | — | Lowest user risk; currently **correct** as composition. Optional. |
| 9 Enforcement last | — | A red architecture test before Phases 1–7 just blocks all other work. |

**Do not parallelize** Phase 1 with Admin patient create work on another branch. **May parallelize** Phase 3 (ports) with Phase 1–2 if the PRs do not touch `PatientService` / `InjuryService`.

---

## 5. Phase catalog

Implement **one phase per PR** (or stacked PRs). Each phase lists: change, leave, tests, exit, do-not-touch.

---

### Phase 0 — Guardrails & baselines (no product behavior change)

**Status:** Done (2026-09-12)

**Why first:** Without an allowlist and an event recipe, later PRs invent three listener styles and “fix” briefing with events.

**Delivered**

1. This folder stays the source of truth (this file).
2. **Allowlist / taxonomy** in §1 — treat as the contract. D (reads) and capability ports are **not** Event work.
3. Pest architecture test with a **frozen snapshot** that may not increase:
   - `tests/Unit/Architecture/CrossDomainImportTest.php`
   - `tests/Unit/Architecture/Support/CrossDomainImportScanner.php`
   - Scans `app/Domains/**/*.php` for `use App\Domains\{OtherDomain}\`
   - Excludes: same domain; `Users\`; Notifications Events + `INotificationService`; `IAuditLogService` / `IAuditLogRepository`; Settings `IAdminSettingService`; Automation `IMessageChannel` / `MessageData`; Storage infra (Interface/Support/DTO/Exceptions/Enums + R2 cleanup + FinalizeDocumentDeletion); Eloquent `Models\` (category C).
   - Tracks category-E style imports only: `Services|Actions|Repositories|Interface\{Services,Repositories,Actions,Gateways}`.
   - **Baseline:** `CROSS_DOMAIN_CATEGORY_E_BASELINE = 64` (2026-09-12). Count must not go up; lowering is good.
   - Phase 9 will flip to deny-list / fail on new illegal E imports.
4. **Event recipe** for developers to copy: `[02] event-recipe.md` (scalar IDs on new queued events; do not widen `TherapistAccountCreated(User)`).

**Tests**

- `tests/Unit/Architecture/CrossDomainImportTest.php` — snapshot + smoke that known audit examples are still detected.
- No product domain Services touched.

**Exit**

- [x] Architecture test exists and is documented in this phase.
- [x] Contract recorded: D and capability ports are **not** Event work (§1 + event recipe).

**Do not touch:** production domain Services.

---

### Phase 1 — Patient create side effects (audit §3.4 example 1)

**Why this first among product changes:** Already runs **after** commit; both callees are best-effort UX (inbox), not entitlement. Closest to `PatientPortalAccountCreated`. Duplicate Admin path would otherwise diverge.

**Producer files**

- `app/Domains/Patients/Services/PatientService.php`
- `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php`

**Keep in the producer (sync)**

- `TherapistProfileUsageGuard` (must throw before insert).
- Audit logs `patient.created` / reports access auto-approve.
- `INotificationService` + `ReportsAccessRequested` (B hub).
- Cache bust after commit (same keys as today).

**Replace direct calls with events (after transaction)**

| Today | Event (Patients owns) | Listener |
|-------|----------------------|----------|
| `PatientLimitNotificationService::notifyAfterCountIncrease(...)` | `PatientTherapistCountIncreased` with `therapistUserId`, `previousCount`, `currentCount` | `Therapists\Listeners\NotifyPatientLimitAfterCountIncreaseListener` → existing `PatientLimitNotificationService` |
| `NotifyPatientTherapistLinkedAction::execute(...)` | `PatientLinkedToExistingTherapist` with `patientUserId`, `therapistUserId` (only when `$existingUserId !== null && ! $isFirstRelationship`) | `PatientPortal\Listeners\NotifyPatientTherapistLinkedListener` → existing Action |

**Also in this PR**

- Remove unused `IPatientPortalService` from `PatientService` constructor (dead coupling). Confirm Admin create does not need it either.
- Payload must include **previous and current counts**. Dropping them “because the listener can recount” races and double-fires the threshold (today’s service is crossing-based + “already notified for this max”).

**Naive event mistakes (do not do)**

- Fire inside `DB::transaction` without after-commit → listener sees rolled-back patient.
- Make limit notify async **without** the count pair → duplicate or missed `PatientLimitReached`.
- Event the **guard** → patients created over quota.

**Tests (must stay green and be extended)**

| File | Assert after change |
|------|---------------------|
| `tests/Feature/Domains/Patients/PatientLimitNotificationTest.php` | Still notifies on crossing; over-cap still throws **in the service**, not in a listener |
| `tests/Unit/Domains/Patients/Services/PatientLinkExistingUserTest.php` | Link path still creates patient; inbox/notification side effect still happens |
| `tests/Feature/Domains/Patients/PatientCreationActivationMessageTest.php` | Create still does **not** auto-send activation |
| `tests/Feature/Domains/PatientPortal/PhaseDReportsAccessAndNotificationTest.php` | Reports access notify unchanged |
| Admin create Feature tests that cover limit/link (search `AdminCreatePatientAction`) | Same events, no double notify |

Add: `Event::fake` + `assertDispatched` **and** a test that listeners are registered (or Feature without fake so the inbox row is written).

**Exit**

- [ ] `PatientService` and `AdminCreatePatientAction` have **no** `use` of `PatientLimitNotificationService` or `NotifyPatientTherapistLinkedAction`.
- [ ] `ReconcilePatientLimitNotificationsCommand` still uses `PatientLimitNotificationService` directly (same domain / ops command — OK).
- [ ] Pest green; no double `PatientLimitReached` on a single create.

**Do not touch:** `IAccountActivationService`, Injury close email, Filament patient pages.

---

### Phase 2 — Case closed → portal case-report email (audit example 2)

**Producer:** `app/Domains/Injuries/Services/InjuryService.php` (`updateCase` closed transition + `closeCase`).

**Keep in InjuryService**

- `CaseOpened` / `CaseClosed` via `INotificationService` (inbox hub).
- `AdminPatientListCacheInvalidator` / physio list cache bust (Patients Support **F** — defer move to Phase 5 if you must touch it; **prefer leave** in this PR).
- Close semantics and `InvalidCaseStateException`.

**Replace**

```php
$this->queueCaseReportEmail->execute($updated, 'first_close');
```

with e.g. `Injuries\Events\CaseClosedWithReport` (`injuryId`, `trigger: 'first_close'`) dispatched **after** the close write.

**Listener:** `PatientPortal\Listeners\QueueCaseReportEmailOnCaseClosedListener` (`ShouldQueue` preferred) → `QueuePatientCaseReportEmailAction::execute($injury, 'first_close')`.

Reload the Injury **in the listener** (do not serialize the Eloquent model). Keep token/lock/approval inside the Queue action.

**Same-domain path to leave:** `PatientPortalService` still calls Queue action on `'reports_access_approved'`. Do not force that through Injuries.

**Naive event mistakes**

- Listener that sends mail itself → lost idempotency / duplicate PHI email.
- Sync listener that throws → close UX 500 (today Queue swallows mail failures).
- Event without re-check of approval → email after access revoked.

**Tests**

| File | Assert |
|------|--------|
| `tests/Feature/Domains/PatientPortal/CaseClosedReportEmailTest.php` | First close still queues job / respects approval |
| `tests/Feature/Filament/Admin/AdminPatientsSplitFilterTest.php` | `closeCase` still busts admin stats cache |
| Existing InjuryService validation tests | Unchanged |

**Exit**

- [ ] `InjuryService` has no `use QueuePatientCaseReportEmailAction`.
- [ ] Close still succeeds when mail/queue fails the same way as today.
- [ ] Pest green.

**Do not touch:** briefing, exports, reminders.

---

### Phase 3 — Capability & billing ports (audit example 5) — **no Events**

**Why not events:** `arm()` must **not schedule** a WhatsApp job when the therapist lacks Automation or is locked out. A listener cannot return that boolean. Wrong direction = silent skip vs spam.

**Target API (sync)**

Keep `IFeatureAccessService` (`hasAutomation`, `analyticsExportsEnabled`, `hasAnalyticsMetric`). This interface **is** the port. Appointments depending on **Subscriptions\Interface** is acceptable for this phase.

**Guard leakage to fix (F)**

Move `Therapists\Support\TherapistSubscriptionGuard` → `Subscriptions\Support\TherapistSubscriptionGuard` (or `Subscriptions\Support\BillingLockoutGuard` with the **same static method names** used today: `isLockedOut`, `isInGraceWindow`, `subscriptionPath`, `canUsePanelFeatures`, …).

If you rename, you must update **all** callers in one PR (Filament Physio panel, `LoginResponse`, reminder commands, `MonthlyNeglectedCasesReportService`, `ExpiryNoticeService`, `SubscriptionRenewalGate`). **Prefer move + re-export alias** for one release if the blast radius is scary:

```php
/** @deprecated use Subscriptions\Support\TherapistSubscriptionGuard */
class TherapistSubscriptionGuard extends \App\Domains\Subscriptions\Support\TherapistSubscriptionGuard {}
```

Delete the alias in a tiny follow-up PR.

**Callers that must keep identical audit names**

- `AppointmentReminderService` → `reminder.skipped_feature_gate`, `reminder.skipped_subscription_lockout`
- `MonthlyNeglectedCasesReportService`
- `SendFixedTimeAppointmentRemindersCommand`
- `SendSubscriptionExpiryWhatsAppCommand`

**Optional tightening (same phase only if tests stay tiny):** introduce `IBillingAccess` with `isLockedOut(User $user): bool` bound to the moved guard, so Appointments does not import a Support class. Not required if the move alone clears Therapists F from Appointments.

**Naive mistakes**

- “Fire `ReminderArmRequested` and let Subscriptions listen and arm” → race, double arm, no return, jobs with no feature.
- Changing skip reasons or skipping the audit log “because the port is enough.”

**Tests**

| File | Assert |
|------|--------|
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | arm/send/skip matrix |
| `tests/Feature/Domains/Appointments/AppointmentReminderFinalQaMatrixTest.php` | QA matrix |
| `tests/Feature/Domains/Subscriptions/AutomationFeatureGatingTest.php` | `reminder.skipped_feature_gate` |
| `tests/Feature/Subscriptions/LockedTherapistJobGatingTest.php` | lockout |
| `tests/Unit/Domains/Subscriptions/Services/FeatureAccessServiceTest.php` | `hasAutomation` |
| `tests/Feature/Console/SendFixedTimeAppointmentRemindersCommandTest.php` | batch arm |

**Exit**

- [ ] Appointments domain has **no** `use App\Domains\Therapists\Support\TherapistSubscriptionGuard`.
- [ ] Skip audits unchanged; no extra WhatsApp on locked/unfeatured therapists.
- [ ] Pest green.

**Do not touch:** `GeneratePhysioExportAction`, patient create, InjuryService.

---

### Phase 4 — Reminder timing change → re-arm (command follow-up)

**Today:** `Therapists\Actions\UpdateTherapistReminderTimingAction` injects `Appointments\Actions\RearmTherapistUpcomingRemindersAction`.

This **is** E: a Therapists settings write must reschedule Appointments jobs. Unlike feature gates, it is “a fact happened” (`TherapistReminderTimingChanged`).

**Do**

- Event `TherapistReminderTimingChanged` (`therapistUserId`) after the profile update commits.
- Listener in Appointments → existing `RearmTherapistUpcomingRemindersAction`.
- Keep Settings page calling **only** `UpdateTherapistReminderTimingAction` (already thin enough).

**Do not** move re-arm into the Filament Settings page (that would worsen fat-pages).

**Tests:** Physio Settings reminder-timing Feature tests; appointment reminder tests that assume re-arm after preference change (search `RearmTherapist` / `saveReminderTiming`).

**Exit:** Therapists Actions no longer `use` Appointments Actions.

**Risk:** If re-arm is **required** for correctness of the save (user expects jobs moved immediately in-process), keep a **sync** listener (not `ShouldQueue`) so the HTTP request still finishes re-arm before response — same as today’s in-process call. Queue only if tests show the UI does not depend on immediate job IDs.

---

### Phase 5 — Shared kernel moves (category F only)

**No behavior.** Relocate helpers so “Patients” is not a junk drawer for other domains.

| Today | Move to | Callers |
|-------|---------|---------|
| `Patients\Support\PhoneE164Normalizer`, `PhoneNumberRules` | `Users\Support` or `App\Core\Support\Phone` | Therapists, Appointments, Users, WaitingList, Contact, PatientService |
| `Patients\Support\PatientDocumentStorage` | `Storage\Support\DocumentDisk` (or keep name under Storage) | Exports, Exercises, Injuries, Therapists, Storage cleanup |

**Rules**

- Same method signatures; update `use` statements only.
- One helper family per PR if the file count is large (phone first, disk second).
- Do **not** change E.164 rules or disk names (`PatientDocumentStorage::disk()`).

**Tests:** existing phone uniqueness / therapist create / export upload tests.

**Exit:** No domain except Patients (and maybe Users) imports Patients Support for phone; no Exports import from Patients Support for disk.

**Do not** invent ValueObjects in this phase.

---

### Phase 6 — Therapist provisioning orchestrator (money — highest write risk)

**Today:** `TherapistService::createTherapist` (and update/plan paths) talks to `ISubscriptionRepository`, `IDiscountSubscriptionPlanRepository`, `ISubscriptionPaymentGateway`, `Subscription` / `SubscriptionPlan` models, duration/pricing Support.

This is **multiple writes + payment**. Events are the wrong tool for the charge:

- Event after user insert, listener charges → user exists if charge fails (partially true today with post-commit failure notify — do not make it worse).
- Event before commit → listener cannot join the same transaction cleanly.

**Do**

1. Extract `ProvisionTherapistSubscriptionAction` (or `CreateTherapistWithSubscriptionAction`) in **Therapists** (application orchestrator) **or** a dedicated Admin application Action that:
   - Creates user + profile (Therapists repo).
   - Creates subscription row + gateway charge (**Subscriptions** types stay inside this one Action).
   - On post-commit payment/ops failure: keep `TherapistCreationPostCommitFailed` notify (already B).
   - Fires existing `TherapistAccountCreated` at the end (activation listener unchanged).
2. `TherapistService` then either **becomes** that thin orchestrator or **delegates** `createTherapist` to it. Goal: **Subscription gateway is not called from a pile of unrelated TherapistService methods** — isolate the money path.
3. Do **not** let Subscriptions listen for `TherapistAccountCreated` and charge; activation WhatsApp already listens to that event.

**Naive mistakes**

- Split create user and charge across two HTTP Actions without a transaction/compensation story.
- Changing Whish/gateway timing.
- Firing `TherapistAccountCreated` before the subscription row exists (activation might be OK; billing UI would lie).

**Tests:** Admin therapist create/update Feature tests; subscription assignment; `TherapistCreationPostCommitFailed`; activation WhatsApp kill-switch tests. Run the full Pest suite — this phase is the one most likely to break Admin.

**Exit**

- [ ] Document in this file: “Therapists create/update subscription is an **allowed orchestrator** until a future Billing application service exists.”
- [ ] Prefer: Subscriptions repos/gateway appear in **one** Therapist (or Admin) Action, not in list/filter/stats methods.
- [ ] Pest green; no double charge; no missing `TherapistAccountCreated`.

**Stop after this phase if anything is yellow.** Do not start Phase 7 on a red billing suite.

---

### Phase 7 — Activation as a port (stop PatientPortal as a hidden Auth domain)

**Today:** `IAccountActivationService` lives in **PatientPortal** but is used by Therapists (`SendTherapistActivationMessageAction`, `ResendTherapistActivationAction`), Automation (`SendPatientActivationMessageAction`), and Patients (`TransferGuardianPortalAccessAction`).

**Do (pick one, do not do both in one PR)**

**Option A (smaller):** Keep the class in PatientPortal; other domains depend only on `IAccountActivationService` (already true). Treat as **allowed kernel port** in the architecture test. Stop importing PatientPortal **Actions**.

**Option B (cleaner, more files):** Move `IAccountActivationService` + implementation to `Users` or `App\Core\Auth` (activation is identity, not “portal”). Update all bindings in `AppServiceProvider`.

Guardian transfer: keep the **write** in Patients/PatientPortal orchestrator; only the **message** may be an event.

**Keep:** `PatientPortalAccountCreated` / `TherapistAccountCreated` listeners. Do not add a third activation WhatsApp path.

**Tests:** `tests/Feature/Domains/PatientPortal/PatientActivation*.php`, `GuardianPortalAccessTransferTest`, `WhatsAppKillSwitchGatedPathsTest`, therapist resend activation tests.

**Exit:** Therapists domain does not import PatientPortal **Actions**; interface-only is OK if Option A.

---

### Phase 8 — Read composition: briefing + exports (audit examples 3–4)

**Default: document as allowed orchestrators. Optional code change.**

These are **not** violations of the *spirit* of the rule (they do not make Patients “know about” Finance writes). They violate the *letter* (Therapists/Exports import other domains’ Services/Actions). Fixing the letter with events **will break the product**.

#### 8a. Daily briefing — optional query ports

`GetDailyBriefingAction` stays in Therapists (dashboard use-case). Optional:

- Introduce narrow query interfaces owned by the **data** domain, implemented in that domain, consumed by briefing:
  - `IAppointmentRepository` already used — good.
  - Keep `IPatientRepository` / `IPhysioPatientListService` reads.
  - `IAnalyticsService::getKeyInsight` — allow as read port.
  - `ITransactionRepository::cachedStatCardTotals` — allow as read port.

Do **not** wrap each read in an event. Do **not** move briefing into Analytics (the DTO is a Therapists UX contract).

**Tests:** `tests/Unit/Domains/Therapists/GetDailyBriefingActionTest.php` — empty briefing + non-therapist rejection; extend if you change constructor types.

#### 8b. Exports — keep orchestrator; optional ports + disk move (Phase 5 should already have moved disk)

`GeneratePhysioExportAction` **should remain** the single place that:

1. Sets status Generating.
2. `match`es `PhysioExportType`.
3. Writes bytes to R2.
4. Marks Ready.

Optional: replace concrete `ExportPhysioAnalyticsPdfAction` etc. with an `IPhysioExportGenerator` per type **in the owning domain**, still **invoked by Exports**. That is interface segregation, not Events.

Jobs already notify `ExportReady` / `ExportFailed` via Notifications hub — keep.

**Naive mistakes**

- `ExportRequested` event with four listeners each writing a file → no single status machine, race on R2 path, broken download.
- Generating PDFs in the HTTP request again (today’s jobs exist for a reason).

**Tests:** `tests/Feature/Exports/PhysioExportQueueTest.php`, `DirectExportTest.php`, `GeneratePhysioExportJobNotificationTest.php`, `AnalysisFeatureGatingTest.php`.

**Exit for Phase 8 even with zero ports:** a short subsection in this doc marked **Accepted orchestrators** (below §6) so future audits do not re-open “event the export.”

---

### Phase 9 — Catalog hygiene + fail-the-build

**Do**

1. Wire or delete unused Laravel events (`ExerciseCreated/Updated/Deleted`, discount plan events).
2. Delete or implement unused Notifications DTOs (`PatientInactivity`, `AssessmentDue`, `ExercisePlanAssigned`, `SessionCompleted`, `SubscriptionStatusChanged`) — **delete** if product does not need them; do not leave “someday” types.
3. Flip architecture test from snapshot to **deny-list of new E imports** (Services/Actions across domains except allowlisted orchestrators + ports + hubs).
4. Update audit §3.4 mentally: coupling remaining is A/B/C/D + listed orchestrators.

**Exit:** `./vendor/bin/pest` includes architecture test on CI; new illegal `use App\Domains\Foo\Services` in `Bar` fails the PR.

---

## 6. Accepted exceptions (so we do not “fix” them later by accident)

| Exception | Why it stays |
|-----------|----------------|
| `Users` + `UserRole` from every domain | Identity kernel |
| `INotificationService` + Notifications Event DTOs | Inbox delivery hub |
| `IAuditLogService` | Infra |
| `IAdminSettingService` | Kill switches (WhatsApp) |
| `IMessageChannel` / Automation DTO | Send-time adapter |
| Storage cleanup / path builder / quota | Infra |
| Eloquent `Models` of other domains | Laravel relations |
| `IFeatureAccessService` | Sync capability port (Phase 3) |
| `GeneratePhysioExportAction` calling per-domain export Actions | Reporting orchestrator (Phase 8) |
| `GetDailyBriefingAction` reading Appointments/Patients/Analytics/Finance | Dashboard query (Phase 8) |
| Therapist create/update subscription (isolated Action after Phase 6) | Money orchestrator |
| Analytics / AdminAnalytics querying other tables | Reporting domain |

Anything **not** on this list that injects another domain’s **Service or Action** should have an Event, a port, or a kernel move.

---

## 7. What would break if you skip the taxonomy

| Naive change | User-visible failure |
|--------------|----------------------|
| Event `hasAutomation` | Reminders armed for unpaid plans **or** never armed (no boolean) |
| Event export generation | Empty download / stuck `Generating` / duplicate R2 objects |
| Event daily briefing | Blank physio home cards |
| Event quota **guard** | Patients over plan max |
| Event therapist **charge** | Charged without user, or user without subscription, double charge |
| Case-report listener without token lock | Duplicate clinical emails to patients |
| Limit notify without previous/current counts | Duplicate `PatientLimitReached` or silent miss |
| Event inside transaction | Listener runs, then rollback → ghost inbox rows / jobs for missing patients |

---

## 8. Test command per phase (minimum)

Always: `./vendor/bin/pest` before merge.

Narrow loops while coding:

| Phase | Suggested filter |
|-------|------------------|
| 1 | `--filter=PatientLimit` plus PatientLink / AdminCreate patient tests |
| 2 | `--filter=CaseClosedReportEmail` plus AdminPatientsSplitFilter close-case |
| 3 | `--filter=AppointmentReminder` plus `AutomationFeatureGating` plus `LockedTherapistJobGating` |
| 4 | Settings reminder timing + rearm |
| 5 | Therapist create phone + export upload |
| 6 | Admin therapist + subscription + activation |
| 7 | `PatientActivation` + guardian transfer + WhatsApp kill switch |
| 8 | `GetDailyBriefing` + `PhysioExport` + export job notification |
| 9 | Architecture test + full suite |

---

## 9. Relationship to other checkpoint plans

| Plan | Interaction |
|------|-------------|
| Fat pages | While thinning pages, **do not** add new cross-domain Service calls. Call the owning domain’s Action or dispatch an event from that Action. |
| Forms | Unrelated; do not mix Pattern A work into Event PRs. |
| E2E (`docs/[21] e2e/`) | No Browser tests required for domain Events. Feature tests are the gate. If a phase changes a user-visible notify/email, existing Feature coverage is enough. |

---

## 10. Suggested PR titles (copy-paste)

0. `docs: cross-domain coupling plan + architecture import snapshot`
1. `refactor(patients): emit events for limit notify and therapist-linked inbox`
2. `refactor(injuries): emit CaseClosedWithReport instead of calling PatientPortal`
3. `refactor(subscriptions): move TherapistSubscriptionGuard; keep reminder feature gates sync`
4. `refactor(therapists): event reminder timing changes for Appointments re-arm`
5. `refactor: move phone normalizer and patient document disk to kernel domains`
6. `refactor(therapists): isolate subscription provisioning from TherapistService`
7. `refactor(auth): activation port so Therapists do not import PatientPortal actions`
8. `docs(ddd): accept Exports and DailyBriefing as read orchestrators` (optional ports PR separate)
9. `test(architecture): deny new cross-domain Service/Action imports`

---

*End of plan. No code changes were made as part of this document.*
