# Task 21 Recon — `login_idempotency` Cache Key

**Scope:** How `login_idempotency:{hash}` is constructed and used in TheraLink.  
**Date:** 2026-07-14  
**Mode:** Read-only recon (facts only, no fix recommendations).

---

## Summary

| Item | Finding |
|---|---|
| **Implementation file** | `app/Core/Auth/Services/LoginIdempotency.php` |
| **Middleware consumer** | `app/Core/Auth/Middleware/PreventDoubleLoginSubmission.php` |
| **Hash algorithm in code** | **SHA-256** (`hash('sha256', ...)`) — **not MD5** |
| **Docs label `{md5}`** | Stale/inaccurate in `docs/[04] Main/TheraLink-Project-Flows.md` (lines 145, 271) |
| **TTL** | 10 seconds |
| **Cache store** | Explicit `Cache::store('database')` (not the default env store) |
| **Purpose** | Duplicate login POST deduplication only — **not** OTP rate limiting |
| **Verdict (phone-only attacker)** | **Not guessable** — requires password, client IP, and session CSRF token in addition to the login identifier (email or phone) |

---

## 1. Key Construction (Exact Code)

### `LoginIdempotency::isDuplicate()`

**File:** `app/Core/Auth/Services/LoginIdempotency.php` (lines 15–31)

```php
$email = mb_strtolower((string) $request->input('email'));
$password = (string) $request->input('password');
$ip = (string) $request->ip();
$csrfToken = (string) $request->input('_token');

$fingerprint = hash('sha256', $email.'|'.$password.'|'.$ip.'|'.$csrfToken);
$cacheKey = 'login_idempotency:'.$fingerprint;
```

### Formula

```
cache_key = "login_idempotency:" + SHA256(
    mb_strtolower(email_field) + "|" +
    password_field + "|" +
    client_ip + "|" +
    csrf_token
)
```

Where:

| Input | Source | Notes |
|---|---|---|
| `email_field` | `$request->input('email')` | Fortify username field; accepts **email or phone** (see login form label). Lowercased with `mb_strtolower()`. |
| `password_field` | `$request->input('password')` | Plaintext password from POST body. |
| `client_ip` | `$request->ip()` | Resolved client IP (respects trusted proxies if configured). |
| `csrf_token` | `$request->input('_token')` | Laravel CSRF token from `@csrf` on login form (`resources/views/auth/login.blade.php:45`). Session-bound. |

**Stored value:** boolean `true`  
**TTL:** `now()->addSeconds(10)` (10 seconds)

---

## 2. Entropy Analysis

