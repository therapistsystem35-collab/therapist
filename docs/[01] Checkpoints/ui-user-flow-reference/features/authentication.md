# Authentication

Fortify + `app/Core/Auth` + `resources/views/auth/*` + `public/css/login.css`. Panels set Filament login off; guests hit `/login`. Registration is disabled (admins create users).

---

### Feature: Login

#### Purpose

Sign in with email (admin/therapist) or phone (patient), then land on the role panel (or subscription lockout for locked therapists).

#### Access and navigation

| Item | Value |
|---|---|
| URL | `GET/POST /login` (Fortify `route('login')`) |
| View | `resources/views/auth/login.blade.php` |
| Guests only | Fortify middleware; authenticated visitors are redirected by role (`RedirectAuthenticatedUsersByRole` / `LoginResponse::redirectPathForUser`) |
| Home link | **Back to home** → public locale home |

#### UI structure

Full-page auth card (not Pattern A). Fields: **Email or Phone Number** (`email`), **Password**, Cloudflare Turnstile (`<x-turnstile-widget />`), hidden `timezone` / `screen_resolution`. Link **Forgot password?**. Primary **Sign In** (lockout may show **Sign In disabled** or **Contact administrator**).

#### User operations

##### Sign in

- **Entry:** Open `/login` (or any panel while guest → Filament redirect to login).
- **Steps:** Enter identifier + password → Turnstile → **Sign In**.
- **Inputs / validation:**
  - Request: `App\Core\Auth\Http\Requests\LoginRequest` — `email` (Fortify username): `required|string|max:255`; `password`: `required|string|max:255`. Phone is allowed (no `email` rule).
  - Authenticator (`FortifyServiceProvider::authenticateUsing`): trims input; phone if `/^\+?[\d\s\-]{7,20}$/`; resolves via `UserCredentialGuard::findAuthenticatableByPhone|Email`; soft-deleted excluded; `Hash::check`.
  - Turnstile: Fortify middleware stack / `VerifyTurnstile` as configured (**Unverified** exact middleware order beyond provider).
- **Processing:** Fortify login → optional 2FA challenge → `LoginResponse` / `TwoFactorLoginResponse` (delegates to `LoginResponse`).
- **Results / navigation:**

  | Condition | Destination / message |
  |---|---|
  | Active admin | `/admin-dashboard` |
  | Active physio therapist, subscription usable | `/physio-dashboard` |
  | Active physio, hard lockout | `/physio-dashboard/subscription` (`TherapistSubscriptionGuard`) |
  | Active patient | `/patient-dashboard` |
  | Maintenance (non–super-admin email) | Logout → `/login` + `The system is currently under maintenance. Please try again later.` |
  | Inactive / suspended (`!is_active`) | Logout → `Your account is suspended. Contact your administrator.` |
  | Therapist max devices | Logout → `Maximum devices reached. Please logout from another device first.` |
  | No panel path (wrong role/specialization) | Logout → `Your account does not have access to this application.` |
  | Account lockout flash | Button disabled; messages from `LoginAttemptService` |

- **Errors:** Failed credentials → `trans('auth.failed')` via `LoginAttemptService::genericFailureMessage()`. IP throttle: 10 POSTs/min → `auth.throttle`. Per-account stages: 5 attempts → 5 min lock; 8 → 10 min; 9 → permanent `blocked_at` + `Too many attempts. Your account is blocked. Contact your administrator.` Temporary: `Too many attempts. Try again in {n} minute(s).`
- **Restrictions:** Soft-deleted users cannot authenticate. First successful login stamps `account_claimed_at`; patients also promote reports-access and revoke guardian access (`LoginResponse::claimPortalAccountOnFirstLogin`) — side-effect failures are reported, not shown.

#### States

Lockout countdown on the submit button; session `error` / `status` banners; field errors under email/password.

#### Related features

