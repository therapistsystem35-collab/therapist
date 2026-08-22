# Last Active (session-activity tracking) — Phase 1 Recon — 2026-08-22

## Scope

Phase 1 recon only. No code changes, migrations, or commits.

Goal: determine how to track **when a user last actually used the app** (authenticated request activity during a session), distinct from login-only `last_login_at`. Proposed new concept: **`users.last_active_at`**, updated on authenticated panel requests across Admin, Physio, and Patient.

This recon is **backend-focused** per Najdi's instruction. UI display is an open question (see §6).

---

## 1. Existing activity columns — none equivalent to `last_active_at`

### Finding: **no `last_active_at` (or request-level user activity column) exists today**

Searched migrations, models, and application code. No column named `last_active_at`, `last_seen_at` on `users`, or similar account-level “last used the app” timestamp.

### Distinct concepts — do not conflate

| Mechanism | Location | What it captures | Scope | Suitable for “last active”? |
| --- | --- | --- | --- | --- |
| **`last_login_at`** | `users.last_login_at` | Moment of successful authentication | All roles | **No** — login-only; set once per login via `UpdateLastLoginAt` on `Illuminate\Auth\Events\Login` |
| **`device_fingerprints.last_seen_at`** | `device_fingerprints` table | Device fingerprint last seen at **login** (create/update on login) | **Therapists only** (`DeviceDetectionService::handle()` returns early for non-therapists) | **No** — per-device, login-triggered, not per-request session activity |
| **`sessions.last_activity`** | `sessions` table | Unix timestamp on session row | Per browser session | **No** as canonical user fact — see §3 |
| **`users.updated_at`** | `users` | Any user row mutation (admin edits, password reset, lockout counters, etc.) | All roles | **No** — not activity-specific (was briefly loaded as unused `$lastActivity` on therapist details; removed in last-login Phase 2) |
| **Clinical “last activity”** | `AnalyticsRepository`, `patients.last_session_date`, etc. | Patient treatment/session activity | Patient clinical domain | **No** — unrelated to portal login/usage |

### Table-by-table confirmation

#### `users`

From `0001_01_01_000000_create_users_table.php` + alters:

- Has `last_login_at` (login moment)
- Has `login_attempts`, `locked_until`, `blocked_at` (lockout — not activity)
- Has `portal_enabled_at`, `account_claimed_at` (lifecycle — not activity)
- **No** `last_active_at` or equivalent

#### `patients`

From `2026_04_29_000002_create_patients_table.php` + alters — clinical/profile fields, `pending_since`, `care_team_notice_dismissed_at`, timestamps. **No** user-activity column.

#### `therapist_profiles`

From `2026_04_29_000001_create_therapist_profiles_table.php` + popup-tracking alters — subscription/storage/quota fields. **No** user-activity column.

#### `sessions`

From `2026_05_04_131500_create_sessions_table.php`:

- `last_activity` (integer Unix timestamp) — **session row**, not user row
- Under `SESSION_DRIVER=redis`, this table is a **shadow index** (see §3), not the primary session store

#### `device_fingerprints`

From `2026_05_05_000001_create_device_fingerprints_table.php`:

- `last_seen_at` — updated on therapist **login** when device is known/new, not on every authenticated request

**Phase 2 implication:** a new nullable `users.last_active_at` timestamp would be a **net-new** concept, not a rename or reuse of an existing column.

---

## 2. Filament panel middleware — where a “touch `last_active_at`” hook fits

All three panels share the same **panel middleware** stack and the same **auth middleware** pattern. Built-in Filament login is disabled; auth goes through central `/login` (Fortify).

### Panel middleware (`->middleware([...])`) — runs on every panel HTTP request (including Livewire)

Identical across Admin, Physio, Patient (order preserved):

| # | Middleware | Role re: activity tracking |
| --- | --- | --- |
| 1 | `EncryptCookies` | Cookie handling |
| 2 | `AddQueuedCookiesToResponse` | Cookie queue |
| 3 | `StartSession` | Loads/saves session; **Redis TTL refresh** on session write (idle timer) — separate from DB user column |
| 4 | `AssignCspNonce` | CSP nonce |
| 5 | `AuthenticateSession` (Filament) | Re-validates session password hash / session integrity |
| 6 | `ShareErrorsFromSession` | Flash errors |
| 7 | `VerifyCsrfToken` | CSRF |
| 8 | `SubstituteBindings` | Route binding |
| 9 | `DisableBladeIconComponents` | Filament |
| 10 | `DispatchServingFilamentEvent` | Filament lifecycle event — **does not** touch user activity columns |
| 11 | `ApplyContentSecurityPolicy` | CSP headers |
| 12 | `PreventSensitiveResponseCaching` | Cache-Control |

