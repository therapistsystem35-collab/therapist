# React login page recon (Phase 1, read only)

Branch: `work/from-play`. No code changed. Production source read from `main` with `git show`.
Verified: `https://theralink.cloud/css/login.css` and `/js/login.js` are byte-identical to `main:public/css/login.css` and `main:public/js/login.js`. Prod HTML has `<html lang="en">` and `<body class="auth-theme-gradient">`.

## 1. Production source of truth

| Piece | File (on `main`) |
|---|---|
| View | `resources/views/auth/login.blade.php` |
| CSS | `public/css/login.css` (1050 lines, all tokens below) |
| JS | `public/js/login.js` (loading state, lockout countdown, password toggle) |
| Font | `public/css/filament/shared/manrope.css` (Manrope, latin subset, weight 400-700) |
| Logo | `public/Images/Logo-dashboards.webp` (703x497), also `.svg`. Already in this branch. |
| Background | Not an image file. Body CSS gradient plus three SVG data-URI layers drawn in CSS (see 2.1). |
| Turnstile | `x-turnstile-widget` blade component, markup `.turnstile-field > div > .cf-turnstile` + `#turnstile-status` |
| Loader | `x-heartbeat-loader size="md" variant="on-primary"` inside the button while loading |

There is no wave image asset. The wave lines and network dots are the inline SVG data URIs in `login.css` lines 157, 253, 270 (neutral layers) and 349, 353, 357 (cream layers used by `auth-theme-gradient`). They must be copied verbatim.

## 2. Design tokens

### 2.1 Background (`body.auth-theme-gradient`)

| Token | Value |
|---|---|
| Gradient | `linear-gradient(135deg, #16455F 0%, #2A6FA8 45%, #4C99C9 72%, #63BBA0 100%)` |
| `body::before` (glow) | `position: fixed; inset: 0; filter: none; z-index: 0`. Layer 1: `radial-gradient(ellipse 60vw 48vw at 50% 44%, rgba(250,249,246,.12) 0%, rgba(250,249,246,.04) 45%, transparent 70%)`. Layer 2: `radial-gradient(ellipse 74vw 62vw at 106% 106%, rgba(95,211,174,.16) 0%, transparent 66%)` |
| `body::after` (back motif) | fixed, `inset: -12%`, tile 960x720, position `8% 12%`, cream `#FAF9F6` strokes 1.2-1.6px at opacity .06-.07, 4 nodes r 3.5-5 at .06-.08. Animation `login-bg-drift-back 110s ease-in-out infinite alternate` to `translate(-18px, 12px)` |
| `.login-page::before` (mid motif) | absolute, `inset: -8% -10%`, tile 720x540, 5 wave paths (stroke .85-1.5, opacity .08-.14), 4 link segments (.7, .07), 12 nodes (r 1.4-4.5, fill opacity .08-.18). Animation `login-bg-drift-mid 90s` to `translate(-28px, 18px)` |
| `.login-page::after` (front motif) | absolute, `inset: -6% -8%`, tile 520x400, position `40% 30%`, 2 waves (1.1-1.3, .11-.12), 2 links, 5 nodes. Animation `login-bg-drift-front 70s` to `translate(-36px, 22px)` |
| Reduced motion | animations off; back layer frozen at `translate(-12px, 8px)`, front at `translate(14px, -8px)`, mid at none |
| Page padding | `1rem` plus safe-area insets; `.login-page--fit-viewport` is `height: 100dvh`, `overflow: hidden`; `html` and `body` also `overflow: hidden` when fit-viewport |

### 2.2 Card and header

| Token | Value |
|---|---|
| Card | `max-width: 440px; width: 100%; background #fff; border-radius: 22px; no border` |
| Card padding | `1.75rem 1.5rem 1.25rem` (28/24/20px); at <=480px: `1.5rem 1.25rem 1rem` |
| Card shadow | `0 4px 14px rgba(10,31,46,.16), 0 24px 56px rgba(10,31,46,.24)` |
| Card enter animation | `login-card-enter .4s ease`, opacity 0 to 1, translateY 10px to 0 |
| Max height | `calc(100dvh - 2rem)`, `overflow: hidden` |
| Header | `text-align: center; margin-bottom: .75rem`. No divider. No `<h1>` title element is rendered |
| Logo box | width `min(100%, 12rem)`, height `2.75rem`, `overflow: hidden`, margin-bottom `.125rem` |
| Logo img | `height: 2.5rem; width: auto; transform: scale(2.25)`, center origin. <=480px: height 2.25rem, scale 2.1, box 11rem x 2.5rem. Height <=720: 2.125rem / 2 / 10.5rem x 2.375rem. Height <=640: 2rem / 1.85 / 10rem x 2.25rem |
| Tagline | "Therapist Management System", 1.125rem (18px) / 700 / `#1F2A37` / letter-spacing -0.02em / line-height 1.25 / margin `0 0 .2rem`. <=480px: 1.0625rem. Height<=720: 1rem. Height<=640: .9375rem |
| Context | "Secure access for therapists and patients", .8125rem (13px) / 400 / `#5B6472` / letter-spacing .03em (.035em <=480px) / line-height 1.4. Height<=720: .75rem, lh 1.35 |

