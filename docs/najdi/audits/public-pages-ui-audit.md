# Public Pages UI Audit

Date: 2026-08-10
Scope: Phase 1 reconnaissance only for public marketing navigation and public auth flow UI. No implementation changes.

## Pages And Files

### Marketing / Landing Pages And Mobile Nav

- `resources/views/public/home.blade.php`
  - Route: `/home`, via `App\Http\Controllers\PublicSite\HomeController`.
  - Includes shared public nav at `resources/views/partials/public-nav.blade.php`.
  - Loads `public/css/filament/public/home.css` and `public/css/public-home.css`.
  - Body class: `tl-home-page`.

- `resources/views/public/about.blade.php`
  - Route: `/about`, via `Route::view('/about', 'public.about')`.
  - Includes shared public nav at `resources/views/partials/public-nav.blade.php`.
  - Loads `public/css/filament/public/home.css` and `public/css/filament/public/about.css`.
  - Body class: `tl-about-page`.

- `resources/views/public/policies.blade.php`
  - Route: `/policies`, via `Route::view('/policies', 'public.policies')`.
  - Includes shared public nav at `resources/views/partials/public-nav.blade.php`.
  - Loads `public/css/filament/public/home.css` and `public/css/filament/public/policies.css`.
  - Body class: `tl-policies-page`.

- `resources/views/public/contact.blade.php`
  - Route: `/contact`, via `App\Http\Controllers\PublicSite\ContactController`.
  - Includes shared public nav at `resources/views/partials/public-nav.blade.php`.
  - Loads `public/css/filament/public/home.css` and `public/css/filament/public/contact.css`.
  - Body class: `tl-contact-page`.

- Shared nav markup: `resources/views/partials/public-nav.blade.php`.
  - Hamburger button: lines 23-36.
  - Mobile menu drawer: lines 38-50.
  - Script include: line 77, `public/js/filament/public/public-nav.js`.

- Shared nav JS: `public/js/filament/public/public-nav.js`.
  - No Alpine dependency.
  - Finds `[data-public-nav]`, `[data-nav-toggle]`, and `[data-nav-menu]`.
  - Adds `html.tl-nav-enhanced`.
  - Toggles `.is-menu-open`, `aria-expanded`, button label, and `menu.hidden`.
  - Closes on menu link click, outside pointerdown, Escape, and desktop breakpoint.

- Shared nav CSS: `public/css/filament/public/home.css`.
  - Base nav `.tl-nav`: lines 439-458.
  - Hamburger button/icon: lines 574-635.
  - Hidden mobile menu guard: lines 637-639.
  - Mobile breakpoint display rules: lines 2350-2416.

### Auth Flow Pages

- Login page: `resources/views/auth/login.blade.php`.
  - Fortify view binding: `App\Providers\FortifyServiceProvider::configureViews()`, line 99.
  - Loads `public/css/login.css`.
  - Body class: `auth-theme-gradient`.
  - Wrapper class: `login-page login-page--fit-viewport`.
  - Has `Back to home` link at lines 26-32.

- Forgot Password page: `resources/views/auth/forgot-password.blade.php`.
  - Fortify request reset view binding: `App\Providers\FortifyServiceProvider::configureViews()`, line 105.
  - Route: `/forgot-password`, `password.request`.
  - Loads `public/css/login.css`.
  - Body has no class.
  - Wrapper class: `login-page`.
  - Has `Back to login` footer link at lines 75-77.

- Verify Reset OTP page: `resources/views/auth/verify-reset-otp.blade.php`.
  - Route: `/verify-reset-otp`, `password.otp.show`, via `PasswordRecoveryController::showOtpForm()`.
  - Loads `public/css/login.css`.
  - Body has no class.
  - Wrapper class: `login-page`.
  - Missing back navigation; only footer action is resend at lines 70-82.

- New / Reset Password page: `resources/views/livewire/auth/reset-password.blade.php`.
  - Active Fortify reset password view despite living under `livewire/auth`.
  - Fortify view binding: `App\Providers\FortifyServiceProvider::configureViews()`, line 104.
  - Route: `/reset-password/{token}`, `password.reset`.
  - Loads `public/css/login.css`.
  - Body has no class.
  - Wrapper class: `login-page`.
  - Has `Back to login` footer link at lines 92-94.

## Background Findings

All auth pages load `public/css/login.css`, but they do not all opt into the same background mode.

- Shared default auth background:
  - Defined globally on `body` in `public/css/login.css`.
  - Uses a near-white wash plus `body::before`, `body::after`, `.login-page::before`, and `.login-page::after` decorative connection layers.
  - Applies to Forgot Password, Verify Reset OTP, Reset Password, activation pages, and any auth page whose body has no special class.

- Login-only gradient background:
  - Enabled by `body.auth-theme-gradient` in `resources/views/auth/login.blade.php`.
  - Defined in `public/css/login.css` under the "Gradient theme" section.
  - Overrides body background and decorative connection layers with the blue-green marketing gradient variant.
  - The login page also uses `login-page--fit-viewport`, which changes viewport height and overflow behavior.

