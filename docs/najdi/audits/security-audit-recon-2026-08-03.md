# TheraLink Security Audit Recon — 2026-08-03

**Mode:** Read-only investigation only. No code, config, or git state was changed.
**Scope:** Full Laravel 12 / Filament 4 codebase — Admin, Physio, and Patient Filament panels, Livewire components, Domains services/repositories/actions, routes, config, migrations, Blade views, Docker/Fly.io config, and JS/Alpine code.
**Method:** Each of the 100 prompts in `docs/[07] Skills/security-audit.md` was investigated independently against the actual code (grep + read, not assumption) and classified 🔴 VULNERABLE / 🟡 PARTIAL / 🟢 COMPLIANT / ⚪ N/A. Investigation was split across 8 parallel passes grouped by the audit file's own "Area" headers.
**Related prior work:** A prior full security recon exists at `docs/[05] Najdi/audits/security-recon-report.md` (dated 2026-07-11). Several gaps it flagged appear to have since been remediated in the current code — CSP middleware and nonce assignment, `ForceHttpsUrls`, `PreventSensitiveResponseCaching`, and email/phone-normalized lockout tracking all now exist where the July report found them missing or partial. This document is a fresh, independent pass against the current 100-prompt checklist, not a diff against that report — but the two should be read together.

---

## Executive Summary

| Classification | Count |
|---|---|
| 🔴 VULNERABLE | 3 |
| 🟡 PARTIAL | 23 |
| 🟢 COMPLIANT | 55 |
| ⚪ N/A | 19 |
| **Total** | **100** |

**Overall posture:** This is a materially harder target than a typical Laravel app at this stage of a product's life. Already in place and verified working: nonce-based CSP, a dedicated security-headers middleware, R2-backed private object storage with encrypted-at-rest PHI columns (`Patient`, `MedicalHistory`, `Injury`, etc.), consistent ownership/ID0R checks re-verified at mount-time *and* action-time across all three panels, no mass-assignment gaps anywhere in `app/`, CSV/XLSX formula-injection guarding on every export path, structured audit logging with PII masking, and a fully session-cookie-based auth model that eliminates an entire class of JWT/API-token/refresh-token risk. The stack has no NoSQL DB, no LDAP, no XML parsing, no GraphQL, no OAuth/social login, and no custom object-merging JS — which is why 19 of the 100 prompts are cleanly N/A rather than forced findings.

No Critical-severity findings surfaced. All three confirmed 🔴 items are Medium severity, and none require architectural rework — each is a scoped, mechanical fix. The real exposure is a long tail of 🟡 PARTIAL items where a real control exists but has a gap, an inconsistency between similar code paths, or depends on a production environment variable that isn't enforced by the code itself.

### Top 10 items ranked by real-world risk to TheraLink (a Lebanese physio SaaS handling patient PHI)

1. **#76 — No HSTS header (🔴 Medium).** No `Strict-Transport-Security` header is sent anywhere. Without it, a single plain-HTTP request over public/clinic Wi-Fi is enough for a downgrade/interception attempt before the app's own HTTPS redirect ever fires.
2. **#13 / #74 — `SESSION_SECURE_COOKIE` not forced true by default (🟡).** The session cookie's `Secure` flag depends entirely on an env var with no safe default (`env('SESSION_SECURE_COOKIE')` resolves to `null`/falsy unless explicitly set). If it's ever unset in production, the session cookie will legally be sent over plain HTTP.
3. **#14 — No absolute session lifetime; a session can never expire while active (🔴 Medium).** The `sessions` table has no start-time column at all (only `last_activity`), so there is structurally no way to force a session to die after N hours regardless of use. On a shared front-desk or clinic device this is a standing exposure window with no ceiling.
4. **#2 — Weak, inconsistently-enforced password policy (🔴 Medium).** No `Password::defaults()` is registered anywhere, so every "strong password" call site falls back to Laravel's bare `Password::min(8)` — no breach-list check, no complexity requirement. `app/Filament/Patient/Pages/Profile.php:382` even hardcodes its own `Password::min(8)`, bypassing the shared validation-rules object other panels use.
5. **#81 — Log redaction isn't wired into file-based logs (🟡).** `LogBullRedactionProcessor` (which masks PII/PHI in log context) is only attached to the `logbull` channel. The `single`/`daily` file channels — which the default `stack` channel fans out to — get zero automatic redaction and rely entirely on every call site remembering to pre-mask by hand.
6. **#94 — Unsanitized original filename reaches `Content-Disposition` on patient/injury downloads (🟡).** `InjuryDocumentService.php:75` and `PatientDocumentService.php:71` interpolate the user-supplied original filename directly into the download header with no newline/quote stripping, while the equivalent exercise-document service already does this correctly — a crafted upload filename could inject response headers.
7. **#90 — No idempotency protection on internal financial mutations (🟡).** Session-payment recording, subscription self-payment, and add-on purchase have no idempotency key or dedup guard; a double-click or a Livewire network retry can double-record a revenue-relevant entry.
8. **#5 — Timing side-channel enables login/account enumeration (🟡).** The custom Fortify `authenticateUsing` callback skips `Hash::check()` entirely when the looked-up user is `null`, so a request against a non-existent account returns measurably faster than one against a real account with a wrong password — despite identical response bodies.
9. **#25 — `filament-shield`/`spatie/laravel-permission` are declared but never wired in (🟡).** No migrations, no `HasRoles` trait, no plugin registration exist for either package. Real enforcement is a hand-rolled 3-role enum + Gate policies, which works, but the dependency list misleads anyone assuming fine-grained, package-backed permissions exist.
10. **#72 — Missing `Referrer-Policy`/`Permissions-Policy`, nginx still emits a `Server` header (🟡).** Rounds out the header-hardening gap alongside HSTS (#76).

None of the above require a redesign — each is a targeted fix: add a header, force an env default, add one column and a check, unify a validation rule, attach a processor to two more channels, sanitize a string in two files, or add a cache-based dedup key.

---

## Full Results by Area

### Area: Authentication (Prompts 1–12)

#### 1. Hash passwords with a modern algorithm
**Classification:** 🟡 PARTIAL
**Evidence:** `app/Domains/Users/Models/User.php:87` casts `'password' => 'hashed'` — bcrypt, default cost, no MD5/SHA1 anywhere in auth code. But `app/Providers/FortifyServiceProvider.php` registers `Fortify::authenticateUsing()` with a custom callback that calls `$this->guard->login($user, ...)` directly — Laravel's automatic rehash-on-login (`SessionGuard::rehashPasswordIfRequired`) only fires from `attempt()`/`attemptWhen()`/`once()`, never from a bare `login()`. Result: there is no rehash-on-login upgrade path in this app.
**Fix note:** Manually call `Hash::rehashPasswordIfRequired($user, ['password' => $request->input('password')])` inside the `authenticateUsing` closure after a successful check.

