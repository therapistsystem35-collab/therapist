# Remove hourly patient activation resend — recon 2026-09-02

**Status:** READ-ONLY stop gate. No code changes in this phase.  
**Business rule (given, not re-litigated):** an activation WhatsApp is sent **exactly once per trigger** (account creation, or therapist/admin clicking resend). The link stays valid **48 hours**, then expires. There is **no** automatic periodic resend while unclaimed.

---

## Verdict

`ResendDuePatientActivationLinksJob` is a dedicated hourly poller whose **only** job is to re-send unclaimed patient-portal activation WhatsApps. It does **not** expire tokens, prune rows, or feed dashboard stats.

48-hour expiry is enforced independently in `AccountActivationService` at inspect and consume time. Removing the job does not require a replacement “expiry half.”

Safe to delete the job, its action, its schedule entry, and its dedicated test file. Manual resend and initial-create send stay on `SendPatientActivationAction`.

---

## 1. Schedule registration

There is **no** `app/Console/Kernel.php` (Laravel 11+; schedule lives in `routes/console.php`).

**Single registration** — `routes/console.php:70-74`:

```php
// Resend patient activation links that are due for a follow-up.
Schedule::job(new \App\Domains\PatientPortal\Jobs\ResendDuePatientActivationLinksJob)
    ->hourly()
    ->name('resend-due-patient-activation-links')
    ->withoutOverlapping();
```

| Modifier | Present? |
|----------|----------|
| `->hourly()` | Yes (minute 0 of every hour) |
| `->name('resend-due-patient-activation-links')` | Yes |
| `->withoutOverlapping()` | Yes |
| `->onOneServer()` | **No** |

No Artisan command wrapper. The scheduler container runs `php artisan schedule:work` (`docker-compose.yml` / `docker-compose.prod.yml`), which invokes this event.

Duplicate PHP registration: **none**. `rg` of `ResendDuePatientActivationLinksJob` / `ResendDuePatientActivationLinksAction` under `app/` and `routes/` hits only:

- `routes/console.php:71`
- `app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php`
- `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php`

No `AppServiceProvider` (or other provider) binding. Laravel auto-resolves the action into `handle()`.

---

## 2. Job and action — full logic

### Job — `app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php`

```17:25:app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php
class ResendDuePatientActivationLinksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(ResendDuePatientActivationLinksAction $action): void
    {
        $action->execute();
    }
}
```

- Implements `ShouldQueue` (dispatched onto the default Redis queue by `Schedule::job`).
- No `$tries`, `$timeout`, `ShouldBeUnique`, or expiry/cleanup logic.
- Comment at L15–16: intentionally not gated by subscription plan features.

### Action — `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php`

`RESEND_INTERVAL_HOURS = 1` (L16). **Not 48h.** “Due” means “last token `created_at` is older than 1 hour,” not “token is about to expire.”

`execute()` (L24–40):

1. `$dueBefore = now()->subHours(1)`.
2. `Patient::query()->whereHas('user', portal_enabled_at not null)->with(['user'])->chunkById(100, …)`.
3. For each patient, `resendIfDue()`; count successes.

`resendIfDue()` skip conditions (L43–76), in order:

| Check | Effect |
|-------|--------|
| No linked `user` | skip |
| `PatientPortalActivationService::hasCompletedActivation($patientUser)` | skip (claimed **or** consumed token on target) |
| `resolveActivationTargetUser()` then `wasProvisionedWithAdminPassword()` | skip (login-ready / no token path) |
| `!$targetUser->canReceiveActivationResend()` | skip (requires unclaimed **and** a pending unconsumed token on **target** user) |
| No phone on `resolveActivationPhoneUser()` | skip |
| `lastActivationSentAt($patientUser)` is after `$dueBefore` | skip (sent within last hour) |

Then it calls the **same** send path as manual resend:

```78:86:app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php
            $this->sendActivationAction->execute(new SendPatientActivationData(
                patientId: (int) $patient->id,
                phone: $phone,
                actorUserId: (int) $patient->therapist_id,
            ));
        } catch (ActivationRateLimitException) {
            return false;
        }
```

Downstream (identical to therapist/admin resend):

1. `SendPatientActivationAction::execute()` — `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:31-69`  
   validate phone → load patient → skip if already activated / WhatsApp kill switch → `recordActivationPhone` → `assertActivationSendAllowed($targetUser, $actorUserId)` → `markPortalEnabled` → `PatientPortalAccountCreated::dispatch(...)`.
