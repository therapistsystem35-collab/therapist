# Outside · Login

> First auth screen only. The rest of tracker row X1 (2FA challenge, forgot password, OTP, reset, confirm password, verify email, activate) is a later spec.

| | |
|---|---|
| Tracker id | X1 (login only) |
| URL | `/login` |
| Page class | none — Fortify view, not a Filament page |
| Main view | `resources/views/auth/login.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, `work/from-play` @ 85cc4bda |

Standalone document. It does not sit inside a panel shell. `resources/js/spa/shells/AuthLayout.tsx` is the React placeholder and is still empty.

---

## 1. Route and access

- **URL:** `GET /login` and `POST /login`, route name `login`. Registered by Fortify (`config/fortify.php`: `views` true, prefix empty, guard `web`). No query params. The session key `url.intended` (set by the auth middleware when a guest hits a panel URL) is read only after a successful login.
- **Middleware on Fortify routes** (`config/fortify.php` `middleware`): `web`, `VerifyTurnstile`, `RedirectAuthenticatedUsersByRole`, `PreventDoubleLoginSubmission`. The password-recovery routes add `guest:web`; Fortify's own login routes are guest routes, so an already-authenticated user is sent away before the view renders.
- **Guest redirect** (`bootstrap/app.php` `redirectUsersTo`, and again in `RedirectAuthenticatedUsersByRole` for `GET /login`): `LoginResponse::redirectPathForUser()`.
  - admin (`role` admin and `isAdmin()`) and `is_active` → `/admin-dashboard`
  - therapist (`role` therapist and `isPhysioTherapist()`) and `is_active` → `/physio-dashboard`, or `/physio-dashboard/subscription` when `TherapistSubscriptionGuard::isLockedOut()` (subscription expired past the grace window)
  - patient (`role` patient and `isPatient()`) and `is_active` → `/patient-dashboard`
  - inactive, or a role that matches none of the above → no dashboard. `RedirectAuthenticatedUsersByRole` logs the user out, invalidates the session, regenerates the CSRF token, and redirects to `/login` with session `error`: "Your account does not have access to this application."
- **Authorization:** none. This page is public. Registration is disabled (no register view, `Features::registration()` commented out). Accounts are created by administrators.
- **Title:** `Login — TheraLink`. `<meta name="robots" content="noindex, nofollow">`. `<html lang="en">` is hardcoded (no Arabic / RTL on this page).
- **Links out:** "Back to home" → `PublicLocaleRoute::home()` = `/{locale}/home` (`locale` from cookie `tl_locale`, default `en`). Footer "Contact" → `PublicLocaleRoute::contact()` = `/{locale}/contact`. "Forgot password?" → `GET /forgot-password` (route `password.request`). That page is not part of this spec.

## 2. Source files

| Kind | File | Role |
|---|---|---|
| View | `resources/views/auth/login.blade.php` | whole page |
| Fortify wiring | `app/Providers/FortifyServiceProvider.php` | view binding, `authenticateUsing`, rate limits, failed-login listener |
| Request | `app/Core/Auth/Http/Requests/LoginRequest.php` | replaces Fortify's `LoginRequest` |
| Response | `app/Core/Auth/Responses/LoginResponse.php` | post-login redirects and side effects. `TwoFactorLoginResponse` calls the same class after the 2FA challenge |
| Credential lookup | `app/Domains/Users/Support/UserCredentialGuard.php` | email vs phone |
| Lockout | `app/Core/Auth/Services/LoginAttemptService.php` | attempts, temporary lock, permanent block |
| Maintenance | `app/Core/Auth/Services/MaintenanceModeLoginService.php` | maintenance flag + super-admin allowlist |
| Devices | `app/Core/Auth/Services/DeviceDetectionService.php` | therapist device cap |
| Double submit | `app/Core/Auth/Middleware/PreventDoubleLoginSubmission.php`, `app/Core/Auth/Services/LoginIdempotency.php` | 10s duplicate POST |
| Turnstile | `app/Core/Auth/Middleware/VerifyTurnstile.php` → `app/Core/Security/Actions/VerifyTurnstileTokenAction.php` | bot check before the login throttle |
| Components | `partials/favicon`, `x-csp-bootstrap`, `x-turnstile-scripts` (gate mode, the default), `x-turnstile-widget`, `x-heartbeat-loader` (`size=md`, `variant=on-primary`), `x-loading.css-gate`, `filament.shared.loading-styles`, `filament.shared.loading-scripts` | |
| CSS | `public/css/login.css` (imports `css/filament/shared/manrope.css`), then `css/filament/page-loader.css` + `css/filament/loading.css` via `loading-styles` | see `_shared/css-load-order.md` §6 |
| JS | `public/js/login.js` (nonce), plus the Turnstile state machine inlined by `x-turnstile-scripts` and Cloudflare's script | |

## 3. Layout structure

`body.auth-theme-gradient`. No Filament shell, no sidebar.

```
body.auth-theme-gradient
└ div.login-page.login-page--fit-viewport          ← login.blade.php:29
  ├ a.login-page-home-btn                          home icon svg 18×18 + "Back to home"
  └ div.login-card
    ├ header.login-card__header
    │   div.login-card__logo-wrap > img.login-card__logo (Images/Logo-dashboards.webp, alt "TheraLink Logo", 703×497)
    │   p.login-card__tagline "Therapist Management System"
    │   p.login-card__context "Secure access for therapists and patients"
    ├ div.login-error                              session('error'), or the first error when it is not on email/password
    ├ div.login-success                            session('status')
    └ form.login-form#loginForm  method=POST action=route('login')
        @csrf
        input[hidden]#deviceTimezone name=timezone
        input[hidden]#deviceScreenResolution name=screen_resolution
        div.form-group
          label.form-label[for=email] "Email or Phone Number"
          div.form-input-wrap.form-input-wrap--icon > svg.form-input-icon + input#email.form-input
          span.form-error#emailError
        div.form-group
          label.form-label[for=password] "Password"
          div.form-input-wrap.form-input-wrap--password.form-input-wrap--icon
            svg.form-input-icon + input#password.form-input + button.form-input-toggle#passwordToggle
          div.form-row.form-row--forgot
            span.form-error#passwordError
            a.forgot-link "Forgot password?"
        x-turnstile-widget                         div.turnstile-field > div.cf-turnstile + span#turnstile-status
        button.login-button#loginBtn type=submit
          span.login-button__label[data-submit-label] > span.login-button__text
          span.login-button__loader[data-submit-loader][hidden] > x-heartbeat-loader
    p.login-footer "Accounts are created by clinic administrators. " + a.login-footer__link "Contact" + " your administrator for access."