### 2.3 Colors and base

| Token | Value |
|---|---|
| primary | `#1A6B9E`; hover `#155a7f`; ring-strong `rgba(26,107,158,.25)`; soft `rgba(26,107,158,.08)` |
| success | `#4CAF93`, soft `rgba(76,175,147,.12)` |
| danger | `#c75b5b`, soft `rgba(199,91,91,.08)` |
| text | `#1F2A37`; muted `#5B6472` (AA 5.98:1) |
| border | `#D1D5DB`; hover `#9CA3AF`; disabled `#9CA3AF` |
| Input radius | `8px` |
| Font | `var(--tl-font-sans, "Manrope", "Segoe UI", system-ui, sans-serif)`, body 16px / lh 1.5, antialiased |
| Selection | bg `#1A6B9E`, text white |

### 2.4 Form

| Token | Value |
|---|---|
| Form | flex column, gap `.75rem` (`.625rem` at height<=720) |
| Form group | flex column, gap `.4rem` |
| Label | `.875rem` (14px) / **600** / `#1F2A37` / letter-spacing .01em. No asterisk. Height<=640: .8125rem |
| Labels | "Email or Phone Number", "Password" |
| Input | `height: 46px; min-height: 44px; padding: 0 14px; font 1rem; border 1px #D1D5DB; radius 8px; bg #fff; color #1F2A37`. Height<=720: 42px, font .9375rem. Height<=640: 40px (min-height 44px still applies) |
| Input with icon | `padding-left: 2.625rem` (42px). Password input: `padding-right: 2.75rem` |
| Leading icon | 18x18, stroke 2, absolute `left: 13px`, vertically centered, color muted, becomes `#1A6B9E` on `:focus-within` |
| Mail icon path | `M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75` |
| Lock icon path | `M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z` |
| Placeholder | color `#5B6472`; <=480px font-size `.875rem` |
| Placeholders | email: "Email or phone number (+961...)", password: "••••••••" |
| Hover | border `#9CA3AF` |
| Focus | border `#1A6B9E`, `box-shadow: 0 0 0 4px rgba(26,107,158,.25)`, outline none |
| Error | border `#c75b5b`; focused error ring `0 0 0 4px rgba(199,91,91,.08)`; message `.8rem` `#c75b5b` under field, cleared on input |
| Eye toggle | absolute `right: 12px`, centered, box 32px with `min-width/height: 44px`, radius 6px, icon 20x20 stroke 2, muted; hover color `#1A6B9E` + bg `rgba(26,107,158,.08)`; `aria-label` and `title` "Show password"/"Hide password" |
| Forgot row | flex, space-between, `align-items: center`, wrap, gap .5rem; error text on the left, link on the right |
| Forgot link | "Forgot password?" `.875rem`, `#1A6B9E`, no underline, `min-height: 44px`, hover `#155a7f` + underline |
| Banners | `.login-error`: .9rem, `#c75b5b`, padding `.7rem 1rem`, bg danger-soft, radius 8px, `border-left: 4px solid`. Notice (maintenance): `#8a5a00`, bg `rgba(217,154,34,.12)`, border `#d99a22`. Success: `#4CAF93`, bg success-soft |
| Turnstile | `.turnstile-field` flex column, `align-items: center`, full width, widget centered (`justify-content: center`, `margin-inline: auto`). Status text `.8125rem` muted centered. Dummy key strip is clipped to `max-height: 65px` by `--dummy-key` class in dev |

### 2.5 Sign In button

| State | Value |
|---|---|
| Base | full width, `height: 46px; min-height: 44px; padding: 0 1.25rem; font 1rem / 600; color #fff; bg #1A6B9E; radius 8px; no border` |
| Hover | bg `#155a7f`, `translateY(-1px)` |
| Active | `translateY(0)` |
| Focus | outline none, `0 0 0 3px rgba(26,107,158,.25)` |
| Disabled | bg `#9CA3AF`, `cursor: not-allowed`, no transform |
| Loading | label `opacity: 0`, heartbeat loader overlaid, bg stays `#1A6B9E` even though disabled, `cursor: wait`, `aria-busy=true` |
| Lockout | disabled; label "Try again in M:SS" (countdown), or "Contact administrator" when blocked; before JS runs the server label is "Sign In disabled" |
| Transition | background/transform/box-shadow .2s ease |

