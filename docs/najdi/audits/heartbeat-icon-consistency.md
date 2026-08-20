# Heartbeat Icon Consistency & Animation — Phase 1 Recon

**Date:** 2026-08-20  
**Scope:** Sign-in / submit buttons across public auth flow and Filament panel entry points.  
**Status:** Read-only recon — **STOP GATE 1** (await approval before Phase 2 implementation).

---

## Executive Summary

There is **no standalone heartbeat SVG asset** in the current codebase. The loading indicator users describe as “heartbeat-style” is the shared **`<x-logo-loader>`** Blade component, which animates **`public/loadingspinner.png`** (a PNG wordmark whose stylized **“l” loop** reads as a pulse/heartbeat motif).

A **prior inline ECG SVG sweep** existed on the public login button (documented in `docs/[12] najdi/audits/public-pages-ui-audit-2026-07-21.md` and `docs/najdi/audits/loading-spinner-recon.md`) but was **removed** during the logo-loader rollout. All active auth submit buttons now reference the same component.

**Filament Admin, Physio, and Patient panels do not have separate login pages.** Each panel sets `->login(false)` or `->login(null)` and uses `FilamentRedirectToLogin` to send unauthenticated users to the central **`/login`** route. Panel-specific login buttons do not exist to fix independently.

| Finding | Detail |
|--------|--------|
| Canonical component | `resources/views/components/logo-loader.blade.php` |
| Image asset | `public/loadingspinner.png` (3509×2481 PNG, RGBA) — **not SVG** |
| Styles | `public/css/logo-loader.css` |
| Animation | Horizontal **clip-path wipe** (`tl-logo-loader-wipe`, **2.2s** `ease-in-out` infinite) — **not** scale/opacity pulse |
| Reduced motion | Yes — `@media (prefers-reduced-motion: reduce)` disables animation; static full reveal |
| Auth-first login | Single `/login` serves Admin, Physio, and Patient roles after redirect |

---

## 1. Heartbeat / Loading Icon Asset

### What exists today

| Property | Value |
|----------|--------|
| **Component path** | `resources/views/components/logo-loader.blade.php` |
| **Type** | Blade component wrapping two stacked `<img>` tags (base + reveal layers) |
| **Asset path** | `public/loadingspinner.png` |
| **Asset format** | PNG raster (8-bit RGBA), not inline SVG or icon-font |
| **Visual motif** | Full “TheraLink” wordmark; the looped **“l”** is the heartbeat-adjacent brand element |
| **Size presets** | `sm` → 1.375rem wide, `md` → 2.75rem, `lg` → 5.5rem (via CSS variable `--tl-logo-loader-width`) |
| **CSS inclusion** | Component emits `<link>` to `public/css/logo-loader.css` once per page via `@once` |

### What does **not** exist

- No file named `heartbeat.svg`, `ecg.svg`, or similar anywhere in the repo (glob + ripgrep confirmed).
- No inline ECG `<svg>` remains in `resources/views/auth/login.blade.php`, `public/css/login.css`, or `public/js/login.js`.
- The dead Flux stub at `resources/views/livewire/auth/login.blade.php` has no loader markup at all (and is not registered — see §3).

### Historical context (for nomenclature)

Older audits refer to a **custom inline ECG SVG** on login submit with a horizontal sweep and reduced-motion freeze to a static line. That implementation was replaced per `docs/najdi/audits/loading-spinner-recon.md` Phase 2 checklist (“ECG removed”). Task language “heartbeat SVG” likely conflates:

1. The **retired ECG inline SVG**, and/or  
2. The **current logo-loader** whose PNG depicts the brand heartbeat loop.

**Phase 2 should reuse `<x-logo-loader>` / `loadingspinner.png`** unless Najdi explicitly wants to restore a literal ECG SVG (would be a new/rediscovered asset, not present today).

---

## 2. Animation Details (where logo-loader is used)

Defined in `public/css/logo-loader.css`:

```css
.tl-logo-loader__img--reveal {
    animation: tl-logo-loader-wipe 2.2s ease-in-out infinite;
}

@keyframes tl-logo-loader-wipe {
    0%, 10%   { clip-path: inset(0 100% 0 0); }
    50%, 66%  { clip-path: inset(0 0 0 0); }
    92%, 100% { clip-path: inset(0 0 0 100%); }
}
```

| Property | Value |
|----------|--------|
| Effect | Left-to-right wipe reveal of the wordmark (reads as a “scan” / pulse along the logo) |
| Duration | **2.2s** per loop |
| Easing | `ease-in-out` |
| Base layer | Ghost at `opacity: 0.12` beneath the animated reveal |

