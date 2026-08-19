# Loading Spinner Recon — Public Pages (Phase 1)

**Date:** 2026-08-19  
**Scope:** Public-facing pages only. Filament panels (Admin, Physio, Patient) documented for reference but **out of scope** for rollout.  
**Status:** Read-only recon — **STOP GATE 1** (await approval before implementation).

---

## Summary

Public loading UX is inconsistent:

| Area | Current state |
|------|----------------|
| **Login** | Custom full-button ECG SVG animation on submit (`login.js` + `login.css`) |
| **Contact** | Inline SVG ring spinner on submit (`contact.js`) |
| **Home (`/home`)** | Hero content hidden during asset load (`hero-loading`) — **no visible spinner** |
| **Other auth forms** | Submit buttons disable or POST with **no loading indicator** |
| **About / Policies / Errors** | Static pages — no loading states (appropriate) |
| **Flux auth pages (2FA, etc.)** | Flux buttons — **no submit loading** |

There is **no shared public loading component** today. Legacy home-page loader markup/CSS/JS (`tl-home-loader`, `home-loader.js`) still exists in the repo but is **not wired** to the current `public/home.blade.php` (v2 redesign uses `.tl-ph-hero` instead).

**Recommended rollout targets:** 8 active locations (+ 1 optional gap on home hero). See [Public page findings](#public-page-findings) below.

---

## Asset: `public/loadingspinner.png`

| Property | Value |
|----------|--------|
| **Dimensions** | 3509 × 2481 px |
| **Aspect ratio** | ~1.414 : 1 (≈ √2; simplified ratio 3509:2481) |
| **Color mode** | 8-bit RGBA (non-interlaced PNG) |
| **Transparent background** | **Yes** — RGBA channel present |
| **Do not modify** | Per task scope — use as-is |

> Note: Same pixel dimensions as `public/Images/Logo-dashboards.png`. The old home loader used that logo with a similar clip-path wipe; the new component should use `loadingspinner.png` per spec.

---

## Public routes inventory

| Route | View | Loading relevance |
|-------|------|-------------------|
| `/` | Redirect → `/login` | N/A |
| `/home` | `public/home.blade.php` | Hero asset gate |
| `/about` | `public/about.blade.php` | None |
| `/policies` | `public/policies.blade.php` | None |
| `/contact` | `public/contact.blade.php` | Form submit |
| `/login` | `auth/login.blade.php` | Form submit |
| `/forgot-password` | `auth/forgot-password.blade.php` | Form submit |
| `/verify-reset-otp` | `auth/verify-reset-otp.blade.php` | Form submit (+ resend) |
| `/reset-password/{token}` | `livewire/auth/reset-password.blade.php` | Form submit |
| `/activate/{token}` | `auth/activate.blade.php` | Form submit |
| `/activate/{token}` (expired/consumed) | `auth/activate-expired.blade.php`, `auth/activate-consumed.blade.php` | Static links only |
| `/two-factor-challenge` | `livewire/auth/two-factor-challenge.blade.php` | Form submit |
| `/email/verify` | `livewire/auth/verify-email.blade.php` | Resend / logout POST |
| `/user/confirm-password` | `livewire/auth/confirm-password.blade.php` | Form submit |
| HTTP errors (403, 404, 429, 503, …) | `resources/views/errors/*` | None |

**Dead / unused auth views** (not registered in Fortify; do not rollout unless re-wired):

- `resources/views/livewire/auth/login.blade.php`
- `resources/views/livewire/auth/forgot-password.blade.php`
- `resources/views/livewire/auth/verify-reset-otp.blade.php`
- `resources/views/livewire/auth/register.blade.php`

---

## Public page findings

### 1. Home — hero initial load gate

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/public/home.blade.php` L66–90 (inline script), L139+ (`.tl-ph-hero`); `public/js/public-home.js` L20–142; `public/css/public-home.css` L230–246 |
| **Trigger** | First paint / hero background + brand icon images loading (`waitForHeroAssets`), 2 s fallback timeout |
| **Mechanism** | Adds `.hero-loading` on `.tl-ph-hero`; CSS hides `.tl-ph-hero__inner`, `__media`, `__scene` until `.hero-ready` |
| **Current UI** | **No spinner** — blank/hidden hero area until reveal |
| **Candidate** | **Full-page or hero-area overlay** with `<x-logo-loader size="lg" />` while `hero-loading` && !`hero-ready` |
| **Special handling** | Must respect existing 2 s inline fallback + `prefers-reduced-motion` path in `public-home.js`; do not break connector walk timing |

**Not a loading indicator (do not replace):**

- `.tl-wheel` “Feature spinner” (`home.blade.php` L329) — interactive marketing widget; `public-home.js` §5 positions spokes. Out of scope for loading rollout.

---

### 2. Contact — form submit

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/public/contact.blade.php` L242–253; `public/js/filament/public/contact.js` L202–224, L60–76; `public/css/filament/public/contact.css` L264–297 |
| **Trigger** | Valid form `submit` (classic POST) |
| **Mechanism** | JS sets `button[disabled]`, `aria-disabled`, label → “Sending…”, shows `[data-submit-spinner]` |
| **Current UI** | **Custom inline SVG** — rotating ring (`tl-contact-spin` keyframes) + hidden dot |
| **Candidate** | **Inline button** — `<x-logo-loader size="sm" />` inside submit button; keep label swap + disabled logic in `contact.js` |
| **Special handling** | `pageshow` handler resets spinner — preserve that contract |

---

### 3. Login — form submit

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/auth/login.blade.php` L119–193; `public/js/login.js` L137–154, L157–171; `public/css/login.css` L711–892 |
| **Trigger** | Form `submit` (after lockout / duplicate-submit checks) |
| **Mechanism** | `loginBtn.classList.add('is-loading')`, `aria-busy="true"`, `sessionStorage` guard |
| **Current UI** | **Custom ECG SVG** — idle compact pulse + full-width animated sweep on submit |
| **Candidate** | **Inline button (sm)** or **button-fill overlay** — replace ECG markup with `<x-logo-loader size="sm" />`; keep `is-loading` class as toggle |
| **Special handling** | Lockout countdown must continue to control label text; `prefers-reduced-motion` already handled in `login.css` — mirror in logo-loader component |

---

### 4. Forgot password — form submit

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/auth/forgot-password.blade.php` L70–72 |
| **Trigger** | Classic POST submit |
| **Mechanism** | None — browser default navigation |
| **Current UI** | **None** |
| **Candidate** | Add submit handler (shared auth JS or inline) + `<x-logo-loader size="sm" />` in button; mirror login double-submit protection pattern |
| **Special handling** | Uses `.login-button` but lacks ECG inner markup — straightforward addition |

---

### 5. Verify reset OTP — primary + resend

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/auth/verify-reset-otp.blade.php` L65–67, L73–81 |
| **Trigger** | (a) OTP verify POST (b) Resend POST |
| **Mechanism** | None |
| **Current UI** | **None** on either button |
| **Candidate** | (a) Inline sm loader on “Verify Code” (b) Optional sm loader on “Resend” text button |
| **Special handling** | Resend is a secondary text button — may only need label change (“Sending…”) + sm loader |

---

### 6. Reset password — form submit

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/livewire/auth/reset-password.blade.php` L87–89 |
| **Trigger** | Classic POST to `password.update` |
| **Mechanism** | None (inline password-toggle script only) |
| **Current UI** | **None** |
| **Candidate** | Submit handler + `<x-logo-loader size="sm" />` in `.login-button` |
| **Special handling** | Fortify-registered view — keep plain HTML/POST (not Livewire) |

---

### 7. Patient activation — set password

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/auth/activate.blade.php` L77 |
| **Trigger** | POST to `/activate/{token}` |
| **Mechanism** | None |
| **Current UI** | Plain `.login-btn` — **no loading** |
| **Candidate** | Submit handler + sm inline loader (align with other auth forms) |
| **Special handling** | Turnstile widget present — disable button on submit like contact form |

---

### 8. Two-factor challenge (Flux layout)

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/livewire/auth/two-factor-challenge.blade.php` L76–82; layout: `components/layouts/auth/simple.blade.php` |
| **Trigger** | POST to `two-factor.login.store` |
| **Mechanism** | Plain form — no Alpine busy flag |
| **Current UI** | **None** — `<flux:button>` default |
| **Candidate** | Alpine `submitting` flag on form + sm loader inside Flux button slot, or wrap with auth-themed button matching `login.css` |
| **Special handling** | Dark Flux layout — ensure logo-loader works on Flux primary button background |

---

### 9. Email verification (Flux layout)

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/livewire/auth/verify-email.blade.php` L14–25 |
| **Trigger** | “Resend verification email” POST; “Log out” POST |
| **Mechanism** | None |
| **Current UI** | **None** |
| **Candidate** | sm loader on resend button only (logout is low priority) |

---

### 10. Confirm password (Flux layout)

| Field | Detail |
|-------|--------|
| **Files** | `resources/views/livewire/auth/confirm-password.blade.php` L23–25 |
| **Trigger** | POST to `password.confirm.store` |
| **Mechanism** | None |
| **Current UI** | **None** |
| **Candidate** | sm inline loader on submit |

---

### Pages with no loading indicator needed

| Page | Reason |
|------|--------|
| `/about` | Static content, no async actions |
| `/policies` | Static + TOC scroll spy (`policies.js`) — not loading |
| `auth/activate-expired.blade.php` | Static message + link |
| `auth/activate-consumed.blade.php` | Static message + link |
| `resources/views/errors/*` | Static error cards (`errors/layout.blade.php`) |
| `partials/public-nav` | No loading toggles |

---

### Legacy / orphaned public loader (do not wire unless explicitly requested)

| Artifact | Status |
|----------|--------|
| `public/js/filament/public/home-loader.js` | Targets `#tl-hero` + `[data-home-loader]` — **no matching markup** in current home blade |
| `.tl-home-loader` rules in `public/css/filament/public/home.css` L1205+ | Logo wipe animation on `Logo-dashboards.png` — orphaned from v1 hero |
| `home-hero-bootstrap.js`, `home-workspace.js`, etc. | 3D hero pipeline — not used by current `/home` |

These can be ignored for rollout unless Najdi wants cleanup in a separate task.

---

## No Turbo / SPA router on public site

- Public pages use classic full-page navigation (no Livewire, no Filament `wire:navigate` on marketing pages).
- Filament `loading-actions.js` nav-progress applies **only inside panels** via panel provider hooks — not on public pages.
- No public-page route-change loading state exists today.

---

## Filament panel loading (reference only — OUT OF SCOPE)

Confirm: **do not change** any of the following during public rollout.

### Panel provider wiring

| Panel | CSS FOUC gate | Nav progress bar | `loading-actions.js` |
|-------|---------------|------------------|----------------------|
| **Admin** | `css-gate-critical` + `<x-loading.css-gate />` | `<x-loading.nav-progress />` in `loading-body` | Yes |
| **Physio** | Same pattern (green spinner `#4CAF93`) | Same | Yes |
| **Patient** | **No CSS gate** | `<x-loading.nav-progress />` via `loading-body` | Yes (scripts hook only) |

### Shared loading components (`resources/views/components/loading/`)

| Component | Type | Used for |
|-----------|------|----------|
| `css-gate.blade.php` | Border-ring spinner + “Loading styles…” | Admin/Physio first paint (Case 11) |
| `nav-progress.blade.php` | Top indeterminate bar | Filament SPA-like navigation |
| `busy-button.blade.php` | `.tl-loading-spinner--btn` + label swap | Modal saves, exports, etc. |
| `table-overlay.blade.php` | Top bar + dim overlay | Filter/pagination/search on tables |
| `section-overlay.blade.php` | Spinner / pulse / skeleton variants | Async section fetch |
| `upload-progress.blade.php` | Progress bar + percent | Livewire file uploads |

Styles: `public/css/filament/loading.css` — border-ring spinners, overlays, skeleton lines.

### Custom-styled Filament indicators (leave as-is)

| Location | Customization |
|----------|----------------|
| `filament/patient/pages/profile.blade.php` L265–268, L401+ | **Custom SVG** `pt-spin` + “Saving…” — not `<x-loading.busy-button>` |
| `filament/patient/pages/profile.css` `.pt-prof-loading` | Heroicon-style rotating SVG |
| `filament/admin/pages/analytics.blade.php` | `wire:loading.class="is-loading"` — opacity dim only, no spinner |
| `filament/admin/pages/analytics.css` `.admin-analytics__stats--loading` | Opacity + pointer-events (no spinner) |
| `filament/physio/patients/partials/export-modal.blade.php` L59–65 | Raw `<span class="tl-loading-spinner">` during export wait |
| `filament/admin/pages/templates.blade.php` L232 | Text-only “Loading…” (no spinner element) |
| `filament/physio/pages/partials/physio-exercise-details-session-usage.blade.php` L68–69 | Text-only “Loading session usage…” |
| Toggle controls (`therapist-active-toggle`, patient status toggle) | Inline loading bar animation in page CSS |
| `public/css/filament/Admin/Pages/patients.css` `.patients-page__export-spinner` | **Orphan CSS** — no blade reference found |
| `public/css/filament/Physio/Pages/exercises.css` `.exercises-loading` | **Orphan CSS** — no blade reference found |

### Default Filament / Livewire behavior (unchanged)

- Widespread `wire:loading.attr="disabled"` on panel buttons
- Filament table column JS sets internal `isLoading` (checkbox/toggle columns) — framework default
- `<x-loading.busy-button>` is the standard pattern across Admin/Physio modals (~50+ usages)

---

## Implementation notes for Phase 2 (preview)

1. **Component path:** `resources/views/components/logo-loader.blade.php` with scoped `tl-logo-loader` CSS (inline `@push` or dedicated public CSS file — **not** `filament/loading.css` per panel rules).
2. **Size variants:** `sm` (button inline ~16–24px), `md` (section), `lg` (full-page overlay).
3. **Auth forms:** Consider a tiny shared `public/js/auth-submit.js` to avoid duplicating login’s sessionStorage + `is-loading` pattern across 5+ forms.
4. **Login ECG removal:** Replacing ECG is a visual change — Najdi should sign off on login first.
5. **Home hero:** Only show overlay while `.hero-loading:not(.hero-ready)` — avoid conflicting with scroll-reveal.

---

## Rollout checklist (Phase 2)

### Applied to

- [x] **Shared component** — `resources/views/components/logo-loader.blade.php` + `public/css/logo-loader.css` (`sm|md|lg`, wipe animation, `prefers-reduced-motion`)
- [x] **`/home` hero** — `resources/views/public/home.blade.php`, `public/css/public-home.css` (`.tl-ph-hero__loader` overlay, `size="lg"`)
- [x] **`/contact` submit** — `resources/views/public/contact.blade.php`, `public/js/filament/public/contact.js`, `public/css/filament/public/contact.css`
- [x] **`/login` submit** — `resources/views/auth/login.blade.php`, `public/js/login.js`, `public/css/login.css` (ECG removed)
- [x] **Forgot password** — `resources/views/auth/forgot-password.blade.php` + `public/js/auth-submit.js`
- [x] **OTP verify + resend** — `resources/views/auth/verify-reset-otp.blade.php` + `public/js/auth-submit.js`
- [x] **Reset password** — `resources/views/livewire/auth/reset-password.blade.php` + `public/js/auth-submit.js`
- [x] **Patient activation** — `resources/views/auth/activate.blade.php` + `public/js/auth-submit.js`

### Flux integration path

Flux `<flux:button>` exposes a native `loading` prop (defaults `true` on submit) that renders a built-in `flux:icon icon="loading"` inside `[data-flux-loading-indicator]` — **no customizable slot** for replacing that indicator.

| Page | Path taken |
|------|------------|
| **Two-factor challenge** | `:loading="false"` + Alpine `submitting` on form + `<x-logo-loader size="sm" />` in button slot |
| **Verify email** | Same — resend + logout forms each use `:loading="false"` + Alpine + logo-loader |
| **Confirm password** | Same |

### Orphan cleanup

- [x] **Deleted** `public/js/filament/public/home-loader.js` (no blade/Vite/build references found)
- [x] **Removed** `.tl-home-loader` rules from `public/css/filament/public/home.css` (main block, mobile overrides, reduced-motion block)
- **Note:** `public/js/filament/public/home-hero-bootstrap.js` still references `window.TheraLinkHomeLoader` defensively (`if (window.TheraLinkHomeLoader)`). That script is part of the unused v1 3D hero pipeline and is **not** loaded by current `public/home.blade.php`. Left in place — no runtime impact.

---

## STOP GATE 2

**Phase 2 implementation complete.** Test suite **not** run. Await Najdi visual confirmation of the logo wipe animation on at least one page before Phase 3 verification.

---

## STOP GATE 1 (historical)

**Phase 1 complete.** Awaited explicit approval before implementation (approved).