Sources: `AdminPanelProvider.php:68–81`, `PhysioPanelProvider.php:84–97`, `PatientPanelProvider.php:54–67`.

All three panels use **`->spa()`** — Livewire navigations and component updates are normal authenticated HTTP requests through this stack.

### Auth middleware (`->authMiddleware([...])`) — runs only when route requires authentication

| Panel | Auth middleware |
| --- | --- |
| Admin | `FilamentRedirectToLogin` → `EnsureUserIsAdmin` |
| Physio | `FilamentRedirectToLogin` → `EnsureUserIsPhysioTherapist` |
| Patient | `FilamentRedirectToLogin` → `EnsureUserIsPatient` |

`FilamentRedirectToLogin` extends Filament’s `Authenticate` — redirects guests to `/login`, handles idle-session-expiry flash (`looksLikeIdleSessionExpiry()`).

### Global `web` middleware (outside panel providers)

From `bootstrap/app.php` — appended to **all** web routes (public + panels):

- `AssignCspNonce`, `ApplyContentSecurityPolicy`, `PreventSensitiveResponseCaching`
- `RejectSoftDeletedAuthenticatedUser`
- `RejectExpiredTherapistSubscription`

These run **in addition** to panel middleware on Filament routes.

### Recommended slot for `TouchLastActiveAt` middleware

**Preferred:** register in **`authMiddleware`** on all three panel providers, **after** `FilamentRedirectToLogin` and **after** the role guard — so:

1. User is authenticated (`FilamentRedirectToLogin` passed).
2. User is authorized for the panel (role middleware passed).
3. Then touch `last_active_at`.

Example placement (conceptual):

```php
->authMiddleware([
    FilamentRedirectToLogin::class,
    EnsureUserIsAdmin::class, // or Physio/Patient equivalent
    TouchLastActiveAt::class,  // NEW — single shared class
])
```

**Why auth middleware, not panel middleware:**

- Avoids running on Filament’s unauthenticated/guest paths within the panel route group.
- Runs once per authenticated panel request — same frequency as Livewire needs.
- Does not duplicate Filament/Livewire lifecycle hooks; there is **no existing** Filament event or Livewire hook that updates user activity today.

**Alternative (single registration point):** append to global `web` middleware with an early guard (`auth()->check()` + request path matches `admin-dashboard|physio-dashboard|patient-dashboard`). Reduces triplicate panel provider edits but runs on non-panel authenticated routes too (e.g. export download routes registered under panel `authenticatedRoutes`) — acceptable if middleware no-ops for guests.

**What already runs per request (no duplication concern):**

- `StartSession` — Redis session TTL / session payload (not `users` table).
- `AuthenticateSession` — password hash check (not user activity column).
- **Nothing** currently writes `last_login_at` or any activity field per request.

**Login overlap:** first authenticated request after login could touch `last_active_at` within minutes of `last_login_at` being set by `UpdateLastLoginAt` — acceptable; they measure different things. Optionally set `last_active_at` in `UpdateLastLoginAt` too on login (small Phase 2 decision).

**Routes outside Filament panels:** Fortify `/login`, public site, password reset — should **not** touch `last_active_at` (middleware must exclude guests and non-panel routes unless explicitly desired).

Panel `authenticatedRoutes` (exports, PDF views) inherit panel middleware + auth middleware — would be covered by panel auth middleware registration.

---

## 3. Can `sessions.last_activity` replace a new column?

### Short answer: **No — not reliable enough for Admin “when did this user last use the app?”**

### What `sessions.last_activity` is in this project

| Aspect | Detail |
| --- | --- |
| Schema | `sessions.last_activity` — integer Unix timestamp (`2026_05_04_131500_create_sessions_table.php`) |
| Model | `App\Core\Auth\Models\Session` — `scopeActive()` uses `config('session.lifetime')` |
| Primary storage | **`SESSION_DRIVER=redis`** in local Docker / documented prod target — session payload + TTL live in **Redis** |
| SQL `sessions` table role | **Shadow index for session revocation**, not authoritative session store |

### What writes `sessions.last_activity` today

**Only on login** — `IndexAuthenticatedSessionForRevocationListener` (`AppServiceProvider` registers it on `Login::class`):