- Current inconsistency:
  - Login uses `body.auth-theme-gradient`.
  - Forgot Password, Verify Reset OTP, and Reset Password do not.
  - Therefore the pages are not drifting from separate CSS files; they share `login.css`, but only login opts into the gradient theme.

- Recommended source of truth:
  - Preferred: introduce a small shared public auth layout/component that renders the document shell, `login.css`, common body class, logo/header slot, and `login-page` wrapper. Then Login, Forgot Password, OTP, and Reset Password can share one background decision.
  - Lower-risk implementation: add the same body class and wrapper behavior to the four active auth pages, but this duplicates the decision across files.
  - Since the requested scope is UI-only, this should stay in Blade/CSS only; no Actions, Services, or domain logic should be touched.

## Hamburger Root Cause

The hamburger toggle state and JS are present and appear structurally correct:

- `public-nav.js` toggles `.is-menu-open` on `.tl-nav`.
- It updates `aria-expanded`, `aria-label`, and `hidden`.
- The CSS animates the three icon bars via `.tl-nav.is-menu-open .tl-nav__menu-icon`.
- There is no missing `Alpine.store`, because this nav does not use Alpine.

The likely root cause is CSS clipping:

- `.tl-nav` is fixed, pill-shaped, and has `overflow: hidden` in `public/css/filament/public/home.css`.
- The mobile menu is positioned absolutely below that same nav at the mobile breakpoint.
- Because the menu is a child of `.tl-nav`, the parent's `overflow: hidden` clips the drawer when it tries to render outside the pill.
- This matches a broken/misaligned mobile drawer symptom: the button can exist and toggle, but the drawer cannot paint correctly below the nav.

Recommended fix direction:

- Keep the current JS state machine.
- Adjust the mobile CSS so the opened drawer is not clipped. Options:
  - At the mobile breakpoint, set `.tl-nav` overflow to `visible` and move the decorative clipped pill surface to a pseudo-element/wrapper if needed.
  - Or move the mobile menu out of the overflow-clipped pill container in markup.
- The CSS-only route is likely enough and lowest risk if the decorative nav background still looks right.

## OTP Back Navigation

Current state:

- Forgot Password uses `← Back to login`.
- Reset Password uses `← Back to login`.
- Login uses a top-left `Back to home` pill.
- OTP has no back link; it only offers `Resend`.

Recommended placement:

- Add a back control near the OTP card header or footer using existing auth link styling.
- The simplest consistency path is a footer link near the resend area using `.forgot-link`, similar to Forgot Password and Reset Password.
- If an icon-only or top-left affordance is desired, reuse the visual language of `login-page-home-btn`, but adapt the label to the auth step.

Decision point:

- Deterministic link: point to `route('password.request')` (`/forgot-password`). This is predictable and works even after a direct page load or expired browser history.
- Browser history: `history.back()` feels like a true "previous step" when the user came from Forgot Password, but can fail or go somewhere surprising after direct links, reloads, or cross-site navigation.

Recommendation:

- Use a deterministic `/forgot-password` link unless product explicitly wants browser-history behavior.

## Shared Layout / Consolidation Opportunity

There is no active shared Blade layout for the four public auth pages in this flow.

- `resources/views/components/layouts/auth/*.blade.php` exists, but the active public auth pages are full HTML documents.
- The active auth flow uses repeated document shell markup in:
  - `resources/views/auth/login.blade.php`
  - `resources/views/auth/forgot-password.blade.php`
  - `resources/views/auth/verify-reset-otp.blade.php`
  - `resources/views/livewire/auth/reset-password.blade.php`

Recommended consolidation:

- Create or reuse a public-auth Blade layout/component for:
  - document head
  - `public/css/login.css`
  - common body class
  - common `.login-page` wrapper
  - logo/card/header structure where practical
- Keep any form-specific copy and fields inside page-level slots/sections.

## Filament Scope Confirmation

These pages are public auth and public marketing pages, not Filament Admin, Physio, or Patient panel pages.

- Public marketing CSS lives under `public/css/filament/public/*`, but it is used by standalone public pages.
- Public auth CSS lives in `public/css/login.css`.
- Filament panel CSS such as `public/css/filament/Admin/*`, `public/css/filament/Physio/*`, `public/css/filament/Patient/*`, and `public/css/filament/filament/app.css` is out of scope and should not be touched for Phase 2.

## Phase 2 Proposed File Touches

Expected implementation files, pending approval:

- `resources/views/partials/public-nav.blade.php` only if markup movement is chosen for the drawer.
- `public/js/filament/public/public-nav.js` only if recon is disproved in browser and state logic is actually failing.
- `public/css/filament/public/home.css` for the hamburger/mobile drawer clipping fix.
- `public/css/login.css` for shared auth background and OTP back-control styling.
- `resources/views/auth/login.blade.php`
- `resources/views/auth/forgot-password.blade.php`
- `resources/views/auth/verify-reset-otp.blade.php`
- `resources/views/livewire/auth/reset-password.blade.php`
- Optional preferred consolidation: a new shared public auth layout/component under `resources/views/components` or `resources/views/layouts`.

No commits or pushes should be made without explicit approval.