x-loading.css-gate                                 #tl-css-gate.tl-page-loader "Loading…"
```

Identifier field: `type=text`, `name=email`, `autocomplete=username`, `required`, `maxlength=255`, placeholder "Email or phone number (+961...)", value `old('email')`. Error class `form-input--error`.

Password field: `type=password`, `name=password`, `autocomplete=current-password`, `required`, `maxlength=255`, placeholder "••••••••". Toggle button `aria-label` / `title` "Show password"; the hide icon is `.form-input-toggle__icon--hide`.

**Mobile / short viewport** (`login.css`):

- `max-width: 480px` — tighter card padding, smaller logo crop, smaller tagline and context, smaller placeholder text.
- `max-height: 720px` and `640px` on `.login-page--fit-viewport` — shorter card, inputs and button stay at least 44px, home button inset shrinks.
- `prefers-reduced-motion: reduce` — motion cut back.

## 4. Interactive elements

| # | Trigger | Type | What opens or changes | File:line | Client / server |
|---|---|---|---|---|---|
| I1 | "Back to home" | link | full navigation to `/{locale}/home` | login.blade.php:30 | link |
| I2 | "Contact" | link | full navigation to `/{locale}/contact` | login.blade.php:156 | link |
| I3 | "Forgot password?" | link | full navigation to `/forgot-password` | login.blade.php:120 | link |
| I4 | Password eye button | toggle | switches `#password` between `password` and `text`; button gets `.is-visible`; label/title become "Hide password" / "Show password" | login.js:158 | client only |
| I5 | Typing in email | input | removes `.form-input--error` and clears `#emailError`; if no lockout is running, button label returns to "Sign In" | login.js:170 | client only |
| I6 | Typing in password | input | removes `.form-input--error` and clears `#passwordError` | login.js:179 | client only |
| I7 | Page load | hidden fields | `#deviceTimezone` = `Intl` time zone (left empty if that throws); `#deviceScreenResolution` = `screen.width + 'x' + screen.height` | login.js:10 | client only |
| I8 | Turnstile widget | bot check | gate mode: `#loginBtn` stays `disabled` until the widget state is `ready`. Status text in `#turnstile-status` ("Checking that you are a person…", "Please complete the check above to continue.", "The check ran out. Checking again…", or the failed copy). Login has no `[data-turnstile-failed]` box, so there is no Try again control on this page | `x-turnstile-scripts` (default `gate=true`), widget in `x-turnstile-widget` | client UX; the server check is A1 |
| I9 | Submit while `sessionStorage.loginSubmitting === '1'` or the button is disabled | guard | `preventDefault`, nothing is posted | login.js:183 | client only |
| I10 | Submit (button or Enter) | form | sets `sessionStorage.loginSubmitting=1` and `tl-login-pending=1`, disables the button, adds `.is-loading` and `aria-busy`, hides the label, shows the heartbeat loader, then the browser posts the form | login.js:183, login.blade.php:66 | full page POST |
| I11 | `pageshow` (including back-forward) | restore | clears `loginSubmitting`, hides the loader, calls `tlPageLoader.hideNow()`; if a lockout is still active, restarts the countdown, otherwise re-enables the button and sets the label back to "Sign In" | login.js:202 | client only |
| I12 | Lockout already on the button | countdown | button stays disabled. Blocked: label "Contact administrator" and it never re-enables. Temporary: label "Try again in m:ss", ticking every 1s, then returns to "Sign In" and enables | login.blade.php:126, login.js:129 | client only, fed by server data attributes |