2. Sync listener `SendActivationMessageListener` — `app/Providers/AppServiceProvider.php:390`.
3. `SendPatientActivationMessageAction::execute()` — issues a **new** 48h token via `issueActivationLinkData()`, then `NotificationDispatcher::sendActivationMessage()`.

Actor for the scheduled path is `(int) $patient->therapist_id`, so the **legacy 1/hour per-target limiter is not used**. Current limits are sender 30/hour and target 3/15min (`AccountActivationService::assertActivationSendAllowed()` L186–219). That is why a 1/hour `MAX_SENDS_PER_HOUR` constant (removed; docs still mention it) would not have stopped hourly auto-resend anyway.

The action **never** updates `expires_at`, `consumed_at`, or deletes token rows.

---

## 3. Full reference inventory

### Production PHP (delete or edit)

| Path | Role |
|------|------|
| `routes/console.php:70-74` | **Edit:** remove the `Schedule::job` block + comment |
| `app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php` | **Delete** |
| `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php` | **Delete** |

### Tests (delete)

| Path | Role |
|------|------|
| `tests/Feature/Domains/PatientPortal/ResendDuePatientActivationLinksTest.php` | **Delete** (only test file for this action; no unit test; job class is never referenced in `tests/`) |

### Docs that name the job (update in Phase 2; historical audits optional)

**Must update (product source of truth):**

- `docs/[04] Main/TheraLink-Project-Flows.md` — L320, L1466, L1486, L1506, L1640, L1749 (automation table + §15 checklist).
- `docs/[04] Main/TheraLink-PRD.md` — L761 (`Activation link resend \| Hourly`).

**Should update (still describes current product):**

- `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md` (rate-limit / hourly resend wording if still present).

**Historical najdi/sweid audits (leave as-is unless a later docs pass wants consistency):**

- `docs/najdi/audits/actorless-rate-limit-followup-2026-08-15.md`
- `docs/najdi/audits/patient-activation-link-action.md`
- `docs/najdi/audits/manual-activation-flow-recon-2026-08-15.md`
- `docs/[12] najdi/audits/backup-system-recon.md`
- `docs/[12] najdi/audits/env-fly-parity-recon.md`
- `docs/[12] najdi/audits/expiry-lockout-flow-recon.md`
- `docs/[12] najdi/audits/plan-feature-gating-recon.md`
- `docs/[12] najdi/audits/logbull-auditlogs-closure-verification-2026-07-29.md`
- `docs/[12] najdi/audits/missing-email-behavior-audit.md`

No ServiceProvider, no `bootstrap/app.php` schedule, no extra console command.

---

## 4. Test impact — what the dedicated file asserts

**File:** `tests/Feature/Domains/PatientPortal/ResendDuePatientActivationLinksTest.php`  
**Group:** `describe('ResendDuePatientActivationLinksAction')`  
**Helpers:** `dueActivationPatientSetup()`, `clearDueActivationRateLimit()` (forgets stale `portal-activation:{id}` key — note the live limiter now uses windowed keys `portal-activation:{id}:{windowStart}`).

| Test | Assertion |
|------|-----------|
| `resends activation links for unclaimed patients after the interval` | Initial send at T, jump +2h, `execute()` returns `1`; dispatcher mocked to allow send |
| `skips patients whose activation target has claimed their account` | After claim, `execute()` returns `0`; dispatcher must not receive `sendActivationMessage` |
| `skips patients when the last activation was sent within the interval` | Jump +30 min, `execute()` returns `0` |
| `skips patients without a phone destination` | Blank phone, `execute()` returns `0` |

**Do not delete** (manual / create / consume paths):

- `tests/Feature/Domains/PatientPortal/PatientActivationResendTest.php` — UI/manual resend
- `tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php` — includes **48h expiry** (`shows expired state for an expired token and blocks password set`, ~L207)
- Other `PatientActivation*` / `ActivationScaffoldingTest` / create-path WhatsApp tests

No Pest file currently dispatches `ResendDuePatientActivationLinksJob` itself. After deletion, a schedule feature test is **not** required unless the suite already snapshots `schedule:list` (it does not reference this job name).

---

## 5. Other readers of “due” / token age / pending activation

**Nothing else implements “isDue for hourly resend.”** `RESEND_INTERVAL_HOURS` and `resendIfDue()` exist only on this action.

