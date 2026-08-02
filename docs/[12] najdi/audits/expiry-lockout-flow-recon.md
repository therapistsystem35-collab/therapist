# Expiry Lockout Flow — Recon (Read-Only)

**Date:** 2026-07-23  
**Scope:** Confirm existing subscription expiry mechanics before designing grace-window popup, 3-day lockout (Subscription + Settings only), AI add-on expiry popup, and background-job skip rules.  
**Rules:** Read-only recon — no code or migration changes.

---

## Executive summary

TheraLink already has a **hard post-expiry lockout** keyed on `therapist_profiles.subscription_ends_at`, plus two daily scheduler commands for **pre-expiry grace extension** and **in-app expiry alerts**. There is **no first-login or session popup** for subscription expiry today — only inbox notifications and inline UI (banners, modals on the Subscription page itself).

The existing **`theralink:grant-subscription-expiry-grace`** command does **not** implement a post-expiry lockout window. It **adds 3 free days before** the plan end date (when expiry is today or tomorrow), extending `subscription_ends_at` via the same **`add_validity_days`** path as admin manual extensions. That behavior **conflicts semantically** with a proposed “3-day lockout after expiry” unless the new flow replaces or redefines this command.

**AI add-on billing tables do not exist.** Only a feature-flagged **AI Assistant widget** (`config/ai-assistant.php`, Livewire `AiAssistantWidget`) is present — no `addon_catalog`, `therapist_addons`, or `addon_payments`.

---

## 1. `TherapistSubscriptionGuard` — current behavior

**File:** `app/Domains/Therapists/Support/TherapistSubscriptionGuard.php`

### Expiry definition

| Method | Logic |
|--------|--------|
| `isExpired($user)` | Therapist role + `subscription_ends_at !== null` + `subscription_ends_at->isPast()` |
| `hasActiveSubscriptionWindow($user)` | `subscription_ends_at` is non-null and in the future |
| `canUsePanelFeatures($user)` | Physio therapist + `is_active` + **not** expired |

**Null `subscription_ends_at` is treated as not expired** — full panel access (legacy accounts). Covered by `TherapistSubscriptionLoginTest`.

### What happens when expired

**Not a full login block.** Expired therapists can authenticate; `LoginResponse::redirectPathForUser()` sends them to `/physio-dashboard/subscription` instead of the dashboard.

**Global HTTP middleware** (`RejectExpiredTherapistSubscription`, appended to the `web` stack in `bootstrap/app.php`) redirects any other physio route to the subscription page with flash error: *“Your subscription has expired. Choose a plan to restore access.”* JSON requests get `403` with the same message.

**Allowlist when expired** (`isAllowlistedWhenExpired`):

- `physio-dashboard/subscription` (+ subpaths)
- `physio-dashboard/logout` (+ subpaths)
- Livewire requests **only if** referer is the subscription page **or** payload references `Filament\Physio\Pages\Subscription`

**Not allowlisted today:** Settings, Notifications, exports, patient routes, physio API routes (`routes` registered in `PhysioPanelProvider::authenticatedRoutes()`).

### Where applied

| Layer | Mechanism |
|-------|-----------|
| **Middleware** | `RejectExpiredTherapistSubscription` — all `web` routes |
| **Login redirect** | `LoginResponse` |
| **Filament pages** | `RequiresActiveTherapistSubscription` trait — `canAccess()` + `shouldRegisterNavigation()` |
| **Panel chrome** | `PhysioPanelProvider` hides “Account Settings” user-menu item when `!canUsePanelFeatures()` |
| **Sidebar footer** | `shell-open.blade.php` passes `settingsUrl: null` when expired |

### Pages using `RequiresActiveTherapistSubscription`

Dashboard, PatientsList, Appointments, Exercises, TemplatesList, Analysis, Billing, Finance/IncomeStatement, Notifications, **Settings**.

### Pages **without** the trait (notable)

| Page | Expired access |
|------|----------------|
| **`Subscription`** | Custom `canAccess()`: physio + active user only — **no expiry check**. Always reachable when expired. |
| Patient sub-pages (profile, cases, sessions, etc.) | No trait; **blocked by middleware** redirect unless allowlisted Livewire on subscription page. |
| Template edit/preview | Hidden nav; middleware blocks direct URL. |