### 2.6 Footer

`.login-footer`: margin `.75rem 0 0`, **13px**, `#5B6472`, centered, **line-height 1.4**, inside the card, after the form. Height<=720: margin-top .5rem, .75rem, lh 1.35. Text: "Accounts are created by clinic administrators. **Contact** your administrator for access." "Contact" link: `#1A6B9E`, weight 500, `min-height/width: 44px`, inline-flex, hover `#155a7f` + underline, focus-visible underline plus 2px ring. Target `/{locale}/contact` (`PublicLocaleRoute::contact()`, locale from cookie).

### 2.7 Back to home

`<a class="login-page-home-btn">`, `position: absolute; top: 1.25rem; left: 1rem; z-index: 20` relative to `.login-page` (full viewport), inline-flex, gap .5rem, padding `.5rem .875rem`, `min-height: 44px`, border `1px solid rgba(255,255,255,.45)`, radius 8px, bg `rgba(255,255,255,.94)`, color `#5B6472`, `.875rem` / 500 / lh 1.25, shadow `0 1px 3px rgba(10,31,46,.25)`. House icon 18x18 stroke 2 (`M3 10.5 12 3l9 7.5` and `M5 9.5V20a1 1 0 0 0 1 1h4v-5h4v5h4a1 1 0 0 0 1-1V9.5`). Hover: border `#fff`, bg `#fff`, color `#1A6B9E`, shadow `0 2px 8px rgba(10,31,46,.3)`. Focus-visible: `0 0 0 3px rgba(255,255,255,.6)`. Height<=720: top/left .75rem, padding `.4rem .75rem`, font .8125rem. Target `/{locale}/home`.

## 3. Responsive and RTL in production

- Breakpoints present: `max-width: 480px` (card padding, placeholder size, logo, tagline), `max-height: 720px` and `max-height: 640px` (compaction so the card fits the viewport without scrolling). There are **no** separate tablet or desktop rules: iPad and desktop render the same 440px centered card. Page never scrolls (`overflow: hidden`, `100dvh`).
- **Production has no Arabic or RTL login page.** The view is hardcoded English, `<html lang="en">`, no `dir` attribute, and all positioning uses physical properties (`left: 13px`, `right: 12px`, `padding-left`, `left: 1rem`). `public/css/login.css` has no `[dir=rtl]` rules. There is nothing in production to copy for the Arabic mirror, the Arabic font, or Arabic copy.
- Manrope is latin-only. In the SPA the font stack is `"Manrope", "IBM Plex Sans Arabic", "Segoe UI", ...`, so Arabic would fall back to Plex there.

## 4. React vs production differences

Current React page: `resources/js/spa/pages/auth/LoginPage.tsx`, shell `resources/js/spa/shells/AuthLayout.tsx`, kit components `components/common/{Card,Field,Input,PasswordInput,Button,Alert,Label}`.

| # | Production | React now |
|---|---|---|
| 1 | Diagonal gradient + three animated wave/node layers + glow | `AuthLayout` root is `bg-primary/8` (flat pale wash). No motif |
| 2 | White pill button with house icon, absolute top-left of viewport | Ghost `Button` with `ArrowLeftIcon`, rendered in `beforeCard` above the card, `window.location.assign` instead of a link |
| 3 | No header divider | `Card` with `title`/`subtitle` props; the divider comes from the kit `Card` header (kit source not yet inspected, to confirm in Phase 2) |
| 4 | Radius 22px, 440px, padding 28/24/20, no border, navy shadow | `max-w-md` (448px), kit `Card` radius/padding/border/shadow |
| 5 | Labels 14px/600, no asterisk | `Field required` shows an asterisk, kit label sizes |
| 6 | Mail and lock icons, eye toggle, 46px inputs | `Input` has no leading icon; `PasswordInput` has toggle but no lock icon; kit input height |
| 7 | Forgot link blue 14px, right aligned, same row as the password error | Separate row below `Field`, a router `Link` (styling to confirm) |
| 8 | Turnstile centered | Wrapper `flex w-full flex-col gap-2`, left aligned |
| 9 | Footer inside card, 13px muted, lh 1.4, blue 500 "Contact" link | Footer rendered outside the `Card`, `text-sm text-muted-foreground`, plain `<a>` |
| 10 | Button 46px `#1A6B9E`, hover `#155a7f` lift, loader overlay, lockout labels | Kit `Button variant="primary"` (height/shade to confirm), `busyLabel` text instead of heartbeat loader |
| 11 | Logo box 12rem x 2.75rem, scale 2.25, responsive crops | `h-11 w-48`, `h-10`, `scale-[2.2]`, no responsive variants |
| 12 | Header: logo, tagline, context. No title | `title` rendered under logo in `Card` title (same text as tagline), context as kit `Card` subtitle |
| 13 | Error banner: left 4px border, danger-soft | kit `Alert` tone danger |
| 14 | Page does not scroll, compaction by max-height | `min-h-screen`, scrolls |
| 15 | Account locks, countdown, labels inside button | Present in React, strings hardcoded English (`buttonLabel()`), keep behavior |