| Input | Attacker-known? | Entropy / notes |
|---|---|---|
| Login identifier (email/phone) | **Yes** — if target phone/email is known | Low alone; phone is the target input in patient login |
| Password | **No** (for victim's attempt) — attacker chooses their own guess | High per guess; included in hash so different guesses produce different keys |
| Client IP | **Partial** — attacker knows own IP; victim's IP unknown unless observed | Binds key to submitting client network path |
| CSRF `_token` | **No** (for victim's attempt) — session-specific, issued on `GET /login` | Unpredictable without victim's session cookie; same session reuses token until session regeneration |

**Random nonce:** None. The key is a deterministic hash of request fields — no server-generated idempotency token.

**Attacker with only a target phone number:** Cannot compute the exact cache key for another user's in-flight or completed submission because **password**, **IP**, and **CSRF token** are required and are not derivable from the phone alone.

**Attacker submitting their own login attempt:** Can compute the key for that attempt after loading `GET /login` (obtain session + CSRF), choosing a password, and using their own IP.

---

## 3. Behavior: Cache HIT vs MISS

### Wiring

- Registered in `config/fortify.php:108` inside Fortify route middleware stack.
- `PreventDoubleLoginSubmission` runs on `POST` where `$request->path() === 'login'`.

**Middleware order for `POST /login`** (from `vendor/laravel/fortify/routes/routes.php` + `config/fortify.php`):

1. `web`
2. `VerifyTurnstile`
3. `RedirectAuthenticatedUsersByRole`
4. **`PreventDoubleLoginSubmission`** ← idempotency check
5. `guest:{guard}`
6. `throttle:login`

### MISS (first submission with this fingerprint)

1. `Cache::store('database')->has($cacheKey)` → false
2. `Cache::store('database')->put($cacheKey, true, 10s)`
3. `isDuplicate()` returns `false`
4. Request continues to Fortify auth pipeline (`throttle:login`, credential check, lockout listener, etc.)

### HIT (duplicate within 10s, identical fingerprint)

1. `Cache::store('database')->has($cacheKey)` → true
2. `isDuplicate()` returns `true`
3. Middleware short-circuits **before** `throttle:login` and authentication:

```php
return back()
    ->withInput(['email' => (string) $request->input('email')])
    ->withErrors(['email' => 'Your request is already being processed. Please wait.']);
```

4. No Fortify failed-login event; duplicate does not increment `LoginAttemptService` counters.

### Purpose classification

| Mechanism | Applies here? |
|---|---|
| Double-submit / dedup guard | **Yes** — primary purpose |
| OTP send rate limit | **No** — login is password-based; OTP is password-recovery only |
| Login rate limit | **No** — handled separately by `throttle:login` |
| Account lockout | **No** — handled by `LoginAttemptService` on `Failed` auth event |

---

## 4. Related / Overlapping Mechanisms (Same Login Flow)

| Key / mechanism | Location | Limit | Window | Purpose |
|---|---|---|---|---|
| `login-ip:{ip}` | `FortifyServiceProvider.php:120-121` | 10/min | 60s | IP credential-spray throttle |
| `persecond:{transliterate(lower(username)\|ip)}` | `FortifyServiceProvider.php:134-149` | 60/min | 60s | Per-identifier+IP burst limit |
| Account lockout (`users.login_attempts`, `locked_until`, `blocked_at`) | `LoginAttemptService.php` | 5 → 5m, 8 → 10m, 9 → block | Persistent | Per-account failed login counter |
| `turnstile:missing-token:{ip}` | `VerifyTurnstileTokenAction.php:35-36` | Log at 10 hits | 300s | Observability for tokenless scripts (not a block) |
| Cloudflare Turnstile | `VerifyTurnstile` middleware | Per successful verify | N/A | Bot gate before throttle/auth |

**Password-recovery OTP keys (separate flow, not login):**

| Key | Location | Limit | Window |
|---|---|---|---|
| `password-reset-otp:{user_id}` | `PasswordRecoveryService.php:113-119` | 3 | 3600s |
| `password-reset-submit:sha256(email:ip)` | `PasswordResetSubmitGuard.php:37-41` | 5 | 900s |
| `users.otp_attempts` (DB column) | `PasswordRecoveryService.php:92-97` | 5 per OTP | Until OTP cleared |

**Portal activation (separate flow):**

| Key | Location | Limit | Window |
|---|---|---|---|
| `portal-activation:{user_id}` | `AccountActivationService.php:164-170` | 1 | 3600s |

**Device fingerprint (post-auth, unrelated to idempotency key):**

| Key material | Location | Hash |
|---|---|---|
| `md5(userAgent \| timezone \| screen_resolution)` | `DeviceDetectionService.php:22-26` | MD5 — used for therapist device tracking, **not** login idempotency |

---

## 5. Guessability Verdict

### **Not guessable** (from target phone number alone)

**Reasoning:**

1. The cache key is `login_idempotency:` + SHA256 of four pipe-delimited fields.
2. A target phone number contributes only the `email` request field (after `mb_strtolower`).
3. Three additional fields are required: **password**, **client IP**, and **CSRF `_token`**.
4. Without the victim's exact POST body and session, an attacker cannot precompute or predict the key for the victim's submission.
5. There is no random server nonce, but session-bound CSRF and unknown password provide sufficient separation for cross-user prediction.

**Docs vs code:** Project flow docs refer to `login_idempotency:{md5}`; production code uses **SHA-256**, not MD5.

---

## 6. Test Coverage

| Test | File | What it covers |
|---|---|---|
| `it('counts distinct password guesses within the idempotency window')` | `tests/Feature/Auth/LoginLockoutTest.php:120-131` | **Indirect:** two different passwords against same account within the idempotency window both increment `login_attempts` (proves different passwords → different fingerprints → not deduped) |
| `Cache::store('database')->flush()` in `beforeEach` | `tests/Feature/Auth/LoginLockoutTest.php:15` | Clears idempotency entries between tests |

**Not covered by tests:**

- No unit test for `LoginIdempotency` class
- No test asserting duplicate identical submission returns `"Your request is already being processed. Please wait."`
- No test asserting duplicate submission is blocked from reaching `throttle:login`
- No test referencing `login_idempotency:` key string directly
- No test for phone-login fingerprint construction

**Test environment note:** `tests/Pest.php` sets `CACHE_STORE=array` globally, but `LoginIdempotency` hardcodes `Cache::store('database')`, so idempotency tests exercise the database cache driver explicitly.

---

## 7. Occurrence Index

| Path | Relevance |
|---|---|
| `app/Core/Auth/Services/LoginIdempotency.php` | Key construction and cache read/write |
| `app/Core/Auth/Middleware/PreventDoubleLoginSubmission.php` | HIT handler |
| `config/fortify.php:104-109` | Middleware registration |
| `docs/[04] Main/TheraLink-Project-Flows.md:145,271` | Documents key as `{md5}` (inaccurate vs code) |
| `docs/[05] Najdi/audits/security-recon-report.md:74` | Notes password material in hash (Low) |
| `tests/Feature/Auth/LoginLockoutTest.php:120-131` | Indirect idempotency behavior test |

**Grep for `login_idempotency` in `tests/`:** zero direct matches.

**Grep for `idempotency` near login/OTP in `app/`:** only `LoginIdempotency.php` and `PreventDoubleLoginSubmission.php` (login); OTP flows use RateLimiter keys documented above, not `login_idempotency`.

**Grep for `md5(` near login/OTP in `app/Core/Auth/`:** none for idempotency; `DeviceDetectionService.php` uses MD5 for device fingerprint only.

---

## 8. What the Key Protects Today

- **Protects:** Accidental or rapid **identical** duplicate `POST /login` submissions (same login identifier + password + IP + CSRF token) within a **10-second** window.
- **Does not protect:** Brute-force (separate lockout + rate limits), OTP abuse (separate recovery rate limiters), or dedup of submissions that differ in password or CSRF token.
- **Side effect:** Distinct password guesses within 10s are **not** deduped and each proceeds to auth/rate-limit/lockout — confirmed by `LoginLockoutTest` (attempts increment to 2).