### Relation to `RequiresActiveTherapistSubscription`

The trait **is the Filament-side mirror** of the guard:

- `shouldRegisterNavigation()` → `false` when `isExpired()` (hides nav item).
- `canAccess()` → `canUsePanelFeatures()` (denies Filament page mount).

It does **not** replace middleware — middleware still catches direct URLs and non-Filament routes.

**Tests:** `tests/Feature/Auth/TherapistSubscriptionLoginTest.php`, `tests/Unit/Domains/Therapists/Support/TherapistSubscriptionGuardTest.php`.

### Gap vs proposed “Subscription + Settings only” lockout

Today expired therapists get **Subscription + Logout only**. **Settings is blocked** (trait + middleware + sidebar footer). Implementing “Settings during lockout” requires explicit allowlist + `Settings::canAccess()` changes.

---

## 2. `theralink:check-subscription-expiry`

**Command:** `app/Console/Commands/CheckSubscriptionExpiryCommand.php`  
**Schedule:** Daily **08:00** (`routes/console.php`)  
**Kill switch:** `AdminSetting.expiry_reminders` (row `id = 1`) — skips entire run when false.

### Eligible profiles

- `subscription_ends_at` not null  
- User not blocked (`blocked_at` null)

### Notification timing (`SubscriptionExpiryNotificationWindow`)

Evaluated per profile on each run (calendar-day math via `daysUntilExpiry`):

| Condition | Type constant | Fires |
|-----------|---------------|-------|
| `endsAt->isToday()` **or** `isPast()` | `subscription_expired` | “Expired” (not “1 day left”) |
| Else `daysUntilExpiry <= 1` | `subscription_expiry_1d` | Tomorrow |
| Else `daysUntilExpiry <= 7` | `subscription_expiry_7d` | 2–7 days remaining |

**Note:** The 7-day alert fires for the entire **2–7 day** window, not only on the exact 7th day. “Today” is always classified as **expired**, never as 1-day warning.

### Notification content

**Therapist + admin** each get an inbox row (`notifications` table) per type, deduped **once per calendar day** per `(to_user_id, type)`; admin dedupe also matches `message` text.

| Type | Therapist title | Therapist message (pattern) |
|------|-----------------|-------------------------------|
| `subscription_expiry_7d` | Subscription Expiring in 7 Days | Expires in 7 days on `{date}` |
| `subscription_expiry_1d` | Subscription Expiring Tomorrow | Expires tomorrow — renew to avoid losing access |
| `subscription_expired` | Subscription Expired | Expired on `{date}` — contact administrator |

Admin messages: “Therapist Should Renew Plan” with therapist name + date.

**Delivery channel:** In-app inbox only — **no email, SMS, WhatsApp, or modal popup**.

### “Marks subscription expired” — DB effect

When type is `subscription_expired`:

1. Loads latest plan subscription for therapist.
2. If status ≠ `Expired`, calls `ISubscriptionRepository::markExpired()` → sets `subscriptions.status = expired` (no change to `subscription_ends_at`).
3. Logs `Subscription: plan expired` to default log channel.

**Does not** block the therapist, change `subscription_ends_at`, or trigger lockout — lockout is purely `subscription_ends_at->isPast()` in the guard.

### First-login / popup mechanism

**None found** for subscription expiry. Searched for session modals, first-login flags, expiry popups — no physio-panel implementation.

Closest patterns:

- **Inbox notifications** (user reads on Notifications page — itself blocked when expired).
- **Subscription page banner** (`current-subscription-banner.blade.php`) — static section when plan record exists; shows expired badge, not a blocking popup.
- **Storage thresholds** — `StorageService::notifyAfterUpload()` creates inbox types `storage_80` / `storage_95` / `storage_full`; Settings shows inline `stg-alert` banners — still not a first-login modal.

### Related: WhatsApp expiry (separate command)

`theralink:send-subscription-expiry-whatsapp` runs **hourly**, same `expiry_reminders` gate, targets profiles with `subscription_ends_at` in `<24h` window and **tomorrow’s calendar date**. Uses `subscription_expiry_whatsapp_deliveries` dedupe table + `SendSubscriptionExpiryWhatsAppJob`. Gated by plan **`automation_enabled`** (`IFeatureAccessService::hasAutomation`). Documented as intentionally separate from the daily in-app command.

