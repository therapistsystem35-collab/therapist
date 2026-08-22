# Last Login — Phase 1 Recon — 2026-08-22

## Scope

Phase 1 recon only. No code changes, migrations, or commits.

Goal: determine what already exists for “Last Login” on Admin Therapist and Patient detail pages, and what Phase 2 would need to touch.

---

## 1. `users` table — last-login column status

### Finding: **`last_login_at` already exists**

The task premise (“confirm no existing last-login-style column”) does **not** match the codebase. A dedicated nullable timestamp column is present in the base migration and in the live database.

| Source | Evidence |
| --- | --- |
| Base migration | `database/migrations/0001_01_01_000000_create_users_table.php` line 39: `$table->timestamp('last_login_at')->nullable();` |
| Model | `app/Domains/Users/Models/User.php` — `$fillable` includes `last_login_at`; cast `'last_login_at' => 'datetime'` |
| Live DB (local Docker) | `\d users` shows `last_login_at \| timestamp(0) without time zone \| nullable` |

### Alter-`users` migrations reviewed

Only two migrations touch `users` after the base create:

| Migration | Adds / changes |
| --- | --- |
| `2026_07_15_000001_add_name_search_trigram_and_metaphone_to_users.php` | `name_metaphone` (+ GIN trigram indexes on `first_name`, `last_name`) |
| `2026_07_22_000002_add_users_email_lower_unique_index.php` | Partial unique index `users_email_lower_unique` on `LOWER(email)` |

Neither adds or removes login timestamps.

### Exact current `users` column list

From base migration + alter migrations + live `\d users`:

1. `id`
2. `first_name`
3. `middle_name`
4. `last_name`
5. `date_of_birth`
6. `gender`
7. `nationality`
8. `blood_type`
9. `address`
10. `email`
11. `phone`
12. `email_verified_at`
13. `password`
14. `two_factor_secret`
15. `two_factor_recovery_codes`
16. `two_factor_confirmed_at`
17. `role`
18. `is_active`
19. `portal_enabled_at`
20. `account_claimed_at`
21. `otp_code`
22. `otp_expires_at`
23. `otp_attempts`
24. `login_attempts`
25. **`last_login_at`** ← existing last-login column
26. `locked_until`
27. `blocked_at`
28. `remember_token`
29. `deleted_at`
30. `created_at`
31. `updated_at`
32. `name_metaphone` (from alter migration)

Additional DB indexes (not columns): `idx_users_first_name_lower`, `idx_users_last_name_lower`, `users_first_name_trgm_idx`, `users_last_name_trgm_idx`, `users_name_metaphone_index`, `users_email_lower_unique`, plus unique constraints on `email` and `phone`.

**Phase 2 implication:** no migration required unless Najdi wants a differently named/semantics column (not recommended — infrastructure already wired).

---

## 2. Fortify login pipeline — failed vs successful listeners

### `FortifyServiceProvider`

File: `app/Providers/FortifyServiceProvider.php`

- `boot()` calls `configureFailedLoginListener()` (line 50).
- `configureFailedLoginListener()` (lines 159–169) registers **only** `Illuminate\Auth\Events\Failed`:
  - On failure, calls `LoginAttemptService::recordFailedAttempt($email)`.
- No successful-login listener is registered here.

Other Fortify wiring in the same provider:

- Custom `Fortify::authenticateUsing()` (email or phone lookup via `UserCredentialGuard`)
- Rate limiting via `RateLimiter::for('login', …)` with lock checks via `LoginAttemptService::isLocked()`
- Custom login views and bound `LoginResponse` / `TwoFactorLoginResponse`

### Successful login listeners — **`AppServiceProvider`**

File: `app/Providers/AppServiceProvider.php` (lines 371–375)

```php
Event::listen(Login::class, UpdateLastLoginAt::class);
Event::listen(Login::class, IndexAuthenticatedSessionForRevocationListener::class);
Event::listen(Failed::class, [RecordLoginAuditLogs::class, 'handleLoginFailed']);
Event::listen(LoginAccountLocked::class, [RecordLoginAuditLogs::class, 'handleAccountLocked']);
Event::listen(LoginAccountBlocked::class, [RecordLoginAuditLogs::class, 'handleAccountBlocked']);
```