[Two-factor challenge](#feature-two-factor-challenge), [Password recovery](#feature-password-recovery), [Account activation](#feature-account-activation), physio [Subscription](physio-finance-and-account.md#feature-subscription).

#### Code references

- `app/Providers/FortifyServiceProvider.php`
- `app/Core/Auth/Http/Requests/LoginRequest.php`
- `app/Core/Auth/Responses/LoginResponse.php`
- `app/Core/Auth/Services/LoginAttemptService.php`
- `app/Core/Auth/Services/MaintenanceModeLoginService.php`
- `app/Core/Auth/Services/DeviceDetectionService.php`
- `resources/views/auth/login.blade.php`

---

### Feature: Two-factor challenge

#### Purpose

Complete Fortify two-factor after password login when the user has 2FA enabled.

#### Access and navigation

| Item | Value |
|---|---|
| Challenge URL | Fortify `two-factor.login` / `two-factor.login.store` |
| View | `resources/views/auth/two-factor-challenge.blade.php` |
| Rate limit | `two-factor`: 5/min by `session('login.id')` |
| Enable/disable UI | **Unverified** — no Filament page references `twoFactor` / recovery codes; Fortify feature is enabled in `config/fortify.php`. How an end user enrolls in-product was not found in panel Blade. |

#### UI structure

Auth card. Modes: **Authentication Code** (6-digit `code`) or **Recovery Code** (`recovery_code`). Toggle links in the footer (JS on `[data-two-factor-challenge]`). Primary **Continue**.

#### User operations

##### Submit authenticator or recovery code

- **Entry:** Successful password login for a user with 2FA secret → redirect to challenge.
- **Steps:** Enter code → **Continue** (or switch to recovery mode).
- **Inputs / validation:** Fortify defaults for `code` / `recovery_code` (framework rules; not a local `*Rules` class).
- **Processing:** Fortify two-factor confirm → `TwoFactorLoginResponse` → same post-login path as `LoginResponse`.
- **Results:** Panel redirect per role (see Login).
- **Errors:** Field errors on `code` / `recovery_code`; generic banner for other errors.
- **Restrictions:** Must have pending Fortify login session.

#### States

Code vs recovery panels (`hidden`); session `status`.

#### Related features

[Login](#feature-login).

#### Code references

- `config/fortify.php` (`Features::twoFactorAuthentication`)
- `app/Core/Auth/Responses/TwoFactorLoginResponse.php`
- `resources/views/auth/two-factor-challenge.blade.php`
- `tests/Feature/Auth/TwoFactorChallengeTest.php`

---

### Feature: Password recovery

#### Purpose

Reset password via email or WhatsApp OTP (6 digits), then set a new password on the Fortify reset form. Not gated by subscription automation flags (`PasswordRecoveryService` docblock).

#### Access and navigation

| Step | Route / name |
|---|---|
| Request | `GET /forgot-password` → `password.request`; `POST` → `password.email` |
| OTP | `GET /verify-reset-otp` → `password.otp.show`; `POST` verify → `password.otp.verify`; resend → `password.otp.resend` |
| New password | `GET /reset-password/{token}` → `password.reset`; `POST /reset-password` → `password.update` |
| Middleware | `guest:web` (+ Fortify middleware) |

Views: `forgot-password`, `verify-reset-otp`, `reset-password`.

#### UI structure

Sequential auth cards. Request: **Phone or Email** (`input`), Turnstile, **Send Code**. OTP: **Verification Code**, **Verify Code**, **Resend**, **← Back to forgot password**. Reset: **New Password**, **Confirm Password**, **Reset Password**.

#### User operations

##### Request a code

- **Entry:** Login → **Forgot password?** or `/forgot-password`.
- **Steps:** Enter phone or email → Turnstile → **Send Code**.
- **Inputs / validation:** Controller `input`: `required|string|min:3|max:80`. Turnstile via `VerifyTurnstileTokenAction` (failure: `VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE`). Domain: phone `/^\+?[\d\s\-]{7,20}$/` vs email; `InitiatePasswordRecoveryAction` → `PasswordRecoveryService::initiateRecovery`. Always returns success-shaped flow for unknown accounts (enumeration resistance).
- **Processing:** Email or WhatsApp OTP job (`DispatchPasswordResetOtpJob`). Caps: `MAX_OTP_SENDS_PER_HOUR` = 3 / hour; OTP expiry 10 minutes; max verify attempts 5.
- **Results:** Redirect OTP page + status `If an account exists, a code has been sent.`
- **Errors:** `Please wait before requesting another code.`; delivery `We couldn't send a verification code right now. Please try again shortly.`; rate `Too many requests. Please wait before trying again.`
- **Restrictions:** `UserAccountStatusService::canRequestPasswordReset`; missing phone for phone recovery silently no-ops success.

##### Verify OTP

- **Inputs:** `otp` → `required|string|digits:6`.
- **Processing:** `VerifyPasswordResetOtpAction` → broker token.
- **Results:** Redirect `password.reset` with `token` + `email` query.
- **Errors:** Generic `Invalid code.` (controller); domain messages for expired / too many attempts are collapsed to generic on verify POST.

##### Set new password

- **Inputs:** Fortify / `ResetUserPassword` + `PasswordValidationRules::passwordRules()` — `required`, `string`, `max:255`, `Password::default()`, `confirmed`.
- **Results:** Typical Fortify success → login (**Unverified** exact flash string on success beyond standard Fortify status).
- **Button:** **Reset Password**.

#### States

Session missing `password_reset_user_id` → resend sends user back to forgot form.

#### Related features

[Login](#feature-login), [Account activation](#feature-account-activation) (separate token flow).

#### Code references

- `app/Http/Controllers/Auth/PasswordRecoveryController.php`
- `app/Core/Auth/Actions/InitiatePasswordRecoveryAction.php`
- `app/Core/Auth/Actions/VerifyPasswordResetOtpAction.php`
- `app/Core/Auth/Services/PasswordRecoveryService.php`
- `app/Core/Auth/Services/ResetUserPassword.php`
- `app/Core/Auth/Http/Controllers/ResetPasswordController.php`
- `resources/views/auth/forgot-password.blade.php`, `verify-reset-otp.blade.php`, `reset-password.blade.php`

---

### Feature: Account activation

#### Purpose

Set the first password from an emailed/WhatsApp activation link (`/activate/{token}`). Used for provisioned therapists and portal patients.

#### Access and navigation

| Item | Value |
|---|---|
| Show | `GET /activate/{token}` |
| Submit | `POST /activate/{token}` |
| Controller | `ActivateAccountController` |
| Policy note | `AccountActivationTokenPolicy` — public consume is token-based, not Gate-protected |

#### UI structure

Valid: `auth.activate` — tagline **Patient Portal**, **New password**, **Confirm password**, Turnstile, **Set password & continue**. Expired: `activate-expired`. Consumed: `activate-consumed`. Invalid token → 404.

#### User operations

##### Set password from activation link

- **Entry:** Link containing raw token.
- **Steps:** Enter password twice → Turnstile → **Set password & continue**.
- **Inputs / validation:** `ActivateAccountAction` validates via `PasswordValidationRules::passwordRules()` (`required`, `string`, `max:255`, `Password::default()`, `confirmed`). Turnstile failure attaches error on `password` with Turnstile generic message.
- **Processing:** `AccountActivationService::activateAccountWithPassword`.
- **Results:** Redirect `/login` + status `Your account is set up — log in to continue`.
- **Errors:** Expired/consumed views; invalid → 404; validation errors on form.
- **Restrictions:** Token must be `ActivationTokenStatus::Valid`.

#### States

Valid / Expired / Consumed / Invalid (404).

#### Related features

Admin patient **send activation**, physio reports-access request, [Login](#feature-login).

#### Code references

- `app/Http/Controllers/Auth/ActivateAccountController.php`
- `app/Domains/PatientPortal/Actions/ActivateAccountAction.php`
- `app/Domains/PatientPortal/Services/AccountActivationService.php`
- `resources/views/auth/activate.blade.php`, `activate-expired.blade.php`, `activate-consumed.blade.php`

---

### Feature: Confirm password / verify email (secondary)

Fortify views exist: `auth.confirm-password`, `auth.verify-email` (**Resend verification email**). Panel flows that require them were not re-traced in this pass (**Unverified** which product screens call `password.confirm`).