```php
DB::table('sessions')->updateOrInsert(
    ['id' => $sessionId],
    [
        'user_id' => (int) $event->user->id,
        // ...
        'last_activity' => now()->timestamp,
    ],
);
```

- Runs **only when** `config('session.driver') === 'redis'`.
- Runs **once per login event**, not per subsequent authenticated request.
- Does **not** update the shadow row as the user navigates, clicks, or Livewire-polls.

### What Redis session activity captures (framework-level)

With `SESSION_DRIVER=redis`, Laravel’s Redis session handler refreshes key TTL on each request that saves the session (`config/session.php` `lifetime` default **120 minutes**). That is **true idle activity** for the **current session** — but it lives in **Redis**, not in queryable SQL on `users`.

The session idle recon (`docs/najdi/audits/task-session-idle-timeout-recon.md`) documents this correctly: idle enforcement is per-request via Redis TTL / session read — **orthogonal** to persisting a user-level “last active” fact for admin display.

### Why reading `MAX(sessions.last_activity) WHERE user_id = ?` fails

1. **Stale shadow rows** — codebase explicitly warns the SQL table under-counts / misses live devices (`DeviceSessionRepository`, `RevokeUserSessionsAction`, `DeviceDetectionService` comments).
2. **Not updated per request** under Redis driver — only login seeds/updates the index row.
3. **Multi-session** — user can have multiple devices; would need `MAX()` across rows, but rows are incomplete.
4. **Row deletion** — revoked/expired sessions remove rows; historical “last ever active” is lost.
5. **Admin/Patient** — no `device_fingerprints` fallback; shadow index is the only SQL session signal and it is weak.
6. **Type/format** — Unix int on session row, not a proper user-level datetime column with clear semantics.

### Comparison to `device_fingerprints.last_seen_at`

Also **not** a substitute — therapist-only, updated at login (known device refresh or new device create), not on each Livewire request during a session.

**Phase 2 implication:** persist **`users.last_active_at`** (or equivalent) if Admin needs a durable, queryable, role-agnostic “last used the app” fact. Do not derive it from `sessions.last_activity` under the current architecture.

---

## 4. Write-cost risk — per-request DB updates

### Existing metrics

**No production request-rate metrics, APM dashboards, or LogBull events** were found that report authenticated requests/minute per panel. Estimate is qualitative from architecture + prior perf recons.

### Request volume drivers (authenticated)

| Source | Frequency | Panels |
| --- | --- | --- |
| Livewire component actions | 1 HTTP request per action; `wire:model.live` can fire on keystroke/debounce | All |
| Filament SPA navigation | Full page Livewire loads | All |
| Notification sidebar badge | `wire:poll.visible.15s="refresh"` → up to **4 req/min per open tab** when tab visible | Admin, Physio, Patient (shared `notification-badge-laralcn.blade.php`) |
| Contact submissions badge | `wire:poll.visible.15s` → up to **4 req/min** | Admin only |
| Therapist export progress | `wire:poll.3s.keep-alive` **only when export pending/generating** → up to **20 req/min** | Admin therapist details only (conditional `@if($exportInProgress)` — line 388) |

References: `docs/najdi/audits/admin-panel-perf-recon-2026-08-03.md`, `docs/najdi/audits/patient-panel-perf-recon-2026-08-02.md`, `docs/najdi/audits/physio-panel-perf-recon-2026-08-02.md`.

### Rough magnitude (single active user, one tab)

| Usage pattern | Unthrottled `UPDATE users` / min (order of) |
| --- | --- |
| Idle on dashboard (badge poll only) | ~4 |
| Active Livewire editing (filters, forms) | 10–60+ |
| Admin on therapist details during export | +20 while export runs |

Multiple tabs multiply badge polls. Physio case/session pages with heavy Livewire can sustain double-digit requests/minute during active documentation.

### Is unthrottled per-request write a real concern?

**Yes, for Physio and for multi-tab Admin usage** — not catastrophic at current scale, but unnecessary:

- Each touch = `UPDATE users SET last_active_at = … WHERE id = ?` (row-level lock, WAL, index churn if indexed).
- Hot `users` row for the **currently logged-in** user is acceptable; Admin display reads **other** users’ rows (cold, infrequent).
- Risk scales with concurrent active therapists/patients, not with Admin viewers.

**Recommended throttle (Phase 2):**

Write only if:

```text
last_active_at IS NULL
OR last_active_at < now() - interval '5 minutes'
```

Optionally implement throttle without a read on every request:

- **Cache gate:** `Cache::add("user:{id}:last_active_touched", 1, 300)` — skip DB if key exists (5 min TTL).
- **Conditional UPDATE:** single SQL update with `WHERE` clause so PostgreSQL no-ops when still fresh (still one round-trip unless combined with cache gate).

**5-minute resolution** is usually sufficient for “when were they last using the app?” in Admin detail views. Najdi can tighten/loosen.

**Also exclude:**

- Livewire polling endpoints that don’t represent meaningful “activity” (optional advanced scope — probably overkill; throttle handles it).
- Health checks / `/up` (not authenticated).

**Queue/async:** deferring to a queued job adds latency and complexity for little gain at this scale; synchronous throttled UPDATE is simpler.

---

## 5. `users` table — room for `last_active_at`

### Finding: **safe to add; no conflicts**

| Concern | Status |
| --- | --- |
| Typo columns | Typo columns live on **`patients`**, **`injuries`**, **`exercises`** (e.g. `reffered_by`, `medicationm_name`) — documented as do-not-fix. **`users` has no typo columns.** |
| Encrypted fields | `users.address` is cast `encrypted` in `User` model. `last_active_at` would be a plain nullable timestamp — **no interaction** with encrypted attributes. |
| Existing timestamps | `last_login_at`, `portal_enabled_at`, `account_claimed_at`, `locked_until`, `blocked_at`, `created_at`, `updated_at` — adding `last_active_at` alongside is conventional. |
| Naming | Distinct from `last_login_at` (login) and from `sessions.last_activity` (session index). |

Suggested migration shape (for Phase 2 planning only):

```php
$table->timestamp('last_active_at')->nullable()->after('last_login_at');
```

Index optional — only needed if sorting/filtering admin lists by last active (not in current scope).

---

## 6. Display surface — Admin detail pages vs backend-only

### Current state (after last-login Phase 2)

**Last login** is already displayed on:

| Page | Location | Field |
| --- | --- | --- |
| Therapist details | INFORMATION card kv-grid (after Registration date) | `$lastLoginAt` from `users.last_login_at` |
| Patient details | Account card kv-stack (after Created on) | `$account['last_login_at']` |

Files: `TherapistDetails.php`, `therapist-details.blade.php`, `PatientDetail.php`, `patient-detail.blade.php`.

### Is that the intended surface for `last_active_at`?

**Not decided in this recon.** Najdi specified this task is **backend-focused** — do not assume UI changes.

| Option | Notes |
| --- | --- |
| **A. Same two Admin detail pages** | Natural pairing: “Last login” = authenticated; “Last active” = last request activity. Admins already viewing account health on these pages. |
| **B. Backend-only for now** | Middleware + column populated; Admin UI deferred. Detail pages would show stale/missing last active until a follow-up UI task. |
| **C. Other surfaces** | Therapist list columns, System Activity, analytics — no recon signal these are in scope. |

**Open question for Najdi:** Should Phase 2 include UI on the same two pages (parallel to last login), or ship write-path only?

If UI is added later, likely mirror last-login decisions:

- Format: probably same `M j, Y · H:i`, null `—`
- Therapist: INFORMATION card (after Last login or adjacent)
- Patient: Account card (after Last login)

---

## Phase 2 preview (for Najdi review — not in scope now)

| Layer | Likely work |
| --- | --- |
| Migration | Add nullable `users.last_active_at` |
| Middleware | `TouchLastActiveAt` in auth middleware on all three panel providers (or guarded global web middleware) |
| Throttle | 5-minute window (cache gate and/or conditional UPDATE) |
| Login | Optionally set `last_active_at` on login in `UpdateLastLoginAt` or middleware’s first hit |
| Service | Thin action optional (`TouchUserLastActiveAction`) if DDD purity desired; inline middleware UPDATE is acceptable for a single column touch |
| Tests | Feature test: authenticated panel request updates column; throttle test: second request within window skips write |
| UI | **TBD** — see §6 |

### Out of scope (confirmed)

- Changing `UpdateLastLoginAt` semantics for `last_login_at`
- Using `sessions.last_activity` or `device_fingerprints.last_seen_at` as source of truth
- Typo-column migrations
- Per-request updates without throttle (not recommended)

---

## Stop gate

Phase 1 complete. **Awaiting Najdi review** before Phase 2 implementation prompt.

Key decisions needed:

1. Throttle window (recommend **5 minutes**).
2. Middleware registration: triplicate panel `authMiddleware` vs single global guarded middleware.
3. UI: same Admin detail pages as last login, or backend-only first pass?
4. Whether login should also seed `last_active_at` immediately.