**Browser events:** none (`$dispatch` / Livewire). `pageshow` is I11. Turnstile callbacks (`theralink_turnstileOnSuccess`, `BeforeInteractive`, `AfterInteractive`, `OnExpired`, `OnError`, `OnTimeout`) live in `x-turnstile-scripts` and only update I8.

Server data on `#loginBtn` (from session `login_lockout`, or a fresh `LoginAttemptService::isLocked(old('email'))` when the page re-renders with an identifier): `data-lockout-active`, `data-lockout-blocked`, `data-lockout-seconds`, `data-lockout-idle-label` ("Sign In"), `data-lockout-blocked-label` ("Contact administrator"). Initial label: "Contact administrator" when blocked, "Sign In disabled" when seconds remain (the script immediately replaces that with "Try again in m:ss"), otherwise "Sign In".

## 5. Data loaded

No lists. The page is static plus flash and lockout state.

| Block on screen | Source | When | Cache key | Notes |
|---|---|---|---|---|
| Flash banners | session `error`, session `status`, validator errors | render after a redirect back | — | `status` → `.login-success`. `error` → `.login-error`. A bag error that is not on `email` or `password` also uses `.login-error` |
| Field errors | `$errors->first('email')`, `$errors->first('password')` | render | — | |
| Lockout | session `login_lockout`, else `LoginAttemptService::isLocked(old email)` when that identifier is non-empty | render | public lockout is a cache entry inside `LoginAttemptService` (not a page cache) | shape from `flashDataForStatus`: `blocked`, `seconds_remaining`, `locked_until`, `message` |
| Turnstile site key | `config('services.turnstile.site_key')` | render | — | a Cloudflare dummy key (`1x…` / `2x…` / `3x0000…`) adds `turnstile-field--dummy-key` |

## 6. Actions and backend functions

One user action: submit the form. The rows are the checks that run, in order, on `POST /login`.