#### 2. Enforce strong password requirements
**Classification:** 🔴 VULNERABLE (Medium)
**Evidence:** No `Password::defaults()` registered anywhere in `app/Providers`; every call to `Password::default()` (`PasswordValidationRules.php:24`, `SystemSettings.php:274`, `Physio/Settings.php:379`) resolves to Laravel's bare `Password::min(8)` — no uppercase/number/symbol, no `->uncompromised()`. `app/Filament/Patient/Pages/Profile.php:382` hardcodes `Password::min(8)` directly, bypassing the shared rule object entirely.
**Fix note:** Add `Password::defaults(fn () => Password::min(12)->uncompromised())` in `AppServiceProvider::boot()`; update `Patient/Pages/Profile.php:382` to use the shared rule.

#### 3. Rate limit login attempts
**Classification:** 🟡 PARTIAL
**Evidence:** `FortifyServiceProvider.php:112-140` scopes by both IP (10/min) and account+IP (60/min) — real dual-scoped throttling. But the custom `.response()` callback returns a **302 redirect** with a flashed error, not an HTTP 429 with `Retry-After`, overriding Laravel's default throttle response.
**Fix note:** Drop the custom `.response()` closure, or have it return a 429-status response with proper headers instead of a redirect.

#### 4. Lock accounts after repeated failures
**Classification:** 🟢 COMPLIANT
**Evidence:** `app/Core/Auth/Services/LoginAttemptService.php` — 3-stage escalating lockout (5→5min, 8→10min, 9→permanent/admin-only), tracked server-side with `lockForUpdate()`, plus a cache-backed shadow lockout for unregistered logins so unknown accounts are throttled identically. `normalizeLogin()` lowercases email / strips non-digit phone formatting, preventing case/format bypass. Generic lock messaging doesn't reveal remaining attempts.

#### 5. Stop username and email enumeration
**Classification:** 🟡 PARTIAL
**Evidence:** Password reset always returns a generic status regardless of account existence (`PasswordRecoveryController.php:24,76,103`), and `initiateEmailRecovery`/`initiatePhoneRecovery` always return `true`. Login failure message is uniform. **Gap:** the `authenticateUsing` closure short-circuits without calling `Hash::check()` when the user doesn't exist, creating a measurable timing difference between "no such account" and "wrong password."
**Fix note:** Always call `Hash::check($password, $user->password ?? Hash::make('dummy-static-hash'))` even when `$user` is null, so both paths take comparable time.

#### 6. Secure the password reset flow
**Classification:** 🟢 COMPLIANT
**Evidence:** OTP layer: `random_int(100000,999999)` (CSPRNG), stored via `Hash::make()`, 10-minute expiry, max 5 verify attempts, 3 sends/hour per account. Token layer: Laravel's standard `DatabaseTokenRepository` — hashed, 60-minute expiry, single-use. Completing reset calls `RevokeUserSessionsAction::execute(..., rotateRememberToken: true)`, invalidating other sessions. Submit path additionally rate-limited (`PasswordResetSubmitGuard.php`).

#### 7. Regenerate sessions to block fixation
**Classification:** 🟢 COMPLIANT
**Evidence:** Fortify's `PrepareAuthenticatedSession` regenerates the session on every login; the 2FA challenge controller regenerates again post-verification. `LoginResponse.php` explicitly calls `session()->invalidate()` + `regenerateToken()` on logout/lockout/deactivation paths.

#### 8. Add multi-factor authentication support
**Classification:** 🟢 COMPLIANT
**Evidence:** Fortify TOTP MFA enabled with `confirm`+`confirmPassword`. Secret encrypted via Fortify's encrypter, recovery codes encrypted and single-use (swapped on redemption), compared via `hash_equals()`. Verification rate-limited (5/min). Opt-in per user via Settings pages.

#### 9. Compare credentials in constant time
**Classification:** 🟢 COMPLIANT
**Evidence:** Every secret comparison found uses a constant-time primitive: `Hash::check()` for passwords/OTP/reset tokens, `hash_equals()` for TOTP (inside `Google2FA`), 2FA recovery codes, and the contact-form HMAC token. No `==`/`===` secret comparisons found anywhere in first-party code.

#### 10. Harden the remember-me feature
**Classification:** 🟡 PARTIAL
**Evidence:** Standard Laravel remember-me: 60-char random token, hidden from serialization, `HttpOnly` + `SameSite=Lax` cookie. Not stored hashed (stock Laravel default — plaintext in DB) and not rotated on every use, only on specific security events (password reset, admin actions). Revocable and cleared via logout-everywhere.
**Fix note:** If stricter assurance is wanted: hash remember tokens at rest and rotate on each use; at minimum confirm `SESSION_SECURE_COOKIE=true` is actually set in production.

#### 11. Add bot protection to forms
**Classification:** 🟢 COMPLIANT
**Evidence:** Cloudflare Turnstile enforced server-side on login (`VerifyTurnstile` middleware, fails closed on network error), forgot-password, and account activation. Contact form uses a honeypot field plus an HMAC-signed, single-use, time-boxed nonce plus per-email/per-IP rate limiting (5/hr by email, 20/day by IP), all server-side and un-bypassable by calling the endpoint directly. Registration is disabled entirely.

#### 12. Throttle password reset and verification emails
**Classification:** 🟡 PARTIAL
**Evidence:** Reset OTP capped at 3 sends/hour, but keyed **only by recipient**, no IP dimension — an attacker spraying many different accounts from one IP isn't limited at the send step. Email-verification resend uses Fortify's default `throttle:6,1`, per-user only, no per-IP or daily cap.
**Fix note:** Add an IP-scoped limiter alongside the existing per-user OTP-send limiter, and add a daily cap in addition to the hourly one.

---

### Area: Sessions, Cookies & Tokens (Prompts 13–22)

#### 13. Set secure session cookie flags
**Classification:** 🟡 PARTIAL
**Evidence:** `config/session.php:181` `'secure' => env('SESSION_SECURE_COOKIE')` — no safe default, resolves `null`/falsy unless explicitly set. No committed production env file proves it's set (`dev-testing/fly.toml` sets `APP_ENV=testing`, not production, and doesn't set this var). `http_only` (default `true`) and `same_site` (default `lax`) are fine; path/domain are appropriately scoped (no wildcard domain).
**Fix note:** Verify `SESSION_SECURE_COOKIE=true` in the real production secrets store; ideally derive the default from `APP_ENV=production` rather than an unset env var.

