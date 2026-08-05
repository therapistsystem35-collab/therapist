# Task recon: 30-minute idle session timeout

**Date:** 2026-08-03  
**Scope:** Idle/inactivity timeout only (not absolute session lifetime).  
**Laravel version:** v12.63.0 (`composer.lock`)  
**Phase:** 1 — read-only recon. No code or config changes made.

---

## Executive summary

**The security audit’s claim that idle timeout is “only probabilistic GC” is incorrect for idle enforcement on the current session.**

Laravel enforces idle expiry on **every request** when the session is read, independent of the GC lottery. The lottery only triggers bulk deletion of *other* expired session records from storage.

**For this project’s actual driver (`SESSION_DRIVER=redis`),** idle expiry is enforced via Redis key TTL (refreshed on each request that saves the session). **If the driver were `database`,** idle expiry would be enforced via an explicit `last_activity` check in `DatabaseSessionHandler::read()`.

**Real gaps for the 30-minute idle requirement today:**

| Gap | Severity for this task |
|-----|------------------------|
| `SESSION_LIFETIME` is **120** minutes (default), not 30 | **Must fix** — config change |
| No “session expired due to inactivity” flash on redirect to `/login` | **Should fix** — UX only |
| “Remember me” can silently re-authenticate after session idle expiry | **Note** — see §6; may need a separate decision |

**No custom per-request idle middleware is required** for core session idle enforcement.

**Recommended Phase 2 path:** **Path A** — set `SESSION_LIFETIME=30`, update `.env.example`, confirm no overrides, add optional friendly flash on expired-session redirect. **Reason:** framework already guarantees idle expiry on every read; only the lifetime value and UX are wrong/missing.

---

## 1. Framework session handling (Laravel 12.63.0)

### 1.1 Request lifecycle — session is read before GC

`StartSession` starts the session (which calls the handler’s `read()`), then runs GC lottery, then processes the request:

```109:118:vendor/laravel/framework/src/Illuminate/Session/Middleware/StartSession.php
    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        // ...
        $request->setLaravelSession(
            $this->startSession($request, $session)
        );

        $this->collectGarbage($session);
```

`startSession()` → `$session->start()` → `loadSession()` → `readFromHandler()` → `$this->handler->read($this->getId())`.

**Idle expiry for the current session is decided in `read()`, before GC runs.**

### 1.2 `collectGarbage()` — lottery is cleanup only

```169:178:vendor/laravel/framework/src/Illuminate/Session/Middleware/StartSession.php
    protected function collectGarbage(Session $session)
    {
        $config = $this->manager->getSessionConfig();

        // Here we will see if this request hits the garbage collection lottery by hitting
        // the odds needed to perform garbage collection on any given request. If we do
        // hit it, we'll call this handler to let it delete all the expired sessions.
        if ($this->configHitsLottery($config)) {
            $session->getHandler()->gc($this->getSessionLifetimeInSeconds());
        }
    }
```

This deletes **stale rows/keys in storage** (~2% of requests). It does **not** determine whether the **current** session is valid — that already happened in `read()`.

### 1.3 Database driver — explicit idle check on every `read()`

```94:123:vendor/laravel/framework/src/Illuminate/Session/DatabaseSessionHandler.php
    public function read($sessionId): string|false
    {
        $session = (object) $this->getQuery()->find($sessionId);

        if ($this->expired($session)) {
            $this->exists = true;

            return '';
        }

        if (isset($session->payload)) {
            $this->exists = true;

            return base64_decode($session->payload);
        }

        return '';
    }

    protected function expired($session)
    {
        return isset($session->last_activity) &&
            $session->last_activity < Carbon::now()->subMinutes($this->minutes)->getTimestamp();
    }
```

If idle time exceeds `$this->minutes` (from `config('session.lifetime')`), `read()` returns an **empty string**. The session store loads no attributes; the user is unauthenticated. This is **deterministic, per request** — not lottery-dependent.

On save, `write()` refreshes `last_activity`:

```181:186:vendor/laravel/framework/src/Illuminate/Session/DatabaseSessionHandler.php
    protected function getDefaultPayload($data)
    {
        $payload = [
            'payload' => base64_encode($data),
            'last_activity' => $this->currentTime(),
        ];
```

### 1.4 File driver — same pattern (mtime check on read)

```72:79:vendor/laravel/framework/src/Illuminate/Session/FileSessionHandler.php
    public function read($sessionId): string|false
    {
        if ($this->files->isFile($path = $this->path.'/'.$sessionId) &&
            $this->files->lastModified($path) >= Carbon::now()->subMinutes($this->minutes)->getTimestamp()) {
            return $this->files->sharedGet($path);
        }

        return '';
    }
```