---

## 3. `theralink:grant-subscription-expiry-grace`

**Command:** `app/Console/Commands/GrantSubscriptionExpiryGraceCommand.php`  
**Service:** `app/Domains/Subscriptions/Services/SubscriptionExpiryGraceService.php`  
**Schedule:** Daily **06:00** (before check-expiry at 08:00)

### What “grace days” means **today**

| Aspect | Actual behavior |
|--------|-----------------|
| **Constant** | `SubscriptionExpiryGraceService::GRACE_DAYS = 3` (hard-coded) |
| **Configurable?** | **No** admin/plan/therapist setting; not in `AdminSetting` |
| **Separate grace-end column?** | **No** — only `therapist_profiles.subscription_ends_at` |
| **Mechanism** | Calls `AssignManualDaysToTherapistAction` → `TherapistSubscriptionAssignmentService::assignManualDays()` |
| **DB writes** | Extends `subscription_ends_at`; inserts `add_validity_days` row (`from_date`, `to_date`, `notes`); creates `subscriptions` row with `plan_json.type = manual_extension`, `plan_id = null` |
| **Notes marker** | `'Auto grace: subscription expiry approaching (scheduled job)'` — used for idempotency |
| **Eligibility** | `subscription_ends_at` date is **today or tomorrow**; user not blocked; not already granted for this window; no grace notification sent to therapist today |

### Idempotency

`alreadyGranted()` checks `add_validity_days` for matching `therapist_id`, `notes`, and `from_date` (via `SubscriptionDurationCalculator::extensionBase()`).

### Notifications

In-app only, type `subscription_renewal_grace`:

- Therapist: “We added 3 grace days — please renew…”
- Admin: “…3 grace days were added automatically.”

### Tie to `add_validity_days`

**Same pipeline as admin “Add validity days”** on Therapist Details — not a separate grace subsystem.

### Conflict / extension notes for new lockout design

| Existing behavior | New flow tension |
|-------------------|------------------|
| Grace runs **before** expiry and **extends** access | Proposed “3-day lockout **after** expiry” is the opposite direction |
| Extending `subscription_ends_at` **delays** guard lockout | Post-expiry popup/lockout needs a **different clock** (e.g. `grace_ends_at` or lockout flag) or must **disable/replace** pre-expiry auto-extension |
| Runs at 06:00 for today/tomorrow | At 08:00, `check-subscription-expiry` may see different dates after grace already moved `subscription_ends_at` forward |
| Fixed +3 days | Not aligned with “grace window popup then lockout” unless product redefines “grace” |

**Recommendation for design phase:** Treat this command as **pre-expiry renewal extension**, not post-expiry lockout. Do not assume it can serve both without schema/semantic changes.

---

## 4. Physio panel navigation structure

**Provider:** `app/Providers/Filament/PhysioPanelProvider.php`

- `->navigation(false)` — Filament’s built-in nav is off; **custom LaralCN sidebar** in `resources/views/filament/physio/laralcn/shell-open.blade.php`.
- Nav items come from `Filament::getNavigation()` → `sidebar-nav-groups` partial.
- Pages discovered under `app/Filament/Physio/Pages`, `Patients/Pages`, `Templates`.

### Conditional nav (existing pattern)

`RequiresActiveTherapistSubscription::shouldRegisterNavigation()` returns `false` when expired — **primary mechanism** for hiding sidebar entries.

**Subscription page** does not use the trait → **remains in nav when expired** (`TherapistSubscriptionLoginTest` asserts `Subscription::shouldRegisterNavigation()` true while Dashboard false).

**Plan feature gating** (Analysis widgets) is **page/content-level**, not nav-level — uses `IFeatureAccessService` + lock overlays (`analytics-feature-lock.blade.php`), not sidebar filtering.

### Implementing “hide everything except Subscription + Settings”

Would require:

1. Allowlist Settings in middleware + custom `Settings::canAccess()` when expired (or a new “soft lockout” state).
2. Keep Subscription as today.
3. Optionally force nav registration overrides so only those two appear (Subscription already visible; Settings currently hidden).