| Event | Listener | Purpose |
| --- | --- | --- |
| `Illuminate\Auth\Events\Login` | `UpdateLastLoginAt` | Sets `users.last_login_at = now()` |
| `Illuminate\Auth\Events\Login` | `IndexAuthenticatedSessionForRevocationListener` | Shadow-index session in `sessions` table when `SESSION_DRIVER=redis` |
| `Illuminate\Auth\Events\Failed` | `RecordLoginAuditLogs::handleLoginFailed` | Audit row `auth.login.failed` |
| `LoginAccountLocked` / `LoginAccountBlocked` | `RecordLoginAuditLogs` | Audit rows for lockout stages |

**Additional** `Failed` hook in `FortifyServiceProvider` drives lockout counters (`LoginAttemptService`); the `AppServiceProvider` hook writes audit logs. Both listen to the same event for different concerns.

### `UpdateLastLoginAt` implementation

File: `app/Domains/System_Loggings/Listeners/UpdateLastLoginAt.php`

- Handles `Illuminate\Auth\Events\Login`
- Guards on `User` instance
- `forceFill(['last_login_at' => now()])->save()`

### Test coverage

`tests/Feature/Auth/LoginAuditTest.php` — `it('updates last_login_at on successful login without writing an audit row')` posts to Fortify `login.store`, asserts `last_login_at` is set (therapist fixture).

**Phase 2 implication:** write path already exists. Phase 2 is display-only unless Najdi wants admin/patient-specific test coverage or 2FA edge-case verification.

---

## 3. DeviceFingerprint / Session / LoginAttemptService — reuse candidates

### Recommended source: **`users.last_login_at`**

Already populated on every successful `Login` event for all roles. Best fit for Admin “Last Login” on therapist/patient detail pages.

### `DeviceFingerprint.last_seen_at`

| Aspect | Detail |
| --- | --- |
| Table | `device_fingerprints` — migration `2026_05_05_000001_create_device_fingerprints_table.php` |
| Model | `app/Core/Auth/Models/DeviceFingerprint.php` |
| Updated by | `DeviceDetectionService::handle()` on login **for therapists only** |
| Semantics | Per-device last seen, not account-level last login |
| Scope | Max 3 concurrent therapist devices; creates/updates rows with browser/OS/IP |

**Not suitable** as the primary “Last Login” field for Admin patient/therapist info cards (wrong granularity; patients/admins never tracked; multiple rows per user).

### `sessions.last_activity`

| Aspect | Detail |
| --- | --- |
| Table | `database/migrations/2026_05_04_131500_create_sessions_table.php` — integer Unix timestamp |
| Usage | With `SESSION_DRIVER=redis`, table is a **shadow index** populated by `IndexAuthenticatedSessionForRevocationListener` on login and used by `RevokeUserSessionsAction` |
| Semantics | Session heartbeat / revocation index, not a persisted “last login at” fact on the user |

**Not suitable** as canonical Last Login (session-level, driver-dependent, may not reflect login time cleanly for inactive sessions).

### `LoginAttemptService`

File: `app/Core/Auth/Services/LoginAttemptService.php`

Tracks failed-attempt counters, lockout stages (`login_attempts`, `locked_until`, `blocked_at` on `users`), and public IP spray cache. **Does not store a last-login or last-seen timestamp.**

### Dead code note — `TherapistDetails::$lastActivity`

`app/Filament/Admin/Pages/Therapist/TherapistDetails.php` line 1514:

```php
$this->lastActivity = $user->updated_at?->diffForHumans() ?? 'N/A';
```

- Public property `$lastActivity` exists (line 105).
- **Not rendered** in `therapist-details.blade.php` (no reference to `lastActivity` or `last_login_at` in admin therapist views).
- Uses `updated_at`, not `last_login_at` — would be misleading if surfaced as “Last Login”.