## 5. Auth wiring (must not change)

- Client `resources/js/spa/lib/auth/login.ts`: own axios instance, `withCredentials`, `withXSRFToken` (XSRF cookie, no `X-CSRF-TOKEN` header), Accept JSON, `X-Requested-With`. `POST /login`.
- Body (LoginPage.tsx ~248-291): `email` (email or phone), `password`, `timezone`, `screen_resolution`, `cf-turnstile-response`.
- Success: `{redirect}` goes to `window.location.assign`; `{two_factor: true}` goes to `/two-factor-challenge`; fallback `/`.
- Failure: 422 `{message, errors:{email|password:[..]}, lockout?}`; field errors inline, otherwise banner; lockout drives countdown/blocked state.
- Double-submit guard: sessionStorage `authFormBusy`, `tl-auth-form-pending`. Button disabled until Turnstile state is `ready`.
- Turnstile: inline in LoginPage (not the shared hook), explicit render script, CSP nonce from `#theralink-csp-nonce`, `spaConfig().turnstileEnabled/turnstileSiteKey` from `SpaController::turnstileSpaConfig()`.
- Server: Fortify `POST /login` with `VerifyTurnstile` then throttle, `RedirectAuthenticatedUsersByRole`, `PreventDoubleLoginSubmission`; phone regex `/^\+?[\d\s\-]{7,20}$/`; `LoginSpaResponse` (banner/field/redirect JSON); redirects: admin `/admin-dashboard`, physio `/physio-dashboard` (or subscription path when locked out), patient `/patient-dashboard`. The client never computes the role.
- Existing tests: `LoginPage.test.tsx`, `login.test.ts`, `useTurnstile.test.tsx`, `AuthPages.test.tsx`, `PasswordInput.test.tsx`; PHP `LoginSpaTest`, `TurnstileLoginTest`.
- Commands: `npm run test:spa`, `npm run test:renderer`, `npm run lint` (oxlint), `npm run build`. No SPA-wide typecheck script.

## 6. Conflicts between the brief and production source (need a decision)

1. **No Arabic/RTL in production.** The brief says match the production Arabic RTL version. It does not exist (see section 3). Also `lang/ar/account.php` `login_page` values are still English. Proposal: mirror with logical properties (left/right swap, Back to home top-right, icons on the right, text aligned right), use Plex Arabic through the existing font stack, and translate the Arabic strings. That is new design, not a copy. Please confirm or give the Arabic copy.
2. Card radius is **22px**, not ~24px. Label weight is **600** (semibold), not medium. The footer line-height is **1.4**, not "loose". I will follow the source values.
3. Back to home is **absolute inside `.login-page`**, which is viewport-sized, not `position: fixed`; visually identical.
4. Wave lines are cream strokes at 6-14% opacity, and **animated** (slow parallax drift). I will keep the animation and the reduced-motion behavior.
5. There is no `<h1>` title in production (tagline is a `<p>`). The React `Card` title renders the tagline text, so the header semantics will differ unless I stop using the kit `Card` for this page. Accessibility asks for labels and focus; I plan a heading-less match to production and will note it.
6. Hardcoded English in React (context line, button labels, Turnstile text, fallback error) should move to i18n for the Arabic work.
7. The user-visible "For testing only" strip on localhost is clipped to 65px in production CSS via `--dummy-key`. I will replicate that class logic so the local view matches.

## 7. Proposed Phase 2 shape (not started)

- New self-contained login stylesheet scoped to the login page (tokens above, SVG layers copied verbatim), a dedicated `LoginPage` markup that does not use the shared kit `Card`/`Field`/`Input` (so other auth screens are untouched), reusing existing wiring, i18n, tests (updated for new markup).
- Remove the unused `beforeCard` login usage if no other page needs it; keep `AuthFrame` for other screens unchanged.