| # | UI action | Entry | Validation | What runs | Side effects | Result in UI |
|---|---|---|---|---|---|---|
| A1 | Sign in | `VerifyTurnstile` | token required and accepted by `VerifyTurnstileTokenAction` | runs before the login throttle | missing token counted per IP (`turnstile:missing-token:{ip}`, 10 hits / 300s logs a warning once). Failed verify logs `turnstile.verification.failed` | redirect `/login` with the identifier kept and session `error` "Unable to verify request. Please try again." |
| A2 | Sign in | `PreventDoubleLoginSubmission` | — | `LoginIdempotency::isDuplicate` — sha256 of lowercased email + password + IP + CSRF, cache store `database`, key `login_idempotency:{hash}`, TTL 10 seconds | — | redirect back, email kept, email error "Your request is already being processed. Please wait." |
| A3 | Sign in | rate limiter `login` | — | per IP: 10 POSTs / minute (`login-ip:{ip}`) | — | redirect `/login`, identifier kept, session `error` = `auth.throttle` ("Too many login attempts. Please try again in :seconds seconds.") |
| A4 | Sign in | same limiter, before the password check | — | `LoginAttemptService::isLocked(identifier)` when the identifier is non-empty | flashes `login_lockout` | validation error on `email` with the lock message (see §10). Button renders disabled |
| A5 | Sign in | same limiter | — | per identifier+IP: 60 / minute (`persecond:{lowercased identifier}\|{ip}`) | — | Fortify's normal throttle response |
| A6 | Sign in | `LoginRequest` | `email`: required string max 255 (not an email rule — a phone must pass). `password`: required string max 255 | — | — | redirect back, field errors |
| A7 | Sign in | `Fortify::authenticateUsing` | phone if the trimmed identifier matches `/^\+?[\d\s\-]{7,20}$/`, otherwise email | `UserCredentialGuard::findAuthenticatableByPhone` or `findAuthenticatableByEmail`, then `Hash::check`. Unknown or soft-deleted users are checked against a dummy bcrypt hash | — | `null` → Fortify treats it as a failed login (A8) |
| A8 | failed password or unknown user | `Event::Failed` listener | — | `LoginAttemptService::recordFailedAttempt(identifier)` | see §10 | this response is still the generic failure on the email field: "These credentials do not match our records." The lock message appears on the next submit (A4) |
| A9 | password matched, maintenance on | `authenticateUsing` and again in `LoginResponse` | — | `MaintenanceModeLoginService::canLogin(user email)` — false when `admin_settings.maintenance_mode` and the email is not in `config('maintenance.super_admin_emails')` | second check logs the user out and regenerates the session | email error, or session `error`: "The system is currently under maintenance. Please try again later." |
| A10 | password matched, user has 2FA | Fortify `RedirectIfTwoFactorAuthenticatable` | — | session `login.id` set, user not fully logged in | — | redirect to `/two-factor-challenge`. That page is a separate spec. `LoginResponse` runs only after the challenge, via `TwoFactorLoginResponse` |
| A11 | success, then still locked | `LoginResponse` | — | `LoginAttemptService::isLocked(loginKeyForUser)` — key is the user's email, else phone | logout, session invalidated | redirect `/login` with `login_lockout` and session `error` = the lock message |
| A12 | success | `LoginResponse` | — | `LoginAttemptService::resetAttempts` (attempts 0, `locked_until` null, public lockout cleared) | — | continues |
| A13 | success, inactive | `LoginResponse` | `is_active` false | logout | — | session `error` "Your account is suspended. Contact your administrator." |
| A14 | success, therapist | `DeviceDetectionService::handle` | — | fingerprint from user agent + `timezone`. `screen_resolution` is posted and ignored. Known device updates `last_seen_at`. New device is refused at 3 live devices (`MAX_DEVICES`) | `ClearStaleDeviceFingerprintSessionsAction` drops idle session ids first | "Maximum devices reached. Please logout from another device first." or continue |
| A15 | success, first ever login | `claimPortalAccountOnFirstLogin` | — | sets `users.account_claimed_at` once | patient only: audit `patient.account_claimed` and `patient.portal_activated`, `PatientPortalActivated` notification to each linked therapist, `RevokeGuardianAccessAction` (`REASON_ACCOUNT_CLAIMED`), `PatientPortalService::promoteNotApplicableReportsAccessForPortalViewer`. Failures are reported and do not block the redirect | redirect (A17) |
| A16 | success, no dashboard | `redirectPathForUser` returned null | — | logout | — | session `error` "Your account does not have access to this application." |
| A17 | success | `redirectToIntendedOrHome` | — | `url.intended` is honoured only when its host is this host and its path is the role home or a child of it. Anything else is forgotten | — | redirect to the role path in §1 |