**Phase 2 implication:** read `$user->last_login_at` from the already-loaded `user` relationship; do not reuse `updated_at`, `DeviceFingerprint`, or `sessions.last_activity`.

---

## 4. Admin Therapist detail page — INFORMATION card

### Files

| Role | Path |
| --- | --- |
| Filament Page (Livewire) | `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` |
| Blade view | `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` |
| Scoped CSS | `public/css/filament/Admin/Pages/therapist-details.css` |
| Slug / URL | `admin-dashboard/therapist-details?therapist_id={encrypted}` |

Not a Filament Resource — custom `Filament\Pages\Page` with encrypted `therapist_id` query param.

### INFORMATION card structure

Located in `therapist-details.blade.php` lines 469–501:

```html
<section class="therapist-details__grid">
    <article class="therapist-details__section-card">
        <h2 class="therapist-details__section-title">Information</h2>
        <div class="therapist-details__kv-grid">
            <div class="therapist-details__kv">… Contact info …</div>
            <div class="therapist-details__kv">… Phone number …</div>
            <div class="therapist-details__kv">… Registration date …</div>
            <div class="therapist-details__kv">… Specialty / category …</div>
            <div class="therapist-details__kv">… Password …</div>
        </div>
    </article>
    …
</section>
```

Pattern per field:

- Container: `.therapist-details__kv`
- Label: `.therapist-details__kv-label`
- Value: `.therapist-details__kv-value`
- Optional subtext: `.therapist-details__kv-sub` (only on Contact info today)

Data loaded in `TherapistDetails::loadTherapist()` from `$profile->user` (e.g. `$registrationDate = $profile->created_at?->format('Y-m-d')`).

Password row uses `<x-admin-masked-password-field :has-password="$therapistHasKnownPassword" />`.

**Suggested Phase 2 insertion point:** new `.therapist-details__kv` block inside `.therapist-details__kv-grid`, after Registration date or before Password — matching existing kv markup; value from `$user->last_login_at` (format TBD — registration uses `Y-m-d`).

---

## 5. Admin Patient detail page — equivalent info card

### Files

| Role | Path |
| --- | --- |
| Filament Page (Livewire) | `app/Filament/Admin/Pages/PatientDetail.php` |
| Blade view | `resources/views/filament/admin/pages/patient-detail.blade.php` |
| Scoped CSS | `public/css/filament/Admin/Pages/patient-detail.css` |
| Slug / URL | `admin-dashboard/patient-detail?patient={encryptedPatientId}` |

Also a custom `Filament\Pages\Page`, not a Resource.

### Layout — two-column detail

`.patient-detail__layout.detail-layout` splits:

#### Left — **Identity & contact** card (lines 106–307)

```html
<article class="patient-detail__card">
    <header class="patient-detail__card-head patient-detail__card-head--split">…</header>
    <!-- read mode -->
    <dl class="patient-detail__kv-grid">
        <div class="patient-detail__kv">
            <dt class="patient-detail__kv-label">…</dt>
            <dd class="patient-detail__kv-value">…</dd>
        </div>
        …
    </dl>
</article>
```

Fields today: Full name, Middle name, DOB, Age, Gender, Phone, Email, Nationality, Blood type, Password, Address.

Uses semantic `<dl>` / `<dt>` / `<dd>` (therapist page uses `<p>` labels — minor pattern difference).

#### Right — **Account** card (lines 394–443)

```html
<article class="patient-detail__card">
    <header class="patient-detail__card-head">
        <h2 class="patient-detail__card-title">Account</h2>
    </header>
    <dl class="patient-detail__kv-stack">
        <div class="patient-detail__kv-row">
            <dt class="patient-detail__kv-label">Status</dt>
            <dd class="patient-detail__kv-value">…</dd>
        </div>
        … Created by, Created on …
    </dl>
</article>
```

Account metadata comes from `PatientDetail::getViewData()` → `$account` array (`created_on`, portal badges, etc.). `$user` is also passed to the view.

**Suggested Phase 2 insertion points (pick one in implementation prompt):**