---

## 5. Existing popup / modal patterns (for expiry UX reference)

| Pattern | Location | Mechanism | Session/first-login? |
|---------|----------|-----------|----------------------|
| **Pattern A form modal** | `x-form-modal` + Alpine `*ModalOpen` | Used across physio/admin (cases, exercises, subscription confirm) | No — action-triggered |
| **Subscribe thank-you** | `subscribe-thank-you-modal.blade.php` | Livewire `$subscribeThankYouOpen` after `confirmSubscribe()` | No — post-action |
| **Subscribe / cancel confirm** | `subscription.blade.php` Alpine | Client-side modal before `$wire` call | No |
| **Confirm modal** | `x-confirm-modal` | Finance category delete, etc. | No |
| **Storage warning** | Settings inline `stg-alert` | Server-rendered when `storageStats.status` warning/full | No |
| **Analytics plan lock** | `analytics-feature-lock.blade.php` | Inline placeholder, not modal | No |
| **Admin storage quota** | `adjust-storage-quota-modal` | Admin-only | No |

**No** physio first-login modal, `sessionStorage` expiry flag, or “show once per expiry event” pattern exists for subscriptions.

**Best fit for new expiry popup:** Pattern A (`x-form-modal`) or server-driven overlay like `subscribe-thank-you-modal` (Livewire bool + `tm-overlay` / `is-open` class), triggered on Subscription or layout mount when lockout/grace state detected.

---

## 6. AI add-on schema status

| Artifact | Present? |
|----------|----------|
| `addon_catalog` table | **No** migration |
| `therapist_addons` table | **No** |
| `addon_payments` table | **No** |
| AI Assistant widget | **Yes** — `app/Livewire/AiAssistantWidget.php`, `@livewire('ai-assistant-widget')` via `PhysioPanelProvider` render hook when `config('ai-assistant.enabled')` |
| AI billing / expiry | **No** |

This recon is the first codebase confirmation: **no add-on subscription schema**; only optional UI widget behind env flag.

---

## 7. Background job inventory & expiry checks

### Scheduled commands (`routes/console.php`)

| Command | Schedule | Subscription/expiry check? |
|---------|----------|----------------------------|
| `theralink:reconcile-storage` | Daily 02:00 | No |
| `theralink:grant-subscription-expiry-grace` | Daily 06:00 | Extends before expiry (see §3) |
| `theralink:check-subscription-expiry` | Daily 08:00 | Reads `subscription_ends_at`; marks `subscriptions.status` expired |
| `theralink:send-subscription-expiry-whatsapp` | Hourly | Active window + **`hasAutomation`** plan feature |
| `theralink:send-monthly-neglected-cases-report` | Monthly 1st 09:00 | Skips therapists without **`hasAutomation`** — **not** `subscription_ends_at` |
| `AutoDeclineStalePendingReportsAccessJob` | Every 30 min | No subscription check |
| `ResendDuePatientActivationLinksJob` | Hourly | Explicitly **not** gated (patient portal) |
| Livewire tmp cleanup | Daily 03:00 | N/A |

### Event-driven / delayed jobs

| Job | Trigger | Expiry / subscription check today? |
|-----|---------|-------------------------------------|
| **`SendAppointmentReminderJob`** | `AppointmentReminderService::arm()` on create/reschedule/restore | **`hasAutomation`** at arm time only; **`send()` does not re-check** subscription or automation |
| **`CloseAppointmentAtEndTimeJob`** | Dispatched on appointment create/update | No subscription check found |
| **`SendSubscriptionExpiryWhatsAppJob`** | Hourly command | Re-validates `subscription_ends_at` window + unchanged captured timestamp |
| **`SendTherapistActivationMessageListener`** | Queued on create | Not gated |
| **`SendActivationMessageListener`** (patient) | Event | Not gated |
| Case closed | In-app `CaseClosed` notification | Not gated; not queued |

### Side effects of existing guard

- Expired therapists **cannot use the panel** to create appointments (middleware), but **already-queued** reminder/close jobs may still run unless workers add explicit checks.
- **`hasAutomation`** gating skips arming for Basic-plan automation features but is **independent of calendar expiry** — an expired therapist with automation enabled on paper could still have jobs armed before expiry that fire after.

