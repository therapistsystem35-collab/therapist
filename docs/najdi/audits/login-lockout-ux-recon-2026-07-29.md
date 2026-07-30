# Login Lockout UX Recon — 2026-07-29

## Scope

Phase 1 recon only. No behavior changes made.

## Files Read

- `app/Core/Auth/Services/LoginAttemptService.php`
- `app/Providers/FortifyServiceProvider.php`
- `app/Core/Auth/Responses/LoginResponse.php`
- `app/Domains/System_Loggings/Listeners/RecordLoginAuditLogs.php`
- `app/Domains/Users/Models/User.php`
- `resources/views/auth/login.blade.php`
- `resources/views/livewire/auth/login.blade.php`
- `public/js/login.js`
- `tests/Feature/Auth/LoginLockoutTest.php`
- `tests/Feature/Auth/LoginAuditTest.php`
- `tests/Feature/Auth/AccountLockoutNotificationTest.php`
- `tests/Feature/Auth/PasswordResetTest.php`
- `docs/[04] Main/TheraLink-Project-Flows.md`
- `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md`

## Findings

### 1. Current lockout thresholds and stored state

`LoginAttemptService` uses staged thresholds stored directly on the `users` row:

- stage 1: 5 failed attempts => temporary lock for 5 minutes
- stage 2: 8 failed attempts => temporary lock for 10 minutes
- stage 3: 9 failed attempts => permanent block (`blocked_at` set, `is_active` false)

Relevant fields:

- `users.login_attempts`
- `users.locked_until`
- `users.blocked_at`

This is implemented in `LoginAttemptService::recordFailedAttempt()` and surfaced by `User::isLocked()` / `User::isBlocked()`.

### 2. There is already a pre-auth lock check

The repo already checks lock state before credential verification in `FortifyServiceProvider::configureRateLimiting()`.

Flow today:

1. `POST /login.store`
2. Fortify login rate limiter runs
3. `LoginAttemptService::isLocked($email)` is called before auth
4. If locked/blocked, a `ValidationException` is thrown immediately
5. Only if not locked does Fortify continue into `authenticateUsing()`, where password verification happens

This means the current repo code already short-circuits active lockouts before password verification.

### 3. Current repo behavior appears to avoid incrementing attempts during an active lock

`LoginAttemptService::isLocked()` does not increment counters. It only:

- returns `locked: true` for future `locked_until`
- returns `locked: true, blocked: true` for `blocked_at`
- clears expired `locked_until` and resets attempts when the lock has passed

The failed-attempt counter only increments inside `recordFailedAttempt()`, which is wired from the `Illuminate\Auth\Events\Failed` listener in `FortifyServiceProvider::configureFailedLoginListener()`.

Because the pre-auth lock check throws before authentication, the failed auth event should not fire for already locked accounts. Existing tests support that understanding:

- `tests/Feature/Auth/LoginLockoutTest.php`
- `tests/Feature/Auth/AccountLockoutNotificationTest.php`

Both assert repeated attempts during an active lock leave `login_attempts` unchanged.

Important note: I did not run the app in Phase 1, so this is a code-and-test-based conclusion. If screenshots showing repeated `auth.login.failed` rows are from the current deployed app, then either:

- the deployed code differs from this repo, or
- there is another code path generating those rows outside the current Fortify lock short-circuit.

### 4. Why the login form still shows the generic credentials message

This part is confirmed.

Even when a lock is detected, the pre-auth branch throws:

- `Fortify::username() => [LoginAttemptService::genericFailureMessage()]`

`genericFailureMessage()` is just `trans('auth.failed')`, so both of these states collapse to the same copy:

- wrong credentials
- temporary lock
- permanent block

The actual rendered login page is `resources/views/auth/login.blade.php` because `Fortify::loginView()` points there. `resources/views/livewire/auth/login.blade.php` exists but is not the active login view for this Fortify flow.

The login blade shows:

- `session('error')`
- `session('status')`
- validation errors via `$errors`

For lockout, the response currently comes back as a validation error on `email`, so the page shows the same generic auth-failure text as a normal bad password.

### 5. Temporary lock and permanent block are already distinct in server state, but not in user-facing copy

`LoginAttemptService::isLocked()` returns enough information to distinguish:

- temporary lock: `locked = true`, `blocked = false`, `locked_until = Carbon`
- permanent block: `locked = true`, `blocked = true`, `locked_until = null`

So the backend already has the minimum state needed for:

- countdown/retry-time messaging for temporary lock
- contact-admin messaging for permanent block

What is missing is the presentation layer contract. The current code discards that distinction and maps both to the same generic validation error.

### 6. Time remaining until unlock is available now

Yes. `locked_until` is stored on the `users` row and returned from `LoginAttemptService::isLocked()` before authentication runs.

That is enough to compute:

- remaining seconds
- rounded-up remaining minutes
- unlock timestamp for client-side countdown

No extra schema work is needed for temporary lock countdown UX.

### 7. Current audit behavior

Audit listener wiring lives in `AppServiceProvider`:

- `Failed` => `RecordLoginAuditLogs::handleLoginFailed()`
- `LoginAccountLocked` => `RecordLoginAuditLogs::handleAccountLocked()`
- `LoginAccountBlocked` => `RecordLoginAuditLogs::handleAccountBlocked()`

Current audit meanings:

- `auth.login.failed`: emitted from auth failure event
- `auth.login.locked`: emitted when a threshold creates a temporary lock
- `auth.login.blocked`: emitted when threshold 9 permanently blocks the account

There is no dedicated "attempt while already locked" event today.

Important side observation:

`RecordLoginAuditLogs::handleLoginFailed()` resolves a missing `event->user` by `User::where('email', $email)`, even though the login identifier can also be a phone number. The audit row still gets written with a masked identifier, but phone-based failures may miss `entity_id` attribution in that fallback path.

### 8. Existing JS only prevents duplicate submits, not lockout countdown UX

`public/js/login.js` currently does three things:

- device metadata capture
- password visibility toggle
- duplicate-submit prevention / loading state

There is no existing countdown, disable-until-unlock state, or lockout timestamp hydration from the server.

### 9. Anti-enumeration constraint is real and already established elsewhere

The Jul 1, 2026 password recovery hardening explicitly kept responses enumeration-safe:

- unknown accounts
- unactivated accounts
- valid accounts

all converge on neutral or silent responses in `PasswordResetTest.php` and the architecture docs.

That matters here because lockout-specific copy can reveal account existence if shown only for real users. Since login lock state is stored on real `users` rows, any new message strategy must decide whether to:

- preserve strict anti-enumeration by keeping the public message generic, or
- intentionally trade some enumeration resistance for clearer lockout UX

Current login behavior is still strict on this point because wrong password, unknown account, and locked account all return the same message. `LoginLockoutTest.php` explicitly asserts that identity today.

### 10. OTP and activation flows are separate from login lockout

The lockout service is only used in the login flow:

- `FortifyServiceProvider`
- `LoginResponse`

Password recovery OTP and activation are routed through separate controllers/services. The docs and tests already call out that OTP and activation remain unconditional in plan/expiry gating, and nothing in the current lockout service appears to touch those paths.

Recon conclusion: the requested login-lockout UX change should be implementable without interfering with OTP or activation, as long as we keep the change scoped to the Fortify login path.

## Recon Summary

1. The repo already has a pre-auth lock short-circuit and stored `locked_until` data.
2. The confirmed gap is the UX/message contract, not the presence of lock state.
3. The screenshot claim about extra `auth.login.failed` rows does not match the current repo flow on paper; that needs verification during implementation if we proceed.
4. Temporary lock and permanent block are already distinguishable in backend state.
5. Countdown UI would require only view/JS work plus a server-to-view data contract.
6. Any user-facing lockout-specific copy must be reviewed against existing anti-enumeration policy, because the current tests intentionally assert identical messages across wrong/unknown/locked cases.

## Suggested Implementation Touchpoints For Phase 2

- `app/Core/Auth/Services/LoginAttemptService.php`
- `app/Providers/FortifyServiceProvider.php`
- possibly `app/Core/Auth/Responses/LoginResponse.php`
- `resources/views/auth/login.blade.php`
- `public/js/login.js`
- `tests/Feature/Auth/LoginLockoutTest.php`
- `tests/Feature/Auth/LoginAuditTest.php`
- likely one or more new focused login UX tests

## STOP GATE 1

Recon complete. Waiting for approval before implementing behavior changes.