| Consumer | What it reads | After job removal |
|----------|---------------|-------------------|
| `AccountActivationService::lastActivationSentAt()` L106–115 | `max(account_activation_tokens.created_at)` for **target** user | **Keep.** Used by `PatientPortalActivationService::buildContext()` / badge UI (`lastSentAtIso`), not by the job alone. |
| `User::canReceiveActivationResend()` L200–207 | Unclaimed + pending unconsumed token on **this** user | **Keep.** Manual resend button gating. |
| `User::hasPendingActivationToken()` L192–197 | Unconsumed token rows | **Keep.** |
| `AdminDashboardService::attentionStats()` L31–47 cache `admin:dashboard:attention_stats` | `pending_activations` | **Keep.** Independent of this job. |
| `TherapistRepository::countPendingActivation()` L226–231 | Count of **therapist profiles** whose user has `account_claimed_at` null | **Keep.** This is **therapist** onboarding, not patient token age, and not this job. |

Removing the job does **not** change dashboard pending-activation counts, physio “last sent” display, or manual resend eligibility. Unclaimed token **rows** should continue to sit until consume or natural `expires_at` (no sweeper today; none is required for login block).

---

## 6. 48h expiry is independent of this job

**Confirmed: the job does not expire rows and is not double-duty.**

Token lifetime is set at issue time:

- `AccountActivationService::EXPIRY_HOURS = 48` (private const L46)
- `issueActivationLinkData()` L127–131: `expires_at => now()->addHours(48)`

Enforcement:

| Gate | Location | Behavior |
|------|----------|----------|
| GET `/activate/{token}` | `ActivateAccountController::show` → `inspectToken()` L139–155 | `isExpired()` → `ActivationTokenStatus::Expired` → `auth.activate-expired` |
| POST consume | Controller `store` + `activateAccountWithPassword()` L271–325 | Re-checks `isExpired()` under lock; throws `ActivationTokenExpiredException` |
| Model | `AccountActivationToken::isExpired()` L34–36 | `$this->expires_at->isPast()` |

`inspectToken()` / consume do **not** call the resend job. There is no scheduled task that sets `consumed_at` or deletes expired tokens. Passive expiry is enough: after 48h the link cannot be used; a new send (manual or create) issues a **new** row with a fresh 48h window.

Phase 2 must **not** invent an expire-tokens job as a substitute.

Covered already: `tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php` expired GET/POST.

---

## Proposed Phase 2 steps (do not implement in this recon)

1. **Schedule:** delete `routes/console.php:70-74` (comment + `Schedule::job` + `hourly` / `name` / `withoutOverlapping`). Leave `AutoDeclineStalePendingReportsAccessJob` above it untouched.
2. **Delete classes:**  
   - `app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php`  
   - `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php`
3. **Delete tests:** `tests/Feature/Domains/PatientPortal/ResendDuePatientActivationLinksTest.php`. Do not touch `PatientActivationResendTest` / `PatientActivationLinkTest`.
4. **Docs — `TheraLink-Project-Flows.md`:**  
   - Remove job from queue-jobs sentence (~L319–320).  
   - Remove from §13 domain path list (~L1466).  
   - **Automation table:** drop or rewrite the `ResendDuePatientActivationLinksJob` row (~L1486) to state activation WhatsApp is **once per trigger**, 48h TTL, **no** hourly resend.  
   - Uncheck/remove checklist L1506 and §15 L1749.  
   - Remove bullet L1640.
5. **Docs — `TheraLink-PRD.md` L761:** replace “Activation link resend \| Hourly” with once-per-trigger + 48h expiry (no scheduler).
6. **Do not change:** `SendPatientActivationAction`, listeners, `NotificationDispatcher`, `AccountActivationService` issue/inspect/consume, `lastActivationSentAt`, `attention_stats` / `countPendingActivation`, rate-limit settings.
7. **Verify:** `php artisan schedule:list` no longer lists `resend-due-patient-activation-links`; Pest file above gone; expiry test still green; smoke that physio/admin **manual** resend still sends.

**Out of scope for this removal:** duplicate-send races, `ShouldQueue` retries (`queue-workers.sh` `--tries=3`), missing `onOneServer()`. Those only matter while the hourly job exists.

---

## Stop gate

Phase 2 may proceed on the file list and steps above. Expiry does not need a replacement scheduled task.