### Intentionally never gated (documented in code comments)

Password recovery OTP, therapist/patient activation WhatsApp, patient activation link resend.

---

## 8. Command interaction map (for new flow design)

```
06:00  grant-subscription-expiry-grace
         └─ If ends today/tomorrow → +3 days to subscription_ends_at
            (DELAYS hard lockout)

08:00  check-subscription-expiry
         └─ In-app 7d / 1d / expired notifications
         └─ markExpired on subscriptions row when past/today

Hourly send-subscription-expiry-whatsapp
         └─ WhatsApp if <24h & tomorrow (automation plan feature)

Always   TherapistSubscriptionGuard
         └─ isPast(subscription_ends_at) → redirect to /subscription
            (immediate hard lockout; no post-expiry grace period)
```

**Duplication:** Grace command and check-expiry both notify around expiry (different types: `subscription_renewal_grace` vs `subscription_expiry_*`). Both can fire for the same therapist on adjacent days with different messaging.

**No popup layer** exists — new flow would be net-new UI on top of these backends.

---

## 9. Baseline test run

### Git tree

**Not quiet.** Working tree had extensive uncommitted changes at recon time (modified + untracked files including plan feature gating, AI assistant widget, subscription plan features migration, etc.). Baseline counts reflect **current dirty workspace**, not a clean main branch.

### Docker PHP 8.4 full suite

```text
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test
```

| Metric | Count |
|--------|------:|
| **Passed** | 2225 |
| **Failed** | 59 |
| **Skipped** | 3 |
| **Assertions** | 13105 |
| **Duration** | 301.54s |

Failure clusters (non-exhaustive): `AppointmentServiceTest` QueryExceptions, public/marketing page assertions, CSP inline-script nonce tests, various Filament feature tests — likely environment/seed drift on dirty tree, not expiry-domain specific.

Expiry-related tests observed **passing** in this run: `CheckSubscriptionExpiryCommandTest`, `GrantSubscriptionExpiryGraceCommandTest`, `TherapistSubscriptionLoginTest`, `TherapistSubscriptionGuardTest`.

---

## 10. Design implications checklist

| Requirement | Current state | Gap |
|-------------|---------------|-----|
| Grace-window **popup** on expiry approach | In-app inbox only | New Livewire/Alpine modal + session/dismiss state |
| **3-day lockout** after expiry (Subscription + Settings) | Immediate lockout; Settings blocked | Need lockout clock; allowlist Settings |
| AI add-on expiry popup (no lockout) | No add-on schema | Greenfield |
| Combined popup (plan + AI) | N/A | Greenfield |
| Skip background jobs when locked out | Partial (`hasAutomation` only) | Need explicit expiry/lockout checks in workers |
| Extend existing grace command | Pre-expiry +3 day extension | Conflicts with post-expiry lockout semantics — clarify product intent |

---

## Key file index

| Area | Path |
|------|------|
| Guard | `app/Domains/Therapists/Support/TherapistSubscriptionGuard.php` |
| Middleware | `app/Core/Auth/Middleware/RejectExpiredTherapistSubscription.php` |
| Filament trait | `app/Filament/Physio/Concerns/RequiresActiveTherapistSubscription.php` |
| Login redirect | `app/Core/Auth/Responses/LoginResponse.php` |
| Check expiry | `app/Console/Commands/CheckSubscriptionExpiryCommand.php` |
| Grant grace | `app/Console/Commands/GrantSubscriptionExpiryGraceCommand.php` |
| Grace service | `app/Domains/Subscriptions/Services/SubscriptionExpiryGraceService.php` |
| Notification windows | `app/Domains/Subscriptions/Support/SubscriptionExpiryNotificationWindow.php` |
| Manual days / grace DB | `app/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentService.php` |
| Scheduler | `routes/console.php` |
| Physio shell / nav | `resources/views/filament/physio/laralcn/shell-open.blade.php` |
| Subscription page | `app/Filament/Physio/Pages/Subscription.php` |
| Cron docs | `docs/[08] Sweid/[02] Cron_jobs/subscription-grace-3-days.md`, `subscription-expiry-alerts.md` |