#### 14. Add idle and absolute session timeouts
**Classification:** 🔴 VULNERABLE (Medium)
**Evidence:** Idle timeout is configured (`SESSION_LIFETIME=120` min) but enforcement is only probabilistic GC (`lottery: [2,100]`) plus client-side cookie Max-Age. There is **no absolute session lifetime at all** — `database/migrations/2026_05_04_131500_create_sessions_table.php` shows the `sessions` table has only `id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity` — no start-time column — and `Session.php:12` explicitly comments on its absence. An actively-used session can live indefinitely.
**Fix note:** Add a session-start timestamp (or first-seen marker in payload) and a check that force-invalidates sessions older than an absolute cap (e.g. 12–24h) regardless of activity.

#### 15. Fully invalidate sessions on logout
**Classification:** 🟢 COMPLIANT
**Evidence:** `app/Livewire/Actions/Logout.php` calls `Auth::guard('web')->logout()` + `Session::invalidate()` + `regenerateToken()`. Every logout path funnels through Laravel's `Logout` event, handled once in `AppServiceProvider.php`, which calls `RevokeUserSessionsAction::execute()` with no exception — every logout already deletes **every** session row for that user (true "log out everywhere" by default), plus a dedicated per-device revoke flow for therapists.

#### 16. Validate every JWT claim properly
**Classification:** ⚪ N/A — no JWT library or usage anywhere in the app; auth is entirely Fortify + session guard.

#### 17. Block JWT algorithm confusion attacks
**Classification:** ⚪ N/A — same reason as #16.