### 1.5 Redis driver (this project’s driver) — TTL on read/write

**Installed config:** `.env` has `SESSION_DRIVER=redis` (no `SESSION_LIFETIME` set → falls back to 120).

Handler:

```61:74:vendor/laravel/framework/src/Illuminate/Session/CacheBasedSessionHandler.php
    public function read($sessionId): string
    {
        return $this->cache->get($sessionId, '');
    }

    public function write($sessionId, $data): bool
    {
        return $this->cache->put($sessionId, $data, $this->minutes * 60);
    }
```

`$this->minutes` comes from `config('session.lifetime')`:

```174:181:vendor/laravel/framework/src/Illuminate/Session/SessionManager.php
    protected function createCacheHandler($driver)
    {
        $store = $this->config->get('session.store') ?: $driver;

        return new CacheBasedSessionHandler(
            clone $this->container->make('cache')->store($store),
            $this->config->get('session.lifetime')
        );
    }
```

When idle beyond the TTL, Redis evicts the key → `read()` returns `''` → empty session → logged out. Each active request that saves the session calls `write()` with a fresh TTL, resetting the idle timer. **Livewire/AJAX requests count** — they are normal HTTP requests through `StartSession`.

`gc()` for cache-based handlers returns `0` — Redis handles expiry natively; no lottery involvement.

### 1.6 Session cookie Max-Age

Cookie expiry is also tied to `session.lifetime` (unless `expire_on_close`):

```257:273:vendor/laravel/framework/src/Illuminate/Session/Middleware/StartSession.php
    protected function getSessionLifetimeInSeconds()
    {
        return ($this->manager->getSessionConfig()['lifetime'] ?? null) * 60;
    }

    protected function getCookieExpirationDate()
    {
        $expiresOnClose = $this->manager->getSessionConfig()['expire_on_close'];

        return $expiresOnClose ? 0 : Date::instance(
            Carbon::now()->addSeconds($this->getSessionLifetimeInSeconds())
        );
    }
```

Cookie Max-Age is refreshed on each response; it aligns with server-side idle TTL but is **not** the sole enforcement mechanism.

---

## 2. Current project configuration

### 2.1 `config/session.php`

| Setting | Value |
|---------|-------|
| `driver` | `env('SESSION_DRIVER', 'database')` |
| `lifetime` | `(int) env('SESSION_LIFETIME', 120)` → **120 minutes** when env unset |
| `expire_on_close` | `false` |
| `lottery` | `[2, 100]` (default; cleanup only) |

### 2.2 Environment files

| File | `SESSION_DRIVER` | `SESSION_LIFETIME` |
|------|------------------|-------------------|
| `.env` | `redis` | **Not set** → defaults to **120** via config |
| `.env.example` | `redis` | `120` |
| `dev-testing/fly.toml` | `redis` | **Not set** |

### 2.3 Overrides elsewhere

Checked and **no silent overrides** found for session idle lifetime:

- `config/auth.php` — `password_timeout` (10800 s) is for password **confirmation** prompts, not session idle.
- Fortify (`config/fortify.php`) — no session lifetime settings.
- Filament panel providers — no session lifetime config; shared `web` middleware stack.
- No Filament-specific session driver/lifetime in panel providers.

---

## 3. Existing custom session/auth code (`app/Core/Auth`)

**No middleware enforces idle timeout today.** Searched for `last_activity`, `idle`, `session.*expir`, `timeout` under `app/Core/Auth`.

| Component | Role re: idle timeout |
|-----------|----------------------|
| `RejectSoftDeletedAuthenticatedUser` | Logs out soft-deleted users; pattern useful for Phase 2 UX reference (invalidate + redirect + flash) but **not** idle-related |
| `FilamentRedirectToLogin` | Redirects unauthenticated Filament requests to `/login`; **no** idle-expiry message |
| `Session` model `scopeActive()` | Uses `config('session.lifetime')` for **listing** active sessions in admin UI — mirrors framework logic, not enforcement |
| `ClearStaleDeviceFingerprintSessionsAction` | Clears device fingerprint slots when handler `read()` returns empty (uses same expiry semantics as framework) |
| `IndexAuthenticatedSessionForRevocationListener` | Shadow-indexes Redis sessions into DB for revocation; updates `last_activity` on login only |

None of these duplicate or replace framework idle enforcement; they assume it works correctly.

---