### `prefers-reduced-motion`

```css
@media (prefers-reduced-motion: reduce) {
    .tl-logo-loader__img--reveal {
        animation: none;
        clip-path: inset(0 0 0 0);
    }
    .tl-logo-loader__img--base {
        opacity: 0;
    }
}
```

**Verdict:** Reduced motion is respected. Users who prefer reduced motion see a static full logo (no wipe).

### Contrast on primary (blue) buttons

Auth submit buttons use `.login-button` with `background: var(--color-primary)` (#207FBF) and white label text. The logo-loader PNG is **blue/teal on transparent** — there is **no inverted/white variant** and no button-scoped filter in `login.css` (unlike Filament’s `tl-loading-spinner--btn` which switches to white borders on primary buttons in `public/css/filament/loading.css`).

**Risk:** On blue primary buttons the animated wipe may be **low-contrast or nearly invisible**, which could be reported as “static” or “missing” in visual QA even though the markup and CSS animation are present. Flux primary buttons on 2FA / confirm-password pages share this risk.

---

## 3. Auth Architecture — Single Login Entry

| Panel | Provider | Login config | Unauthenticated behaviour |
|-------|----------|--------------|---------------------------|
| Admin | `app/Providers/Filament/AdminPanelProvider.php` | `->login(false)` | `FilamentRedirectToLogin` → `/login` |
| Physio | `app/Providers/Filament/PhysioPanelProvider.php` | `->login(false)` | Same |
| Patient | `app/Providers/Filament/PatientPanelProvider.php` | `->login(null)` | Same |

Fortify registers the canonical login view:

```php
// app/Providers/FortifyServiceProvider.php
Fortify::loginView(fn () => view('auth.login'));
```

**Implication:** Fixing `/login` fixes Admin, Physio, and Patient “panel login” UX. No Filament login view override is required unless product later wants panel-branded login screens (non-trivial, out of current scope).

---

## 4. Button Inventory

Legend:

- **Icon:** `<x-logo-loader size="sm" />` present in loading slot  
- **Animated:** CSS wipe runs when loader is visible (subject to contrast caveat above)  
- **Mechanism:** What toggles the loading state

### 4.1 Primary sign-in

| # | Surface | Route / entry | View | Icon | Animated | Loading mechanism | Notes |
|---|---------|---------------|------|------|----------|-------------------|-------|
| 1 | **Public login (all roles)** | `GET/POST /login` | `resources/views/auth/login.blade.php` L119–145 | ✅ Present | ✅ Wipe (2.2s) | `public/js/login.js` — form `submit` → `sessionStorage`, `loginBtn.disabled`, `.is-loading`, hide `[data-submit-label]`, show `[data-submit-loader]` | Serves Admin, Physio, Patient after auth redirect. Label stays “Sign In” (hidden during load); no “Signing in…” copy. Lockout countdown preserved separately. |
| 2 | Admin panel login | `/admin-dashboard/*` → redirect | — | N/A | N/A | Central `/login` | No panel login page. |
| 3 | Physio panel login | `/physio-dashboard/*` → redirect | — | N/A | N/A | Central `/login` | Same. |
| 4 | Patient panel login | `/patient-dashboard/*` → redirect | — | N/A | N/A | Central `/login` | Same. |

### 4.2 First sign-in / activation

| # | Surface | Route | View | Icon | Animated | Loading mechanism | Notes |
|---|---------|-------|------|------|----------|-------------------|-------|
| 5 | **Patient activation — Set password** | `POST /activate/{token}` | `resources/views/auth/activate.blade.php` L83–91 | ✅ Present | ✅ Wipe | `public/js/auth-submit.js` — `[data-auth-submit]` + `data-auth-submit-key="activateSubmitting"` | Functionally first sign-in. |

Static-only activation states (`activate-expired`, `activate-consumed`) have link buttons only — no submit loading needed.

### 4.3 Password recovery flow (judgment call)

Design intent in `loading-spinner-recon.md`: password-recovery submits should mirror login (logo-loader + double-submit guard). **All active recovery views already include logo-loader.**

| # | Surface | Route | View | Icon | Animated | Loading mechanism | Judgment |
|---|---------|-------|------|------|----------|-------------------|----------|
| 6 | **Forgot password — Send Code** | `POST /forgot-password` | `resources/views/auth/forgot-password.blade.php` L72–80 | ✅ Present | ✅ Wipe | `auth-submit.js`, key `forgotPasswordSubmitting` | **Include** — same auth family as login. |
| 7 | **Verify OTP — Verify Code** | `POST /verify-reset-otp` | `resources/views/auth/verify-reset-otp.blade.php` L67–75 | ✅ Present | ✅ Wipe | `auth-submit.js`, key `verifyOtpSubmitting` | **Include** — mid-recovery gate. |
| 8 | **Verify OTP — Resend** | `POST /verify-reset-otp/resend` | Same file L90–98 | ✅ Present | ✅ Wipe | `auth-submit.js`, key `resendOtpSubmitting` | **Optional polish** — secondary text-style button; loader already wired. |
| 9 | **Reset password — submit** | `POST /reset-password` | `resources/views/livewire/auth/reset-password.blade.php` L89–97 | ✅ Present | ✅ Wipe | `auth-submit.js`, key `resetPasswordSubmitting` | **Include** — completes recovery; not login but same UX contract. |

### 4.4 Post-login Fortify / Flux auth pages

These use Flux `<flux:button>` with **`:loading="false"`** (disables Flux’s built-in spinner) plus Alpine `submitting` to swap label for logo-loader — documented workaround because Flux does not expose a custom loading indicator slot.

| # | Surface | Route | View | Icon | Animated | Loading mechanism | Notes |
|---|---------|-------|------|------|----------|-------------------|-------|
| 10 | **Two-factor — Continue** | `POST /two-factor-challenge` | `resources/views/livewire/auth/two-factor-challenge.blade.php` L77–87 | ✅ Present | ✅ Wipe | Alpine `x-on:submit="submitting = true"`, `x-show="submitting"` | Dark Flux layout; contrast check recommended on primary button. |
| 11 | **Verify email — Resend** | `POST /email/verification-notification` | `resources/views/livewire/auth/verify-email.blade.php` L14–21 | ✅ Present | ✅ Wipe | Alpine `submitting` per form | Post-registration; same loader pattern. |
| 12 | **Verify email — Log out** | `POST /logout` | Same file L24–31 | ✅ Present | ✅ Wipe | Alpine `submitting` | Ghost button — better contrast than primary. |
| 13 | **Confirm password — Confirm** | `POST /user/confirm-password` | `resources/views/livewire/auth/confirm-password.blade.php` L23–27 | ✅ Present | ✅ Wipe | Alpine `submitting` | Sensitive-area re-auth. |

### 4.5 Dead / unregistered views (out of scope unless re-wired)

| View | Registered? | Loader? |
|------|-------------|---------|
| `resources/views/livewire/auth/login.blade.php` | **No** — Fortify uses `auth.login` | ❌ Plain Flux button, no loader |
| `resources/views/livewire/auth/forgot-password.blade.php` | **No** | — |
| `resources/views/livewire/auth/verify-reset-otp.blade.php` | **No** | — |
| `resources/views/livewire/auth/register.blade.php` | **No** (registration disabled) | — |

---

## 5. Loading Mechanism Reference

| Pattern | Files | Used by |
|---------|-------|---------|
| **Login isolated** | `public/js/login.js` + `.login-button.is-loading` in `public/css/login.css` | `/login` only (lockout-aware) |
| **Shared auth submit** | `public/js/auth-submit.js` + `[data-auth-submit]` / `[data-submit-loader]` | Forgot password, OTP, reset password, activation |
| **Alpine + Flux bypass** | `x-data="{ submitting: false }"`, `:loading="false"`, `x-show="submitting"` | 2FA, verify email, confirm password |
| **Filament built-in** | N/A for login | Panels redirect away before Filament login UI renders |

All mechanisms hide the idle label and show `[data-submit-loader]` (or Alpine equivalent) for the pending window. `pageshow` handlers in `login.js` / `auth-submit.js` reset state after bfcache navigation.

---

## 6. Gap Analysis vs Task Brief

| Task expectation | Current state |
|------------------|---------------|
| Locate heartbeat **SVG** | **No SVG asset.** Shared PNG-based `<x-logo-loader>` is the canonical loader. |
| Animated **pulse** (~1–1.5s) | **Wipe animation at 2.2s**, not scale/opacity pulse. Closest existing pulse convention: `tl-loading-pulse` at 1.5s in `public/css/filament/loading.css` (section overlays, not buttons). |
| Every sign-in button | **Central `/login` only** for panels; component present and wired. |
| Patient activation | **Present and wired.** |
| Forgot / reset buttons | **Present and wired** on all active recovery views. |
| Filament override risk | **Not applicable** — no Filament login forms. |
| `prefers-reduced-motion` | **Implemented** in `logo-loader.css`. Login page background drift also respects reduced motion in `login.css`. |

---

## 7. Phase 2 Approval List

Each item states current status and a **specific proposed fix** (if any). Approve individually before implementation.

| ID | Button | Current status | Needs (proposed fix) |
|----|--------|----------------|----------------------|
| **B1** | Public login — **Sign In** (`/login`) | Icon **present**, wipe **animated** | **Visual QA / contrast:** Add a `.login-button .tl-logo-loader` (or `--on-primary`) variant — e.g. `filter: brightness(0) invert(1)` or a white-mask treatment — so the wipe is clearly visible on `#207FBF`. Optionally align duration to **1.5s** if pulse timing is preferred over 2.2s wipe. |
| **B2** | Admin panel login | **N/A** — uses B1 | **No separate fix.** Document-only confirmation that `/login` is the entry point. |
| **B3** | Physio panel login | **N/A** — uses B1 | Same as B2. |
| **B4** | Patient panel login | **N/A** — uses B1 | Same as B2. |
| **B5** | Patient activation — **Set password & continue** | Icon **present**, wipe **animated** | **Same contrast variant as B1** (shared `.login-button` styles). No markup change unless QA fails visibility. |
| **B6** | Forgot password — **Send Code** | Icon **present**, wipe **animated** | Same contrast variant as B1 (optional if B1 approved globally for `.login-button`). |
| **B7** | Verify OTP — **Verify Code** | Icon **present**, wipe **animated** | Same as B6. |
| **B8** | Verify OTP — **Resend** (text button) | Icon **present**, wipe **animated** | **Judgment:** Keep loader (already wired) **or** downgrade to label-only “Sending…” on secondary action — Najdi to choose. If kept, ensure text-button loader sizing/contrast. |
| **B9** | Reset password — **Reset Password** | Icon **present**, wipe **animated** | Same contrast variant as B1. |
| **B10** | Two-factor — **Continue** | Icon **present**, wipe **animated** | **Flux primary contrast fix** — extend shared “on-primary” logo-loader styles to `flux:button[variant=primary]` loading slot. Verify `:loading="false"` + Alpine still required (Flux slot limitation). |
| **B11** | Verify email — **Resend verification email** | Icon **present**, wipe **animated** | Same as B10. |
| **B12** | Verify email — **Log out** | Icon **present**, wipe **animated** | Lower priority — ghost button contrast is acceptable; verify animation visible. |
| **B13** | Confirm password — **Confirm** | Icon **present**, wipe **animated** | Same as B10. |
| **B14** | *(Optional)* Animation standardization | Wipe @ 2.2s | If brand intent is **pulse** not wipe: add `@keyframes` scale/opacity pulse (~**1.5s** `ease-in-out`, matching `tl-loading-pulse`) to `logo-loader.css` **or** replace wipe — **design decision required** (differs from current logo-loader spec in `loading-spinner-recon.md`). |
| **B15** | *(Optional)* Dead Flux login view | Icon **missing** | **Do not fix** unless `livewire/auth/login.blade.php` is re-registered — file is orphaned. |

### Recommended minimum Phase 2 scope (if Najdi agrees)

1. **Approve B1 + shared contrast helper** — one CSS addition in `logo-loader.css` or `login.css` for loaders inside primary buttons (covers B5–B9).  
2. **Approve B10/B11/B13 Flux extension** — same helper scoped to Flux primary buttons.  
3. **Defer B8** unless secondary Resend loader feels heavy.  
4. **Defer B14** unless visual QA confirms wipe is wrong and pulse is required.  
5. **Skip B2–B4, B15** unless architecture changes.

---

## 8. Files Referenced (read-only)

| Path | Role |
|------|------|
| `resources/views/components/logo-loader.blade.php` | Shared loader component |
| `public/loadingspinner.png` | Loader image asset |
| `public/css/logo-loader.css` | Wipe animation + reduced motion |
| `resources/views/auth/login.blade.php` | Public login button markup |
| `public/js/login.js` | Login submit loading toggle |
| `public/js/auth-submit.js` | Shared auth form submit loading |
| `public/css/login.css` | `.login-button.is-loading` show/hide rules |
| `app/Providers/FortifyServiceProvider.php` | Auth view registrations |
| `app/Core/Auth/Middleware/FilamentRedirectToLogin.php` | Panel → `/login` redirect |
| `app/Providers/Filament/*PanelProvider.php` | `->login(false/null)` config |
| `docs/najdi/audits/loading-spinner-recon.md` | Prior loader rollout + ECG removal record |

---

## STOP GATE 1

**No code changes were made in Phase 1** (this audit document is the sole write).

Review the **Phase 2 Approval List (§7)** and reply with approved IDs (e.g. “B1, B5–B11, B13”) before implementation begins.