1. **Account card** — alongside “Created on” (login is account-level, not clinical identity) — preferred semantically.
2. **Identity & contact card** — if parity with therapist INFORMATION card placement is desired.

Display `$user->last_login_at`; empty state `—` when null (never logged in). Account card dates use `M d, Y` (`created_on`); therapist registration uses `Y-m-d` — Najdi should pick one format for Last Login.

---

## 6. Panel authentication vs `Illuminate\Auth\Events\Login`

### Single entry point — central Fortify `/login`

All three Filament panels disable built-in login:

| Panel | Provider | Login config |
| --- | --- | --- |
| Admin | `AdminPanelProvider` | `->login(false)` |
| Physio | `PhysioPanelProvider` | `->login(false)` |
| Patient | `PatientPanelProvider` | `->login(null)` |

Unauthenticated panel access uses `FilamentRedirectToLogin` middleware → redirect to `url('/login')` (see `app/Core/Auth/Middleware/FilamentRedirectToLogin.php`).

Fortify guard: `config/fortify.php` → `'guard' => 'web'`.

Post-auth redirect: `app/Core/Auth/Responses/LoginResponse.php` → role-based paths:

- Admin → `/admin-dashboard`
- Therapist → `/physio-dashboard` (or subscription lock path)
- Patient → `/patient-dashboard`

No `Auth::login()` calls found elsewhere under `app/` — all authentication flows through Fortify’s standard pipeline.

### Does `Login` fire identically for Admin, Physio, Patient?

**Yes, for normal password (or phone) login through `POST /login`.**

Flow:

1. Fortify validates credentials via custom `authenticateUsing` callback.
2. Laravel fires `Illuminate\Auth\Events\Login` on the `web` guard.
3. `UpdateLastLoginAt` updates `users.last_login_at` for any `User` instance (all roles).
4. `LoginResponse::toResponse()` runs role-specific post-login logic.

Role-specific **post-login** differences (do not affect `last_login_at`):

| Role | Extra logic in `LoginResponse` |
| --- | --- |
| Therapist | `DeviceDetectionService::handle()` — device fingerprint / max devices |
| Patient | `claimPortalAccountOnFirstLogin()`, reports access promotion |
| Admin | Standard redirect only |

Two-factor authentication is enabled (`Features::twoFactorAuthentication` in `config/fortify.php`). Fortify completes authentication (and fires `Login`) after the 2FA challenge — not on the initial password step. No project-specific override found that would skip `UpdateLastLoginAt` for 2FA users.

Failed logins fire `Failed` (lockout + audit), not `Login`.

**Phase 2 implication:** displaying `last_login_at` on Admin detail pages reflects the same timestamp regardless of which panel the user normally uses, as long as they authenticated via `/login`.

---

## Phase 2 preview (for Najdi review — not in scope now)

| Area | Likely work |
| --- | --- |
| Migration | **None** — column exists |
| Listener / service | **None** — `UpdateLastLoginAt` already registered |
| Therapist UI | Add kv row to INFORMATION grid in `therapist-details.blade.php`; expose formatted value from `loadTherapist()` (or read `$user->last_login_at` in Blade) |
| Patient UI | Add kv row to Account (or Identity) card in `patient-detail.blade.php` |
| Tests | Optional: extend `LoginAuditTest` or add Admin patient login assertion; optional Filament page feature tests for rendered field |
| Cleanup | Consider removing or repurposing unused `$lastActivity` (`updated_at`) on `TherapistDetails` to avoid confusion |

### Open decisions for Najdi

1. **Date format:** `Y-m-d` (therapist registration) vs `M d, Y` (patient Account card) vs relative (`diffForHumans`)?
2. **Patient card placement:** Account vs Identity & contact?
3. **Null copy:** `—`, “Never”, or “Awaiting first login” (portal badge already distinguishes activation state)?
4. **Timezone:** display app timezone vs stored UTC (Laravel casts to app tz on format)?

---

## Stop gate

Phase 1 complete. **Awaiting Najdi review** before Phase 2 implementation prompt.