## 4. Security audit prompt #14 — what was right vs wrong

**Source:** `docs/najdi/audits/security-audit-recon-2026-08-03.md`, prompt #14.

| Audit claim | Recon verdict |
|-------------|---------------|
| Idle timeout “only probabilistic GC + cookie Max-Age” | **Incorrect** for idle enforcement on the current session — see §1 |
| `SESSION_LIFETIME=120` | **Correct** (120 min effective today) |
| No absolute session lifetime | **Correct** — separate deferred item; out of scope for this task |
| Database `sessions` table has no start-time column | **Correct** — absolute lifetime would need extra data |

The audit appears to have conflated **GC sweep probability** (storage hygiene) with **per-request session validity** (idle enforcement).

---

## 5. Gap analysis — is custom enforcement needed?

### 5.1 Core idle timeout (session store)

**No real gap.** Framework guarantees that after `lifetime` minutes without a request that saves the session, the next `read()` yields an empty session.

### 5.2 Lifetime value

**Gap:** Effective idle window is **120 minutes**, not the required **30 minutes**.

### 5.3 Expired-session UX

**Gap (UX, not security):** When idle expiry fires, unauthenticated users hitting Filament get a clean redirect to `/login` via `FilamentRedirectToLogin` — **no** friendly “session expired due to inactivity” flash. Login page shows `session('error')` when set (e.g. deactivated account) but nothing for idle expiry today.

### 5.4 Active use / Livewire

**No gap expected:** Any HTTP request (full page, Livewire morph, polling) runs `StartSession` → `read()` + `save()` → TTL/`last_activity` reset. Users actively working should **not** be logged out at 30 minutes.

---

## 6. Secondary finding: “Remember me” (out of strict idle scope, but relevant)

Login form exposes “Remember me” (`resources/views/livewire/auth/login.blade.php`).

`SessionGuard::user()` re-authenticates via recaller cookie when the session is empty:

```184:204:vendor/laravel/framework/src/Illuminate/Auth/SessionGuard.php
        $id = $this->session->get($this->getName());

        if (! is_null($id) && $this->user = $this->provider->retrieveById($id)) {
            $this->fireAuthenticatedEvent($this->user);
        }

        if (is_null($this->user) && ! is_null($recaller = $this->recaller())) {
            $this->user = $this->userFromRecaller($recaller);

            if ($this->user) {
                $this->updateSession($this->user->getAuthIdentifier());

                $this->fireLoginEvent($this->user, true);
            }
        }
```

Default remember cookie lifetime: **576000 minutes** (~400 days). A user who checked “Remember me” can return after 30+ minutes idle, make **one** request, and be **silently re-logged-in** without entering a password — even though the session payload had expired.

**This task did not ask to change remember-me behavior.** Flag for product/security decision in Phase 2 if “must re-enter credentials after 30 min idle” is required literally.

---

## 7. Phase 2 recommendation

### Path: **A — config + UX (no custom idle middleware)**

1. Set `SESSION_LIFETIME=30` in `.env` and `.env.example` (document as security default).
2. Confirm production secrets / Fly env also use 30 (not in repo today).
3. **Do not** add idle-check middleware that duplicates `read()` — redundant and risks drift from framework semantics.
4. **Do** add a friendly flash when redirecting to `/login` after session idle expiry (detect unauthenticated access with a stale session cookie, or equivalent lightweight signal — mirror `RejectSoftDeletedAuthenticatedUser` redirect pattern).
5. **Optional / separate decision:** address remember-me bypass if strict re-auth is required.
6. **Do not** change GC lottery unless operational cleanup becomes an issue (unrelated to idle enforcement).
7. **Do not** touch password policy (`Password::defaults()`, validation rules).

### What Phase 2 should **not** do

- Add absolute session lifetime (deferred).
- Add custom `last_activity` middleware unless remember-me bypass must be closed and cannot be solved via remember cookie policy.

---

## 8. Verification checklist (for Phase 2, after approval)

- [ ] `SESSION_LIFETIME=30` effective (`php artisan config:show session.lifetime` or tinker).
- [ ] Idle test: no requests for 30+ min (or temporarily `SESSION_LIFETIME=1`) → next request → `/login` with clear message, no half-auth state.
- [ ] Active test: continuous use > 30 min → still authenticated.
- [ ] Two full-suite runs in Docker PHP 8.4 vs baseline (2769 passed, 1 failed, 3 skipped) — no new failures.
- [ ] Password policy untouched.

---

**Stop gate:** Awaiting explicit go-ahead on these findings before Phase 2 implementation.