#### 18. Strengthen and rotate signing secrets
**Classification:** 🟢 COMPLIANT
**Evidence:** `APP_KEY` loaded from env, not hardcoded. Native rotation support via `config/app.php` `'previous_keys' => explode(',', env('APP_PREVIOUS_KEYS',''))`, with an explicit operator warning in `.env` about not losing `APP_PREVIOUS_KEYS` (patient data is encrypted with `APP_KEY` — see #77). Sessions are DB-backed, not signed cookies, so key rotation doesn't force instant mass logout.

#### 19. Store auth tokens safely client-side
**Classification:** 🟢 COMPLIANT
**Evidence:** Auth state lives only in the HttpOnly session cookie; no bearer/API token issued to the browser. `localStorage`/`sessionStorage` usage found is limited to unrelated UI-state (collapsed-group toggles), not credentials.

#### 20. Issue short-lived access tokens
**Classification:** ⚪ N/A — no Sanctum/Passport/personal-access-token issuance anywhere; purely session-cookie auth.

#### 21. Rotate refresh tokens on use
**Classification:** ⚪ N/A — no refresh-token concept exists (consistent with #20).

#### 22. Build a token revocation mechanism
**Classification:** 🟢 COMPLIANT
**Evidence:** `RevokeUserSessionsAction` provides both bulk and single-session server-side revocation — real backend `destroy()` calls, not just DB row deletion. Wired into logout, admin password reset (force logout), per-device self-revoke, and guardian-portal-access transfer. A dedicated listener shadow-indexes Redis-backed sessions into the `sessions` table so revocation still works under `SESSION_DRIVER=redis`.

---

### Area: Authorization & Access Control (Prompts 23–32)

#### 23. Enforce authorization on the server
**Classification:** 🟢 COMPLIANT
**Evidence:** Every mutating Livewire action independently re-authorizes rather than relying on `mount()` alone — e.g. `PatientMedicalHistory.php` calls `$this->authorize('update', $this->patient)` at ~18 separate action methods. Public component properties are protected by Livewire v3's signed snapshot checksum; persisted route/query IDs use `#[Locked]`.

#### 24. Fix insecure direct object references (IDOR)
**Classification:** 🟢 COMPLIANT
**Evidence:** `AuthorizesPhysioPatientAccess` trait (`authorizePatientOwnership`, `authorizeCaseBelongsToPatient`, `authorizeSessionBelongsToCase`) used consistently across physio pages. Patient portal mirrors this via `userOwnsPatient()`. Export controllers re-validate ownership server-side before streaming, even though IDs are also encrypted client-side (defense in depth, not the sole control).

#### 25. Implement role-based access control
**Classification:** 🟡 PARTIAL
**Evidence:** `bezhansalleh/filament-shield` and `spatie/laravel-permission` are installed but **not wired in** — no roles/permissions migrations, no `HasRoles` trait, no plugin registered in any panel provider. Real RBAC is a single `role` enum on `User` (`UserRole::Admin|Therapist|Patient`), enforced via custom middleware and 10 centralized `Gate::policy()` registrations. Functionally sound, but the dependency list misrepresents what's actually running.
**Fix note:** Either finish wiring filament-shield, or remove the unused dependency and document the enum+policy model as the real mechanism.

#### 26. Apply a default-deny access policy
**Classification:** 🟢 COMPLIANT
**Evidence:** `/` unconditionally redirects to `/login` ("Auth-first: no public pages"). Every panel route stacks `FilamentRedirectToLogin` + role middleware. `User::canAccessPanel()` is a `match` with an implicit `default => false`.

#### 27. Lock down all admin routes
**Classification:** 🟢 COMPLIANT
**Evidence:** All admin routes gated by `EnsureUserIsAdmin`; admin export/download controllers additionally self-check `abort_unless(...isAdmin(), 403)` even though panel middleware already covers them. No Telescope/Horizon/Debugbar installed; no debug/setup/internal controllers found.

#### 28. Close privilege escalation paths
**Classification:** 🟢 COMPLIANT
**Evidence:** `User::$fillable` excludes `role`; role is only settable via `User::assignRole()`, called exclusively from trusted server code, never from request input. No `$request->all()`/`->except()` bound to `fill()/create()/update()` anywhere in `app/`. No `Model::unguard()`, no `$guarded = []`.

#### 29. Isolate data between tenants
**Classification:** 🟢 COMPLIANT
**Evidence:** Therapist-scoped queries consistently filter by `therapist_id = auth()->id()` (`PatientPolicy`, `AuthorizesPhysioPatientAccess`). `PatientExportController::resolvePatient()` double-matches `user_id` AND `therapist_id`. Export jobs operate on already-scoped requests tied to one therapist; downloads gated admin-only.

#### 30. Add function-level permission checks
**Classification:** 🟢 COMPLIANT
**Evidence:** Policies define distinct gates per action rather than one blanket check — e.g. `ExercisePolicy` separates `view/create/update/delete` and blocks editing default exercises; `SubscriptionPolicy` separates `subscribe` from `cancel` (must own it).

#### 31. Block mass assignment of fields
**Classification:** 🟢 COMPLIANT
**Evidence:** All checked models use explicit `$fillable` allowlists, none use `$guarded = []`. No instances of `::create($request->all())` or `->fill($request->all())`/`->update($request->all())` found anywhere in `app/`.

#### 32. Re-verify access on each request
**Classification:** 🟢 COMPLIANT
**Evidence:** No stale permission cache is in play (filament-shield isn't actually wired — see #25). Role/active-state checks re-fetch fresh every request: `RejectSoftDeletedAuthenticatedUser` and `FilamentRedirectToLogin` both re-query `User::withTrashed()->find($userId)` per request; subscription-expiry guard reloads the relation fresh each check.

---

### Area: Injection & Query Safety (Prompts 33–42)

#### 33. Use parameterized database queries
**Classification:** 🟢 COMPLIANT
**Evidence:** ~70 `DB::raw`/`whereRaw`/`orderByRaw`/`selectRaw` call sites reviewed across `app/Domains/*/Repositories`. In every case the raw fragment is a static SQL shape; actual user-supplied values are always passed through `?` bindings. `TransactionRepository.php:162-172` manually escapes `LIKE` metacharacters before binding. No raw string interpolation of request data into SQL found.

#### 34. Prevent NoSQL query injection
**Classification:** ⚪ N/A — no NoSQL database in use (`config/database.php` connections are sqlite/mysql/pgsql/redis-as-cache-only).

#### 35. Block operating system command injection
**Classification:** 🟢 COMPLIANT
**Evidence:** Only one process-execution site exists (`DatabaseDumpService.php`, `proc_open` running `pg_dump | gzip | gpg`); every interpolated value comes from server config/UUIDs, never request input, and each is wrapped in `escapeshellarg()`. No other `exec/shell_exec/system/passthru/Process::` calls exist in `app/`.

#### 36. Close ORM-level injection vectors
**Classification:** 🟢 COMPLIANT
**Evidence:** Same audit as #33. The one place a column-name fragment is spliced into raw SQL (`NameSearchService::apply()`) always receives a hardcoded literal from the calling repository, never a request-derived value.

#### 37. Sanitize inputs used in LDAP
**Classification:** ⚪ N/A — no LDAP usage anywhere; auth is local Fortify against the `users` table.

#### 38. Escape identifiers in dynamic queries
**Classification:** 🟢 COMPLIANT
**Evidence:** No generic "sort by request-supplied column name" functionality found anywhere. All `orderByRaw` calls use fixed expressions.

#### 39. Validate and bound user regex
**Classification:** 🟢 COMPLIANT
**Evidence:** All `regex:` validation rules and `preg_match` sites reviewed (name patterns, license patterns, phone patterns, OTP format) are linear, bounded character classes — no nested/overlapping repetition. Length caps are present alongside every such rule.

#### 40. Prevent prototype pollution in objects
**Classification:** ⚪ N/A — no JS framework beyond Vite/Tailwind/FullCalendar/Axios; `resources/js/app.js` is empty; no object-merging logic anywhere in custom JS.

#### 41. Disable XML external entity parsing
**Classification:** ⚪ N/A — no XML parsing library or code anywhere (dompdf renders HTML→PDF, doesn't parse untrusted XML).

#### 42. Prevent formula injection in exports
**Classification:** 🟢 COMPLIANT
**Evidence:** `app/Core/Export/SpreadsheetFormulaGuard.php` implements OWASP CSV-injection guidance (prefixes `=`/`+`/`-`/`@`/tab/CR-leading values) and is applied consistently across every Maatwebsite/Excel export, the raw CSV writers, the hand-rolled XLSX writer, and the ZIP-bundled CSV export. No export path found writing unsanitized free text.

---

### Area: Cross-Site Scripting & Output Encoding (Prompts 43–50)

#### 43. Encode output to stop XSS
**Classification:** 🟢 COMPLIANT
**Evidence:** Blade views consistently use `{{ }}` escaping for user-controlled fields across print views, notification components, and modals.

#### 44. Sanitize user-submitted HTML content
**Classification:** ⚪ N/A — no rich-text/HTML-accepting input fields exist anywhere (no `RichEditor`/`MarkdownEditor`/`TrixEditor` usage); all notes/text fields are plain textareas rendered through Blade escaping.

#### 45. Add a Content Security Policy
**Classification:** 🟡 PARTIAL
**Evidence:** `config/csp.php` defaults `report_only` to `true`; `.env.example` also defaults it `true`. The dev `.env` flips it to `false` (enforced) even under `APP_ENV=local` — production value isn't verifiable from this repo. `ApplyContentSecurityPolicy.php` builds a real nonce-based policy (`script-src 'self' 'nonce-{nonce}' 'unsafe-eval'`, needed for Livewire/Alpine) and `frame-ancestors 'self'`, but `style-src` allows `'unsafe-inline'` (documented tradeoff).
**Fix note:** Confirm production `.env` has `CSP_REPORT_ONLY=false` before relying on this as real protection; consider nonce/hash-based `style-src` instead of `unsafe-inline` when feasible.

#### 46. Eliminate DOM-based XSS sinks
**Classification:** ⚪ N/A (verified clean) — no `innerHTML`/`document.write`/`outerHTML`/`insertAdjacentHTML`/`eval`/`x-html` found anywhere in the small amount of custom JS/Alpine that exists.

#### 47. Prevent stored XSS in content
**Classification:** 🟢 COMPLIANT
**Evidence:** Notification title/message/preview fields and appointment/print views all use `{{ }}`. PDF-export fields route through a helper that calls `e()` internally even when wrapped in Blade's raw-output syntax (see #49).

#### 48. Block server-side template injection
**Classification:** ⚪ N/A — no `Blade::render()`, `Blade::compileString()`, or dynamic `view($variable)` found anywhere; all `view()` calls use hardcoded string names.

#### 49. Audit unsafe HTML render bypasses
**Classification:** 🟢 COMPLIANT
**Evidence:** Every `{!! !!}` site inventoried is either static content (bundled CSS, font-face CSS) or passes through a helper that calls `e()` on user-controlled text before returning markup (case titles, notes, diagnose, discharge summary in PDF exports). The 2FA QR SVG is server-generated from the user's own TOTP secret, not attacker input.

#### 50. Sanitize content rendered into emails
**Classification:** 🟢 COMPLIANT
**Evidence:** Auth notifications (reset, account-locked) build `MailMessage` with hardcoded subject/lines; the only interpolated value is a server-generated OTP. No custom header/address assembly found — mail goes through Laravel's standard Symfony Mailer address validation.

---

### Area: Cross-Origin & Request Forgery (Prompts 51–57)

#### 51. Add CSRF protection to mutations
**Classification:** 🟢 COMPLIANT
**Evidence:** `bootstrap/app.php` applies `validateCsrfTokens` globally to the `web` group with one exception, `POST /csp-violation-report` — an unauthenticated, throttled, no-session-mutation endpoint that legitimately can't carry a CSRF token (browsers don't attach one to CSP reports). All four Filament panel providers explicitly include `VerifyCsrfToken`.

#### 52. Configure CORS without dangerous wildcards
**Classification:** ⚪ N/A — no `config/cors.php` published, no `routes/api.php`; the app is fully server-rendered Blade/Livewire/Filament with no cross-origin API surface.

#### 53. Verify Origin and Referer headers
**Classification:** 🟡 PARTIAL
**Evidence:** No middleware validates Origin/Referer as defense-in-depth beyond the synchronizer-token CSRF protection.
**Fix note:** Low priority given CSRF tokens already cover the primary risk; optionally add Origin/Referer allowlist checks on the most sensitive mutating routes (password/2FA changes) as belt-and-suspenders.

#### 54. Set the SameSite cookie attribute
**Classification:** 🟢 COMPLIANT
**Evidence:** `config/session.php` defaults `same_site` to `lax`, not overridden away from a safe value anywhere.

#### 55. Block open redirect vulnerabilities
**Classification:** 🟢 COMPLIANT
**Evidence:** No `next`/`return`/`redirect` query-param-driven redirects found. All post-login destinations come from `LoginResponse::redirectPathForUser()`, a fixed set of hardcoded paths keyed by role, never derived from request input. The one `redirect()->away()` call uses a server-generated signed export URL gated to admins only.

#### 56. Prevent clickjacking with frame controls
**Classification:** 🟢 COMPLIANT
**Evidence:** `ApplySecurityHeaders.php` sets `X-Frame-Options: SAMEORIGIN` globally; CSP additionally sets `frame-ancestors 'self'`. Both apply on every request regardless of auth state.

#### 57. Validate OAuth redirect URIs strictly
**Classification:** ⚪ N/A — no Socialite dependency, no OAuth/social-login flow exists anywhere.

---

### Area: Input Validation & Request Handling (Prompts 58–65)

#### 58. Validate input on the server
**Classification:** 🟢 COMPLIANT
**Evidence:** Server-side validation enforced consistently — Form Requests, Livewire `rules()` + `$this->validate()`, plain-class rule providers. Livewire's own protocol also validates signed component state independent of any client JS.

#### 59. Validate types, lengths, and formats
**Classification:** 🟢 COMPLIANT
**Evidence:** Consistent allowlist-style rules with type/length/format constraints and `Rule::in`/`Rule::enum` used broadly rather than free-text acceptance.

#### 60. Cap request body and payload size
**Classification:** 🟡 PARTIAL
**Evidence:** php.ini caps present (`upload_max_filesize=25M`, `post_max_size=30M`), nginx `client_max_body_size 64M`, app-level 25MB file cap. Array item caps exist in some places (e.g. exercise document count) but this isn't a universal pattern across every array-typed validation rule, and there's no global JSON-depth or `max_input_vars` override.
**Fix note:** Audit remaining array-typed rules for explicit `max:` counts; consider a central JSON-depth/`max_input_vars` guard for defense-in-depth.

#### 61. Block path traversal in file access
**Classification:** 🟢 COMPLIANT
**Evidence:** All storage keys are server-generated via `R2PathBuilder` using fixed prefixes + `Str::uuid()`. Client input is limited to the file extension (via `pathinfo()`, which can't contain `/`). File-serving routes take encrypted/DB-resolved IDs, never raw paths, with ownership checked before serving.

#### 62. Prevent server-side request forgery
**Classification:** ⚪ N/A — the only outbound server-side HTTP call is Turnstile verification against a hardcoded Cloudflare URL; no user-controlled URL fetching exists anywhere (no webhooks, link previews, importers).

#### 63. Stop HTTP header and CRLF injection
**Classification:** 🟢 COMPLIANT
**Evidence:** No user input flows into headers/redirects. The one `redirect()->away()` call uses a server-generated signed URL; the password-recovery redirect uses an internally-derived path, not raw request data.

#### 64. Enforce strict Content-Type validation
**Classification:** 🟡 PARTIAL
**Evidence:** No explicit Content-Type verification middleware exists anywhere. The public CSP-report endpoint deliberately accepts either JSON or form body without checking Content-Type (acceptable for that specific low-risk endpoint), but there's no standing pattern for future JSON-only endpoints to follow.
**Fix note:** Add explicit Content-Type checks for any future JSON-only API endpoints; current risk is low since no strict-JSON endpoints exist yet.

#### 65. Reject malformed and unexpected fields
**Classification:** 🟡 PARTIAL
**Evidence:** Laravel's `validate()`/Form Requests only pick named fields — extra fields are inert by default, and no `Model::create($request->all())` pattern exists anywhere. The CSP-report controller swallows malformed JSON silently (returns 204 regardless), which is safe but means bad reports are invisible rather than surfaced.
**Fix note:** No code-level vulnerability; optionally add visibility/logging for malformed CSP reports specifically, if desired.

---

### Area: Secrets & Configuration (Prompts 66–74)

#### 66. Move hardcoded secrets to environment variables
**Classification:** 🟢 COMPLIANT
**Evidence:** Broad scan of `app/`, `config/`, `routes/` for hardcoded secret-like literals found none. All sensitive config values use `env(...)` (DB password, AWS/R2 keys, mail password, Postmark/Resend/Twilio keys, Redis password).

#### 67. Remove committed secrets from git history
**Classification:** 🟢 COMPLIANT (partial audit — no git-history access permitted for this recon)
**Evidence:** `.gitignore` correctly excludes `.env`, `.env.*` (with an explicit carve-out for the safe `.env.testing.example`), plus key files and logs. `.env.example`/`.env.testing.example` contain only placeholder values.
**Fix note:** This recon did not run git-history commands (out of scope); a targeted history scan is still worth doing separately if not already done.

#### 68. Keep secrets out of client bundles
**Classification:** 🟢 COMPLIANT
**Evidence:** No secret injection in `vite.config.js`. Blade `@json(...)`/`window.*` assignments found only expose business data (chart payloads, template rows), never keys/tokens. Only the Turnstile **site key** (designed to be public) reaches the client; the secret key stays server-side.

#### 69. Separate development and production credentials
**Classification:** 🟢 COMPLIANT
**Evidence:** `dev-testing/fly.toml` sets `APP_ENV=testing`, `APP_DEBUG=false` separately from local `.env` (`APP_DEBUG=true`). Environment-gating confirmed in code (`ForceHttpsUrls`, CSP relaxation only under `local`, QA-account seeding blocked outside local/testing/staging).

#### 70. Rotate any exposed or leaked secrets
**Classification:** ⚪ N/A — not auditable without git history (out of this recon's scope); no hardcoded/leaked secret values were found in the current tree, so there's no evidence triggering a rotation requirement today. Standing process recommendation only.

#### 71. Hide stack traces in production
**Classification:** 🟢 COMPLIANT
**Evidence:** `config/app.php` defaults `debug` to `false`; the deployed test environment forces `APP_DEBUG=false` explicitly. `resources/views/errors/500.blade.php` shows only a generic message. `UncaughtExceptionReporter` only logs server-side, wrapped in try/catch so a logging failure can't leak into the response.
**Fix note (cosmetic):** `.env.example` ships `APP_DEBUG=true` as its sample value — harmless since it doesn't affect the real default, but worth flipping to `false` in the example to avoid a risky copy-paste.

#### 72. Remove revealing server response headers
**Classification:** 🟡 PARTIAL
**Evidence:** nginx config explicitly hides `X-Powered-By`; `ApplySecurityHeaders.php` sets `X-Content-Type-Options`/`X-Frame-Options`. But nginx has no `server_tokens off;`, so it still emits its own `Server: nginx/<version>` header, and there's no `Strict-Transport-Security`, `Referrer-Policy`, or `Permissions-Policy` set anywhere.
**Fix note:** Add `server_tokens off;` to the nginx config, and add `Referrer-Policy`/`Permissions-Policy` headers in `ApplySecurityHeaders.php` (HSTS tracked separately as #76).

#### 73. Disable directory listing and indexes
**Classification:** 🟢 COMPLIANT
**Evidence:** Apache `.htaccess` sets `-Indexes`; nginx denies all dotfile access and has no `autoindex on;`. PHI documents live on the private `r2` disk, not under `public/`.

#### 74. Harden insecure default framework settings
**Classification:** 🟢 COMPLIANT
**Evidence:** Debug defaults false, `http_only`/`same_site` cookie defaults are safe, session driver defaults to `database` (not `array`).
**Fix note (minor, overlaps #13):** Set an explicit `true` default for `SESSION_SECURE_COOKIE` in `config/session.php` rather than relying solely on infra-level HTTPS enforcement.

---

### Area: Cryptography & Data Protection (Prompts 75–83)

#### 75. Force HTTPS across the application
**Classification:** 🟡 PARTIAL
**Evidence:** `ForceHttpsUrls.php` forces `URL::forceScheme('https')` for generated URLs in production, but this doesn't itself redirect/reject plain-HTTP requests reaching the app — that enforcement lives at the Fly.io edge (`dev-testing/fly.toml` sets `force_https = true`, though this is the dev-testing app, not necessarily the production one). Session cookie `Secure` flag is env-gated (see #13).
**Fix note:** Confirm the actual production `fly.toml`/deployment has `force_https = true`, and consider hard-failing app boot in production if `SESSION_SECURE_COOKIE` isn't `true`.

#### 76. Enable HSTS to enforce TLS
**Classification:** 🔴 VULNERABLE (Medium)
**Evidence:** `ApplySecurityHeaders.php` only sets `X-Content-Type-Options` and `X-Frame-Options`. No `Strict-Transport-Security` header exists anywhere in the codebase.
**Fix note:** Add `Strict-Transport-Security: max-age=31536000; includeSubDomains` in `ApplySecurityHeaders.php`, gated to production/HTTPS responses. Hold off on `preload` until subdomain HTTPS coverage is fully confirmed.

#### 77. Encrypt sensitive data at rest
**Classification:** 🟢 COMPLIANT
**Evidence:** Eloquent `encrypted` casts applied broadly across `Patient` (diagnosis, clinical notes, PMH, family history, insurance), `MedicalHistory`, `Injury` (diagnose, notes, cause, discharge summary), `MedicationHistory`, `SurgicalHistory`, and others, plus a one-time backfill command (`EncryptExistingPatientData`) confirming this was retrofitted deliberately. `EncryptedId` additionally encrypts numeric IDs used in URLs. DB/disk-level encryption can't be verified from code — noted as a limitation, but application-layer encryption of PHI is real and independent of it.

#### 78. Replace weak cryptographic algorithms
**Classification:** 🟢 COMPLIANT
**Evidence:** No `md5()`/`sha1()`/`mcrypt`/DES/ECB usage found anywhere (only false-positive matches like `orderByRaw(...DESC)`). `sha256` is used appropriately for activation tokens.

#### 79. Use a cryptographically secure random generator
**Classification:** 🟢 COMPLIANT
**Evidence:** No `rand()`/`mt_rand()`/`uniqid()` found anywhere. Security-sensitive randomness uses `Str::random()` (backed by `random_bytes()`), direct `random_bytes()`, and `random_int()` for OTP codes.

#### 80. Hash security tokens before storage
**Classification:** 🟡 PARTIAL
**Evidence:** Activation tokens hashed via SHA-256 before storage; password-reset OTP hashed via `Hash::make()`. Gap: `remember_token` is stored in plaintext, which is stock Laravel behavior but means a DB leak grants working persistent-login tokens.
**Fix note:** Low priority — accepted framework tradeoff; document it, or rotate remember tokens more aggressively / shorten cookie lifetime if higher assurance is wanted.

#### 81. Mask sensitive values in logs
**Classification:** 🟡 PARTIAL
**Evidence:** `LogRedactor`/`LogBullRedactionProcessor` mask emails/phone numbers and exception traces, but the processor is only attached to the `logbull` Monolog channel (via `TapLogBullChannel`), not to the `single`/`daily` file channels that the default `stack` channel also fans out to. Reviewed call sites consistently pre-mask manually today — no raw `request()->all()` dumps found — but the safety net only exists for one of the two log destinations.
**Fix note:** Attach `LogBullRedactionProcessor` (or an equivalent) to the `single`/`daily` channels too, so file-based logs get the same automatic redaction rather than depending solely on developer discipline at each call site.

#### 82. Encrypt stored personal identifiable information
**Classification:** 🟡 PARTIAL
**Evidence:** `User.php` encrypts `address`, but `first_name`/`middle_name`/`last_name`/`email`/`phone` remain plaintext — required for login lookup and fuzzy trigram/phonetic name search, which is incompatible with column-level encryption as currently implemented. No national ID/passport field is collected at all.
**Fix note:** Reasonable tradeoff given search requirements; document it explicitly as an accepted risk, and consider a blind-index/HMAC lookup column if compliance later requires encrypting phone/email.

#### 83. Prevent caching of sensitive pages
**Classification:** 🟢 COMPLIANT
**Evidence:** `PreventSensitiveResponseCaching.php` sets `Cache-Control: no-store, no-cache, must-revalidate, private` + `Pragma`/`Expires` on all dashboard/API/login/logout routes, registered broadly (not scoped to a subset), and separately wired into the exception-response path so auth-middleware exceptions still get the header. Static assets explicitly excluded.

---

### Area: API & Rate Limiting (Prompts 84–90)

#### 84. Add global API rate limiting
**Classification:** 🟡 PARTIAL
**Evidence:** Per-route throttling exists on the CSP endpoint, contact form, exercise-library JSON endpoints, login, 2FA, and password-reset OTP send — but it's route-by-route, not a blanket default. **Gap:** `/activate/{token}` GET/POST has no throttle at all.
**Fix note:** Add `throttle:` middleware to the activation routes, and consider a low-cost global default limiter for future routes added without explicit throttling.

#### 85. Limit GraphQL query depth and cost
**Classification:** ⚪ N/A — no GraphQL library in `composer.json`/`composer.lock`.

#### 86. Disable GraphQL introspection in production
**Classification:** ⚪ N/A — same reason as #85.

#### 87. Trim over-exposed fields in responses
**Classification:** 🟢 COMPLIANT
**Evidence:** `User.php` hides `password`, `otp_code`, `two_factor_secret`, `two_factor_recovery_codes`, `remember_token`. Custom JSON controllers map through dedicated Presenter classes rather than returning raw Eloquent models. Audit-log queries eager-load only a narrow column set on the `user` relation.

#### 88. Enforce maximum pagination page sizes
**Classification:** 🟢 COMPLIANT
**Evidence:** JSON controllers clamp client-supplied `per_page` to a hard ceiling (max 100) server-side regardless of client input. Filament-backed audit-log pagination clamps page/total server-side too.

#### 89. Verify signatures on incoming webhooks
**Classification:** ⚪ N/A — no inbound webhook routes/controllers exist anywhere; Twilio SDK is used for outbound WhatsApp/SMS only, and there's no real payment gateway (subscriptions use an internal demo gateway), so nothing to verify.

#### 90. Add idempotency keys to mutations
**Classification:** 🟡 PARTIAL
**Evidence:** `LoginIdempotency`/`PreventDoubleLoginSubmission` exist purely for login double-submit protection — not a general pattern. No idempotency key, unique constraint, or dedup token found for session-payment recording, subscription self-payment, or add-on purchase. Since payments are recorded internally (not routed through an external gateway with its own idempotency support), this is a real gap but lower severity since it's an internal ledger, not external money movement.
**Fix note:** Add a client-generated idempotency key (or a server-side debounce via a unique constraint / cache lock keyed on therapist+patient+session+amount+time-window) to the payment-recording and subscription/add-on purchase actions.

---

### Area: File Uploads (Prompts 91–95)

#### 91. Validate upload types by content
**Classification:** 🟡 PARTIAL
**Evidence:** `DocumentUploadValidator.php` validates via `$file->getMimeType()` (real content/magic-byte sniffing, not client `Content-Type`) against a strict allowlist — correctly used across document and exercise-image uploads. Gap: the stored file's **extension** is still taken from `getClientOriginalExtension()` rather than derived from the validated MIME, and no explicit `ContentType` is passed to `Storage::put()`.
**Fix note:** Derive the stored extension from the validated MIME type instead of trusting the client-supplied extension, and set an explicit `ContentType` on `Storage::put()`.

#### 92. Enforce a maximum upload size
**Classification:** 🟢 COMPLIANT
**Evidence:** Three-layer enforcement: PHP-level `upload_max_filesize=25M`/`post_max_size=30M`, consistent Laravel `max:25600` (KB) validation across every upload path, and a hard server-side ceiling (`MAX_FILE_SIZE_BYTES`) re-enforced inside the upload actions regardless of client-side validation.

#### 93. Store uploads outside the webroot
**Classification:** 🟢 COMPLIANT
**Evidence:** The `r2` disk (private, S3-compatible via Cloudflare R2) is hardcoded for all PHI document/image storage, independent of the app-wide default disk. Files are served only via short-lived signed URLs generated after explicit ownership/authorization checks. No PHI files are written to the `public`/`local` disk anywhere in `app/`.

#### 94. Randomize and sanitize stored filenames
**Classification:** 🟡 PARTIAL
**Evidence:** Storage keys are randomized via `Str::uuid()`; original filenames are kept only as metadata — good. Gap: the original, fully attacker-controlled filename is reused **unsanitized** when building the `Content-Disposition` header value in two places (`InjuryDocumentService.php:75`, `PatientDocumentService.php:71`), whereas the equivalent exercise-document service already strips quotes/CR/LF first, and the therapist-export download action only partially sanitizes (escapes quotes, not CR/LF).
**Fix note:** Apply the same newline/quote stripping used in `ExerciseDocumentService.php` to the two document services (and the export action) before interpolating into `Content-Disposition`, to close a response-header-injection vector via a crafted upload filename.

#### 95. Serve user files without execution
**Classification:** 🟡 PARTIAL
**Evidence:** All PHI document downloads are forced to `attachment` disposition, which prevents inline rendering even for content/extension-mismatched files — a strong mitigation. However, no `ResponseContentType` override is set on the presigned URLs (so the served `Content-Type` is whatever R2 inferred from the client-influenced stored extension — see #91), and since downloads are a `redirect()->away()` straight to R2, the app never controls `X-Content-Type-Options` on the final response — R2's own headers apply. Practical exploitability is low since the allowed MIME set excludes any script-executable/markup type.
**Fix note:** Add `'ResponseContentType' => <validated MIME>` to the presigned URL options; consider proxying downloads through a thin controller if `nosniff` needs to be guaranteed on the actual response.

---

### Area: Dependencies, Logging & Monitoring (Prompts 96–100)

#### 96. Audit dependencies for known vulnerabilities
**Classification:** ⚪ N/A for this recon — `composer audit`/`npm audit` require network access not permitted in this read-only pass. Manual inspection of `composer.json`/`package.json` shows current major-version lines for all security-sensitive packages (Laravel 12, Filament ~4.0, flysystem-aws-s3-v3, dompdf, maatwebsite/excel), nothing obviously EOL by inspection alone.
**Fix note:** Run `composer audit` and `npm audit` (or wire up Dependabot/Snyk in CI) as a separate follow-up — this cannot be determined from static inspection.

#### 97. Lock dependency versions with a lockfile
**Classification:** 🟢 COMPLIANT
**Evidence:** `composer.lock` and `package-lock.json` both exist and are not excluded by `.gitignore`.

#### 98. Add Subresource Integrity to scripts
**Classification:** 🟡 PARTIAL
**Evidence:** `config/cdn-resources.php` already correctly applies SRI (sha384 + crossorigin) to one CDN asset, and `config/vendor-assets.php` documents self-hosted, version-pinned vendor JS with sound reasoning for skipping SRI there. Two externally-loaded resources lack `integrity`: the Cloudflare Turnstile script and the `fonts.bunny.net` stylesheet.
**Fix note:** Turnstile's script is versionless/rotates by design, so SRI isn't practical there — document as an accepted exception (same pattern already used for `flagcdn.com` in the CSP config). For `fonts.bunny.net`, add `integrity` if the served CSS is stable, or self-host the font CSS via Vite instead.

#### 99. Log security events for monitoring
**Classification:** 🟢 COMPLIANT
**Evidence:** `AuditLogService` writes structured audit rows (actor, action, entity, old/new values, IP, user-agent). Login failures/lockouts/blocks are captured with masked identifiers, storage-quota changes and document upload/delete events are audited, and `SystemActivityAdminService`/`AuditLogRepository` provide full admin-facing search/filter over these events by panel category.

#### 100. Prevent log injection and forgery
**Classification:** 🟢 COMPLIANT
**Evidence:** No raw string-concatenation `Log::*()` calls with request-derived data found anywhere — all structured context is passed as arrays (Monolog context), and audit events go to a DB table via parameterized inserts rather than a flat-file log, which is inherently immune to line-injection.

---

## Prioritized Action List (for Phase 2 greenlighting)

Not yet implemented — nothing below has been touched. Ordered by severity, then by real-world risk within severity tier.

### 🔴 Critical/High-priority (Medium severity, do first)
1. **#76** — Add `Strict-Transport-Security` header in `ApplySecurityHeaders.php`.
2. **#14** — Add an absolute session lifetime: add a session-start column/marker and enforce a hard cap regardless of activity.
3. **#2** — Register `Password::defaults()` (min 12 + `uncompromised()`) app-wide; fix `Patient/Pages/Profile.php:382` to use the shared rule.

### 🟡 Medium-priority
4. **#13 / #74** — Force `SESSION_SECURE_COOKIE=true` by default (or derive from `APP_ENV=production`); verify it's actually set in the real production secrets store.
5. **#81** — Attach `LogBullRedactionProcessor` to the `single`/`daily` log channels, not just `logbull`.
6. **#94** — Sanitize the original filename before it reaches `Content-Disposition` in `InjuryDocumentService.php` and `PatientDocumentService.php` (mirror what `ExerciseDocumentService.php` already does).
7. **#90** — Add an idempotency key / dedup guard to session-payment recording, subscription self-payment, and add-on purchase actions.
8. **#5** — Fix the timing side-channel in the `authenticateUsing` closure (always run a dummy `Hash::check()` when the user is null).
9. **#1** — Add manual rehash-on-login (`Hash::rehashPasswordIfRequired`) inside the custom `authenticateUsing` callback.
10. **#3** — Return a real 429 + `Retry-After` from the login throttle response instead of a 302 redirect.
11. **#12** — Add an IP-scoped limiter and a daily cap to the password-reset OTP send limiter (currently per-recipient/hourly only).
12. **#25** — Decide: finish wiring `filament-shield`/`spatie/laravel-permission`, or remove the dependency and document the enum+policy model as the real mechanism.
13. **#45** — Confirm `CSP_REPORT_ONLY=false` in the actual production environment; consider tightening `style-src` off `unsafe-inline`.
14. **#84** — Add rate limiting to `/activate/{token}`; consider a low-cost global default limiter for future routes.
15. **#91** — Derive the stored file extension from the validated MIME type rather than the client-supplied extension; set explicit `ContentType` on `Storage::put()`.
16. **#95** — Set `ResponseContentType` on presigned document-download URLs to the validated MIME.
17. **#72** — Add `Referrer-Policy`/`Permissions-Policy` headers; set `server_tokens off;` in nginx.
18. **#75** — Confirm the real production `fly.toml` sets `force_https = true`.
19. **#60** — Audit remaining array-typed validation rules for explicit `max:` counts; consider a global JSON-depth/`max_input_vars` guard.
20. **#10** — Consider hashing remember-me tokens at rest and/or rotating on each use (currently a stock-Laravel plaintext, event-triggered-rotation-only design).
21. **#80** — Same remember-token tradeoff as #10 — document or harden.
22. **#82** — Document the plaintext-name/phone/email-for-search tradeoff as an accepted risk, or scope a blind-index approach if compliance later requires encrypting them.
23. **#98** — Add `integrity` to the `fonts.bunny.net` stylesheet tag, or self-host via Vite; document the Turnstile-script SRI exception explicitly.

### Low-priority / optional hardening
24. **#53** — Add Origin/Referer validation on the most sensitive mutating routes as defense-in-depth beyond CSRF tokens.
25. **#64** — Add explicit Content-Type enforcement once/if JSON-only API endpoints are introduced.
26. **#65** — Optionally log/surface malformed CSP-violation report bodies instead of silently discarding them.

### Process items (not code fixes)
- **#67 / #70** — Run a dedicated git-history secret scan (out of scope for this read-only recon) and rotate anything found.
- **#96** — Run `composer audit` and `npm audit` (or wire up automated dependency scanning in CI) — network access wasn't available during this recon.
- **#71** — Cosmetic: flip `.env.example`'s `APP_DEBUG` sample value to `false`.

---

*This document reflects the codebase state as of 2026-08-03. No fixes were applied. Awaiting explicit greenlight on which items above to implement in Phase 2.*