## 7. Logic flows

**Flow 1 — sign in.** Open `/login` → Turnstile runs and the button stays disabled until it is ready → user types an email (admin, therapist) or a phone (patient) and a password → `login.js` fills timezone and screen size → submit shows the heartbeat loader and posts → A1–A7 → success continues at A10 or A11–A17 → browser lands on the role home (or the saved URL under that home).

**Flow 2 — wrong password.** A7 returns null → A8 increments the counter → the page comes back with the email kept, `.form-input--error`, and "These credentials do not match our records." under the email field. Typing in the field clears that error (I5).

**Flow 3 — temporary lock.** The attempt that crosses the threshold still shows Flow 2. The next submit hits A4: email error "Too many attempts. Try again in {n} minute(s).", `login_lockout` flashed, button disabled, label "Try again in m:ss". At zero the button becomes "Sign In" again.

**Flow 4 — permanent block.** A4 with `blocked: true`. Email error "Too many attempts. Your account is blocked. Contact your administrator." Button label "Contact administrator" and it stays disabled. For a real user this also set `blocked_at` and `is_active = false`.

**Flow 5 — already signed in.** Visiting `/login` redirects to the role home. A user with no dashboard is logged out and sees the access error banner.

**Flow 6 — back button after submit.** `pageshow` clears the in-flight flag and the loader so the form can be sent again, unless a lockout is still counting down.

## 8. States

| State | When | What is shown |
|---|---|---|
| Idle | Turnstile ready, no lockout | button "Sign In" |
| Turnstile checking | widget not `ready` yet | `#loginBtn` disabled; `#turnstile-status` has the checking / interactive / expired copy |
| Turnstile rejected by the server | A1 | `.login-error` "Unable to verify request. Please try again." Identifier kept |
| Submitting | I10 | button `.is-loading`, label hidden, heartbeat loader visible, button disabled |
| Validation | A6, or email/password bag errors | `.form-input--error` on that input, text in `#emailError` or `#passwordError` |
| Generic failure | A8 | email field error "These credentials do not match our records." |
| Banner error | session `error`, or a bag error that is not email/password | `.login-error` |
| Banner status | session `status` (set by other auth pages, then the user lands here) | `.login-success` |
| Temporary lock | A4, `blocked` false, seconds left | button disabled, "Try again in m:ss", email error with the minute wording |
| Blocked | A4, `blocked` true | button disabled, "Contact administrator" |
| Duplicate POST | A2 | email error "Your request is already being processed. Please wait." |
| IP spray limit | A3 | `.login-error` with the throttle sentence |
| Maintenance | A9 | "The system is currently under maintenance. Please try again later." |
| Suspended | A13 | "Your account is suspended. Contact your administrator." |
| Too many devices | A14 | "Maximum devices reached. Please logout from another device first." |
| No access | A16 or the guest-redirect logout | "Your account does not have access to this application." |
| First paint | css gate | `#tl-css-gate` "Loading…" until the auth CSS is in |

No empty state and no filtered-empty state.

## 9. Realtime and polling

None. The lockout countdown is a local `setInterval` (I12), not `wire:poll` and not Echo.

## 10. Rules and edge cases

- **Who signs in with what.** The phone test is only the regex in A7. Admins and therapists sign in with email. Patients sign in with phone. An email never matches the phone regex.
- **Lock thresholds** (`LoginAttemptService`), same numbers for a real user and for an unknown identifier (the unknown case is stored in cache, attempt TTL 30 minutes, block TTL 30 days):
  - 5 attempts → lock 5 minutes
  - 8 attempts → lock 10 minutes, and `NotifyAccountLockoutAction` (email if the user has one, otherwise WhatsApp) on the attempt that lands exactly on 8
  - 9 attempts → permanent block. A real user gets `blocked_at`, `is_active = false`, an admin security notification, and event `LoginAccountBlocked`. Stage 1 and 2 also write an admin notification and dispatch `LoginAccountLocked`. Audit is `RecordLoginAuditLogs`.
- **The failing attempt and the lock message are different requests.** `recordFailedAttempt` runs on `Auth\Events\Failed` and its return value is discarded, so the response of the attempt that crosses 5 / 8 / 9 is still "These credentials do not match our records." The lock copy and the disabled button come from the next POST, via A4.
- **Expired temporary lock.** `isLocked()` sees a past `locked_until`, clears `login_attempts` and `locked_until`, and the next failure starts again at 1. Keep this. Do not invent a counter that survives the lock.
- **Soft-deleted users** are not found by the credential guard and cannot sign in. The password is still checked against a dummy hash so the response time matches a real account.
- **Maintenance** allows only emails listed in `config('maintenance.super_admin_emails')`.
- **Therapist devices:** 3 live fingerprints. Patients and admins skip this check. Screen size is collected for the form and is not part of the fingerprint.
- **Intended URL** must be same-host and under that user's own home (`/patient-dashboard` must not be sent to `/admin-dashboard`).
- **First patient login** claims the account and ends guardian access. A failure there is reported and the redirect still happens.
- **Turnstile is the security check.** The button disable in I8 is only UX. A request with no token is rejected by A1.
- **Copy is English** on this page, including the lock and maintenance sentences. The public home and contact links do follow `tl_locale`.

## 11. React mapping

Reuse the existing `POST /login`. Do not add a second login action. The React page (`resources/js/spa/pages/auth/LoginPage.tsx`, host `GET /next/login`) posts the same fields the Blade form posts: `email`, `password`, `timezone`, `screen_resolution`, `cf-turnstile-response`, plus the CSRF cookie.

When the request expects JSON, `LoginResponse` and the login middleware return a body instead of a redirect (`App\Core\Auth\Support\LoginSpaResponse`). A normal browser POST still redirects. Fortify already answers a confirmed 2FA account with `{ "two_factor": true }` when the client wants JSON; the page sends the browser to `/two-factor-challenge` (still Blade).

| Outcome | JSON |
|---|---|
| Success | `{ "redirect": "/admin-dashboard" \| "/physio-dashboard" \| "/physio-dashboard/subscription" \| "/patient-dashboard" }` using the same `redirectPathForUser` / intended-URL rules |
| 2FA required | `{ "two_factor": true }` (Fortify). The page then goes to `/two-factor-challenge` |
| Field error | 422, field names `email` and `password`, same sentences as today |
| Banner error | 422 `{ "message": "…" }` for the session-`error` cases (Turnstile, throttle, maintenance, suspended, devices, no access) |
| Lockout | 422 plus `{ "lockout": { "blocked": bool, "seconds_remaining": int, "message": "…" } }` |

**Components:** `AuthLayout`, `CssGate`, `HeartbeatLoader` (the submit loader, not `BusyButton` — this screen does not use Pattern A). New: `LoginPage`, password visibility toggle, lockout label. Turnstile stays the Cloudflare widget with the same callbacks and gate behaviour.

**CSS, in order:** `css/login.css`, `css/filament/page-loader.css`, `css/filament/loading.css`. `body` class `auth-theme-gradient`. Do not load a panel stylesheet on this route.

**Client state:** `sessionStorage` keys `loginSubmitting` and `tl-login-pending` (I9–I11). No UI-pref key, no draft, no unsaved-changes guard.

## 12. Open questions

- None for this page. The React button stays disabled while Turnstile is not `ready` or a lockout is active, including after a late Turnstile success.
